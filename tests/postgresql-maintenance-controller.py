#!/usr/bin/env python3
"""Exact maintenance endpoint and native isolated PostgreSQL transport."""
import hashlib
import os
from pathlib import Path
import runpy
import subprocess

ROOT=Path(__file__).resolve().parents[1]
C=runpy.run_path(str(ROOT/'system/cli/update-agent-package-pg-maintenance.py'))
n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,subprocess.TimeoutExpired): n+=1
    else: raise AssertionError('Invalid maintenance endpoint or command accepted')


def contract():
    spec={'format':C['FORMAT'],'cluster_id':'123456789','socket_dir':'/run/cms-postgresql',
          'socket_uid':112,'port':5432,'admin':'cms_fixture_admin','psql':'/usr/bin/psql',
          'psql_sha256':'a'*64,'uid':113,'gid':113}
    ck(C['endpoint'](spec)==spec and C['endpoint'](spec) is not spec)
    for k,v in [('cluster_id','0'),('cluster_id','18446744073709551616'),
                ('cluster_id',123),('socket_dir','127.0.0.1'),('socket_dir','/run/../tmp'),
                ('socket_dir','/run/a,b'),('socket_dir','/run//x'),('psql','-c'),
                ('psql','/usr/bin/psql/'),('admin','-c'),('admin',"x';SELECT 1"),
                ('admin','a'*64),('port',True),('port',0),('port',65536),
                ('uid',0),('gid',0),('socket_uid',True),('psql_sha256','A'*64)]:
        reject(lambda:C['endpoint'](dict(spec,**{k:v})))
    reject(lambda:C['endpoint'](dict(spec,password='not permitted')))
    reject(lambda:C['endpoint']({k:v for k,v in spec.items() if k!='port'}))
    reject(lambda:C['open_enrolled']('/not-an-enrolled-file','0'*64))
    if os.geteuid()==0: reject(lambda:C['fixture_connection'](spec))
    ck('update-agent-package-pg-maintenance.py' in runpy.run_path(
        str(ROOT/'system/cli/update-agent-package-manifest.py'))['PRIVILEGED'])
    print(f'POSTGRESQL_MAINTENANCE_CONTRACT=PASS checks={n}',flush=True)


def isolated(bindir,socket,port,admin,cluster):
    binary=(Path(bindir)/'psql').resolve(strict=True)
    spec={'format':C['FORMAT'],'cluster_id':cluster,'socket_dir':str(socket),
          'socket_uid':os.geteuid(),'port':port,'admin':admin,'psql':str(binary),
          'psql_sha256':hashlib.sha256(binary.read_bytes()).hexdigest(),
          'uid':os.geteuid(),'gid':os.getegid()}
    connection=C['fixture_connection'](spec)
    ck(connection.identity()==cluster)
    for change in ({'cluster_id':'1' if cluster!='1' else '2'},
                   {'psql_sha256':'0'*64},{'socket_uid':os.geteuid()+1},
                   {'port':port+1},{'admin':'cms_fixture_nonexistent'}):
        reject(lambda:C['fixture_connection'](dict(spec,**change)))
    print(f'POSTGRESQL_LOCAL_MAINTENANCE=PASS checks={n}',flush=True)
    return connection


def bound(connection,plan):
    execute,query=connection.callbacks(plan)
    reject(lambda:execute('SELECT 1'))
    reject(lambda:query('SELECT 1'))
    reject(lambda:execute(C['G']['admission_sql'](plan,'close')+'\nSELECT 1;'))
    bad=dict(plan,cluster_id='1' if plan['cluster_id']!='1' else '2')
    reject(lambda:connection.callbacks(bad))
    return execute,query


if __name__=='__main__': contract()
