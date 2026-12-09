#!/usr/bin/env python3
"""CORE-UPDATE-01: portable enrollment, request and signed-channel contracts.
No network, listener, privilege elevation or live mutation is performed here.
"""
import argparse
from datetime import date
import json
from pathlib import Path
import re
import stat
import subprocess
import tempfile

PROFILE = 'skybridge.cms.update-agent/1'
CHANNEL = 'https://raw.githubusercontent.com/neftcom/SkyBridge-CMS/refs/heads/main/downloads/'
HEX = re.compile(r'[a-f0-9]{64}')
VERSION = re.compile(r'(\d+)\.(\d+)([ab]?)\.(\d+)(-dev)?', re.ASCII)
UNIT = re.compile(r'[A-Za-z0-9_.@-]+\.service')
ED25519_SPKI = bytes.fromhex('302a300506032b6570032100')


def require(ok, message):
    if not ok:
        raise ValueError(message)


def version_key(version):
    """Project version ordering, independent from the monotonic build ID."""
    match = VERSION.fullmatch(version) if isinstance(version, str) else None
    require(match is not None, 'Invalid engine version')
    major, minor, phase, patch, dev = match.groups()
    return int(major), int(minor), {'a': 0, 'b': 1, '': 2}[phase], int(patch), not bool(dev)


def validate_build(raw):
    require(isinstance(raw, str) and re.fullmatch(r'[1-9][0-9]{9,10}', raw), 'Expected calendar build YYYYMMDDNN[N]')
    date(int(raw[:4]), int(raw[4:6]), int(raw[6:8]))
    require(int(raw[8:]) > 0, 'Build sequence must be positive')
    return int(raw)


def build_key(value):
    """Calendar order across legacy 2-digit and current 3-digit sequences."""
    require(type(value) in (str, int), 'Invalid build value')
    raw = str(value)
    validate_build(raw)
    return int(raw[:8]), int(raw[8:])


def release_identity(raw):
    """Current runtime identity: exactly two lines, not two files."""
    require(isinstance(raw, bytes) and len(raw) <= 256, 'Invalid application identity')
    match = re.fullmatch(rb'([0-9]+\.[0-9]+[ab]?\.[0-9]+(?:-dev)?)\r?\n([1-9][0-9]{9,10})(?:\r?\n)?', raw)
    require(match is not None, 'Invalid application identity')
    version, build = (x.decode('ascii') for x in match.groups())
    version_key(version)
    return version, validate_build(build)


def archived_release_identity(raw, legacy_build=None, *, unnumbered=False):
    """Read only a previous Git snapshot or independently verified old release."""
    if legacy_build is None and not unnumbered:
        return release_identity(raw)
    if legacy_build is None and re.fullmatch(rb'[0-9]+\.[0-9]+[ab]?\.[0-9]+(?:-dev)?(?:\r?\n)?', raw):
        version = raw.decode('ascii').rstrip('\r\n')
        version_key(version)
        return version, None
    if legacy_build is None:
        return release_identity(raw)
    require(isinstance(raw, bytes) and len(raw) <= 256 and isinstance(legacy_build, bytes)
            and re.fullmatch(rb'[1-9][0-9]{9}(?:\r?\n)?', legacy_build), 'Invalid archived build')
    version = raw.decode('ascii').rstrip('\r\n')
    version_key(version)
    require(raw in (version.encode('ascii'), version.encode('ascii')+b'\n', version.encode('ascii')+b'\r\n'), 'Invalid archived version')
    return version, validate_build(legacy_build.decode('ascii').rstrip('\r\n'))


def unique_object(items):
    result = {}
    for key, value in items:
        require(key not in result, 'Duplicate JSON member')
        result[key] = value
    return result


def decode(raw):
    require(isinstance(raw, bytes), 'Expected UTF-8 bytes')
    return json.loads(raw.decode('utf-8'), object_pairs_hook=unique_object,
                      parse_constant=lambda _: require(False, 'Invalid JSON number'))


def integer(value):
    return type(value) is int and 0 < value <= 2**63 - 1


def identity(uid, gid):
    return {'uid': uid, 'gid': gid}


def validate_identity(value):
    require(isinstance(value, dict) and set(value) == {'uid', 'gid'} and
            all(type(n) is int and 0 <= n < 2**32-1 for n in value.values()), 'Invalid numeric identity')
    return value


def absolute(value):
    require(isinstance(value, str) and '\x00' not in value, 'Invalid path')
    path = Path(value)
    require(path.is_absolute() and path != Path('/') and str(path) == value and
            '..' not in path.parts, 'Expected canonical absolute path')
    return path


def separate(a, b):
    require(a != b and a not in b.parents and b not in a.parents, 'Paths must be separate')


def validate_profile(profile):
    keys = {'format', 'site', 'state', 'php_cli', 'openssl_cli', 'public_key', 'service', 'roles'}
    require(isinstance(profile, dict) and set(profile) == keys and profile['format'] == PROFILE,
            'Unsupported deployment profile')
    paths = {k: absolute(profile[k]) for k in ('site','state','php_cli','openssl_cli','public_key')}
    for name in ('state','php_cli','openssl_cli','public_key'):
        separate(paths['site'], paths[name])
    for name in ('php_cli','openssl_cli','public_key'):
        separate(paths['state'], paths[name])
    require(len(set(paths.values())) == len(paths), 'Paths must not alias')
    service = profile['service']
    require(isinstance(service, dict) and set(service) == {'manager','unit'} and service['manager'] == 'systemd' and
            isinstance(service['unit'], str) and UNIT.fullmatch(service['unit']), 'Invalid dedicated service')
    roles = profile['roles']
    require(isinstance(roles, dict) and set(roles) == {'code','data','database','web'}, 'Missing deployment roles')
    for role in roles.values():
        validate_identity(role)
    require(all(roles[k]['uid'] != 0 for k in ('data','database','web')), 'Data and PHP must be non-root')
    require(roles['code']['uid'] not in {roles[k]['uid'] for k in ('data','database','web')},
            'Protected code requires a separate deployment owner')
    # The current CMS opens private SQLite directly (0600) under a private
    # data directory (0700). Do not grant extra permissions to make a mismatch work.
    require(roles['data']['uid'] == roles['database']['uid'] == roles['web']['uid'],
            'Direct private SQLite requires matching effective data, database and PHP UIDs')
    return profile


def checked(path, directory=False):
    require(path.resolve(strict=True) == path, 'Linked or non-canonical path: '+str(path))
    st = path.lstat()
    require((stat.S_ISDIR if directory else stat.S_ISREG)(st.st_mode), 'Unexpected object: '+str(path))
    return st


def trusted_root(path, directory=False, private=False):
    st = checked(path, directory)
    require(st.st_uid == 0 and not st.st_mode & (0o077 if private else 0o022),
            'Unprotected operator object: '+str(path))
    for parent in path.parents:
        p = checked(parent, True)
        require(p.st_uid == 0 and not p.st_mode & 0o022, 'Untrusted operator path: '+str(parent))
    return st


def inspect_site(profile):
    validate_profile(profile)
    site = Path(profile['site'])
    roles = profile['roles']
    for parent in site.parents:
        st = checked(parent, True)
        require(st.st_uid in (0, roles['code']['uid']) and not st.st_mode & 0o022,
                'Untrusted site parent: '+str(parent))
    for name in ('', 'system', 'modules', 'templates', 'vid'):
        st = checked(site/name, True)
        require(identity(st.st_uid, st.st_gid) == roles['code'] and not st.st_mode & 0o022,
                'Code ownership or permissions changed: '+name)
    for name in ('data','data/private','data/private/core','data/private/core/site.sqlite3'):
        is_db = name.endswith('site.sqlite3')
        st = checked(site/name, not is_db)
        role = roles['database' if is_db else 'data']
        require(st.st_uid == role['uid'] and (name not in ('data','data/private/core/site.sqlite3') or st.st_gid == role['gid'])
                and stat.S_IMODE(st.st_mode) == (0o600 if is_db else 0o700),
                'Private storage ownership or permissions changed: '+name)
    for name in ('php_cli','openssl_cli'):
        st = trusted_root(Path(profile[name]))
        require(st.st_mode & 0o111, 'Not executable: '+name)
    trusted_root(Path(profile['state']), True, True)
    trusted_root(Path(profile['public_key']))
    return profile


def load_profile(path):
    path = absolute(str(path))
    trusted_root(path, private=True)
    return inspect_site(decode(path.read_bytes()))


def make_profile(site, state, php, openssl, key, unit, web_user, web_group):
    import grp
    import pwd
    site = absolute(site)
    code = checked(site, True)
    data = checked(site/'data', True)
    db = checked(site/'data/private/core/site.sqlite3')
    web = pwd.getpwnam(web_user)
    group = grp.getgrnam(web_group)
    return inspect_site({'format': PROFILE, 'site': str(site), 'state': state,
        'php_cli': php, 'openssl_cli': openssl, 'public_key': key,
        'service': {'manager':'systemd','unit':unit}, 'roles': {
            'code': identity(code.st_uid,code.st_gid), 'data': identity(data.st_uid,data.st_gid),
            'database': identity(db.st_uid,db.st_gid), 'web':identity(web.pw_uid,group.gr_gid)}})


def request(raw, peer_uid, profile, *, operator=False):
    validate_profile(profile)
    require(type(peer_uid) is int and (peer_uid == profile['roles']['web']['uid'] or (operator and peer_uid == 0)), 'Unexpected socket peer')
    obj = decode(raw)
    require(isinstance(obj, dict), 'Invalid update request')
    if obj in ({'operation':'status'}, {'operation':'check'}):
        return obj
    if obj.get('operation') == 'bootstrap':
        require(operator and peer_uid == 0 and set(obj) == {'operation','build','sha256','installer_sha256'} and
                integer(obj['build']) and isinstance(obj['sha256'],str) and HEX.fullmatch(obj['sha256']) and
                (obj['installer_sha256'] is None or isinstance(obj['installer_sha256'],str) and HEX.fullmatch(obj['installer_sha256'])),
                'Only the operator can queue a pinned first update')
        build_key(obj['build'])
        return obj
    require(set(obj) == {'operation','build','sha256'} and obj['operation'] == 'apply' and
            integer(obj['build']) and isinstance(obj['sha256'],str) and HEX.fullmatch(obj['sha256']),
            'Only status, check or build-bound apply requests are allowed')
    build_key(obj['build'])
    return obj


def transition_contract(offer):
    """Signed update intent. Absence means the legacy general update path."""
    if 'transition' not in offer:
        return None
    t = offer['transition']
    require(isinstance(t, dict) and type(t.get('schema')) is int
            and 0 < t['schema'] <= 2**31-1, 'Invalid transition schema')
    if t.get('kind') == 'database-update':
        require(set(t) == {'kind','schema','base_schema'}
                and type(t['base_schema']) is int and 0 < t['base_schema'] <= t['schema'],
                'Invalid database update declaration')
    else:
        require(t.get('kind') == 'file-patch' and set(t) == {'kind','schema','base_build','base_sha256'}
                and integer(t['base_build']) and isinstance(t['base_sha256'],str)
                and HEX.fullmatch(t['base_sha256'])
                and build_key(t['base_build']) < build_key(offer['build']),
                'Invalid baseline-bound file patch')
    return t


def parse_channel(raw):
    obj = decode(raw)
    fields = {'build','version','file','bytes','sha256','changes'}
    require(isinstance(obj, dict) and set(obj) in (fields, fields|{'transition'}),
            'Invalid channel fields')
    require(integer(obj['build']) and integer(obj['bytes']) and isinstance(obj['version'],str) and
            VERSION.fullmatch(obj['version']) and isinstance(obj['sha256'],str) and HEX.fullmatch(obj['sha256']) and
            isinstance(obj['changes'],str) and obj['changes'].strip(), 'Invalid channel values')
    require(obj['file'] == f"SkyBridge-CMS-{obj['version']}.{obj['build']}-folder.zip", 'Non-canonical archive name')
    build_key(obj['build'])
    transition_contract(obj)
    return obj


CATALOG_FORMAT = 'skybridge.cms.release-catalog/1'
CATALOG_LIMIT = 65536
CATALOG_COUNT = 32


def parse_catalog(raw):
    """Bounded, typed release evidence from the one signed downloads index."""
    require(isinstance(raw,bytes) and 0<len(raw)<=CATALOG_LIMIT,'Invalid release catalog size')
    doc=decode(raw)
    require(isinstance(doc,dict) and set(doc)=={'format','offers'} and doc['format']==CATALOG_FORMAT
            and isinstance(doc['offers'],list) and 0<len(doc['offers'])<=CATALOG_COUNT,
            'Invalid release catalog')
    entries=[];seen=set()
    for entry in doc['offers']:
        require(isinstance(entry,dict) and set(entry)=={'record','signature'}
                and isinstance(entry['record'],str) and len(entry['record'])<=16384
                and re.fullmatch(r'(?:[0-9a-f]{2})+',entry['record'])
                and isinstance(entry['signature'],str) and re.fullmatch(r'[0-9a-f]{128}',entry['signature']),
                'Invalid catalog evidence')
        message=bytes.fromhex(entry['record']);signature=bytes.fromhex(entry['signature'])
        offer=parse_channel(message);key=build_key(offer['build'])
        require('transition' in offer and key not in seen,'Untyped or duplicate catalog build')
        seen.add(key);entries.append((offer,message,signature))
    return sorted(entries,key=lambda item:build_key(item[0]['build']),reverse=True)


def select_catalog(entries,baseline):
    require(isinstance(baseline,dict) and integer(baseline.get('build'))
            and integer(baseline.get('schema')) and isinstance(baseline.get('bundle'),str)
            and HEX.fullmatch(baseline['bundle']),'Missing trusted installed baseline')
    installed=build_key(baseline['build'])
    newer=False
    for offer,raw,sig in entries:
        if build_key(offer['build'])<=installed: continue
        newer=True
        if version_key(offer['version'])<version_key(baseline['version']): continue
        t=offer['transition']
        if t['kind']=='file-patch':
            compatible=(t['base_build'],t['base_sha256'],t['schema'])==(baseline['build'],baseline['bundle'],baseline['schema'])
        else:
            compatible=t['base_schema']<=baseline['schema']<=t['schema']
        if compatible: return offer,raw,sig
    require(not newer,'No compatible newer signed package')
    # Preserve the existing current/behind UI when all signed builds are old.
    return entries[0]


def ed25519_der(raw):
    require(isinstance(raw, bytes) and len(raw) == 44 and raw.startswith(ED25519_SPKI),
            'Expected pinned Ed25519 public key')
    return raw


def read_ed25519_public(public_key, openssl):
    der = subprocess.run([openssl,'pkey','-pubin','-in',str(public_key),'-outform','DER'],
                         check=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE).stdout
    return ed25519_der(der)


def verify_ed25519(raw, signature, der, openssl):
    """Existing CLI trust policy for enrolled operator keys; not a Sodium replacement."""
    require(isinstance(raw, bytes) and isinstance(signature, bytes) and len(signature) == 64,
            'Invalid Ed25519 signature or message')
    der = ed25519_der(der)
    with tempfile.TemporaryDirectory(prefix='cms-ed25519-') as name:
        d = Path(name)
        key, message, sig = d/'key.der', d/'message', d/'signature'
        key.write_bytes(der); message.write_bytes(raw); sig.write_bytes(signature)
        result = subprocess.run([openssl,'pkeyutl','-verify','-pubin','-keyform','DER','-inkey',str(key),
                                 '-rawin','-in',str(message),'-sigfile',str(sig)],
                                stdout=subprocess.PIPE, stderr=subprocess.PIPE)
        require(result.returncode == 0, 'Invalid Ed25519 signature')


def verify_channel(raw, signature, public_key, openssl):
    require(isinstance(signature, bytes) and len(signature) == 64, 'Invalid Ed25519 signature')
    verify_ed25519(raw, signature, read_ed25519_public(public_key, openssl), openssl)
    return parse_channel(raw)


def verify_catalog(raw,signature,der,openssl):
    verify_ed25519(raw,signature,der,openssl)
    entries=parse_catalog(raw)
    # Individual signed channel records are retained for the existing
    # privileged-agent handoff and can never be synthesized from metadata.
    for offer,message,sig in entries:
        verify_ed25519(message,sig,der,openssl)
    return entries


def authorize_offer(req, offer, installed_build):
    require(req.get('operation') == 'apply' and integer(installed_build) and
            build_key(offer['build']) > build_key(installed_build) and req.get('build') == offer['build'] and
            req.get('sha256') == offer['sha256'], 'Stale, mismatched or downgraded offer')
    transition = transition_contract(offer)
    if transition is not None and transition['kind'] == 'file-patch':
        require(build_key(transition['base_build']) == build_key(installed_build), 'File patch baseline differs')
    return offer


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    for arg in ('site','state','php','openssl','key','service','web-user','web-group'):
        p.add_argument('--'+arg, required=True)
    a = p.parse_args()
    try:
        profile = make_profile(a.site,a.state,a.php,a.openssl,a.key,a.service,a.web_user,a.web_group)
        print(json.dumps(profile, indent=2, sort_keys=True))
    except (OSError,ValueError,KeyError) as e:
        p.exit(1, 'Enrollment rejected: '+str(e)+'\n')
