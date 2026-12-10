#!/usr/bin/env python3
"""UPDATE-WEB-07: protected signed catalogue -> durable preparation history.

This is a candidate host-side coordinator, not a web or privileged apply API.
Installed receipts, release trust and code identity come from enrollment.
The legacy agent and its service guard are not upgraded by this library.
"""
from pathlib import Path
import os
import re
import runpy
import time
import uuid

HERE=Path(__file__).resolve().parent
T=runpy.run_path(str(HERE/'update-agent-package-transaction.py'))
D=runpy.run_path(str(HERE/'update-agent-package-dispatch.py'))
K,S,M,P,C,E,need=[T[n] for n in ('K','S','M','P','C','E','need')]
ACTIVE=T['PREPARATION_PENDING']
CATALOG='package-catalog-receipt.json'
HISTORY='package-preparation-history'
FORMAT='skybridge.cms.preparation-operation/1'
TERMINAL=('prepared','failed','interrupted')
PHASES=('downloading','preparing',*TERMINAL)
ID=re.compile(r'[a-f0-9]{32}')
WORK=re.compile(r'(core|module|vendor|composition)-review-[a-z0-9_]{8}')
FIELDS=('format','id','site_id','state_id','phase','family','component','source','target',
        'backend','database_effect','catalogue','offer_sha256','manifest_sha256','stage',
        'work','evidence_sha256','created_ns','updated_ns','reason','apply_authorized')


class Preparation:
    """Share the existing transaction lock; never touch a live transaction."""
    def __init__(self,profile):
        self.transaction=T['Transaction'](profile,None)
        self.state=self.transaction.state;self.site=self.transaction.site
        self.role=self.transaction.role
        self.active=self.state/ACTIVE;self.history=self.state/HISTORY

    def idle(self):
        need(E['node'](self.transaction.pending) is None and
             E['node'](self.transaction.fence) is None,'Live transaction recovery required')
        K['protected_site'](self.site,self.role)

    def private(self,folder):
        role={'uid':os.geteuid(),'gid':self.state.stat().st_gid}
        with K['directory'](folder,[],role,True):
            pass
        return role

    def read(self,folder,name):
        if E['node'](folder/name) is None:
            return None
        return C['decode'](K['metadata'](folder,name,self.private(folder),65536))

    def catalogue(self,row):
        P['shape'](row,('generation','sha256'),'Invalid enrolled catalogue receipt')
        need(C['integer'](row['generation']) and P['digest'](row['sha256']),
             'Invalid enrolled catalogue receipt')
        return row

    def validate(self,j):
        P['shape'](j,FIELDS,'Invalid preparation history fields')
        need(j['format']==FORMAT and type(j['id']) is str and ID.fullmatch(j['id']) and
             j['site_id']==E['node'](self.site) and j['state_id']==E['node'](self.state) and
             j['phase'] in PHASES and j['apply_authorized'] is False,
             'Invalid preparation identity or authority')
        family=j['family'];P['component_id'](family,j['component'])
        P['receipt'](family,j['target'])
        if j['source'] is not None:
            P['receipt'](family,j['source'])
        else:
            need(not family.startswith('core-'),'Missing core source')
        self.catalogue(j['catalogue'])
        need(j['backend'] in P['BACKENDS'] and
             j['database_effect'] in ('files-only','migration','configuration') and
             P['digest'](j['offer_sha256']) and P['digest'](j['manifest_sha256']) and
             C['integer'](j['created_ns']) and C['integer'](j['updated_ns']),
             'Invalid preparation metadata')
        need(j['stage'] is None or (type(j['stage']) is str and K['STAGE_ID'].fullmatch(j['stage'])),
             'Invalid preparation stage')
        phase=j['phase']
        if phase=='prepared':
            need(j['stage'] is not None and type(j['work']) is str and WORK.fullmatch(j['work']) and
                 P['digest'](j['evidence_sha256']) and j['reason']=='','Invalid prepared evidence')
        else:
            need(j['work'] is None and j['evidence_sha256'] is None and
                 j['reason']=={'downloading':'','preparing':'','failed':'preparation_failed',
                               'interrupted':'preparation_interrupted'}[phase],
                 'Invalid unfinished preparation')
            need(phase!='downloading' or j['stage'] is None,'Premature stage receipt')
            need(phase!='preparing' or j['stage'] is not None,'Missing stage receipt')
        return j

    def save(self,j,phase,**fields):
        record={**j,**fields,'phase':phase,'updated_ns':time.time_ns()}
        self.validate(record)
        E['atomic'](self.active,record)
        return record

    def archive(self,j):
        self.validate(j);need(j['phase'] in TERMINAL,'Preparation is not terminal')
        if E['node'](self.history) is None:
            self.history.mkdir(mode=0o700);E['fsync_dir'](self.state)
        self.private(self.history)
        name=j['id']+'.json';old=self.read(self.history,name)
        if old is None:
            E['atomic'](self.history/name,j)
        else:
            need(self.validate(old)==j,'Conflicting terminal preparation history')
        # History is durable before active removal. Recovery may repeat this.
        E['remove'](self.active)
        return j

    def recover(self,*,command=None):
        """Close interrupted preparation without reusing/deleting unknown work."""
        with self.transaction.lock(preparation=True,command=command):
            self.idle()
            j=self.read(self.state,ACTIVE)
            if j is None:
                return None
            self.validate(j)
            if j['phase'] not in TERMINAL:
                j=self.save(j,'interrupted',reason='preparation_interrupted')
            return self.archive(j)

    def status(self,operation=None):
        """Protected exact operation lookup; no native details or paths leaked."""
        with self.transaction.lock(preparation=True,observation=True):
            if operation is None:
                j=self.read(self.state,ACTIVE)
            else:
                need(type(operation) is str and ID.fullmatch(operation),'Invalid operation identity')
                j=self.read(self.state,ACTIVE)
                if j is None or self.validate(j)['id']!=operation:
                    j=None if E['node'](self.history) is None else self.read(self.history,operation+'.json')
            if j is None:
                return None
            self.validate(j)
            need(operation is None or j['id']==operation,'History identity differs')
            return j

    def prepare(self,raw,signature,der,openssl,core,backend,components,component_rows,
                family,ident,expected_offer_sha256,limits=None,*,open_stream=None,command=None):
        """Verify and remember catalogue, pin latest compatible offer, then prepare.

        The requested family/id and expected offer digest may eventually come
        from an authenticated UI. They never supply a URL or installed state.
        The monotonic catalogue receipt is durable even when staging fails.
        open_stream is an internal fixture injection only.
        """
        with self.transaction.lock(preparation=True,command=command):
            self.idle()
            need(self.read(self.state,ACTIVE) is None,'Preparation recovery required')
            P['component_id'](family,ident)
            need(P['digest'](expected_offer_sha256),'Missing selected offer digest')
            need(backend in P['BACKENDS'] and type(components) is dict,'Invalid enrolled site context')
            P['receipt']('core-full',core)
            previous=self.read(self.state,CATALOG)
            if previous is not None:
                self.catalogue(previous)
            catalogue,entries=P['verify_catalog'](raw,signature,der,openssl,previous)
            self.catalogue(catalogue);E['atomic'](self.state/CATALOG,catalogue)
            installed=core if P['logical_family'](family)=='core' else components.get((family,ident))
            selected=P['select_offer'](entries,family,ident,installed,core,backend,components)
            need(selected is not None,'No compatible package in verified catalogue')
            offer,message,sig=selected
            need(M['sha'](message)==expected_offer_sha256,'Selected offer is stale or differs')
            if family in ('core-full','core-cumulative','module'):
                need(backend=='sqlite','Native PostgreSQL preparation not qualified')
            ident_op=uuid.uuid4().hex if command is None else command
            need(ID.fullmatch(ident_op) and E['node'](self.history/(ident_op+'.json')) is None,
                 'Preparation identity already used')
            now=time.time_ns()
            j={'format':FORMAT,'id':ident_op,'site_id':E['node'](self.site),
               'state_id':E['node'](self.state),'family':family,'component':ident,
               'source':installed,'target':offer['target'],'backend':backend,
               'database_effect':offer['database']['effect'],'catalogue':catalogue,
               'offer_sha256':expected_offer_sha256,'manifest_sha256':offer['artifact']['manifest_sha256'],
               'stage':None,'work':None,'evidence_sha256':None,'created_ns':now,
               'reason':'','apply_authorized':False}
            j=self.save(j,'downloading')
            try:
                stage,receipt=S['prepare'](message,sig,der,openssl,self.state,self.site,limits,
                                           open_stream=open_stream)
                need(receipt['offer_sha256']==expected_offer_sha256,'Stage offer differs')
                j=self.save(j,'preparing',stage=stage.name)
                work,evidence=D['prepare'](self.state,stage.name,self.site,self.role,core,backend,
                    components,component_rows,der,openssl,expected_offer_sha256=expected_offer_sha256,
                    limits=limits)
                need(evidence['apply_authorized'] is False and evidence['operation']==work.name and
                     evidence['package_operation']==stage.name and evidence['offer_sha256']==expected_offer_sha256,
                     'Preparation evidence differs')
                digest=M['sha'](M['canonical'](evidence))
            except Exception:
                j=self.save(j,'failed',reason='preparation_failed')
                self.archive(j)
                raise
            # A crash while publishing the terminal record is recoverable
            # independently; never downgrade a durable prepared record.
            j=self.save(j,'prepared',work=work.name,evidence_sha256=digest)
            return self.archive(j),evidence
