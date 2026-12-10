#!/usr/bin/env python3
"""Actual PostgreSQL 16+ on a new private Unix-socket cluster.

No system cluster, network listener, remote DB, deployed site or production
credentials are used. Each test receives a newly created disposable DB.
"""
import argparse
import os
from pathlib import Path
import re
import runpy
import shutil
import stat
import subprocess
import tempfile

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
                    ('postgresql-update-generation.php',)]
            failed=[]
            for path,*args in suites:
                reset()
                print('POSTGRESQL_NATIVE_CASE='+path,flush=True)
                case_env=dict(test_env)
                if path in ('postgresql-forward70.php','postgresql-update-generation.php'):
                    sql(f'DROP DATABASE IF EXISTS {DB}_candidate WITH (FORCE)')
                    candidate=DB+'_candidate'
                    sql(f'CREATE DATABASE {candidate} OWNER {OWNER} TEMPLATE template0 ENCODING \'UTF8\'')
                    sql(f'REVOKE ALL ON DATABASE {candidate} FROM PUBLIC; GRANT CONNECT ON DATABASE {candidate} TO {OWNER},{RUNTIME}')
                    sql('REVOKE ALL ON SCHEMA public FROM PUBLIC',candidate)
                    if path=='postgresql-forward70.php':
                        migration=top/'forward70';migration.mkdir(mode=0o700)
                        case_env['CMS_TEST_PG_FORWARD_DIR']=str(migration)
                    else:
                        generation=top/('package-job-'+'b'*32);generation.mkdir(mode=0o700)
                        case_env['CMS_TEST_PG_GENERATION_DIR']=str(generation)
                if path=='postgresql-update-archive.php':
                    handoff=top/'checkpoint';handoff.mkdir(mode=0o700)
                    case_env['CMS_TEST_PG_CHECKPOINT_DIR']=str(handoff)
                result=subprocess.run([str(php),'-d','error_reporting=-1',str(ROOT/'tests'/path),*args],
                                      cwd=ROOT,env=case_env,timeout=360)
                if result.returncode:
                    failed.append(path)
                elif path=='postgresql-update-archive.php':
                    schema=int(subprocess.check_output([str(php),'-r','require $argv[1]; echo CMS_DB_SCHEMA;',
                        str(ROOT/'system/core/db.php')],cwd=ROOT,env=test_env,timeout=30))
                    runpy.run_path(str(ROOT/'tests/update-agent-package-checkpoint.py'))['native_archive'](handoff,schema)
                elif path=='postgresql-update-generation.php':
                    def query(command):
                        return pg('psql','-X','--no-password','-h',socket,'-p',port,'-U',ADMIN,'-d','postgres',
                                  '-v','ON_ERROR_STOP=1','-Atq','-c',command,capture_output=True,text=True).stdout.strip()
                    def probe(database,expected,oid=None):
                        result=subprocess.run(
                            [str(bindir/'psql'),'-X','--no-password','-h',str(socket),'-p',str(port),'-U',OWNER,'-d',database,
                             '-v','ON_ERROR_STOP=1','-Atq','-c',
                             "SELECT (SELECT oid::bigint FROM pg_database WHERE datname=current_database())::text || ':' || "
                             "(SELECT login FROM cms_site.core_accounts) || ':' || (SELECT count(*) FROM cms_site.core_user_sessions)"],
                            env=pg_env,capture_output=True,text=True,timeout=30)
                        return result.returncode!=0 if not expected else (
                            result.returncode==0 and result.stdout.strip()==f'{oid}:generation-fixture:1')
                    schema=int(subprocess.check_output([str(php),'-r','require $argv[1]; echo CMS_DB_SCHEMA;',
                        str(ROOT/'system/core/db.php')],cwd=ROOT,env=test_env,timeout=30))
                    runpy.run_path(str(ROOT/'tests/postgresql-generation-switch.py'))['exercise'](generation,sql,query,probe,schema)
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
