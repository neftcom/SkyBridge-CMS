#!/usr/bin/env python3
"""Signed full/cumulative core reconstruction; protected fixture site only."""
from copy import deepcopy
import io
import json
import os
from pathlib import Path
import runpy
import shutil
import stat
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
K=runpy.run_path(str(ROOT/'system/cli/update-agent-package-core.py'))
S=K['S'];M=K['M'];P=K['P'];C=K['C']
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
pack=F['pack'];patch=F['patch'];receipt=F['receipt']
OLD=F['OLD'];OLD_FILES=F['OLD_FILES'];NEW_FILES=F['NEW_FILES']
n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,TypeError,KeyError):
        n+=1
    else: raise AssertionError('Invalid core review accepted')


def put(root,name,raw):
    p=root/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
    return p


def files(root):
    return {p.relative_to(root).as_posix():p.read_bytes() for p in root.rglob('*') if p.is_file()}


openssl=shutil.which('openssl')
if not openssl: raise SystemExit('BLOCKED: openssl is required')
with tempfile.TemporaryDirectory(prefix='cms-core-review-') as name:
    top=Path(name);root=top/'private';root.mkdir(mode=0o700);site=top/'site';site.mkdir()
    role={'uid':os.geteuid(),'gid':site.stat().st_gid}
    for path,raw in OLD_FILES.items(): put(site,path,raw)
    excluded={'modules/sitemap/module.json':b'module untouched','vendor/fixture/library/NOTICE.txt':b'vendor untouched',
              'system/core/service-blocks/position/service.php':b'block untouched',
              'system/cli/update-agent-supervisor.py':b'agent untouched',
              'templates/admin/modules/sitemap/panel.php':b'admin module untouched',
              'templates/base-minimal/template.json':b'theme untouched',
              'data/private/core/site.sqlite3':b'private database sentinel',
              'data/media/photo.jpg':b'user bytes','README.md':b'unmanaged documentation'}
    for path,raw in excluded.items(): put(site,path,raw)
    original=files(site)
    # The transient optimization must never skip the digest or silently
    # change the durability of an ordinary copy. Count real fsync calls.
    transfer=K['transfer'];sync_calls=[];real_sync=os.fsync
    def counted_sync(fd):
        sync_calls.append(fd);real_sync(fd)
    copies=root/'copy-test';copies.mkdir(mode=0o700)
    row=F['rows']({'index.php':OLD_FILES['index.php']})[0]
    try:
        os.fsync=counted_sync
        transfer(site,'index.php',role,row,dest=copies/'durable',dest_root=copies)
        ck(len(sync_calls)==1)
        transfer(site,'index.php',role,row,dest=copies/'trial',dest_root=copies,sync=False)
        ck(len(sync_calls)==1 and (copies/'trial').read_bytes()==(copies/'durable').read_bytes())
        reject(lambda:transfer(site,'index.php',role,dict(row,sha256='0'*64),
                               dest=copies/'bad',dest_root=copies,sync=False))
        reject(lambda:transfer(site,'index.php',role,row,sync=False))
    finally:
        os.fsync=real_sync;shutil.rmtree(copies)
    enrolled=K['verify_enrolled_core']
    ck(enrolled(site,role,OLD,S['DEFAULT_BUDGET'])=={r['path']:r for r in F['rows'](OLD_FILES)})
    reject(lambda:enrolled(site,role,dict(OLD,schema=70),S['DEFAULT_BUDGET']))
    reject(lambda:enrolled(site,role,dict(OLD,inventory_sha256='0'*64),S['DEFAULT_BUDGET']))
    # Mutate after the byte pass and restore mtime. The independent metadata
    # pass must still reject the changed ctime/inode or new tree member.
    scope=enrolled.__globals__;original_paths=scope['core_paths']
    def late_change(mutate):
        calls=0
        def changed(*args):
            nonlocal calls
            calls+=1
            if calls==2: mutate()
            return original_paths(*args)
        scope['core_paths']=changed
        try: reject(lambda:enrolled(site,role,OLD,S['DEFAULT_BUDGET']))
        finally: scope['core_paths']=original_paths
    watched=site/'index.php';st=watched.stat()
    def modify():
        watched.write_bytes(b'x'*st.st_size)
        os.utime(watched,ns=(st.st_atime_ns,st.st_mtime_ns))
    late_change(modify);watched.write_bytes(OLD_FILES['index.php'])
    extra=site/'system/core/unexpected.php'
    late_change(lambda:extra.write_bytes(b'late'));extra.unlink()
    key=top/'release.key';pub=top/'release.pub'
    subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
    key.chmod(0o600)
    subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
    der=C['read_ed25519_public'](pub,openssl)
    def sign(raw):
        msg=top/'message';sig=top/'signature';msg.write_bytes(raw)
        subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(key),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
        return sig.read_bytes()
    def stage(pair):
        raw,archive=pair
        p,result=S['prepare'](raw,sign(raw),der,openssl,root,site,
                              open_stream=lambda url:io.BytesIO(archive))
        ck(result['state']=='STAGED_NOT_INSTALLED')
        return p
    def review(path,installed=OLD,backend='sqlite',**kwargs):
        return K['prepare_core'](root,path.name,site,role,installed,backend,der,openssl,**kwargs)
    def bad(path,installed=OLD,backend='sqlite',**kwargs):
        previous=set(root.iterdir());before=files(site)
        reject(lambda:review(path,installed,backend,**kwargs))
        ck(set(root.iterdir())==previous and files(site)==before)
    def ready(path,expected,target,installed=OLD,backend='sqlite'):
        out,result=review(path,installed,backend)
        ck(result['state']=='CORE_PREPARED_NOT_INSTALLED' and result['native_rehearsal_required'] and
           not result['apply_authorized'] and not result['live_database_verified'])
        ck(result['source']==installed and result['target']==target and result['package_operation']==path.name)
        ck(files(out/'target')==expected and json.loads((out/'review.json').read_bytes())==result)
        ck(all(stat.S_IMODE(p.stat().st_mode)==(0o700 if p.is_dir() else 0o600) for p in out.rglob('*')))
        ck(files(site)==original)
        return out,result
    pair=patch();p=stage(pair);target=P['parse_offer'](pair[0])['target']
    work,plan=ready(p,NEW_FILES,target)
    ck(plan['changes']=={'add':['system/core/new.php'],'replace':['VERSION','index.php'],
                        'delete':['system/core/old.php']})
    ck(plan['database']['effect']=='files-only' and not (work/'database').exists())
    ck(not any((work/'target'/path).exists() for path in excluded))
    # A full package and a cumulative patch reconstruct identical target
    # bytes; the former ships all files while the latter omits unchanged ones.
    middle_files=dict(OLD_FILES,VERSION=b'0.2a.3-dev\n20261209025\n')
    middle=receipt('0.2a.3-dev',20261209025,middle_files,69)
    full_pair=pack('core-full','core',NEW_FILES,[(middle,middle_files),(OLD,OLD_FILES)],
                   '0.2a.3-dev',20261210001,69)
    q=stage(full_pair);full_work,full_plan=ready(q,NEW_FILES,target)
    ck(files(full_work/'target')==files(work/'target') and full_plan['family']=='core-full')
    bad(q,middle) # a different signed source is not the installed bytes
    # No native database plan is executed; preserve signed inputs only.
    migration_files=dict(NEW_FILES,**{'system/core/db.php':b'<?php const CMS_DB_SCHEMA=70;'})
    sql=b'CREATE TABLE must_not_execute(id INTEGER);'
    migration_pair=pack('core-full','core',migration_files,[(OLD,OLD_FILES)],
                        '0.2a.3-dev',20261210001,70,'migration','sqlite',
                        migrations={'database/migrations/000070.sql':sql})
    migration=stage(migration_pair)
    migration_work,migration_plan=ready(migration,migration_files,P['parse_offer'](migration_pair[0])['target'])
    ck(migration_plan['database']['effect']=='migration' and
       (migration_work/'database/migrations/000070.sql').read_bytes()==sql and
       (migration_work/'database/plan.json').is_file())
    bad(migration,backend='postgresql')
    bad(p,dict(OLD,inventory_sha256='e'*64))
    bad(p,backend='unknown')
    # Every old path matters, including overwritten and deleted files.
    for path in ('index.php','system/core/old.php','system/core/keep.php','VERSION'):
        before=(site/path).read_bytes();(site/path).write_bytes(b'changed')
        bad(p);(site/path).write_bytes(before)
    extra=put(site,'system/core/unexpected.php',b'local');bad(p);extra.unlink()
    collision=put(site,'system/Core/extra.php',b'case');bad(p);collision.unlink();collision.parent.rmdir()
    keep=site/'system/core/keep.php';keep.unlink();bad(p);keep.write_bytes(OLD_FILES['system/core/keep.php'])
    keep.unlink();keep.symlink_to(top/'release.key');bad(p);keep.unlink();keep.write_bytes(OLD_FILES['system/core/keep.php'])
    duplicate=top/'hardlink';os.link(keep,duplicate);bad(p);duplicate.unlink()
    keep.chmod(0o666);bad(p);keep.chmod(0o644)
    # The existing private stage is revalidated, including the archive,
    # signature, marker and every extracted byte. No stale receipt grants trust.
    for name in ('package.zip','offer.sig','manifest.json','stage.json','tree/payload/index.php'):
        f=p/name;old=f.read_bytes();f.write_bytes(b'corrupt')
        bad(p);f.write_bytes(old)
    extra=put(p/'tree','payload/unexpected.php',b'x');extra.chmod(0o600);bad(p);extra.unlink()
    empty=p/'tree/payload/empty';empty.mkdir(mode=0o700);bad(p);empty.rmdir()
    f=p/'tree/payload/index.php';old=f.read_bytes();f.unlink();f.symlink_to(site/'index.php')
    bad(p);f.unlink();f.write_bytes(old);f.chmod(0o600)
    f.chmod(0o644);bad(p);f.chmod(0o600)
    # No completion marker after a hard interruption means no review.
    unfinished=root/'package-00000000';unfinished.mkdir(mode=0o700);bad(unfinished);unfinished.rmdir()
    bad(p,limits=dict(S['DEFAULT_BUDGET'],archive_bytes=1))
    # Budget must include all reconstructed unchanged files, not just ZIP bytes.
    bad(p,limits=dict(S['DEFAULT_BUDGET'],reserve_bytes=2**62))
    before=set(root.iterdir())
    reject(lambda:K['prepare_core'](root,'../site',site,role,OLD,'sqlite',der,openssl))
    ck(set(root.iterdir())==before)
    ck(files(site)==original)
print(f'PASS: {n} core baseline, retained staging, full/cumulative reconstruction, preservation and no-live-write checks.')
