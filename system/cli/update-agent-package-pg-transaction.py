#!/usr/bin/env python3
"""Native PostgreSQL prepared-core transaction candidate.

Reuse the common protected lock, journal, site fence and filesystem
exchange. An independently admitted native host must supply a verified
prepared generation, exact package projection, maintenance connection
and fenced read-only health probe. No web admission or live LinuxHost
adapter is provided here. Recovery never reselects an offer or reruns DDL.
"""
from pathlib import Path
import os
import runpy
import stat

HERE=Path(__file__).resolve().parent
W=runpy.run_path(str(HERE/'update-agent-package-switch.py'))
G=runpy.run_path(str(HERE/'update-agent-package-pg-gate.py'))
D=G['D'];E,K,S,M,P,R,need=[W[n] for n in ('E','K','S','M','P','R','need')]
PHASES=('prepared','switching','checking','starting','committed','reverting','restored')
TERMINAL=('committed','restored')


def context(tx,j):
    need(type(j) is dict and j['format']=='skybridge.cms.core-transaction/1' and
         j['database_backend']=='postgresql' and j['mutating'] is True and j['phase'] in PHASES and
         E['node'](tx.site)==j['site_id'] and E['node'](tx.site.parent)==j['parent_id'] and
         E['node'](tx.state/'pending.json') is None and E['node'](tx.state/'agent-transition.json') is None,
         'Invalid protected PostgreSQL core transaction')
    host=tx.backend
    need(host is not None and D['database_backend'](host)=='postgresql' and
         getattr(host,'admit_postgresql_generation',lambda _:False)(j) is True,
         'Independent PostgreSQL host admission required')
    host.inspect()
    need(host.admit_unified() is True,'Unified host admission required')
    P['receipt']('core-full',j['source']);P['receipt']('core-full',j['target'])
    job,stage=tx.paths(j)
    for path,expected in ((job,j['job_id']),(stage,j['stage_id'])):
        st=path.lstat()
        need(E['node'](path)==expected and path.resolve(strict=True)==path and
             stat.S_ISDIR(st.st_mode) and st.st_uid==os.geteuid() and stat.S_IMODE(st.st_mode)==0o700,
             'Protected PostgreSQL transaction storage differs')
    need(type(j['roots']) is list and j['roots']==sorted(set(j['roots'])) and
         set(j['roots'])<=K['ROOT_FILES']|{'system','vid','templates'} and j['roots'] and
         type(j['entries']) is list and [row[0] for row in j['entries']]==j['roots'] and
         type(j['services']) is list and j['services'] and
         all(type(u) is str and u for u in j['services']),'Invalid prepared core exchange')
    for name,check in (('components',R['component_path']),('privileged',W['privileged_path'])):
        inv=j[name];need(type(inv) is dict and
             M['inventory']([inv[k] for k in sorted(inv)],check)==inv,'Invalid independent inventory')
    need(not set(j['components'])&set(j['privileged']),'Overlapping independent inventories')
    independent={**j['components'],**j['privileged']}
    retained={p:r for p,r in independent.items() if p.split('/')[0] in j['roots']}
    def path_check(path):
        if path not in independent:
            M['owned']({'family':'core-full','id':'core'},path)
        else:
            need(path in retained,'Foreign retained root')
    for name,receipt in (('before',j['source']),('after',j['target'])):
        inv=j[name]
        need(type(inv) is dict and M['inventory']([inv[k] for k in sorted(inv)],path_check)==inv and
             {p.split('/')[0] for p in inv}<=set(j['roots']) and
             all(inv.get(p)==r for p,r in retained.items()),'Foreign or missing retained inventory')
        core={p:r for p,r in inv.items() if p not in retained}
        need(M['inventory_digest'](core)==receipt['inventory_sha256'],'Prepared core receipt differs')
    need(set(j['roots'])=={p.split('/')[0] for name in ('before','after') for p in j[name]},
         'Incomplete exchange roots')
    options=host.postgresql_generation_context(j)
    scope_fields=('enrolled_scope',) if 'enrolled_scope' in options else ()
    P['shape'](options,('cluster','verify_native','migration_contract','execute','query',*scope_fields),
               'Invalid independent native host context')
    need(callable(options['execute']) and callable(options['query']),'Native maintenance controller unavailable')
    gate={k:options[k] for k in ('cluster','verify_native','migration_contract',*scope_fields)}
    plan=G['verified'](job,j,K['opened'],**gate)
    return job,stage,plan,options,gate


def check_code(tx,j,stage,forward):
    receipt=j['target'] if forward else j['source']
    installed=j['after'] if forward else j['before']
    retained=j['before'] if forward else j['after']
    W['verify_roots'](tx.site,tx.role,j['roots'],installed)
    W['verify_roots'](stage,tx.role,j['roots'],retained)
    K['verify_enrolled_core'](tx.site,tx.role,receipt,S['DEFAULT_BUDGET'])
    R['verify_components'](tx.site,tx.role,j['components'])
    for name,row in j['privileged'].items(): K['transfer'](tx.site,name,tx.role,row)


def fence(tx,j,*,required=True):
    path=tx.fence
    if E['node'](path) is None:
        need(not required,'Protected site fence missing')
        return False
    s=path.lstat()
    need(stat.S_ISREG(s.st_mode) and s.st_nlink==1 and s.st_uid==os.geteuid() and
         stat.S_IMODE(s.st_mode)==0o644 and C_decode(path)=={'job':j['id']},'Foreign maintenance fence')
    return True


def C_decode(path):
    return W['C']['decode'](path.read_bytes())


def guard(tx,j,unit,fpm):
    # This callback is not registered by the deployed SQLite host. Never
    # acquire the common lock here: systemd may call during a locked update.
    try:
        if j.get('phase') not in ('starting',*TERMINAL) or unit not in j['services']:
            return False
        held=fence(tx,j,required=j['phase']=='starting')
        if held and unit!=fpm: return False
        job,stage,plan,options,_=context(tx,j)
        return options['query'](G['ready_sql'](plan,j['phase']!='restored'))=='ready'
    except (OSError,ValueError,TypeError,KeyError,RuntimeError):
        return False


def close(job,j,options,gate):
    G['close_and_drain'](job,j,options['execute'],options['query'],K['opened'],**gate)


def exchange(tx,j,job,stage,options,gate,forward):
    fence(tx,j)
    # Both sides stay closed during filesystem and database exchange.
    E['switch'](tx.site,stage,j['entries'],forward)
    D['switch_generation'](job,j,forward,options['execute'],K['opened'],
        verify_native=gate['verify_native'],migration_contract=gate['migration_contract'],enrolled_scope=gate.get('enrolled_scope'))
    check_code(tx,j,stage,forward)


def probe(tx,j,job,options,gate,forward):
    fence(tx,j)
    G['open_canonical'](job,j,options['execute'],K['opened'],**gate)
    tx.backend.start_fpm()
    need(tx.backend.probe_postgresql_generation(tx.site,j,forward) is True,
         'Fenced native PostgreSQL health/state verification failed')


def finish_locked(tx,j):
    job,stage,plan,options,gate=context(tx,j)
    need(j['phase'] in TERMINAL,'Terminal PostgreSQL decision required')
    forward=j['phase']=='committed'
    check_code(tx,j,stage,forward)
    held=fence(tx,j,required=False)
    # If a crash occurred after public writers were resumed, do not fence
    # again or compare their legitimately changed rows to the old snapshot.
    if held:
        probe(tx,j,job,options,gate,forward)
    else:
        G['open_canonical'](job,j,options['execute'],K['opened'],**gate)
    receipt={'id':j['id'],'state':'accepted' if forward else 'rolled_back',
        'source':j['source'],'target':j['target'],'backup_sha256':j['backup_sha'],
        'stage_id':j['stage_id'],'site_id':j['site_id'],'database_backend':'postgresql',
        'database_checkpoint':j['database_checkpoint'],'database_generation':plan}
    if 'preparation_evidence_sha256' in j:
        for key in ('preparation_evidence_sha256','package_operation','offer_sha256','manifest_sha256'):
            receipt[key]=j[key]
    previous=job/'receipt.json'
    if E['node'](previous) is not None:
        # Same protected opener as all native checkpoint bytes.
        role={'uid':os.geteuid(),'gid':job.stat().st_gid}
        need(W['C']['decode'](K['metadata'](job,previous.name,role,16*2**20))==receipt,
             'Conflicting PostgreSQL terminal receipt')
    tx.backend.publish_core(j['target'] if forward else j['source'],j)
    if held:
        fence(tx,j)
        E['remove'](tx.fence)
    tx.backend.start_units(j['services'])
    if E['node'](previous) is None: E['atomic'](previous,receipt)
    E['remove'](tx.pending)
    return receipt


def apply_locked(tx,j):
    """Continue an independently prepared native core generation once.

    The caller already owns the common transaction lock; the host's
    preparation and current signed offer verification are separate gates.
    """
    job,stage,plan,options,gate=context(tx,j)
    need(j['phase']=='prepared','Prepared PostgreSQL operation required')
    try:
        tx.fence_site(j)
        tx.backend.stop_units(j['services']);tx.backend.idle(tx.site)
        check_code(tx,j,stage,False)
        need(tx.backend.revalidate_postgresql_prepared(j) is True,
             'Prepared native generation or selected offer changed')
        tx.save(j,'switching')
        close(job,j,options,gate)
        exchange(tx,j,job,stage,options,gate,True)
        tx.save(j,'checking')
        tx.save(j,'starting')
        probe(tx,j,job,options,gate,True)
        check_code(tx,j,stage,True)
        tx.save(j,'committed')
        return finish_locked(tx,j)
    except Exception:
        recover_locked(tx,j)
        raise


def recover_locked(tx,j):
    job,stage,plan,options,gate=context(tx,j)
    if j['phase'] in TERMINAL:
        return finish_locked(tx,j)
    # No catalogue revalidation or DDL replay during undo. The same
    # durable generation and inode pairs recover a partially switched site.
    tx.fence_site(j);tx.save(j,'reverting')
    tx.backend.stop_units(j['services']);tx.backend.idle(tx.site)
    close(job,j,options,gate)
    exchange(tx,j,job,stage,options,gate,False)
    tx.save(j,'restored')
    return finish_locked(tx,j)
