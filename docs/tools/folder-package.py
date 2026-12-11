#!/usr/bin/env python3
"""Build a removable /install/ bundle from the verified source inventory."""
import argparse
import hashlib
import io
import json
from pathlib import Path
import runpy
import re
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[2]
pkg = runpy.run_path(str(ROOT / 'system/cli/package-site.py'))


def pack(entries):
    output = io.BytesIO()
    with zipfile.ZipFile(output, 'w') as archive:
        for name, value in sorted(entries.items()):
            info = zipfile.ZipInfo(name)
            info.external_attr = 0o100644 << 16
            archive.writestr(info, value, compress_type=zipfile.ZIP_DEFLATED)
    return output.getvalue()


def update_inventory(root, records):
    # The source inventory covers every byte, including the temporary tree.
    source = root / 'install/update'
    manifest = json.loads((source / 'manifest.json').read_bytes())
    if set(manifest) != {'format','files'} or manifest['format'] != 1 or not isinstance(manifest['files'],dict):
        raise ValueError('Invalid update manifest')
    core = json.loads((root/'system/core/schema-contract.json').read_bytes())
    base = int(re.search(rb'const CMS_DB_BASE=(\d+);',(root/'system/core/db-migrations.php').read_bytes())[1])
    target = int(re.search(rb'const CMS_DB_SCHEMA=(\d+);',(root/'system/core/db.php').read_bytes())[1])
    if (set(core) != {'format','base','target','steps','objects'} or core['format'] != 1 or
            core['base'] != base or core['target'] != target or base > target or
            set(core['steps']) != {str(v) for v in range(base+1,target+1)} or
            set(core['objects']) != {str(v) for v in range(base,target)}):
        raise ValueError('Invalid core forward schema contract')
    wanted = {f'core/{int(v):06d}.sql':h for v,h in core['steps'].items()}
    for name in sorted(records):
        if not re.fullmatch(r'(?:modules|system/core)/[^/]+/module\.json',name): continue
        module=json.loads((root/name).read_bytes())
        first=module.get('schema_base',1);last=module['schema_version'];steps=module.get('schema_steps',{})
        if type(first) is not int or type(last) is not int or not 1<=first<=last or set(steps)!={str(v) for v in range(first+1,last+1)}:
            raise ValueError('Incomplete module forward schema contract: '+name)
        if last>first and str(Path(name).parent/'schema-current.sql') not in records:
            raise ValueError('Missing current module installation DDL: '+name)
        for v,h in steps.items(): wanted[f'modules/{module["id"]}/{int(v):06d}.sql']=h
    if manifest['files']!=wanted:
        raise ValueError('Update manifest differs from persistent schema contracts')
    selected={'update/.htaccess','update/manifest.json'}|{'update/'+n for n in wanted}
    if set(n.removeprefix('install/') for n in records if n.startswith('install/update/'))-{'update/README.md'} != selected:
        raise ValueError('Unexpected or missing temporary update member')
    for name,h in wanted.items():
        if not re.fullmatch(r'(?:core|modules/[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*)/[0-9]{6}\.sql',name) or not re.fullmatch(r'[a-f0-9]{64}',h) or hashlib.sha256((source/name).read_bytes()).hexdigest()!=h:
            raise ValueError('Migration digest or path mismatch: '+name)
    if any(re.match(r'(?:system/core/migrations|modules/[^/]+/migrations)/',n) for n in records):
        raise ValueError('Migration SQL must be centralized in install/update/')
    # The released agent verifies the signed inner payload using update/ keys.
    # This is its private staging protocol, not a second source or site tree.
    return {n:(root/'install'/n).read_bytes() for n in sorted(selected)}


def folder_launcher_source(root):
    """Assemble the fixed launcher member without changing the published ZIP layout."""
    launcher = (root / 'install/folder.php').read_bytes()
    marker = b"require_once __DIR__.'/folder-operations.php';\n\n"
    header = (b"<?php\n// Internal folder state machine; loaded only by the installer.\n"
              b"if (!defined('SPS_FOLDER_PACKAGE')) {http_response_code(404);exit;}\n\n")
    operations = (root / 'install/folder-operations.php').read_bytes()
    if launcher.count(marker) != 1 or not operations.startswith(header):
        raise ValueError('Invalid reviewed folder source composition')
    return launcher.replace(marker, operations[len(header):], 1)


RETIRED_BASELINE = 'docs/retired-folder-baseline.json'
DEFAULT_OFFER = 'downloads/candidate.json'


def baseline_offer(root):
    active = root / DEFAULT_OFFER
    if active.is_file():
        return json.loads(active.read_bytes())
    return json.loads((root / RETIRED_BASELINE).read_bytes())['offer']


def candidate_baseline(root, records, base, target, version, build, offer_path='downloads/candidate.json'):
    """Use only the exact, earlier same-schema development candidate in source."""
    if offer_path == DEFAULT_OFFER and offer_path not in records:
        # The source manifest authenticates this inventory exactly like
        # docs/published-folder.json. It contains hashes, never installer bytes.
        size, digest = records[RETIRED_BASELINE]
        raw = (root / RETIRED_BASELINE).read_bytes()
        pkg['check_bytes'](io.BytesIO(raw), size, digest, RETIRED_BASELINE)
        archived = json.loads(raw)
        offer, files = archived['offer'], archived['files']
        identity = pkg['IDENTITY']
        if (offer['status'] != 'candidate' or archived['base'] > archived['target']
                or not base <= archived['target'] <= target
                or identity['version_key'](offer['version']) > identity['version_key'](version)
                or identity['build_key'](offer['build']) >= identity['build_key'](build)
                or not files or any(not pkg['safe'](p) or not re.fullmatch('[0-9a-f]{64}', h)
                                    for p, h in files.items())):
            raise ValueError('Incompatible retired candidate inventory')
        return files
    if not re.fullmatch(r'downloads/candidate(?:\.[0-9]{10,11})?\.json', offer_path) or offer_path not in records:
        raise ValueError('Missing reviewed candidate metadata')
    offer = json.loads((root / offer_path).read_bytes())
    identity = pkg['IDENTITY']
    prior_build = identity['validate_build'](str(offer['build']))
    prior_version = offer['version']
    name = f'SkyBridge-CMS-{prior_version}.{prior_build}-folder.zip'
    path = 'downloads/' + name
    if (offer['status'] != 'candidate' or offer['file'] != name or path not in records or
            identity['version_key'](prior_version) > identity['version_key'](version) or
            identity['build_key'](prior_build) >= identity['build_key'](build)):
        raise ValueError('Expected an earlier reviewed development candidate')
    raw = (root / path).read_bytes()
    if len(raw) != offer['bytes'] or hashlib.sha256(raw).hexdigest() != offer['sha256']:
        raise ValueError('Previous candidate archive differs from its reviewed offer')
    with zipfile.ZipFile(io.BytesIO(raw)) as outer:
        if set(pkg['archive_members'](outer)) != {'.htaccess','folder.php','index.php','release.json','release.zip','template.php'}:
            raise ValueError('Unexpected previous candidate members')
        meta = json.loads(outer.read('release.json'))
        payload = outer.read('release.zip')
    if (type(meta['base']) is not int or type(meta['target']) is not int or
            not meta['base']<=meta['target'] or not base<=meta['target']<=target or
            meta['version']!=prior_version or
            hashlib.sha256(payload).hexdigest() != meta['zip']):
        raise ValueError('Previous candidate schema or payload mismatch')
    with zipfile.ZipFile(io.BytesIO(payload)) as archive:
        members = pkg['archive_members'](archive)
        if (set(members) != set(meta['files']) or
                sum(i.file_size for i in members.values()) > pkg['SOURCE_LIMIT'] or
                identity['release_identity'](archive.read('VERSION')) != (prior_version, prior_build)):
            raise ValueError('Previous candidate inventory or identity mismatch')
        for path, digest in meta['files'].items():
            with archive.open(path) as stream:
                if hashlib.file_digest(stream, 'sha256').hexdigest() != digest:
                    raise ValueError('Previous candidate member differs: ' + path)
    return meta['files']


def build(destination, include_candidate_baseline=False, baseline_offer='downloads/candidate.json'):
    pkg['verify_tree'](ROOT)
    records = pkg['manifest_records']((ROOT / pkg['MANIFEST']).read_bytes())
    files = pkg['install_records'](records)
    runtime = {name: (ROOT / name).read_bytes() for name in files if not name.startswith('install/')}
    payload = pack(runtime | update_inventory(ROOT,records))
    published = json.loads((ROOT / 'docs/published-folder.json').read_bytes())
    prior = {path: set(digests) for path, digests in published['prior'].items()}
    for path, digest in published['files'].items():
        prior.setdefault(path, set()).add(digest)
    base = int(re.search(rb'const CMS_DB_BASE=(\d+);', runtime['system/core/db-migrations.php'])[1])
    target = int(re.search(rb'const CMS_DB_SCHEMA=(\d+);', runtime['system/core/db.php'])[1])
    version, build_id = pkg['IDENTITY']['release_identity'](runtime['VERSION'])
    if include_candidate_baseline:
        for path, digest in candidate_baseline(ROOT, records, base, target, version, build_id, baseline_offer).items():
            prior.setdefault(path, set()).add(digest)
    meta = json.dumps({'base': base, 'target': target, 'version': version,
                       'zip': hashlib.sha256(payload).hexdigest(),
                       'files': {n: hashlib.sha256(v).hexdigest() for n, v in (runtime | update_inventory(ROOT,records)).items()},
                       'prior': {n: sorted(v) for n, v in prior.items()}},
                      sort_keys=True, separators=(',', ':')).encode()
    launcher = (ROOT / 'install/index.php').read_bytes().replace(
        b'<?php\n', b"<?php\ndefine('SPS_FOLDER_PACKAGE', '" + hashlib.sha256(meta).hexdigest().encode() + b"');\n"
        + f"define('SPS_FOLDER_BASE', {base});\ndefine('SPS_FOLDER_TARGET', {target});\n".encode(), 1)
    bundle = pack({'index.php': launcher, 'folder.php': folder_launcher_source(ROOT),
                   'template.php': (ROOT / 'install/template.php').read_bytes(),
                   '.htaccess': (ROOT / 'install/.htaccess').read_bytes(), 'release.json': meta, 'release.zip': payload})
    with tempfile.NamedTemporaryFile(dir=destination.parent, delete=False) as out:
        out.write(bundle)
        tmp = Path(out.name)
    tmp.replace(destination)
    print(hashlib.sha256(bundle).hexdigest(), destination.name)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('destination', type=Path)
    parser.add_argument('--include-candidate-baseline', action='store_true',
                        help='Include the exact reviewed earlier same-schema development candidate as a baseline')
    parser.add_argument('--baseline-offer', default='downloads/candidate.json',
                        help='Reviewed archived candidate offer for a reproducible test package')
    args = parser.parse_args()
    build(args.destination, args.include_candidate_baseline, args.baseline_offer)
