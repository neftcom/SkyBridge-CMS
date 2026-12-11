#!/usr/bin/env python3
"""Protected PostgreSQL connection gate for the isolated native host.

This is not a CLI, web operation or PostgreSQL deployment permit. The
trusted controller owns the common transaction lock, durable journal,
local maintenance connection and independently pinned evidence verifier.
No force-kill, DROP DATABASE, caller-chosen database name or arbitrary SQL.
"""
from pathlib import Path
import runpy
import time
import re

D=runpy.run_path(str(Path(__file__).with_name('update-agent-package-data.py')))
need=D['need']
ACTIVE,CANDIDATE,PREVIOUS,ADMIN,OWNER=[D[k] for k in
    ('PG_ACTIVE','PG_CANDIDATE','PG_PREVIOUS','PG_ADMIN','PG_OWNER')]
I=D['PGI']


def names(value):
    return "("+",".join("'"+value[k]+"'" for k in ('active','candidate','previous'))+")"


def identity(plan):
    value=I['plan_scope'](plan)
    active,candidate,previous,owner,admin=[value[k] for k in
        ('active','candidate','previous','owner','admin')]
    namespace=names(value)
    cluster=plan['cluster_id'];source=plan['source_oid'];target=plan['candidate_oid']
    controller=f"""current_database()='postgres' AND session_user='{admin}' AND current_user=session_user
        AND inet_server_addr() IS NULL AND NOT pg_is_in_recovery()
        AND (SELECT system_identifier::text FROM pg_catalog.pg_control_system())='{cluster}'"""
    def mapping(active_oid,other,oid):
        return f"""(SELECT count(*) FROM pg_catalog.pg_database WHERE datname IN {namespace})=2
          AND EXISTS(SELECT 1 FROM pg_catalog.pg_database WHERE datname='{active}' AND oid={active_oid})
          AND EXISTS(SELECT 1 FROM pg_catalog.pg_database WHERE datname='{other}' AND oid={oid})
          AND NOT EXISTS(SELECT 1 FROM pg_catalog.pg_database WHERE datname IN {namespace}
                         AND (datistemplate OR pg_catalog.pg_get_userbyid(datdba)<>'{owner}'))"""
    return controller,mapping(source,candidate,target),mapping(target,previous,source)


def admission_sql(plan,action):
    """One native transaction; reject foreign generations before any DDL."""
    need(action in ('close','target','source'),'Invalid connection gate operation')
    controller,old,new=identity(plan)
    value=I['plan_scope'](plan);namespace=names(value)
    active,candidate,previous=[value[k] for k in ('active','candidate','previous')]
    a,c,p=[I['sql_name'](plan,n) for n in (active,candidate,previous)]
    limit=value['connection_limit']
    mapping=f'(({old}) OR ({new}))' if action=='close' else (new if action=='target' else old)
    closed=f"""NOT EXISTS(SELECT 1 FROM pg_catalog.pg_database
        WHERE datname IN {namespace} AND (datallowconn OR datconnlimit<>0))"""
    if action=='close':
        # The scoped policy is independently reviewed. A changed active
        # limit must not be overwritten silently. Recovery can see the
        # same canonical DB already closed after a durable interruption.
        policy='' if plan['format']==I['LEGACY'] else f"""IF NOT EXISTS(
        SELECT 1 FROM pg_catalog.pg_database WHERE datname='{active}'
          AND ((datallowconn AND datconnlimit={limit}) OR (NOT datallowconn AND datconnlimit=0)))
    THEN RAISE EXCEPTION 'Canonical connection policy changed'; END IF;
    """
        change=f"""{policy}EXECUTE 'ALTER DATABASE {a} CONNECTION LIMIT 0 ALLOW_CONNECTIONS false';
    IF EXISTS(SELECT 1 FROM pg_catalog.pg_database WHERE datname='{candidate}') THEN
        EXECUTE 'ALTER DATABASE {c} CONNECTION LIMIT 0 ALLOW_CONNECTIONS false';
    ELSE
        EXECUTE 'ALTER DATABASE {p} CONNECTION LIMIT 0 ALLOW_CONNECTIONS false';
    END IF;
    IF NOT COALESCE(({closed}),false) THEN
        RAISE EXCEPTION 'Generation connection closure differs'; END IF;"""
    else:
        # Never reopen the retained generation. Initial opening requires
        # both databases closed and drained. Replaying a completed open
        # does not evict already connected clients of the canonical DB.
        change=f"""PERFORM pg_catalog.pg_stat_clear_snapshot();
    IF EXISTS(SELECT 1 FROM pg_catalog.pg_database d WHERE d.datname IN {namespace}
         AND d.datname<>'{active}' AND
         (d.datallowconn OR d.datconnlimit<>0 OR EXISTS(
             SELECT 1 FROM pg_catalog.pg_stat_activity a WHERE a.datid=d.oid)))
       OR EXISTS(SELECT 1 FROM pg_catalog.pg_prepared_xacts WHERE database IN {namespace})
    THEN RAISE EXCEPTION 'Retained generation is not closed and drained'; END IF;
    IF EXISTS(SELECT 1 FROM pg_catalog.pg_database WHERE datname='{active}'
              AND datallowconn AND datconnlimit={limit}) THEN RETURN; END IF;
    IF NOT COALESCE(({closed}),false) OR EXISTS(
        SELECT 1 FROM pg_catalog.pg_stat_activity WHERE datid IN ({plan['source_oid']},{plan['candidate_oid']}))
    THEN RAISE EXCEPTION 'Canonical generation is not closed and drained'; END IF;
    EXECUTE 'ALTER DATABASE {a} CONNECTION LIMIT {limit} ALLOW_CONNECTIONS true';
    IF NOT EXISTS(SELECT 1 FROM pg_catalog.pg_database WHERE datname='{active}' AND datallowconn AND datconnlimit={limit})
    THEN RAISE EXCEPTION 'Canonical admission readback differs'; END IF;"""
    return f"""BEGIN;
SET LOCAL lock_timeout='5s'; SET LOCAL statement_timeout='30s'; SET LOCAL search_path TO pg_catalog,pg_temp;
SELECT pg_catalog.pg_advisory_xact_lock(483211,912003);
DO $cms_connection_gate$
BEGIN
    IF NOT COALESCE(({controller}),false) THEN
        RAISE EXCEPTION 'Wrong PostgreSQL qualification controller'; END IF;
    IF NOT COALESCE(({mapping}),false) THEN
        RAISE EXCEPTION 'Connection gate generation identity differs'; END IF;
    {change}
END
$cms_connection_gate$;
COMMIT;"""


def drain_sql(plan):
    controller,old,new=identity(plan)
    namespace=names(I['plan_scope'](plan))
    source,target=plan['source_oid'],plan['candidate_oid']
    # Each query is a new maintenance snapshot. Closing admission and
    # waiting for existing sessions are distinct operations: a timeout
    # must not undo the committed closure or terminate another backend.
    return f"""SELECT CASE
        WHEN NOT COALESCE(({controller}) AND (({old}) OR ({new})),false)
          OR EXISTS(SELECT 1 FROM pg_catalog.pg_database WHERE datname IN {namespace}
                    AND (datallowconn OR datconnlimit<>0)) THEN 'invalid'
        WHEN EXISTS(SELECT 1 FROM pg_catalog.pg_prepared_xacts WHERE database IN {namespace}) THEN 'prepared'
        ELSE (SELECT count(*)::text FROM pg_catalog.pg_stat_activity WHERE datid IN ({source},{target}))
        END"""


def ready_sql(plan,forward):
    need(type(forward) is bool,'Invalid canonical direction')
    controller,old,new=identity(plan)
    value=I['plan_scope'](plan);namespace=names(value)
    active=value['active'];limit=value['connection_limit']
    mapping=new if forward else old
    return f"""SELECT CASE WHEN COALESCE(({controller}) AND ({mapping}),false)
        AND EXISTS(SELECT 1 FROM pg_catalog.pg_database WHERE datname='{active}' AND datallowconn AND datconnlimit={limit})
        AND NOT EXISTS(SELECT 1 FROM pg_catalog.pg_database d WHERE datname IN {namespace} AND datname<>'{active}'
            AND (datallowconn OR datconnlimit<>0 OR EXISTS(SELECT 1 FROM pg_catalog.pg_stat_activity a WHERE a.datid=d.oid)))
        AND NOT EXISTS(SELECT 1 FROM pg_catalog.pg_prepared_xacts WHERE database IN {namespace})
        THEN 'ready' ELSE 'closed' END"""


def verified(job,j,opened,cluster,verify_native,migration_contract,enrolled_scope=None):
    need(callable(verify_native),'Independently pinned native evidence verifier required')
    plan=D['verified_generation'](job,j,opened,verify_native=verify_native,migration_contract=migration_contract,enrolled_scope=enrolled_scope)
    need(cluster==plan['cluster_id'],'Controller cluster differs from protected generation')
    return plan


def close_and_drain(job,j,execute,query,opened,*,cluster,verify_native,migration_contract=None,seconds=15,enrolled_scope=None):
    need(j['phase'] in ('switching','reverting') and callable(execute) and callable(query) and
         type(seconds) is int and 1<=seconds<=60,'Durable quiescence decision required')
    plan=verified(job,j,opened,cluster,verify_native,migration_contract,enrolled_scope)
    execute(admission_sql(plan,'close'))
    deadline=time.monotonic()+seconds
    while True:
        observed=query(drain_sql(plan))
        need(type(observed) is str and re.fullmatch(r'[0-9]+',observed),
             'Generation drain refused: foreign state or prepared transaction')
        if observed=='0':
            return True
        if time.monotonic()>=deadline:
            raise TimeoutError('Generation sessions still active; admission remains closed')
        time.sleep(0.05)


def open_canonical(job,j,execute,opened,*,cluster,verify_native,migration_contract=None,enrolled_scope=None):
    """Reopen only the generation selected by a durable host phase.

    The starting phase is a fenced, disposable probe, not permission to
    resume public writers. The host must verify its own service fence.
    """
    need(j['phase'] in ('starting','committed','restored') and callable(execute),
         'Durable canonical admission decision required')
    plan=verified(job,j,opened,cluster,verify_native,migration_contract,enrolled_scope)
    execute(admission_sql(plan,'source' if j['phase']=='restored' else 'target'))
    return True
