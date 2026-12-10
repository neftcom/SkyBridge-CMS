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
    def __init__(self,profile,host):
        self.preparation=A['Preparation'](profile)
        self.tx=T['Transaction'](profile,host)
        self.state=self.tx.state;self.site=self.tx.site

    def record(self,operation):
        need(type(operation) is str and A['ID'].fullmatch(operation),'Invalid prepared operation identity')
        j=self.preparation.read(self.preparation.history,operation+'.json')
        need(j is not None,'No durable prepared operation')
        self.preparation.validate(j)
        need(j['id']==operation and j['phase']=='prepared' and j['family'] in ('core-full','core-cumulative')
             and j['backend']=='sqlite' and j['work'].startswith('core-review-'),
             'Prepared native core operation required')
        return j

    def bound(self,record,j):
        return (j['id']==record['id'] and j['site_id']==record['site_id'] and
                j['source']==record['source'] and j['target']==record['target'] and
                j['package_operation']==record['stage'] and j['offer_sha256']==record['offer_sha256'] and
                j['manifest_sha256']==record['manifest_sha256'] and
                j['preparation_evidence_sha256']==record['evidence_sha256'])

    def status(self,operation):
        """Protected status; never describe an unfinished transaction as applied."""
        with self.tx.lock():
            j=self.record(operation)
            job,stage=self.tx.paths(j)
            active=T['protected_record'](self.tx.pending)
            phase='not_started'
            if active is not None and active.get('id')==operation:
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
            return {'id':operation,'family':j['family'],'component':j['component'],
                    'source':j['source'],'target':j['target'],'database_effect':j['database_effect'],
                    'state':phase,'apply_authorized':False}

    def apply(self,operation,raw,signature,der,openssl,core,backend,components,
              component_rows,privileged_rows,runner,limits=None):
        """One explicit host request, revalidated under the transaction lock.

        History only binds the identity, not permission to execute its bytes.
        The native transaction reconstructs a fresh candidate from the signed
        stage, fences writers, makes a coherent snapshot and rehearses it.
        No retry after an attempted operation; prepare again explicitly.
        """
        need(backend=='sqlite' and type(components) is dict,'Native PostgreSQL application not qualified')
        P['receipt']('core-full',core)
        # Read the immutable terminal preparation record. Repeat all checks
        # under the transaction lock before any writer is fenced or stopped.
        with self.tx.lock():
            j=self.record(operation)
        need(j['source']==core,'Enrolled core differs from prepared source')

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
            selected=P['select_offer'](entries,j['family'],'core',core,core,backend,components)
            need(selected is not None,'No compatible core offer in current catalogue')
            offer,message,_=selected
            need(M['sha'](message)==offer_sha and offer['target']==j['target'] and
                 offer['artifact']['manifest_sha256']==j['manifest_sha256'] and
                 offer['database']['effect']==j['database_effect'],'Prepared core offer is no longer selected')
            work=self.state/j['work']
            native=self.preparation.read(work,'native-inputs.json')
            evidence=D['describe'](work,native,offer,source,backend,stage,offer_sha)
            need(M['sha'](M['canonical'](evidence))==j['evidence_sha256'],
                 'Prepared evidence digest differs')
            return True

        return self.tx.apply(j['stage'],core,der,openssl,component_rows,privileged_rows,runner,limits,
                             preparation_id=operation,evidence_sha256=j['evidence_sha256'],admission=admit)

    def recover(self):
        # Recovery follows the existing durable commit/undo decision, not a
        # current catalogue selection. Never re-run apply from history.
        self.tx.recover()
