#!/usr/bin/env python3
"""Unified package transaction candidate; not imported by the active agent.

The enrolled host must implement the shared service guard, writer fence,
catalogue admission, isolated native runner and trusted receipt publication.
This coordinator never installs a guard or enrolls a host by itself.
"""
from contextlib import contextmanager
import fcntl
import os
from pathlib import Path
import runpy
import shutil
import stat
import uuid

W=runpy.run_path(str(Path(__file__).with_name('update-agent-package-switch.py')))
R,E,K,S,M,P,C,need=[W[n] for n in ('R','E','K','S','M','P','C','need')]
D=R['D'];N=R['N']
MODULE=runpy.run_path(str(Path(__file__).with_name('update-agent-package-module-switch.py')))
VENDOR=runpy.run_path(str(Path(__file__).with_name('update-agent-package-vendor-rehearsal.py')))
COMPOSITION=runpy.run_path(str(Path(__file__).with_name('update-agent-package-composition-rehearsal.py')))
FORMATS=('skybridge.cms.core-transaction/1','skybridge.cms.module-transaction/1',
         'skybridge.cms.vendor-transaction/1','skybridge.cms.block-transaction/1',
         'skybridge.cms.template-transaction/1')
COMPONENTS=dict(zip(FORMATS[1:],('module','vendor','block','template')))
FORMAT_BY_FAMILY={family:fmt for fmt,family in COMPONENTS.items()}
STRATEGIES={'module':MODULE,'vendor':VENDOR,'block':COMPOSITION,'template':COMPOSITION}
PENDING='package-pending.json'
PREPARATION_PENDING='package-preparation-active.json'
COMMAND_PENDING='package-command-active.json'
PHASES={'quiescing','backup','prepared','switching','migrating','checking','starting',
        'committed','reverting','restored'}


def protected_record(path):
    if not path.exists() and not path.is_symlink():
        return None
    s=path.lstat()
    need(stat.S_ISREG(s.st_mode) and s.st_nlink==1 and s.st_uid==os.geteuid() and
         stat.S_IMODE(s.st_mode)==0o600,'Invalid transaction state file')
    return C['decode'](path.read_bytes())


def fence_matches(path,ident):
    if not path.exists() and not path.is_symlink():
        return False
    s=path.lstat()
    need(stat.S_ISREG(s.st_mode) and s.st_nlink==1 and s.st_uid==os.geteuid() and
         stat.S_IMODE(s.st_mode)==0o644,'Unprotected maintenance fence')
    return C['decode'](path.read_bytes())=={'job':ident}


def package_guard(state,site,unit,fpm,*,postgresql=None):
    """Additional gate for the existing service guard (integration pending).

    The future dispatcher must route a unified journal exclusively here,
    reject simultaneous legacy/unified journals, and otherwise invoke the
    existing legacy guard. Any damaged or unfinished journal fails closed.
    """
    try:
        j=protected_record(Path(state)/PENDING)
        if j is None:
            return E['guard'](state,site,unit,fpm)
        if j.get('database_backend')=='postgresql':
            # Only an independently enrolled host may supply the native
            # guard. Legacy and current SQLite deployment stay fail closed.
            return callable(postgresql) and postgresql(j,unit,fpm) is True
        need(protected_record(Path(state)/'pending.json') is None and
             j['format'] in FORMATS and j.get('database_backend','sqlite')=='sqlite' and
             ('database_backend' in j)==('database_checkpoint' in j) and
             type(j['id']) is str and E['ID'].fullmatch(j['id']) and
             E['node'](Path(site))==j['site_id'],'Foreign or simultaneous journal')
        fence=Path(site)/'.cms-update-fence'
        if j['phase'] in ('committed','restored'):
            return E['node'](fence) is None or fence_matches(fence,j['id'])
        return j['phase']=='starting' and unit==fpm and fence_matches(fence,j['id'])
    except (OSError,ValueError,TypeError,KeyError):
        return False


class Transaction:
    """One protected core operation, with a durable undo decision.

    Host adapter is trusted deployment infrastructure, not archive content
    or a web-supplied callback. No production adapter is registered yet.
    A process interruption (BaseException) deliberately retains the journal;
    recover() can replay the old or committed direction idempotently.
    """
    def __init__(self,profile,backend):
        self.site=Path(profile['site']);self.state=S['private_root'](profile['state'],self.site)
        self.role=profile['roles']['code'];self.backend=backend
        self.pending=self.state/PENDING;self.fence=self.site/'.cms-update-fence'
        self.tag=E['hashlib'].sha256(os.fsencode(self.site)).hexdigest()[:24]

    @contextmanager
    def lock(self,*,preparation=False,command=None,observation=False):
        path=self.state/'agent.lock'
        fd=os.open(path,os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW|os.O_NONBLOCK,0o600)
        try:
            s=os.fstat(fd)
            need(stat.S_ISREG(s.st_mode) and s.st_uid==os.geteuid() and s.st_nlink==1 and
                 not s.st_mode&0o077,'Invalid common agent lock')
            fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
            need(E['node'](path)==[s.st_dev,s.st_ino],'Agent lock replaced')
            for n in ('pending.json','prune.json','request.json','agent-proposal'):
                need(E['node'](self.state/n) is None,'Legacy or privileged operation pending')
            if not preparation:
                need(E['node'](self.state/PREPARATION_PENDING) is None,'Preparation recovery required')
            queued=protected_record(self.state/COMMAND_PENDING)
            if queued is not None:
                need(observation or (type(command) is str and E['ID'].fullmatch(command) and
                     queued.get('id')==command),'Protected command owns transaction admission')
            else:
                need(command is None,'Missing protected command reservation')
            yield
        finally:
            os.close(fd)

    def paths(self,j):
        ident=j['id'];need(type(ident) is str and E['ID'].fullmatch(ident),'Invalid transaction identity')
        return (self.state/('package-job-'+ident),
                self.site.parent/('.cms-package-'+self.tag+'-'+ident))

    def save(self,j,phase):
        need(phase in PHASES,'Unknown transaction phase')
        j['phase']=phase
        E['atomic'](self.pending,j)

    def validate(self,j):
        need(j['format'] in FORMATS and j['phase'] in PHASES and
             type(j['mutating']) is bool and E['node'](self.site)==j['site_id'] and
             E['node'](self.site.parent)==j['parent_id'],'Transaction deployment differs')
        self.backend.inspect();need(self.backend.admit_unified() is True,'Unified host admission required')
        if j['format'] in COMPONENTS:
            family=COMPONENTS[j['format']]
            P['component_id'](family,j['component'])
            P['receipt']('core-full',j['core'])
            need(self.admit_component(family,j['effect']),'Component host admission required')
        job,stage=self.paths(j)
        for path,identity in ((job,j['job_id']),(stage,j['stage_id'])):
            s=path.lstat()
            need(E['node'](path)==identity and path.resolve(strict=True)==path and stat.S_ISDIR(s.st_mode)
                 and s.st_uid==os.geteuid() and stat.S_IMODE(s.st_mode)==0o700,
                 'Transaction storage identity differs')
        if j['mutating']:
            need(P['digest'](j['backup_sha']) and j['entries'] and j['before'] and j['after'],
                 'Incomplete undo journal')
        # Revalidate the actual private undo members before any recovery
        # switch or terminal replay. Production PostgreSQL is still closed.
        engine=D['database_backend'](self.backend)
        need(engine=='sqlite','PostgreSQL host recovery is not admitted')
        D['verify_checkpoint'](job,j,engine,K['opened'])
        return job,stage

    def fence_site(self,j):
        if E['node'](self.fence) is None:
            E['atomic'](self.fence,{'job':j['id']},0o644)
        else:
            need(fence_matches(self.fence,j['id']),'Foreign maintenance fence')

    def admit_component(self,family,effect):
        if family=='module':
            return effect in ('migration','configuration','files-only') and self.backend.admit_module() is True
        if family=='vendor':
            if effect=='configuration': return getattr(self.backend,'admit_vendor_configuration',lambda:False)() is True
            return effect=='files-only' and self.backend.admit_vendor() is True
        if family in ('block','template'):
            return effect=='files-only' and self.backend.admit_composition(family) is True
        return False

    def check_live(self,j,forward):
        if j['format'] in COMPONENTS:
            W['verify_roots'](self.site,self.role,j['roots'],j['after'] if forward else j['before'])
            K['verify_enrolled_core'](self.site,self.role,j['core'],S['DEFAULT_BUDGET'])
            R['verify_components'](self.site,self.role,j['components_after'] if forward else j['components'])
            for n,row in j['privileged'].items(): K['transfer'](self.site,n,self.role,row)
            self.backend.current(self.site,j['core']['schema'])
            return
        receipt=j['target'] if forward else j['source']
        inventory=j['after'] if forward else j['before']
        if inventory is not None:
            W['verify_roots'](self.site,self.role,j['roots'],inventory)
            expected=set(inventory)-set(j['components'])-set(j['privileged'])
            need(K['core_paths'](self.site,self.role)==expected,'Installed core projection differs')
        R['verify_components'](self.site,self.role,j['components'])
        self.backend.current(self.site,receipt['schema'])

    def same_database(self,job,expected):
        return D['same_sqlite'](self.backend,self.site,job,expected,E,K)

    def apply(self,stage_id,installed,der,openssl,component_rows,privileged_rows,runner,limits=None,
              *,preparation_id=None,evidence_sha256=None,admission=None,component_context=None,command=None):
        # Optional trusted coordinator binding. No request callback or history
        # can replace host admission, the signed stage or native rehearsal.
        need((preparation_id is None and evidence_sha256 is None and admission is None) or
             (type(preparation_id) is str and E['ID'].fullmatch(preparation_id) and
              P['digest'](evidence_sha256) and callable(admission)),'Invalid preparation binding')
        with self.lock(command=command):
            need(E['node'](self.pending) is None and E['node'](self.fence) is None,'Recovery required')
            self.backend.inspect();need(self.backend.admit_unified() is True,'Unified host admission required')
            engine=D['database_backend'](self.backend)
            need(engine=='sqlite','Native PostgreSQL application not qualified')
            need(self.backend.recover_host_workspaces() is True,'Host workspace recovery not confirmed')
            limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
            site=K['protected_site'](self.site,self.role)
            independent=M['inventory'](component_rows,R['component_path'])
            R['verify_components'](site,self.role,independent)
            # Verify the retained signed offer before touching service state.
            component=component_context is not None
            family=None
            if component:
                P['shape'](component_context,('family','core','components'),'Invalid component host context')
                family=component_context['family']
                need(preparation_id is not None and family in STRATEGIES,'Protected component context required')
                core=component_context['core'];components=component_context['components']
                P['receipt']('core-full',core)
                need(type(components) is dict,'Invalid enrolled component context')
            module=family=='module';vendor=family=='vendor';composition=family in ('block','template')
            _,_,offer,review,stage_receipt,_=K['reopen_stage'](self.state,stage_id,site,der,openssl,limits,
                families=(family,) if component else ('core-full','core-cumulative'))
            if component:
                need(self.admit_component(family,offer['database']['effect']) and
                     components.get((family,offer['id']))==installed,'Component admission or installed receipt differs')
            db_vendor=vendor and offer['database']['effect']=='configuration'
            offer_sha=stage_receipt['offer_sha256']
            def admit():
                need(self.backend.revalidate_package(stage_id,installed,offer_sha) is True,'Catalogue admission differs')
                if admission is not None:
                    need(admission(stage_id,installed,offer_sha) is True,'Prepared operation admission differs')
            admit()
            if component:
                strategy=STRATEGIES[family]
                roots,before,after,_,privileged,components_after=strategy['projection'](
                    site,self.role,offer,review,installed,core,component_rows,privileged_rows,limits)
            else:
                roots,before,after,_,privileged=W['projection'](offer,review,installed,component_rows,privileged_rows)
            W['verify_roots'](site,self.role,roots,before)
            ident=preparation_id or uuid.uuid4().hex;job,stage=self.paths({'id':ident})
            need(E['node'](job) is None and E['node'](stage) is None,'Application already attempted or recovery required')
            job.mkdir(mode=0o700)
            try:
                stage.mkdir(mode=0o700)
            except Exception:
                job.rmdir();raise
            j={'format':FORMAT_BY_FAMILY[family] if component else FORMATS[0],'id':ident,'site_id':E['node'](site),
               'parent_id':E['node'](site.parent),'job_id':E['node'](job),'stage_id':E['node'](stage),
               'source':installed,'target':offer['target'],'roots':roots,'before':before,'after':after,
               'components':independent,'privileged':privileged,'entries':[],'services':None,'backup_sha':None,
               'database_backend':engine,'database_checkpoint':None,
               'mutating':False,'package_operation':stage_id,'offer_sha256':offer_sha,
               'manifest_sha256':offer['artifact']['manifest_sha256'],'plan_id':None,'rehearsal':None}
            if component:
                j.update(component=offer['id'],core=core,effect=offer['database']['effect'],
                         components_after=components_after)
                if module: j['module_after_sha256']=None
                if db_vendor: j['vendor_after_sha256']=None
            if preparation_id is not None:
                j['preparation_evidence_sha256']=evidence_sha256
            try:
                j['services']=self.backend.active_units()
                # Persist the undo intent before a fence or service change.
                E['fsync_dir'](self.state);E['fsync_dir'](site.parent)
                self.save(j,'quiescing');self.fence_site(j)
                self.backend.stop_units(j['services']);self.backend.idle(site)
                admit()
                self.check_live(j,False)
                snapshot,checkpoint=D['capture_sqlite_checkpoint'](self.backend,self.state,site,job,j,limits,K,S)
                j['database_checkpoint']=checkpoint;j['backup_sha']=D['checkpoint_pin'](checkpoint)
                self.save(j,'backup')
                try:
                    if module:
                        work,receipt=MODULE['Q']['rehearsal'](self.state,stage_id,site,self.role,core,'sqlite',
                            components,component_rows,snapshot,der,openssl,runner,
                            expected_offer_sha256=offer_sha,limits=limits,transaction_job=job)
                    elif vendor:
                        work,receipt=VENDOR['rehearsal'](self.state,stage_id,site,self.role,core,'sqlite',
                            components,component_rows,snapshot,der,openssl,runner,
                            expected_offer_sha256=offer_sha,limits=limits,transaction_job=job)
                    elif composition:
                        work,receipt=COMPOSITION['rehearsal'](self.state,stage_id,site,self.role,core,'sqlite',
                            components,component_rows,snapshot,der,openssl,runner,
                            expected_offer_sha256=offer_sha,limits=limits)
                    else:
                        work,receipt=R['rehearsal'](self.state,stage_id,site,self.role,installed,'sqlite',
                                                    der,openssl,component_rows,snapshot,runner,limits)
                finally:
                    self.backend.close_rehearsal(runner)
                need(self.backend.recover_host_workspaces() is True,'Isolated host cleanup not confirmed')
                j['rehearsal']=work.name;j['plan_id']=receipt.get('plan_id')
                if module:
                    need(receipt['id']==j['component'] and receipt['core']==core and
                         receipt['effect']==j['effect'] and P['digest'](receipt['trial_database_sha256']) and
                         receipt['checks']['existing_data_preserved'] is True and
                         receipt['apply_authorized'] is False,'Module rehearsal contract differs')
                    j['module_after_sha256']=receipt['trial_database_sha256']
                    if j['effect']=='files-only':
                        need(j['module_after_sha256']==j['backup_sha'] and
                             E['node'](job/'module-after.sqlite3') is None,'Files-only module changes DB')
                    else:
                        self.module_image(job,j)
                if vendor:
                    VENDOR['check_transaction_receipt'](receipt,j)
                    if db_vendor:
                        j['vendor_after_sha256']=receipt['trial_database_sha256'];self.module_image(job,j)
                if composition:
                    need(receipt['family']==family and receipt['id']==j['component'] and receipt['core']==core and
                         receipt['effect']=='files-only' and receipt['trial_database_sha256']==j['backup_sha'] and
                         receipt['compatibility']['state']=='COMPOSITION_NATIVE_REVIEW_MATCHED' and
                         receipt['module_fragments_preserved'] is True and receipt['setup_applied'] is False and
                         receipt['activation_requested'] is False and receipt['apply_authorized'] is False,
                         'Composition rehearsal contract differs')
                if component:
                    expected_core=K['verify_enrolled_core'](site,self.role,core,limits)
                    expected={**expected_core,**j['components_after']}
                    need(receipt['candidate_inventory_sha256']==M['inventory_digest'](dict(sorted(expected.items()))),
                         'Component rehearsal target composition differs')
                expected_state=('ISOLATED_MODULE_REHEARSAL_PASSED' if module else
                                'ISOLATED_VENDOR_REHEARSAL_PASSED' if vendor else
                                'ISOLATED_COMPOSITION_REHEARSAL_PASSED' if composition else
                                'ISOLATED_NATIVE_REHEARSAL_PASSED')
                need(receipt['state']==expected_state and
                     receipt['snapshot_sha256']==j['backup_sha'] and receipt['target']==j['target'] and
                     receipt['source']==j['source'] and receipt['offer_sha256']==offer_sha and
                     receipt['manifest_sha256']==j['manifest_sha256'] and
                     receipt['component_inventory_sha256']==M['inventory_digest'](independent),
                     'Isolated rehearsal identity differs')
                total=sum(r['bytes'] for r in after.values())
                need(total<=limits['expanded_bytes'] and shutil.disk_usage(stage).free>=total+limits['reserve_bytes'],
                     'Switch staging storage budget exceeded')
                if component:
                    entries,old,new=W['materialize'](site,stage,self.role,work,review['target'],roots,before,after,independent,
                                                     preserve_retained_modes=True)
                else:
                    entries,old,new=W['prepare_switch'](site,stage,self.role,work,offer,review,installed,
                                                         component_rows,privileged_rows)
                need(old==before and new==after,'Switch projection changed')
                j['entries']=entries;self.save(j,'prepared')
                admit();self.check_live(j,False)
                D['verify_checkpoint'](job,j,engine,K['opened'])
                _,same=self.same_database(job,j['backup_sha'])
                need(same,'Database changed after isolated rehearsal')
                # A crash at any individual exchange can be reversed using
                # inode pairs. The durable decision must precede the first.
                j['mutating']=True;self.save(j,'switching')
                E['switch'](site,stage,entries,True)
                checkpoint=None;steps=receipt.get('core_steps',{})
                if module and j['effect']!='files-only':
                    self.save(j,'migrating')
                    image=self.module_image(job,j)
                    self.backend.install_module_snapshot(site,image,j['module_after_sha256'])
                elif db_vendor:
                    self.save(j,'migrating')
                    self.backend.install_vendor_snapshot(site,self.module_image(job,j),j['vendor_after_sha256'])
                elif steps:
                    self.save(j,'migrating')
                    result=self.backend.migrate_core(site,work,steps,installed['schema'],
                                                     j['target']['schema'],j['plan_id'],limits)
                    checkpoint=result.get('checkpoint')
                    need(result.get('status')=='UPDATED' and result.get('schema')==j['target']['schema']
                         and type(checkpoint) is str and D['CHECKPOINT'].fullmatch(checkpoint),
                         'Protected native migration failed')
                    verified=self.backend.cli(site,'verify',checkpoint)
                    need(verified.get('id')==checkpoint and verified.get('plan',{}).get('id')==j['plan_id']
                         and verified.get('database',{}).get('schema')==installed['schema'],
                         'Protected native checkpoint differs')
                self.save(j,'checking');self.check_live(j,True)
                self.save(j,'starting');self.backend.start_fpm();self.backend.probe(site,j['core'] if component else j['target'])
                check,same=self.same_database(job,j['backup_sha'])
                if db_vendor or module and j['effect']!='files-only':
                    MODULE['G']['equivalent_snapshot'](self.module_image(job,j),check,core['schema'],
                                                       limits['download_seconds'])
                elif steps:
                    D['compare_data'](job/'before.sqlite3',check,installed['schema'],j['target']['schema'],
                                      steps,checkpoint,j['plan_id'],limits['download_seconds'])
                else:
                    need(same,'Files-only transition changed the database')
                self.check_live(j,True)
                self.save(j,'committed');self.finish(j)
                return {'status':'ACCEPTED','operation':ident,'target':j['target']}
            except Exception:
                if self.pending.exists():
                    self.recover_locked()
                else:
                    shutil.rmtree(stage);shutil.rmtree(job)
                    E['fsync_dir'](self.state);E['fsync_dir'](site.parent)
                raise

    def module_image(self,job,j):
        family='vendor' if j['format']==FORMATS[2] else 'module'
        path=job/(family+'-after.sqlite3');D['no_sidecars'](path)
        with K['opened'](job,path.name,{'uid':os.geteuid(),'gid':job.stat().st_gid},True) as (f,s):
            need(s.st_size>0 and E['hashlib'].file_digest(f,'sha256').hexdigest()==j[family+'_after_sha256'],
                 'Verified component database image differs')
        return path

    def finish(self,j):
        job,stage=self.validate(j)
        need(self.backend.recover_host_workspaces() is True,'Host workspace recovery not confirmed')
        forward=j['phase']=='committed'
        need(forward or j['phase']=='restored','Not a terminal transaction')
        receipt={'id':j['id'],'state':'accepted' if forward else 'rolled_back',
                 'source':j['source'],'target':j['target'],'backup_sha256':j['backup_sha'],
                 'stage_id':j['stage_id'],'site_id':j['site_id']}
        if 'database_backend' in j:
            receipt.update(database_backend=j['database_backend'],database_checkpoint=j['database_checkpoint'])
        if 'preparation_evidence_sha256' in j:
            need(P['digest'](j['preparation_evidence_sha256']),'Invalid preparation evidence binding')
            receipt.update(preparation_evidence_sha256=j['preparation_evidence_sha256'],
                           package_operation=j['package_operation'],offer_sha256=j['offer_sha256'],
                           manifest_sha256=j['manifest_sha256'])
        if j['format'] in COMPONENTS:
            receipt.update(component=j['component'],core=j['core'],effect=j['effect'])
        previous=protected_record(job/'receipt.json')
        need(previous is None or previous==receipt,'Conflicting terminal transaction receipt')
        # Publication adapter must be idempotent and preserve independent
        # component receipts. Never replace the legacy baseline implicitly.
        if j['format']==FORMATS[1]:
            self.backend.publish_module(j['target'] if forward else j['source'],j)
        elif j['format']==FORMATS[2]:
            self.backend.publish_vendor(j['target'] if forward else j['source'],j)
        elif j['format'] in COMPONENTS:
            self.backend.publish_composition(COMPONENTS[j['format']],j['target'] if forward else j['source'],j)
        else:
            self.backend.publish_core(j['target'] if forward else j['source'],j)
        self.backend.start_fpm()
        if E['node'](self.fence) is not None:
            need(fence_matches(self.fence,j['id']),'Foreign maintenance fence')
            E['remove'](self.fence)
        self.backend.start_units(j['services'])
        if previous is None:
            E['atomic'](job/'receipt.json',receipt)
        # The rollback code roots and sealed recovery snapshot stay private
        # for independent retention. Only the duplicate input is removed.
        snap=self.state/('snapshot-'+j['id']+'.sqlite3')
        if E['node'](snap) is not None:
            E['remove'](snap)
        comparison=job/'comparison.sqlite3'
        if E['node'](comparison) is not None:
            s=comparison.lstat()
            need(stat.S_ISREG(s.st_mode) and s.st_nlink==1 and s.st_uid==os.geteuid(),
                 'Invalid private comparison snapshot')
            E['remove'](comparison)
        image=job/('vendor-after.sqlite3' if j['format']==FORMATS[2] else 'module-after.sqlite3')
        if j['format'] in FORMATS[1:3] and E['node'](image) is not None:
            s=image.lstat()
            need(stat.S_ISREG(s.st_mode) and s.st_nlink==1 and s.st_uid==os.geteuid() and
                 stat.S_IMODE(s.st_mode)==0o600,'Invalid module transaction image')
            E['remove'](image)
        E['remove'](self.pending)

    def apply_postgresql_prepared(self,*,command=None):
        with self.lock(command=command):
            pg=runpy.run_path(str(Path(__file__).with_name('update-agent-package-pg-transaction.py')))
            return pg['apply_locked'](self,protected_record(self.pending))

    def recover_locked(self):
        j=protected_record(self.pending)
        if j is None:
            return
        if j.get('database_backend')=='postgresql':
            pg=runpy.run_path(str(Path(__file__).with_name('update-agent-package-pg-transaction.py')))
            return pg['recover_locked'](self,j)
        job,stage=self.validate(j)
        if j['phase'] in ('committed','restored'):
            self.finish(j);return
        self.fence_site(j);self.save(j,'reverting')
        self.backend.stop_units(j['services'])
        need(self.backend.recover_host_workspaces() is True,'Host workspace recovery not confirmed')
        if j['mutating']:
            backup=job/'before.sqlite3'
            # validate() already checked the complete backend-bound checkpoint.
            E['switch'](self.site,stage,j['entries'],False)
            _,same=self.same_database(job,j['backup_sha'])
            if not same:
                self.backend.restore(self.site,backup,j['backup_sha'])
                restored,same=self.same_database(job,j['backup_sha'])
                if not same:
                    # SQLite backup may regenerate file header counters.
                    # Require exact logical schema, typed rows and integrity
                    # against the sealed original, never a weaker quick check.
                    schema=(j['core'] if j['format'] in COMPONENTS else j['source'])['schema']
                    MODULE['G']['equivalent_snapshot'](backup,restored,schema,
                                                       S['DEFAULT_BUDGET']['download_seconds'])
        self.check_live(j,False);self.save(j,'restored');self.finish(j)

    def recover(self,*,command=None):
        with self.lock(command=command):
            self.recover_locked()
