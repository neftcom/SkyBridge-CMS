#!/usr/bin/env python3
"""Site-specific PostgreSQL namespace SQL on a disposable native cluster.

These tests deliberately do not attest a native archive or grant production
admission. They qualify the shared SQL and independently scoped transport.
"""
import hashlib
import json
import os
from pathlib import Path
import runpy

ROOT=Path(__file__).resolve().parents[1]
C=runpy.run_path(str(ROOT/'system/cli/update-agent-package-pg-maintenance.py'))
D,G,I=[C[k] for k in ('D','G','I')]
n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,KeyError,TypeError): n+=1
    else: raise AssertionError('Invalid PostgreSQL site namespace accepted')


def fixture_scope(cluster='123456789'):
    return {'format':I['SCOPE'],'site_id':'a'*32,'cluster_id':cluster,
            'active':'cms_site_alpha','candidate':'cms_site_alpha_next',
            'previous':'cms_site_alpha_old','owner':'cms_alpha_owner',
            'runtime':'cms_alpha_runtime','admin':'cms_alpha_admin','connection_limit':7}


def plan_for(value,source,target):
    return {'format':I['GENERATION'],'backend':'postgresql','scope':value,
            'site_id':value['site_id'],'cluster_id':value['cluster_id'],
            'owner':value['owner'],'source_oid':source,'candidate_oid':target}


def contract():
    value=fixture_scope();plan=plan_for(value,12345,12346)
    ck(I['scope'](value)==value and I['plan_scope'](plan)==value)
    ck(I['endpoint_scope'](plan,value,value['admin'],value['cluster_id'])==value)
    for k,bad in [('site_id','x'*32),('cluster_id','0'),('active','postgres'),
                  ('active','template0'),('active','pg_database'),('active','foo;drop'),
                  ('active','a'*64),('candidate',value['active']),
                  ('previous',value['candidate']),('owner','postgres'),
                  ('runtime',value['owner']),('admin',value['runtime']),
                  ('connection_limit',0),('connection_limit',True),('connection_limit',-2)]:
        reject(lambda:I['scope'](dict(value,**{k:bad})))
    reject(lambda:I['scope'](dict(value,unexpected='x')))
    for k,bad in [('site_id','b'*32),('cluster_id','1'),('owner','other'),
                  ('source_oid',12346),('candidate_oid',True)]:
        reject(lambda:D['generation_sql'](dict(plan,**{k:bad}),True))
        reject(lambda:G['admission_sql'](dict(plan,**{k:bad}),'close'))
    for k,bad in [('active','cms_site_beta'),('previous','cms_other_old'),
                  ('runtime','cms_other_runtime'),('admin','cms_other_admin'),
                  ('connection_limit',8)]:
        other=dict(value,**{k:bad})
        reject(lambda:I['endpoint_scope'](plan_for(other,12345,12346),value,value['admin'],value['cluster_id']))
    reject(lambda:I['endpoint_scope'](plan,None,value['admin'],value['cluster_id']))
    reject(lambda:I['plan_scope'](dict(plan,format=I['LEGACY'])))
    old={'format':I['LEGACY'],'backend':'postgresql','owner':D['PG_OWNER'],
         'cluster_id':value['cluster_id'],'source_oid':12345,'candidate_oid':12346}
    reject(lambda:I['endpoint_scope'](old,value,value['admin'],value['cluster_id']))
    ck('ALTER DATABASE "cms_site_alpha" RENAME TO "cms_site_alpha_old"' in D['generation_sql'](plan,True))
    ck("CONNECTION LIMIT 7 ALLOW_CONNECTIONS true" in G['admission_sql'](plan,'target'))
    ck("datconnlimit=7" in G['ready_sql'](plan,True))
    keyword=plan_for(dict(value,active='select'),12345,12346)
    ck('ALTER DATABASE "select"' in D['generation_sql'](keyword,True))
    ck('ALTER DATABASE cms_adapter_fixture RENAME TO cms_adapter_fixture_previous' in D['generation_sql'](old,True))
    print(f'POSTGRESQL_SITE_SCOPE_CONTRACT=PASS checks={n}',flush=True)


def isolated(bindir,socket,port,sql,query):
    cluster=query('SELECT system_identifier::text FROM pg_catalog.pg_control_system()')
    value=fixture_scope(cluster)
    active,candidate,previous,owner,runtime,admin=[value[k] for k in
        ('active','candidate','previous','owner','runtime','admin')]
    # This test alone provisions disposable roles and DBs. No system
    # cluster, external server, or existing site's enrollment is used.
    sql(f'CREATE ROLE {owner} NOLOGIN; CREATE ROLE {runtime} LOGIN; CREATE ROLE {admin} LOGIN SUPERUSER')
    unrelated='cms_site_alpha_unrelated'
    for name in (active,candidate,unrelated):
        sql(f'CREATE DATABASE {name} OWNER {owner} TEMPLATE template0')
        sql('CREATE TABLE marker(value text); INSERT INTO marker VALUES (\''+name+'\')',name)
    sql(f'ALTER DATABASE {active} CONNECTION LIMIT 7')
    def names():
        return json.loads(query("SELECT coalesce(json_object_agg(datname,json_build_array(oid::bigint,datallowconn,datconnlimit)),'{}'::json)"
            " FROM pg_catalog.pg_database WHERE datname IN ('"+active+"','"+candidate+"','"+previous+"','"+unrelated+"')"))
    initial=names();ck(set(initial)=={active,candidate,unrelated})
    source,target=initial[active][0],initial[candidate][0]
    plan=plan_for(value,source,target)
    binary=(Path(bindir)/'psql').resolve(strict=True)
    spec={'format':C['FORMAT_SITE'],'cluster_id':cluster,'socket_dir':str(socket),
          'socket_uid':os.geteuid(),'port':port,'admin':admin,'psql':str(binary),
          'psql_sha256':hashlib.sha256(binary.read_bytes()).hexdigest(),
          'uid':os.geteuid(),'gid':os.getegid(),'scope':value}
    connection=C['fixture_connection'](spec)
    execute,observe=connection.callbacks(plan)
    changed=dict(value,active=unrelated)
    reject(lambda:connection.callbacks(plan_for(changed,initial[unrelated][0],target)))
    reject(lambda:connection.callbacks(dict(plan,site_id='b'*32)))
    reject(lambda:C['fixture_connection'](dict(spec,scope=dict(value,admin='other_admin'))))
    reject(lambda:execute('SELECT 1'))
    reject(lambda:observe('SELECT 1'))
    wrong=dict(plan,source_oid=initial[unrelated][0])
    wrong_execute,_=connection.callbacks(wrong)
    reject(lambda:wrong_execute(G['admission_sql'](wrong,'close')))
    ck(names()==initial)
    sql(f'ALTER DATABASE {active} CONNECTION LIMIT 8')
    changed_limit=names()
    reject(lambda:execute(G['admission_sql'](plan,'close')))
    ck(names()==changed_limit)
    sql(f'ALTER DATABASE {active} CONNECTION LIMIT 7')
    ck(names()==initial)
    execute(G['admission_sql'](plan,'close'))
    ck(observe(G['drain_sql'](plan))=='0')
    closed=names()
    ck(closed[active]==[source,False,0] and closed[candidate]==[target,False,0])
    execute(D['generation_sql'](plan,True));execute(D['generation_sql'](plan,True))
    ck(names()[active]==[target,False,0] and names()[previous]==[source,False,0])
    execute(G['admission_sql'](plan,'target'))
    ck(observe(G['ready_sql'](plan,True))=='ready' and names()[active]==[target,True,7])
    ck(query('SELECT value FROM marker',active)==candidate)
    ck(names()[unrelated]==initial[unrelated] and query('SELECT value FROM marker',unrelated)==unrelated)
    execute(G['admission_sql'](plan,'close'))
    ck(observe(G['drain_sql'](plan))=='0')
    execute(D['generation_sql'](plan,False));execute(D['generation_sql'](plan,False))
    execute(G['admission_sql'](plan,'source'))
    ck(observe(G['ready_sql'](plan,False))=='ready' and names()[active]==[source,True,7])
    ck(names()[candidate]==[target,False,0] and names()[unrelated]==initial[unrelated])
    ck(query('SELECT value FROM marker',active)==active and query('SELECT value FROM marker',unrelated)==unrelated)
    print(f'POSTGRESQL_SITE_SCOPE_NATIVE=PASS checks={n} distinct site names, role, connection limit, unrelated DB retained',flush=True)


if __name__=='__main__': contract()
