#!/usr/bin/env python3
"""Real signed ZIP staging on disposable directories; no network or site writes."""
from copy import deepcopy
import hashlib
import io
import json
from pathlib import Path
import runpy
import shutil
import stat
import subprocess
import tempfile
import warnings
import zipfile

ROOT=Path(__file__).resolve().parents[1]
S=runpy.run_path(str(ROOT/'system/cli/update-agent-package-stage.py'))
M=S['M'];P=S['P'];C=P['C']
n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,zipfile.BadZipFile,RuntimeError,TypeError,KeyError):
        n+=1
    else: raise AssertionError('Invalid staging accepted')


F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
sha=F['sha'];rows=F['rows'];receipt=F['receipt'];pack=F['pack']
OLD_FILES=F['OLD_FILES'];OLD=F['OLD'];NEW_FILES=F['NEW_FILES']
patch=F['patch'];theme=F['theme'];template_files=F['template_files']

openssl=shutil.which('openssl')
if not openssl: raise SystemExit('BLOCKED: openssl is required')
with tempfile.TemporaryDirectory(prefix='cms-staged-package-') as name:
    top=Path(name);root=top/'private';root.mkdir(mode=0o700);site=top/'site';site.mkdir()
    (site/'marker').write_bytes(b'untouched')
    key=top/'release.key';pub=top/'release.pub'
    subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
    key.chmod(0o600)
    subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
    der=C['read_ed25519_public'](pub,openssl)
    def sign(raw):
        msg=top/'message';sig=top/'signature';msg.write_bytes(raw)
        subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(key),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
        return sig.read_bytes()
    calls=[]
    def stage(pair,*,signature=None,stream=None,limits=None,location=None):
        raw,archive=pair
        def fetch(url):
            calls.append(url)
            ck(url==P['artifact_url'](P['parse_offer'](raw)))
            return io.BytesIO(archive if stream is None else stream)
        return S['prepare'](raw,sign(raw) if signature is None else signature,der,openssl,
                            root if location is None else location,site,limits,open_stream=fetch)
    def bad(pair,**kwargs):
        before=set(root.iterdir())
        reject(lambda:stage(pair,**kwargs))
        ck(set(root.iterdir())==before)
        ck((site/'marker').read_bytes()==b'untouched' and len(list(site.iterdir()))==1)
    def staged(pair):
        path,result=stage(pair)
        ck(result['state']=='STAGED_NOT_INSTALLED' and result['native_review_required'] and not result['apply_authorized'])
        ck(json.loads((path/'stage.json').read_bytes())==result)
        ck(stat.S_IMODE(path.stat().st_mode)==0o700 and stat.S_IMODE((path/'package.zip').stat().st_mode)==0o600)
        ck(all(stat.S_IMODE(p.stat().st_mode)==(0o700 if p.is_dir() else 0o600)
               for p in (path/'tree').rglob('*')))
        ck((path/'offer.json').read_bytes()==pair[0] and (path/'package.zip').read_bytes()==pair[1])
        ck(sha((path/'manifest.json').read_bytes())==result['manifest_sha256'])
        return path,result
    path,result=staged(patch())
    ck(result['transitions'][0]['changes']=={'add':1,'replace':2,'delete':1})
    ck({p.relative_to(path/'tree').as_posix() for p in (path/'tree').rglob('*') if p.is_file()}==
       {'payload/VERSION','payload/index.php','payload/system/core/new.php'})
    ck((path/'tree/payload/system/core/new.php').read_bytes()==b'added')
    full=pack('core-full','core',NEW_FILES,[(OLD,OLD_FILES)],'0.2a.3-dev',20261210001,69)
    path,_=staged(full)
    ck((path/'tree/payload/system/core/keep.php').read_bytes()==b'keep')
    # Preserve migration inputs as private files; never execute them.
    migration_files=dict(NEW_FILES,**{'system/core/db.php':b'<?php const CMS_DB_SCHEMA=70;'})
    sql=b'CREATE TABLE fixture_never_execute(id INTEGER);'
    migrated=pack('core-full','core',migration_files,[(OLD,OLD_FILES)],'0.2a.3-dev',20261210001,70,
                  'migration','sqlite',migrations={'database/migrations/000070.sql':sql})
    path,result=staged(migrated)
    ck(result['database_effect']=='migration' and (path/'tree/database/migrations/000070.sql').read_bytes()==sql)
    ck(not (site/'database').exists())
    module_files={'modules/sitemap/module.json':M['canonical']({'id':'sitemap','version':'1.0.0','api':1,'storage':'records','template_files':['templates/admin/modules/sitemap/panel.php']}),
                  'templates/admin/modules/sitemap/panel.php':b'<?php throw new Exception("never run");'}
    path,_=staged(pack('module','sitemap',module_files,[(None,{})],'1.0.0',20261210001))
    ck((path/'tree/payload/templates/admin/modules/sitemap/panel.php').exists())
    vendor_files={'vendor/fixture/vendor.json':M['canonical']({'id':'fixture','version':'1.0.0','core_api':1}),
                  'vendor/fixture/library/NOTICE.txt':b'fixture'}
    path,result=staged(pack('vendor','fixture',vendor_files,[(None,{})],'1.0.0',20261210001,
                            effect='configuration',backend='sqlite'))
    ck(result['database_effect']=='configuration' and (path/'tree/database/plan.json').exists())
    staged(pack('block','position',{'system/core/service-blocks/position/service.php':b'<?php // fixture'},[(None,{})],'1.0.0',20261210001))
    path,result=staged(theme())
    ck(result['database_effect']=='files-only' and not (path/'tree/database').exists())
    ck((path/'tree/payload/templates/base-minimal/template.json').read_bytes()==template_files()['templates/base-minimal/template.json'])
    before=len(calls)
    bad(theme(),signature=b'\0'*64)
    ck(len(calls)==before)
    raw,archive=patch()
    bad((raw,archive),stream=archive[:-1])
    bad((raw,archive),stream=archive+b'x')
    bad((raw,archive),stream=b'x'*len(archive))
    bad((raw,archive),limits=dict(S['DEFAULT_BUDGET'],archive_bytes=1))
    bad((raw,archive),limits=dict(S['DEFAULT_BUDGET'],expanded_bytes=1))
    bad((raw,archive),limits=dict(S['DEFAULT_BUDGET'],members=1))
    bad((raw,archive),limits=dict(S['DEFAULT_BUDGET'],manifest_bytes=1))
    bad((raw,archive),limits=dict(S['DEFAULT_BUDGET'],reserve_bytes=2**62))
    inside=site/'staging';inside.mkdir(mode=0o700)
    reject(lambda:stage((raw,archive),location=inside));inside.rmdir()
    unsafe=top/'unsafe';unsafe.mkdir();unsafe.chmod(0o755)
    reject(lambda:stage((raw,archive),location=unsafe))
    linked=top/'linked';linked.symlink_to(root,target_is_directory=True)
    reject(lambda:stage((raw,archive),location=linked))
    # Every malformed archive below is itself signed by the test release
    # key. The archive validator, not merely the signature, must reject it.
    link=zipfile.ZipInfo('payload/symlink');link.create_system=3
    link.external_attr=(stat.S_IFLNK|0o777)<<16
    for extra in ([('../escape',b'x')],[('/absolute',b'x')],[('payload\\escape',b'x')],
                  [('payload/index.php',b'new')],[('payload/INDEX.php',b'x')],
                  [('payload/system/Core/other.php',b'x')],
                  [('payload/index.php/child',b'x')],[(link,b'/tmp')],
                  [('payload/unlisted.php',b'x')],[('database/plan.json',b'{}')]):
        bad(patch(extra=extra))
    bad(patch(remove='payload/index.php'))
    bad(patch(alter={'payload/index.php':b'BAD'}))
    bad(patch(mutate=lambda v:v['sources'][0].update(delete=[])))
    bad(patch(mutate=lambda v:v['sources'][0]['files'][0].update(sha256='f'*64)))
    bad(patch(mutate=lambda v:v['target'].update(api=2)))
    bad(patch(mutate=lambda v:v['database'].update(effect='migration')))
    bad(patch(mutate=lambda v:v['database'].update(inputs=[{'path':'database/migrations/000001.sql','bytes':1,'sha256':'a'*64}])))
    bad(patch(mutate=lambda v:v['files'].reverse()))
    for p in ('data/private/site.sqlite3','modules/other/inject.php',
              'system/core/service-blocks/astrology/api.php','system/Core/service-blocks/position/api.php',
              'system/cli/update-agent-supervisor.py','templates/base-minimal/style.css','vendor/other/a.php'):
        bad(pack('core-full','core',dict(NEW_FILES,**{p:b'x'}),[(OLD,OLD_FILES)],'0.2a.3-dev',20261210001,69))
    changed_db=dict(NEW_FILES,**{'system/core/db.php':b'<?php const CMS_DB_SCHEMA=69; // changed'})
    bad(pack('core-cumulative','core',changed_db,[(OLD,OLD_FILES)],'0.2a.3-dev',20261210001,69))
    changed_version=dict(NEW_FILES,**{'VERSION':b'0.2a.3-dev\n20261210002\n'})
    bad(pack('core-cumulative','core',changed_version,[(OLD,OLD_FILES)],'0.2a.3-dev',20261210001,69))
    for p in ('templates/base-minimal/schema.sql','templates/base-minimal/migrations/a.php',
              'templates/base-minimal/modules/sitemap/block.php','templates/other/style.css'):
        bad(pack('template','base-minimal',template_files(**{p:b'x'}),[(None,{})],'1.1.0',20261210001))
    bad(pack('module','sitemap',dict(module_files,**{'templates/admin/modules/sitemap/unlisted.php':b'x'}),[(None,{})],'1.0.0',20261210001))
    bad(pack('vendor','fixture',dict(vendor_files,**{'vendor/other/a.php':b'x'}),[(None,{})],'1.0.0',20261210001))
    bad(pack('vendor','fixture',vendor_files,[(None,{})],'1.0.0',20261210001,
             effect='configuration',backend='sqlite',migrations={'database/migrations/000001.sql':sql}))
    bad(pack('core-full','core',migration_files,[(OLD,OLD_FILES)],'0.2a.3-dev',20261210001,70,
             'migration','sqlite',migrations={'database/migrations/../000070.sql':sql}))
    bad(pack('core-full','core',migration_files,[(OLD,OLD_FILES)],'0.2a.3-dev',20261210001,70,
             'migration','sqlite',migrations={'database/migrations/000070.sql':sql},alter={'database/plan.json':b'{}'}))
    ck(all((p/'stage.json').is_file() for p in root.iterdir()))
    ck((site/'marker').read_bytes()==b'untouched' and len(list(site.iterdir()))==1)
print(f'PASS: {n} signed package staging, exact inventories, ownership, archive rejection and no-live-write checks.')
