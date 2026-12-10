#!/usr/bin/env python3
"""Read-only, bounded public projection of the signed catalogue and history.

The host passes enrolled context and its own catalogue bytes/trust key.
This candidate does not read web-supplied paths, write a catalogue receipt,
enqueue an operation, or authorize application. The stable agent socket
is not changed; a future enrolled adapter exposes package-overview.
"""
from pathlib import Path
import runpy

A=runpy.run_path(str(Path(__file__).with_name('update-agent-package-application.py')))
T,K,S,M,P,E,need=[A[n] for n in ('T','K','S','M','P','E','need')]
O=A['A']
FORMAT='skybridge.cms.package-overview/1'
PAGE_SIZE=25


def page_number(value):
    need(P['number'](value),'Invalid overview page')
    return value


def page(rows,number):
    start=(page_number(number)-1)*PAGE_SIZE
    return {'page':number,'more':len(rows)>start+PAGE_SIZE,'rows':rows[start:start+PAGE_SIZE]}


def public_receipt(value):
    return None if value is None else {k:value[k] for k in ('version','build','schema')}


def common(family,ident,source,target,backend,effect):
    return {'family':family,'component':ident,'source':public_receipt(source),
            'target':public_receipt(target),'backend':backend,'database_effect':effect}


def catalogue_rows(prep,raw,signature,der,openssl,core,backend,components,*,include_pin=False):
    """Only the maximum exact compatible transition per family/component."""
    P['receipt']('core-full',core)
    need(backend in P['BACKENDS'] and type(components) is dict,'Invalid enrolled context')
    for key,receipt in components.items():
        need(type(key) is tuple and len(key)==2 and key[0] in P['COMPONENTS'],
             'Invalid enrolled component identity')
        P['component_id'](*key);P['receipt'](key[0],receipt)
    if raw is None:
        need(signature is None,'Missing catalogue bytes')
        return None,[]
    previous=prep.read(prep.state,O['CATALOG'])
    if previous is not None: prep.catalogue(previous)
    catalogue,entries=P['verify_catalog'](raw,signature,der,openssl,previous)
    grouped={}
    for entry in entries:
        offer=entry[0];grouped.setdefault((offer['family'],offer['id']),[]).append(entry)
    result=[]
    for (family,ident),offers in sorted(grouped.items()):
        source=core if P['logical_family'](family)=='core' else components.get((family,ident))
        selected=P['select_offer'](offers,family,ident,source,core,backend,components)
        if selected is None: continue
        offer=selected[0]
        row=common(family,ident,source,offer['target'],backend,offer['database']['effect'])
        if include_pin: row['offer_sha256']=M['sha'](selected[1])
        result.append(row)
    return catalogue['generation'],result


def history_rows(app,active,pending,*,include_pin=False):
    prep=app.preparation;records={}
    if E['node'](prep.history) is not None:
        prep.private(prep.history)
        for path in prep.history.iterdir():
            need(path.suffix=='.json' and O['ID'].fullmatch(path.stem),'Unexpected history entry')
            j=prep.read(prep.history,path.name)
            need(j is not None and prep.validate(j)['id']==path.stem and
                 j['phase'] in O['TERMINAL'],'Invalid terminal preparation history')
            records[j['id']]=j
    if active is not None:
        prep.validate(active)
        need(active['id'] not in records or records[active['id']]==active,'Conflicting active history')
        records[active['id']]=active
    need(active is None or pending is None,'Simultaneous protected operation journals')
    if pending is not None:
        need(type(pending) is dict and pending.get('format') in T['FORMATS'] and
             pending.get('phase') in T['PHASES'] and pending.get('site_id')==E['node'](prep.site) and
             type(pending.get('id')) is str and O['ID'].fullmatch(pending['id']),
             'Invalid protected application journal')
        if 'preparation_evidence_sha256' in pending:
            need(pending['id'] in records and records[pending['id']]['phase']=='prepared' and
                 app.bound(records[pending['id']],pending),'Application history binding differs')
    result=[]
    for j in sorted(records.values(),key=lambda x:(x['created_ns'],x['id']),reverse=True):
        state=j['phase']
        if active is not None and active['id']==j['id']:
            state='recovery_required'
        elif state=='prepared':
            applied=app.status_locked(j,pending)['state']
            state='prepared' if applied=='not_started' else applied
        row=common(j['family'],j['component'],j['source'],j['target'],j['backend'],j['database_effect'])
        row.update(operation=j['id'],state=state,created_at=j['created_ns']//1_000_000_000)
        if include_pin: row['offer_sha256']=j['offer_sha256']
        result.append(row)
    return result


def overview(profile,core,backend,components,raw=None,signature=None,der=None,openssl=None,
             *,catalogue_page=1,history_page=1):
    """Bounded response; all history remains accessible via pages.

    Lock contention returns only a busy state, never stale authorization.
    After interruption, a remaining journal reports recovery required.
    Invalid signed metadata or corrupt private history fails closed.
    """
    page_number(catalogue_page);page_number(history_page)
    app=A['CoreApplication'](profile,None);prep=app.preparation
    def result(state,generation=None,catalogue=None,history=None):
        return {'format':FORMAT,'state':state,'catalogue_generation':generation,
                'catalogue':page(catalogue or [],catalogue_page),
                'history':page(history or [],history_page),'apply_authorized':False}
    try:
        with app.tx.lock(preparation=True,observation=True):
            K['protected_site'](prep.site,prep.role)
            if E['node'](prep.state/T['COMMAND_PENDING']) is not None: return result('busy')
            active=prep.read(prep.state,O['ACTIVE'])
            pending=T['protected_record'](app.tx.pending)
            history=history_rows(app,active,pending)
            generation,catalogue=catalogue_rows(prep,raw,signature,der,openssl,core,backend,components)
            recovery=active is not None or pending is not None or E['node'](app.tx.fence) is not None
            if any(row['state']=='recovery_required' for row in history): recovery=True
            return result('recovery_required' if recovery else 'ready',generation,catalogue,history)
    except BlockingIOError:
        return result('busy')
