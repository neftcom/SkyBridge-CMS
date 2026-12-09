#!/usr/bin/env python3
"""Portable profile and trust boundary tests; no service or site is modified."""
import copy
import json
import os
import pwd
import grp
from pathlib import Path
import runpy
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
CONTRACT = ROOT/'system/cli/update-agent-contract.py'
c = runpy.run_path(str(CONTRACT))
checks = 0


def check(value):
    global checks
    assert value
    checks += 1


def rejected(fn):
    global checks
    try:
        fn()
    except (ValueError, KeyError, OSError, subprocess.CalledProcessError):
        checks += 1
    else:
        raise AssertionError('Invalid input accepted')


def encoded(obj):
    return json.dumps(obj).encode('utf-8')


def profile(uid, gid, root, unit):
    return {'format':c['PROFILE'], 'site':root+'/public', 'state':root+'/state',
            'php_cli':'/opt/custom-php/bin/php', 'openssl_cli':'/usr/bin/openssl',
            'public_key':root+'/operator/key.pem', 'service':{'manager':'systemd','unit':unit},
            'roles':{'code':{'uid':0,'gid':0},'data':{'uid':uid,'gid':gid},
                     'database':{'uid':uid,'gid':gid+1},'web':{'uid':uid,'gid':gid+2}}}


for p in (profile(82,82,'/srv/alpha','php-fpm.service'),
          profile(1742,210,'/var/www/other','tenant-php@beta.service')):
    check(c['validate_profile'](p) == p)
    uid = p['roles']['web']['uid']
    req = {'operation':'apply','build':2026120301,'sha256':'a'*64}
    check(c['request'](encoded(req),uid,p) == req)
    check(c['request'](b'{"operation":"status"}',uid,p) == {'operation':'status'})
    check(c['request'](b'{"operation":"check"}',uid,p)=={'operation':'check'})
    rejected(lambda:c['request'](encoded(req),0,p))
    check(c['request'](encoded(req),0,p,operator=True)==req)
    rejected(lambda:c['request'](encoded(req),uid+1,p,operator=True))
    rejected(lambda:c['request'](encoded(req),uid+1,p))
    rejected(lambda:c['request'](encoded(dict(req,command='sh')),uid,p))
    rejected(lambda:c['request'](encoded(dict(req,site='/etc')),uid,p))
    rejected(lambda:c['request'](encoded(dict(req,build=True)),uid,p))
    rejected(lambda:c['request'](encoded(dict(req,sha256='A'*64)),uid,p))
    rejected(lambda:c['request'](b'{"operation":"apply","operation":"status"}',uid,p))
    for role, value in (('web',0),('web',uid+1),('database',uid+1),('code',uid)):
        bad=copy.deepcopy(p);bad['roles'][role]['uid']=value
        rejected(lambda:c['validate_profile'](bad))
    for field,value in (('state',p['site']+'/data'),('site','/srv/../etc'),
                        ('public_key',p['state']+'/key.pem'),('php_cli','php')):
        bad=dict(p);bad[field]=value
        rejected(lambda:c['validate_profile'](bad))
    bad=copy.deepcopy(p);bad['service']['unit']='php.service; id'
    rejected(lambda:c['validate_profile'](bad))

offer={'build':2026120301,'version':'0.1b.14-dev','file':'SkyBridge-CMS-0.1b.14-dev.2026120301-folder.zip',
       'bytes':123,'sha256':'a'*64,'changes':'Test candidate'}
raw=encoded(offer)
check(c['parse_channel'](raw)==offer)
patch=dict(offer,transition={'kind':'file-patch','schema':40,'base_build':2026120202,'base_sha256':'b'*64})
check(c['parse_channel'](encoded(patch))==patch)
check(c['authorize_offer']({'operation':'apply','build':patch['build'],'sha256':patch['sha256']},patch,2026120202)==patch)
rejected(lambda:c['authorize_offer']({'operation':'apply','build':patch['build'],'sha256':patch['sha256']},patch,2026120201))
database=dict(offer,transition={'kind':'database-update','schema':41,'base_schema':40})
check(c['parse_channel'](encoded(database))==database)
for bad in (None,{}, {'kind':'patch','schema':40}, {'kind':'database-update','schema':True},dict(patch['transition'],base_sha256='x'*64),dict(patch['transition'],base_build=patch['build']),dict(database['transition'],base_build=2026120202),dict(database['transition'],base_schema=42),{'kind':'database-update','schema':41}):
    rejected(lambda:c['parse_channel'](encoded(dict(offer,transition=bad))))

# The current alpha line is an ordinary signed-channel identifier. Build
# monotonicity, digest pinning and signatures are independent of this label.
alpha=dict(offer,version='0.2a.3-dev',file='SkyBridge-CMS-0.2a.3-dev.2026120301-folder.zip')
check(c['parse_channel'](encoded(alpha))==alpha)
check(c['authorize_offer'](req,alpha,2026120202)==alpha)
check(c['version_key']('0.2a.3-dev')<c['version_key']('0.2b.1-dev')<c['version_key']('0.2.1'))
rejected(lambda:c['parse_channel'](encoded(dict(alpha,version='0.2c.3-dev',file='SkyBridge-CMS-0.2c.3-dev.2026120301-folder.zip'))))

for field,value in (('file','../update.zip'),('bytes',True),('build',0),('version','../bad'),('sha256','x'*64)):
    rejected(lambda:c['parse_channel'](encoded(dict(offer,**{field:value}))))
check(c['authorize_offer'](req,offer,2026120202)==offer)
# Mixed widths: do not accidentally offer an older day or reuse a sequence.
wide=dict(offer,build=20261207105,file='SkyBridge-CMS-0.1b.14-dev.20261207105-folder.zip')
check(c['parse_channel'](encoded(wide))==wide)
check(c['authorize_offer'](dict(req,build=wide['build']),wide,2026120799)==wide)
rejected(lambda:c['authorize_offer'](dict(req,build=wide['build']),wide,2026120801))
rejected(lambda:c['authorize_offer'](dict(req,build=20261207001),dict(wide,build=20261207001),2026120701))
rejected(lambda:c['parse_channel'](encoded(dict(wide,build=20261207000,file='SkyBridge-CMS-0.1b.14-dev.20261207000-folder.zip'))))
rejected(lambda:c['request'](encoded(dict(req,build=20261207000)),uid,p))
rejected(lambda:c['authorize_offer'](req,offer,2026120301))
rejected(lambda:c['authorize_offer'](dict(req,sha256='b'*64),offer,2026120202))
rejected(lambda:c['authorize_offer'](dict(req,build=2026120302),offer,2026120202))
openssl=shutil.which('openssl')
if not openssl:
    raise SystemExit('BLOCKED: openssl is needed for the real Ed25519 tests')
with tempfile.TemporaryDirectory() as name:
    t=Path(name)
    def run(*args):
        return subprocess.run([openssl,*map(str,args)],check=True,stdout=subprocess.PIPE,stderr=subprocess.PIPE)
    for n in ('one','two'):
        run('genpkey','-algorithm','ED25519','-out',t/(n+'.key'))
        run('pkey','-in',t/(n+'.key'),'-pubout','-out',t/(n+'.pub'))
    (t/'channel').write_bytes(raw)
    run('pkeyutl','-sign','-inkey',t/'one.key','-rawin','-in',t/'channel','-out',t/'sig')
    sig=(t/'sig').read_bytes()
    check(c['verify_channel'](raw,sig,t/'one.pub',openssl)==offer)
    patch_raw=encoded(patch)
    (t/'patch').write_bytes(patch_raw)
    run('pkeyutl','-sign','-inkey',t/'one.key','-rawin','-in',t/'patch','-out',t/'patch.sig')
    patch_sig=(t/'patch.sig').read_bytes()
    check(c['verify_channel'](patch_raw,patch_sig,t/'one.pub',openssl)==patch)
    rejected(lambda:c['verify_channel'](encoded(dict(patch,transition=database['transition'])),patch_sig,t/'one.pub',openssl))
    rejected(lambda:c['verify_channel'](encoded(dict(patch,transition=dict(patch['transition'],base_sha256='f'*64))),patch_sig,t/'one.pub',openssl))
    der=c['read_ed25519_public'](t/'one.pub',openssl)
    c['verify_ed25519'](raw,sig,der,openssl)
    check(c['ed25519_der'](der)==der)
    rejected(lambda:c['verify_ed25519'](raw+b' ',sig,der,openssl))
    rejected(lambda:c['verify_ed25519'](raw,sig,der[:-1],openssl))
    rejected(lambda:c['verify_ed25519'](raw,sig,bytes(44),openssl))
    rejected(lambda:c['verify_ed25519'](raw,sig,c['read_ed25519_public'](t/'two.pub',openssl),openssl))
    rejected(lambda:c['verify_ed25519'](raw,sig[:-1],der,openssl))
    rejected(lambda:c['verify_channel'](raw+b' ',sig,t/'one.pub',openssl))
    rejected(lambda:c['verify_channel'](raw,sig,t/'two.pub',openssl))
    rejected(lambda:c['verify_channel'](raw,sig[:-1],t/'one.pub',openssl))
    rejected(lambda:c['verify_channel'](raw,bytes([sig[0]^1])+sig[1:],t/'one.pub',openssl))
# A privileged enrollment fixture checks actual filesystem owners, not only
# synthetic profile fields. It is separate from the ordinary acceptance gate.
if '--root-fixture' in __import__('sys').argv[1:]:
    if os.geteuid() != 0:
        raise SystemExit('BLOCKED: root enrollment fixture requires a disposable root environment')
    accounts=[]
    for user in pwd.getpwall():
        if user.pw_uid == 0 or any(a.pw_uid == user.pw_uid for a in accounts):
            continue
        try: grp.getgrgid(user.pw_gid)
        except KeyError: continue
        accounts.append(user)
        if len(accounts)==2: break
    if len(accounts)!=2:
        raise SystemExit('BLOCKED: two non-root accounts required for enrollment fixture')
    # Use a root-owned, non-web location; remove the disposable fixture on exit.
    parent=Path('/srv')
    if not parent.is_dir(): parent=Path('/var/lib')
    with tempfile.TemporaryDirectory(dir=parent,prefix='cms-enrollment-') as name:
        top=Path(name);top.chmod(0o755)
        key=top/'key.pem'
        subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(top/'private.key')],check=True)
        subprocess.run([openssl,'pkey','-in',str(top/'private.key'),'-pubout','-out',str(key)],check=True)
        for i,user in enumerate(accounts):
            site=top/f'site-{i}';site.mkdir(mode=0o755)
            for d in ('system','modules','templates','vid'): (site/d).mkdir(mode=0o755)
            for d in ('data','data/private','data/private/core'):
                path=site/d;path.mkdir(mode=0o700);os.chown(path,user.pw_uid,user.pw_gid)
            db=site/'data/private/core/site.sqlite3';db.touch(mode=0o600);os.chown(db,user.pw_uid,user.pw_gid)
            state=top/f'state-{i}';state.mkdir(mode=0o700)
            php=str(Path(shutil.which('true')).resolve())
            crypto=str(Path(openssl).resolve())
            group=grp.getgrgid(user.pw_gid).gr_name
            p=c['make_profile'](str(site),str(state),php,crypto,str(key),f'tenant-{i}.service',user.pw_name,group)
            check(p['roles']['web']['uid']==user.pw_uid and p['roles']['database']['uid']==user.pw_uid)
            profile_file=top/f'profile-{i}.json';profile_file.write_bytes(encoded(p));profile_file.chmod(0o600)
            check(c['load_profile'](profile_file)==p)
            profile_file.chmod(0o666);rejected(lambda:c['load_profile'](profile_file));profile_file.chmod(0o600)
            (site/'system').chmod(0o777);rejected(lambda:c['inspect_site'](p));(site/'system').chmod(0o755)
            db.chmod(0o644);rejected(lambda:c['inspect_site'](p));db.chmod(0o600)
            os.chown(db,accounts[1-i].pw_uid,user.pw_gid);rejected(lambda:c['inspect_site'](p));os.chown(db,user.pw_uid,user.pw_gid)
            db.rename(db.with_suffix('.real'));db.symlink_to(db.with_suffix('.real'))
            rejected(lambda:c['inspect_site'](p))
    print('PASS: actual enrollment with two different non-root accounts, ownership drift, unsafe modes and symlinks.')
print(f'PASS: {checks} portable deployment, request and Ed25519 channel contract checks.')
