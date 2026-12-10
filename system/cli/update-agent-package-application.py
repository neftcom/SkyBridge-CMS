#!/usr/bin/env python3
"""UPDATE-WEB-07: explicit protected core application of a prepared operation.

Only the trusted host supplies the enrolled backend, signed current catalogue,
installed receipts and isolated runner. No web route or automatic apply.
The existing core transaction remains the only writer and recovery authority.
"""
from pathlib import Path
import runpy

A=runpy.run_path(str(Path(__file__).with_name('update-agent-package-operation.py')))
T,D,K,S,M,P,E,need=[A[n] for n in ('T','D','K','S','M','P','E','need')]


class CoreApplication:
    families=('core-full','core-cumulative')
    work_prefix='core-review-'
    native_receipt='native-inputs.json'

    def __init__(self,profile,host):
        self.preparation=A['Preparation'](profile)
        self.tx=T['Transaction'](profile,host)
        self.state=self.tx.state;self.site=self.tx.site

    def record(self,operation):
        need(type(operation) is str and A['ID'].fullmatch(operation),'Invalid prepared operation identity')
        j=self.preparation.read(self.preparation.history,operation+'.json')
        need(j is not None,'No durable prepared operation')
        self.preparation.validate(j)
        need(j['id']==operation and j['phase']=='prepared' and j['family'] in self.families
             and j['backend']=='sqlite' and j['work'].startswith(self.work_prefix),
             'Prepared native operation required')
        return j

    def bound(self,record,j):
        family=record['family']
        fmt=T['FORMAT_BY_FAMILY'].get(family,T['FORMATS'][0])
        return (('format' not in j or j['format']==fmt) and
                j.get('database_backend','sqlite')==record['backend'] and
                (family not in T['FORMAT_BY_FAMILY'] or
                 (j.get('component')==record['component'] and j.get('effect')==record['database_effect'])) and
                j['id']==record['id'] and j['site_id']==record['site_id'] and
                j['source']==record['source'] and j['target']==record['target'] and
                j['package_operation']==record['stage'] and j['offer_sha256']==record['offer_sha256'] and
                j['manifest_sha256']==record['manifest_sha256'] and
                j['preparation_evidence_sha256']==record['evidence_sha256'])

    def status(self,operation):
        """Protected status; never describe an unfinished transaction as applied."""
        with self.tx.lock(observation=True):
            j=self.record(operation)
            return self.status_locked(j,T['protected_record'](self.tx.pending))

    def status_locked(self,j,active):
        """Read a validated record while the caller owns the common lock."""
        self.preparation.validate(j)
        need(j['phase']=='prepared','Prepared history required')
        job,stage=self.tx.paths(j)
        phase='not_started'
        if active is not None and active.get('id')==j['id']:
            need(self.bound(j,active) and active['phase'] in T['PHASES'],
                 'Application journal differs from prepared operation')
            phase='recovery_required'
        elif E['node'](job) is not None:
            self.preparation.private(job)
            receipt=T['protected_record'](job/'receipt.json')
            if receipt is None:
                phase='recovery_required'
            else:
                need(self.bound(j,receipt) and receipt['state'] in ('accepted','rolled_back') and
                     receipt['stage_id']==E['node'](stage),'Application receipt differs')
                phase=receipt['state']
        elif E['node'](stage) is not None:
            phase='recovery_required'
        return {'id':j['id'],'family':j['family'],'component':j['component'],
                'source':j['source'],'target':j['target'],'database_effect':j['database_effect'],
                'state':phase,'apply_authorized':False}

    def apply(self,operation,raw,signature,der,openssl,core,backend,components,
              component_rows,privileged_rows,runner,limits=None,*,command=None):
        """One explicit host request, revalidated under the transaction lock.

        History only binds the identity, not permission to execute its bytes.
        The native transaction reconstructs a fresh candidate from the signed
        stage, fences writers, makes a coherent snapshot and rehearses it.
        No retry after an attempted operation; prepare again explicitly.
        """
        need(backend=='sqlite' and backend==T['D']['database_backend'](self.tx.backend) and
             type(components) is dict,'Native PostgreSQL application not qualified')
        P['receipt']('core-full',core)
        # Read the immutable terminal preparation record. Repeat all checks
        # under the transaction lock before any writer is fenced or stopped.
        with self.tx.lock(command=command):
            j=self.record(operation)
        component=j['family'] in T['FORMAT_BY_FAMILY']
        source=components.get((j['family'],j['component'])) if component else core
        need(j['source']==source,'Enrolled component differs from prepared source')

        def admit(stage,source,offer_sha):
            need(self.record(operation)==j and stage==j['stage'] and
                 source==j['source'] and offer_sha==j['offer_sha256'],'Preparation history changed')
            previous=self.preparation.read(self.state,A['CATALOG'])
            need(previous is not None,'Missing accepted catalogue receipt')
            self.preparation.catalogue(previous)
            P['verify_catalog'](raw,signature,der,openssl,j['catalogue'])
            catalogue,entries=P['verify_catalog'](raw,signature,der,openssl,previous)
            self.preparation.catalogue(catalogue)
            E['atomic'](self.state/A['CATALOG'],catalogue)
            selected=P['select_offer'](entries,j['family'],j['component'],source,core,backend,components)
            need(selected is not None,'No compatible offer in current catalogue')
            offer,message,_=selected
            need(M['sha'](message)==offer_sha and offer['target']==j['target'] and
                 offer['artifact']['manifest_sha256']==j['manifest_sha256'] and
                 offer['database']['effect']==j['database_effect'],'Prepared offer is no longer selected')
            work=self.state/j['work']
            native=self.preparation.read(work,self.native_receipt)
            if component: need(native['core']==core,'Prepared component core differs')
            evidence=D['describe'](work,native,offer,source,backend,stage,offer_sha)
            need(M['sha'](M['canonical'](evidence))==j['evidence_sha256'],
                 'Prepared evidence digest differs')
            return True

        return self.tx.apply(j['stage'],source,der,openssl,component_rows,privileged_rows,runner,limits,
                             preparation_id=operation,evidence_sha256=j['evidence_sha256'],admission=admit,
                             component_context={'family':j['family'],'core':core,'components':components} if component else None,
                             command=command)

    def recover(self,*,command=None):
        # Recovery follows the existing durable commit/undo decision, not a
        # current catalogue selection. Never re-run apply from history.
        self.tx.recover(command=command)



class ModuleApplication(CoreApplication):
    """Same preparation identity, catalogue admission, journal and recovery."""
    families=('module',)
    work_prefix='module-review-'
    native_receipt='module-review.json'



class VendorApplication(CoreApplication):
    """Registered generic vendor; files-only, no execution/activation grant."""
    families=('vendor',)
    work_prefix='vendor-review-'
    native_receipt='vendor-review.json'



class CompositionApplication(CoreApplication):
    """Registered template/block code-only application, never apply setup."""
    families=('block','template')
    work_prefix='composition-review-'
    native_receipt='composition-review.json'
