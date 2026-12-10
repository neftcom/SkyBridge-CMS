#!/usr/bin/env python3
"""Real CMS native plan/apply/check on disposable signed core candidates.

Requires the pinned production PHP/SQLite runtime. No production database,
live site, deployment credentials, schema or original checkout is changed.
"""
import io
import json
import os
from pathlib import Path
import runpy
import shutil
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
R=runpy.run_path(str(ROOT/'system/cli/update-agent-package-rehearsal.py'))
N,K,S,M,P,C=[R[k] for k in ('N','K','S','M','P','C')]
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
DB=R['DB']; n=0


def ck(ok):
    global n
    assert ok
    n+=1


def put(root,name,raw):
    p=root/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)


def php(args,site):
    # This runner is deliberately fixture-only, not a production sandbox.
    if os.geteuid()==0 or ROOT==site or ROOT in site.parents:
        raise RuntimeError('Unprivileged disposable fixture required')
    env=dict(os.environ)
    env.pop('SKYBRIDGE_MAINTENANCE_DIR',None)
    env.pop('SKYBRIDGE_UPDATE_AGENT_OFFLINE',None)
    return subprocess.check_output(['php','-d','opcache.enable_cli=0','-d','display_errors=stderr',*map(str,args)],
                                   cwd=site,env=env,timeout=180)


def fixture_runner(site,args,update):
    if args==('runtime',):
        return json.loads(php([site/'system/cli/runtime-check.php','--release'],site))
    extra=[] if update is None else ['--update-root',str(update)]
    return json.loads(php([site/'system/cli/database-update.php',*args,*extra],site))


openssl=shutil.which('openssl')
if not openssl: raise SystemExit('BLOCKED: openssl is required')
with tempfile.TemporaryDirectory(prefix='cms-native-rehearsal-') as name:
    top=Path(name);root=top/'private';root.mkdir(mode=0o700);site=top/'site';site.mkdir()
    source_role={'uid':os.geteuid(),'gid':ROOT.stat().st_gid}
    role={'uid':os.geteuid(),'gid':site.stat().st_gid}
    source={p:(ROOT/p).read_bytes() for p in K['core_paths'](ROOT,source_role)}
    source['VERSION']=b'0.2a.3-dev\n20261209023\n'
    components={p:(ROOT/p).read_bytes() for p in R['independent_paths'](ROOT,source_role)}
    for path,raw in {**source,**components}.items(): put(site,path,raw)
    put(site,'data/layout.json',b'{"schema":"sps.storage","version":2}\n')
    seed=r"""
define('DR',$argv[1]);
require DR.'/system/install-site.php';
require DR.'/system/core/db-update.php';
$db=cms_db();
$plan=sps_install_choice(['mode'=>'manual','blocks'=>['geometry','position','astronomy'],
                         'modules'=>['payments','sitemap']]);
cms_transaction($db,static fn(PDO $db)=>sps_install_components_inside($db,$plan,'https://fixture.example.test'));
cms_query($db,'INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,?)',
          ['rehearsal-fixture','rehearsal@example.test','fixture-hash',1,1]);
$id=(int)$db->lastInsertId();
cms_query($db,'INSERT INTO core_user_sessions VALUES(?,?,?,?)',[str_repeat('a',64),$id,'https://fixture.example.test',2000000000]);
cms_query($db,'INSERT INTO mod_payments__services(service_id,origin,revision,title,currency,amount_minor,access_mode,duration_seconds,units,state,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
          [str_repeat('b',32),'https://fixture.example.test',1,'Fixture service','EUR',100,'once',0,1,'draft',1]);
echo json_encode(cms_core_objects($db),JSON_THROW_ON_ERROR);
"""
    objects=json.loads(php(['-r',seed,str(site)],site))
    # Snapshot exact bytes after the fixture's only writer has exited.
    R['D']['no_sidecars'](site/DB)
    snapshot=root/('snapshot-'+'2'*32+'.sqlite3')
    shutil.copyfile(site/DB,snapshot);snapshot.chmod(0o600)
    snapshot_row=F['rows']({snapshot.name:snapshot.read_bytes()})[0]
    source_db=(site/DB).read_bytes()
    # The source version is the actual current 69 baseline. No prospective
    # migration is added to the shipped core; only the disposable target.
    old=F['receipt']('0.2a.3-dev',20261209023,source,69)
    target=dict(source,VERSION=b'0.2a.3-dev\n20261210001\n')
    key=top/'release.key';pub=top/'release.pub'
    subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
    key.chmod(0o600)
    subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
    der=C['read_ed25519_public'](pub,openssl)
    def stage(pair):
        raw,archive=pair;msg=top/'message';sig=top/'signature';msg.write_bytes(raw)
        subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(key),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
        return S['prepare'](raw,sig.read_bytes(),der,openssl,root,site,
                            open_stream=lambda url:io.BytesIO(archive))[0]
    def rehearse(p):
        return R['rehearsal'](root,p.name,site,role,old,'sqlite',der,openssl,
                              F['rows'](components),snapshot_row,fixture_runner)
    patch=stage(F['pack']('core-cumulative','core',target,[(old,source)],'0.2a.3-dev',20261210001,69))
    work,receipt=rehearse(patch)
    ck(receipt['checks']['existing_data_preserved'] and not receipt['native_checkpoint_verified'])
    ck((site/DB).read_bytes()==source_db and snapshot.read_bytes()==source_db)
    def prospective(sql):
        digest=M['sha'](sql)
        t=dict(target)
        db='system/core/db.php';schema='system/core/schema.sql';contract='system/core/schema-contract.json'
        ck(t[db].count(b'const CMS_DB_SCHEMA=69;')==1)
        t[db]=t[db].replace(b'const CMS_DB_SCHEMA=69;',b'const CMS_DB_SCHEMA=70;')
        # The target installation reference describes the same additive DDL.
        ddl=b'CREATE INDEX core_rehearsal_fixture ON core_accounts(created_at);\n'
        t[schema]+=b'\n'+ddl
        t[contract]=M['canonical']({'format':1,'base':69,'target':70,'steps':{'70':digest},
                                     'objects':{'69':objects}})
        return F['pack']('core-full','core',t,[(old,source)],'0.2a.3-dev',20261210001,70,
                         'migration','sqlite',native_plan={'format':N['FORMAT'],'steps':{'70':digest}},
                         migrations={'database/migrations/000070.sql':sql})
    ddl=b'CREATE INDEX core_rehearsal_fixture ON core_accounts(created_at);\n'
    work,receipt=rehearse(stage(prospective(ddl)))
    ck(receipt['native_checkpoint_verified'] and receipt['target']['schema']==70)
    ck(receipt['checks']['existing_tables']>10 and receipt['checks']['existing_rows']>=3)
    ck(not receipt['apply_authorized'] and not (work/'trial-site').exists())
    ck((site/DB).read_bytes()==source_db and snapshot.read_bytes()==source_db)
    # This is valid signed SQL and leaves integrity/foreign keys intact.
    # It must still be rejected because existing business data is rewritten.
    p=stage(prospective(ddl+b"UPDATE mod_payments__services SET title='unexpected';"))
    previous=set(root.iterdir())
    try: rehearse(p)
    except ValueError as e: ck(str(e)=='Existing database records differ')
    else: raise AssertionError('Destructive signed migration accepted')
    ck(set(root.iterdir())==previous and (site/DB).read_bytes()==source_db and snapshot.read_bytes()==source_db)
    # Actual native DDL failure must not publish a success receipt.
    p=stage(prospective(ddl+b'CREATE TABLE core_accounts(id INTEGER);'))
    previous=set(root.iterdir())
    try: rehearse(p)
    except subprocess.CalledProcessError: ck(True)
    else: raise AssertionError('Failed native migration accepted')
    ck(set(root.iterdir())==previous and (site/DB).read_bytes()==source_db and snapshot.read_bytes()==source_db)
print(f'PASS: {n} real native core patch, forward migration, checkpoint, data preservation and failure rehearsal assertions.')
