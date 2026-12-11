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
import sys
import tempfile

ROOT=Path(__file__).resolve().parents[1]
R=runpy.run_path(str(ROOT/'system/cli/update-agent-package-rehearsal.py'))
N,K,S,M,P,C=[R[k] for k in ('N','K','S','M','P','C')]
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
DB=R['DB']; n=0
SANDBOX=len(sys.argv)==4 and sys.argv[1]=='--sandbox'
if not SANDBOX and len(sys.argv)!=1: raise SystemExit('Unexpected fixture arguments')
if SANDBOX and os.geteuid()!=0: raise SystemExit('Sandbox fixture requires root in an isolated CI VM')
if not SANDBOX and os.geteuid()==0: raise SystemExit('Native fixture requires a non-root account')
if SANDBOX:
    import pwd
    I=runpy.run_path(str(ROOT/'system/cli/update-agent-package-isolation.py'))
    B=runpy.run_path(str(ROOT/'tests/update-agent-package-runtime-fixture.py'))
    prefix=Path(sys.argv[2]).resolve(strict=True);prepared=Path(sys.argv[3]).resolve(strict=True)
    builder={'uid':prefix.stat().st_uid,'gid':prefix.stat().st_gid}
    if builder['uid']==0 or builder['gid']==0: raise SystemExit('Non-root runtime builder required')
    account=pwd.getpwnam('nobody');sandbox_role={'uid':account.pw_uid,'gid':account.pw_gid}

    # Only the disposable synthetic CI fixture may report native stderr.
    # The protected production adapter continues to return sanitized errors.
    original_run=subprocess.run
    def fixture_diagnostics(argv,*args,**kwargs):
        result=original_run(argv,*args,**kwargs)
        if argv[0]==I['SYSTEMD_RUN'] and result.returncode:
            stream=kwargs.get('stderr')
            if hasattr(stream,'seek'):
                stream.seek(0)
                print('NATIVE_SANDBOX_FIXTURE_STDERR='+stream.read(8192).decode(errors='replace'),flush=True)
            print('NATIVE_SANDBOX_FIXTURE_EXIT='+str(result.returncode),flush=True)
        return result
    subprocess.run=fixture_diagnostics


def ck(ok):
    global n
    assert ok
    n+=1


def put(root,name,raw):
    p=root/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)


def php(args,site):
    # Only fixture seeding may use the host PHP executable, always with
    # non-root credentials. All rehearsal operations in sandbox mode use
    # the fixed IsolatedRunner interface.
    if ROOT==site or ROOT in site.parents:
        raise RuntimeError('Disposable fixture required')
    if SANDBOX:
        env={'PATH':str(prefix/'bin')+':/usr/bin:/bin','LANG':'C.UTF-8',
             'LD_LIBRARY_PATH':str(prefix/'lib'),'PHP_INI_SCAN_DIR':''}
        return subprocess.check_output([str(prefix/'bin/php'),'-c',str(prefix/'etc/php.ini'),
               '-d','opcache.enable_cli=0','-d','display_errors=stderr',*map(str,args)],
               cwd=site,env=env,user=builder['uid'],group=builder['gid'],extra_groups=[],
               umask=0o077,timeout=180)
    env=dict(os.environ)
    env.pop('SKYBRIDGE_MAINTENANCE_DIR',None)
    env.pop('SKYBRIDGE_UPDATE_AGENT_OFFLINE',None)
    return subprocess.check_output(['php','-d','opcache.enable_cli=0','-d','display_errors=stderr',*map(str,args)],
                                   cwd=site,env=env,timeout=180)


def fixture_runner(site,args,update):
    if SANDBOX: raise RuntimeError('Unisolated rehearsal forbidden')
    if args==('runtime',):
        return json.loads(php([site/'system/cli/runtime-check.php','--release'],site))
    extra=[] if update is None else ['--update-root',str(update)]
    return json.loads(php([site/'system/cli/database-update.php',*args,*extra],site))


openssl=shutil.which('openssl')
if not openssl: raise SystemExit('BLOCKED: openssl is required')
with tempfile.TemporaryDirectory(prefix='cms-native-rehearsal-',dir='/run' if SANDBOX else None) as name:
    top=Path(name);root=top/'private';root.mkdir(mode=0o700);site=top/'site';site.mkdir(mode=0o755)
    if SANDBOX:
        top.chmod(0o755);site.chmod(0o755)
        handoff=top/'handoff';handoff.mkdir(mode=0o711);handoff.chmod(0o711)
        runtime=top/'runtime'
        limits=S['DEFAULT_BUDGET']
        runtime_rows=B['import_image'](prepared,runtime,builder,limits)
    source_role={'uid':ROOT.stat().st_uid,'gid':ROOT.stat().st_gid}
    role={'uid':os.geteuid(),'gid':site.stat().st_gid}
    current={p:(ROOT/p).read_bytes() for p in K['core_paths'](ROOT,source_role)}
    source,components=F['historical_schema69'](top/'schema69-source',K,R)
    source['VERSION']=b'0.2a.3-dev\n20261209023\n'
    sql70,contract70=F['actual_70_migration'](current)
    for path,raw in {**source,**components}.items(): put(site,path,raw)
    put(site,'data/layout.json',b'{"schema":"sps.storage","version":2}\n')
    if SANDBOX:
        for path in (site/'data',site/'data/layout.json'):
            os.chown(path,builder['uid'],builder['gid'])
            path.chmod(0o700 if path.is_dir() else 0o600)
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
// Paid entitlement and prior use from schema 69 must survive the real
// service-trial migration without minting another payment or allowance.
cms_query($db,'INSERT INTO core_paid_entitlements(entitlement_id,receipt_sha256,account_id,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,units_total,units_left) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
          [str_repeat('c',32),str_repeat('d',64),$id,'https://fixture.example.test',str_repeat('b',32),1,str_repeat('e',64),'calculation','fixture','metered',1,1,3,3]);
cms_query($db,'INSERT INTO core_paid_uses(request_key,entitlement_id,used_at) VALUES(?,?,?)',[str_repeat('f',32),str_repeat('c',32),2]);
echo json_encode(cms_core_objects($db),JSON_THROW_ON_ERROR);
"""
    objects=json.loads(php(['-r',seed,str(site)],site))
    ck(objects==contract70['objects']['69'])
    # Snapshot exact bytes after the fixture's only writer has exited.
    R['D']['no_sidecars'](site/DB)
    snapshot=root/('snapshot-'+'2'*32+'.sqlite3')
    shutil.copyfile(site/DB,snapshot);snapshot.chmod(0o600)
    snapshot_row=F['rows']({snapshot.name:snapshot.read_bytes()})[0]
    source_db=(site/DB).read_bytes()
    # Test the historical 69 source against the exact reviewed schema-70
    # migration and current target code. Never alter the shipped schema.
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
        if not SANDBOX:
            return R['rehearsal'](root,p.name,site,role,old,'sqlite',der,openssl,
                                  F['rows'](components),snapshot_row,fixture_runner)
        live_roles={'code':role,'database':builder,'data':builder,'web':builder}
        try:
            with I['IsolatedRunner'](root,site,handoff,runtime,runtime_rows,sandbox_role,live_roles,limits) as runner:
                def verified_runner(dest,args,update):
                    result=runner(dest,args,update)
                    if args==('runtime',):
                        versions=[r for r in result['checks'] if r['id']=='sqlite']
                        ck(result['version']=='8.4.28' and len(versions)==1 and
                           versions[0]['status']=='ok' and versions[0]['detail'].startswith('3.54.1;'))
                    return result
                return R['rehearsal'](root,p.name,site,role,old,'sqlite',der,openssl,
                                      F['rows'](components),snapshot_row,verified_runner,limits)
        finally:
            ck(not list(handoff.iterdir()))
            ck(I['verify_runtime'](runtime,runtime_rows,limits)==runtime)
    patch=stage(F['pack']('core-cumulative','core',target,[(old,source)],'0.2a.3-dev',20261210001,69))
    work,receipt=rehearse(patch)
    ck(receipt['checks']['existing_data_preserved'] and not receipt['native_checkpoint_verified'])
    ck((site/DB).read_bytes()==source_db and snapshot.read_bytes()==source_db)
    def prospective(sql):
        digest=M['sha'](sql)
        t=dict(current,VERSION=b'0.2a.3-dev\n20261210001\n')
        # Core-only update retains the enrolled schema-69 component releases.
        # Pin their original catalogue in the signed fixture, alongside the current core code.
        t['system/core/service-blocks.json']=source['system/core/service-blocks.json']
        # Only the negative fixture re-pins intentionally damaged SQL.
        t['system/core/schema-contract.json']=M['canonical'](dict(contract70,steps={'70':digest}))
        return F['pack']('core-full','core',t,[(old,source)],'0.2a.3-dev',20261210001,70,
                         'migration','sqlite',native_plan={'format':N['FORMAT'],'steps':{'70':digest}},
                         migrations={'database/migrations/000070.sql':sql})
    ddl=sql70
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
    except subprocess.CalledProcessError: ck(not SANDBOX)
    except ValueError as e: ck(SANDBOX and str(e).startswith('Isolated native command failed: exit='))
    else: raise AssertionError('Failed native migration accepted')
    ck(set(root.iterdir())==previous and (site/DB).read_bytes()==source_db and snapshot.read_bytes()==source_db)
print(f'PASS: {n} real native core patch, forward migration, checkpoint, data preservation and failure rehearsal assertions.' if not SANDBOX else f'PROTECTED_NATIVE_PHP_SANDBOX=PASS checks={n}')
