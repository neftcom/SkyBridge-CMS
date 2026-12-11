#!/usr/bin/env python3
"""Actual PostgreSQL 16+ on a new private Unix-socket cluster.

No system cluster, network listener, remote DB, deployed site or production
credentials are used. Each test receives a newly created disposable DB.
"""
import argparse
from contextlib import contextmanager
import hashlib
import json
import os
from pathlib import Path
import re
import runpy
import secrets
import shutil
import stat
import subprocess
import tempfile
import time

ROOT=Path(__file__).resolve().parents[1]
ADMIN='cms_fixture_admin'
OWNER='cms_fixture_owner'
RUNTIME='cms_fixture_runtime'
DB='cms_adapter_fixture'


def run_matrix(php,bindir):
    if os.geteuid()==0 or not php.is_file():
        raise ValueError('Unprivileged isolated PostgreSQL qualification required')
    env={k:v for k,v in os.environ.items() if not k.startswith('PG') and k!='CMS_TEST_PG_CHECKPOINT_DIR'}
    pg_env={k:v for k,v in env.items() if k not in ('LD_LIBRARY_PATH','PHPRC','PHP_INI_SCAN_DIR')}
    pg_env.update(LC_ALL='C',LANG='C')
    def pg(name,*args,**kw):
        binary=bindir/name
        if not binary.is_file() or not os.access(binary,os.X_OK):
            raise ValueError('Native PostgreSQL tool missing: '+name)
        return subprocess.run([str(binary),*map(str,args)],env=pg_env,check=True,timeout=120,**kw)
    version=pg('postgres','--version',capture_output=True,text=True).stdout.strip()
    match=re.search(r'PostgreSQL\) (\d+)',version)
    if not match or int(match[1])<16:
        raise ValueError('Native PostgreSQL 16 or newer required')
    print('POSTGRESQL_NATIVE_RUNTIME='+version,flush=True)
    subprocess.run([str(php),'-r','exit(in_array("pgsql",PDO::getAvailableDrivers(),true)?0:1);'],
                   env=env,check=True,timeout=30)
    with tempfile.TemporaryDirectory(prefix='cms-pg-',dir='/tmp') as name:
        top=Path(name)
        if stat.S_IMODE(top.stat().st_mode)!=0o700 or not re.fullmatch(r'/tmp/cms-pg-[a-z0-9_]+',name):
            raise ValueError('Unexpected fixture boundary')
        data=top/'data';socket=top/'socket';socket.mkdir(mode=0o700)
        log=top/'postgres.log';port=55432
        pg('initdb','-D',data,'--username='+ADMIN,'--encoding=UTF8','--no-locale','--auth-local=trust','--auth-host=scram-sha-256',
           stdout=subprocess.DEVNULL)
        # Trust is restricted by the private socket directory; there is no
        # TCP listener and no existing cluster can be selected by the tests.
        (data/'pg_hba.conf').write_text('local all all trust\nhost all all 0.0.0.0/0 reject\nhost all all ::/0 reject\n',encoding='ascii')
        started=False
        try:
            pg('pg_ctl','-D',data,'-l',log,'-o',
               f"-c listen_addresses='' -c unix_socket_directories={socket} -c unix_socket_permissions=0700 -p {port}",
               '-w','start',stdout=subprocess.DEVNULL)
            started=True
            def sql(command,database='postgres'):
                pg('psql','-X','--no-password','-h',socket,'-p',port,'-U',ADMIN,'-d',database,
                   '-v','ON_ERROR_STOP=1','-q','-c',command)
            sql(f'CREATE ROLE {OWNER} LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS; '
                f'CREATE ROLE {RUNTIME} LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS;')
            def reset():
                sql(f'DROP DATABASE IF EXISTS {DB} WITH (FORCE)')
                sql(f'CREATE DATABASE {DB} OWNER {OWNER} TEMPLATE template0 ENCODING \'UTF8\'')
                sql(f'REVOKE ALL ON DATABASE {DB} FROM PUBLIC; GRANT CONNECT ON DATABASE {DB} TO {OWNER},{RUNTIME}')
                sql('REVOKE ALL ON SCHEMA public FROM PUBLIC',DB)
            test_env=dict(env,CMS_TEST_PG_SOCKET=str(socket),CMS_TEST_PG_PORT=str(port),
                          CMS_TEST_PG_USER=OWNER,CMS_TEST_PG_RUNTIME=RUNTIME)
            suites=[('database-adapter.php','--postgresql'),
                    ('database-schema-candidate.php','--postgresql'),
                    ('postgresql-paid-entitlements.php',),
                    ('database-portable-data.php','--postgresql'),
                    ('postgresql-lifecycle-candidate.php',),
                    ('postgresql-update-archive.php',),
                    ('postgresql-forward70.php',),
                    ('postgresql-update-generation.php',),
                    ('postgresql-update-generation.php','host-rollback'),
                    ('postgresql-update-generation.php','host-commit')]
            def scope_query(command,database='postgres'):
                return pg('psql','-X','--no-password','-h',socket,'-p',port,'-U',ADMIN,'-d',database,
                          '-v','ON_ERROR_STOP=1','-Atq','-c',command,capture_output=True,text=True).stdout.strip()
            runpy.run_path(str(ROOT/'tests/postgresql-site-scope.py'))['isolated'](
                bindir,socket,port,sql,scope_query)
            failed=[]
            for path,*args in suites:
                reset()
                print('POSTGRESQL_NATIVE_CASE='+path,flush=True)
                case_env=dict(test_env);seed=None;verify_native=None;migration_contract=None
                if path in ('postgresql-forward70.php','postgresql-update-generation.php'):
                    sql(f'DROP DATABASE IF EXISTS {DB}_candidate WITH (FORCE)')
                    sql(f'DROP DATABASE IF EXISTS {DB}_previous WITH (FORCE)')
                    candidate=DB+'_candidate'
                    sql(f'CREATE DATABASE {candidate} OWNER {OWNER} TEMPLATE template0 ENCODING \'UTF8\'')
                    sql(f'REVOKE ALL ON DATABASE {candidate} FROM PUBLIC; GRANT CONNECT ON DATABASE {candidate} TO {OWNER},{RUNTIME}')
                    sql('REVOKE ALL ON SCHEMA public FROM PUBLIC',candidate)
                    if path=='postgresql-forward70.php':
                        migration=top/'forward70';migration.mkdir(mode=0o700)
                        generation=migration/('package-job-'+'b'*32);generation.mkdir(mode=0o700)
                        case_env['CMS_TEST_PG_FORWARD_DIR']=str(generation)
                        case_env['CMS_TEST_PG_CLUSTER_ID']=pg('psql','-X','--no-password','-h',socket,'-p',port,
                            '-U',ADMIN,'-d','postgres','-v','ON_ERROR_STOP=1','-Atq','-c',
                            'SELECT system_identifier::text FROM pg_catalog.pg_control_system()',
                            capture_output=True,text=True).stdout.strip()
                        steps=json.loads((ROOT/'system/core/schema-contract.json').read_bytes())['steps']
                        migration_contract={'logical_sha256':steps['70'],'physical_sha256':hashlib.sha256(
                            (ROOT/'system/database/postgresql/paid-entitlements.sql').read_bytes()).hexdigest()}
                    else:
                        folder=top
                        if args:
                            folder=top/args[0]/'state';folder.mkdir(mode=0o700,parents=True)
                        generation=folder/('package-job-'+'b'*32);generation.mkdir(mode=0o700)
                        case_env['CMS_TEST_PG_GENERATION_DIR']=str(generation)
                    # The trusted parent owns the exact test signer.
                    # Neither the candidate nor its receipt supplies it.
                    seed=secrets.token_bytes(32)
                    public=subprocess.check_output([str(php),'-r',
                        '$s=stream_get_contents(STDIN);$k=sodium_crypto_sign_seed_keypair($s);'
                        'echo sodium_crypto_sign_publickey($k);sodium_memzero($k);sodium_memzero($s);'],
                        input=seed,env=env,timeout=30)
                    assert len(public)==32
                    C=runpy.run_path(str(ROOT/'system/cli/update-agent-contract.py'))
                    der=C['ed25519_der'](bytes.fromhex('302a300506032b6570032100')+public)
                    openssl=str(Path(shutil.which('openssl')).resolve(strict=True))
                    def verify_native(message,signature):
                        C['verify_ed25519'](message,signature,der,openssl)
                        return True
                if path=='postgresql-update-archive.php':
                    handoff=top/'checkpoint';handoff.mkdir(mode=0o700)
                    case_env['CMS_TEST_PG_CHECKPOINT_DIR']=str(handoff)
                result=subprocess.run([str(php),'-d','error_reporting=-1',str(ROOT/'tests'/path),*args],
                                      cwd=ROOT,env=case_env,timeout=360,input=seed)
                seed=None
                if result.returncode:
                    failed.append(path)
                elif path=='postgresql-update-archive.php':
                    schema=int(subprocess.check_output([str(php),'-r','require $argv[1]; echo CMS_DB_SCHEMA;',
                        str(ROOT/'system/core/db.php')],cwd=ROOT,env=test_env,timeout=30))
                    runpy.run_path(str(ROOT/'tests/update-agent-package-checkpoint.py'))['native_archive'](handoff,schema)
                elif path in ('postgresql-forward70.php','postgresql-update-generation.php'):
                    forward=path=='postgresql-forward70.php'
                    def query(command):
                        return pg('psql','-X','--no-password','-h',socket,'-p',port,'-U',ADMIN,'-d','postgres',
                                  '-v','ON_ERROR_STOP=1','-Atq','-c',command,capture_output=True,text=True).stdout.strip()
                    if forward:
                        expected_schemas={int(query("SELECT oid::bigint FROM pg_database WHERE datname='"+DB+"'")):69,
                            int(query("SELECT oid::bigint FROM pg_database WHERE datname='"+DB+"_candidate'")):70}
                    def probe(database,expected,oid=None):
                        # Reopen only under the controller after a switch.
                        # Verify that the canonical name points to the exact
                        # source or migrated schema and preserved business data.
                        expression=("SELECT (SELECT oid::bigint FROM pg_database WHERE datname=current_database())::text || ':' || "
                            "(SELECT login FROM cms_site.core_accounts) || ':' || (SELECT count(*) FROM cms_site.core_user_sessions)")
                        if forward:
                            expression+=(" || ':' || CASE WHEN to_regclass('cms_site.core_service_trials') IS NULL THEN '69' ELSE '70' END"
                                " || ':' || (SELECT count(*) FROM cms_site.core_schema_migrations)"
                                " || ':' || (SELECT string_agg(units_left::text,',' ORDER BY entitlement_id) FROM cms_site.core_paid_entitlements)"
                                " || ':' || (SELECT count(*) FROM cms_site.core_paid_uses)")
                        result=subprocess.run(
                            [str(bindir/'psql'),'-X','--no-password','-h',str(socket),'-p',str(port),'-U',OWNER,'-d',database,
                             '-v','ON_ERROR_STOP=1','-Atq','-c',expression],
                            env=pg_env,capture_output=True,text=True,timeout=30)
                        if not expected: return result.returncode!=0
                        wanted=f'{oid}:generation-fixture:1'
                        if forward:
                            schema=expected_schemas[oid]
                            wanted=f'{oid}:migration-fixture:1:{schema}:{schema-69}:1,0,1:4'
                        return result.returncode==0 and result.stdout.strip()==wanted
                    schema=int(subprocess.check_output([str(php),'-r','require $argv[1]; echo CMS_DB_SCHEMA;',
                        str(ROOT/'system/core/db.php')],cwd=ROOT,env=test_env,timeout=30))
                    def runtime_probe(plan,target):
                        # Pin the actual previously verified generation; the
                        # new runtime does not obtain the key from the receipt.
                        observed=query('SELECT system_identifier::text FROM pg_catalog.pg_control_system()')
                        assert observed==plan['cluster_id']
                        proof={'cluster_id':observed,'candidate_oid':plan['candidate_oid'],
                               'operation_id':plan['operation_id'],'offer_sha256':plan['offer_sha256'],
                               'generation_sha256':plan['native_binding']['sha256']}
                        payload=json.dumps({'public':public.hex(),'generation':proof},separators=(',',':')).encode()
                        subprocess.run([str(php),'-d','error_reporting=-1',str(ROOT/'tests/postgresql-migrated-runtime.php'),
                                        'target' if target else 'restored'],cwd=ROOT,env=case_env,input=payload,
                                       check=True,timeout=120)
                    @contextmanager
                    def hold_session(database):
                        # A real idle restricted connection, held by this
                        # local fixture process, not a production client.
                        process=subprocess.Popen(
                            [str(bindir/'psql'),'-X','--no-password','-h',str(socket),'-p',str(port),'-U',RUNTIME,
                             '-d',database,'-v','ON_ERROR_STOP=1','-Atq'],
                            env=dict(pg_env,PGAPPNAME='cms-gate-held-session'),
                            stdin=subprocess.PIPE,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
                        try:
                            process.stdin.write(b'SELECT 1;\n');process.stdin.flush()
                            deadline=time.monotonic()+10
                            while True:
                                pid=query("SELECT pid FROM pg_catalog.pg_stat_activity WHERE application_name='cms-gate-held-session'")
                                if pid.isdigit(): break
                                if process.poll() is not None or time.monotonic()>=deadline:
                                    raise RuntimeError('Held restricted session unavailable')
                                time.sleep(0.05)
                            yield int(pid)
                        finally:
                            if process.poll() is None:
                                try:
                                    process.stdin.write(b'\\q\n');process.stdin.flush()
                                    process.wait(timeout=10)
                                except (BrokenPipeError,subprocess.TimeoutExpired):
                                    process.kill();process.wait(timeout=10)
                            process.stdin.close()
                    if not forward and args:
                        cluster=query('SELECT system_identifier::text FROM pg_catalog.pg_control_system()')
                        controller=runpy.run_path(str(ROOT/'tests/postgresql-maintenance-controller.py'))['isolated'](
                            bindir,socket,port,ADMIN,cluster)
                        runpy.run_path(str(ROOT/'tests/postgresql-host-transaction.py'))['exercise'](
                            generation,controller,query,probe,schema,verify_native,args[0])
                    else:
                        runpy.run_path(str(ROOT/'tests/postgresql-generation-switch.py'))['exercise'](
                            generation,sql,query,probe,69 if forward else schema,
                            verify_native=verify_native,migration_contract=migration_contract,
                            runtime_probe=runtime_probe if forward else None,hold_session=hold_session)
            if failed:
                raise RuntimeError('Native PostgreSQL qualification failed: '+', '.join(failed))
            print(f'POSTGRESQL_UPDATE_MATRIX=PASS suites={len(suites)}',flush=True)
        finally:
            # Stop only the newly created data directory, even if an earlier
            # startup command failed after launching its local postmaster.
            if started or (data/'postmaster.pid').exists():
                pg('pg_ctl','-D',data,'-m','immediate','-w','stop',stdout=subprocess.DEVNULL)


if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--php',required=True,type=Path)
    parser.add_argument('--bindir',required=True,type=Path)
    args=parser.parse_args()
    run_matrix(args.php.resolve(strict=True),args.bindir.resolve(strict=True))
