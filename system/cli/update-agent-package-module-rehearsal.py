#!/usr/bin/env python3
"""UPDATE-WEB-07: isolated module attach and preservation rehearsal.

A trusted host must hold the shared lock and writer fence and supply a
coherent sealed snapshot and a runner isolated from the installed site.
The native host runner uses a separate writable disposable site mount.
No live attach, registration, activation or service admission is granted.
"""
import hashlib
import os
from pathlib import Path
import runpy
import shutil
import tempfile
import uuid

HERE=Path(__file__).resolve().parent
R=runpy.run_path(str(HERE/'update-agent-package-rehearsal.py'))
A=runpy.run_path(str(HERE/'update-agent-package-module.py'))
G=runpy.run_path(str(HERE/'update-agent-package-module-data.py'))
D=runpy.run_path(str(HERE/'update-agent-package-dispatch.py'))
K,S,M,P,C,need=[A[n] for n in ('K','S','M','P','C','need')]
DB=R['DB']
FORMAT='skybridge.cms.module-rehearsal/1'


def verify_code(site,role,expected,*,private=True):
    """Exact disposable code inventory including module-owned theme fragments."""
    dirs=set()
    found=set(K['walk'](site,[],role,private,lambda name:name=='data',dirs))
    wanted={p.as_posix() for name in expected for p in Path(name).parents if str(p)!='.'}
    need(found==set(expected) and dirs==wanted|{'modules','templates'},
         'Isolated module composition differs')
    for name,row in expected.items():
        K['transfer'](site,name,role,row,private=private)


def projection(offer,review,source,core,independent):
    match=[t for t in review['transitions'] if t['source']==source]
    need(len(match)==1,'Exact module rehearsal baseline required')
    before,after=match[0]['before'],review['target']
    ident=offer['id']
    for name in set(before)|set(after):
        A['module_member'](ident,name)
    need(not set(core)&set(independent) and all(independent.get(n)==row for n,row in before.items()),
         'Module source absent from enrolled composition')
    retained={n:r for n,r in independent.items() if n not in before}
    need(not set(after)&(set(core)|set(retained)),'Overlapping module target ownership')
    baseline={**core,**independent};candidate={**core,**retained,**after}
    for inv in (baseline,candidate): M['collision_check'](inv)
    return before,after,baseline,candidate


def files_only_contract(site,role,work,private,ident,before,after,limits):
    """Conservative code patch: all DB material and behavioral declarations
    remain identical. Only version, display text and owned file lists vary.
    New capabilities or schema contracts use a separate reviewed lifecycle.
    """
    need(before and {n:r for n,r in before.items() if M['db_material'](n)}==
         {n:r for n,r in after.items() if M['db_material'](n)},
         'Files-only module changes database material')
    path='modules/'+ident+'/module.json'
    a=C['decode'](K['transfer'](site,path,role,before[path],limit=limits['manifest_bytes']))
    b=C['decode'](K['transfer'](work/'target',path,private,after[path],private=True,
                                limit=limits['manifest_bytes']))
    metadata={'version','title','description','package_files','template_files'}
    need({k:v for k,v in a.items() if k not in metadata}==
         {k:v for k,v in b.items() if k not in metadata},
         'Files-only module changes lifecycle declarations')


def replace_trial_module(trial,work,private,e,after):
    """Switch only verified owned roots on the disposable code copy."""
    for name in e['old_roots']:
        path=trial/name
        shutil.rmtree(path)
        if name.startswith('templates/') and not list(path.parent.iterdir()):
            path.parent.rmdir()
    for name,row in after.items():
        K['transfer'](work/'target',name,private,row,private=True,dest=trial/name,dest_root=trial)


def rehearsal(root,stage_id,site,role,core,backend,components,component_rows,
              snapshot,der,openssl,runner,*,expected_offer_sha256,limits=None,transaction_job=None):
    """Run the actual native review/attach through a trusted disposable runner.

    Runner signature: runner(trial, action, native_zip, archive_sha256).
    Only review, pending, apply are requested; the runner must map those to
    fixed native CLI operations, with the exact archive pin and --offline.
    No shell, host path or environment is supplied by the release.
    The runner must prove termination before returning or raising. A host
    unable to prove termination must retain its independent sandbox for
    recovery, never expose these protected inputs to a still-running task.

    SQL, records and stateless attach use the existing native lifecycle.
    A strictly files-only package never invokes native attach. An optional
    protected transaction job may receive only the verified sealed DB image,
    after all checks; standalone rehearsal retains no database copies.
    """
    need(backend=='sqlite' and callable(runner),'Qualified SQLite module runner required')
    limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    site=K['protected_site'](site,role);root=S['private_root'](root,site)
    owner={'uid':os.geteuid(),'gid':root.stat().st_gid}
    M['file_entry'](snapshot,lambda p:need(R['SNAPSHOT'].fullmatch(p),'Invalid snapshot identity'))
    need(snapshot['bytes']>0,'Empty module snapshot')
    R['D']['no_sidecars'](root/snapshot['path'])
    K['transfer'](root,snapshot['path'],owner,snapshot,private=True)
    _,_,offer,review,staged,_=K['reopen_stage'](
        root,stage_id,site,der,openssl,limits,families=('module',))
    need(staged['offer_sha256']==expected_offer_sha256,'Module rehearsal offer differs')
    source=components.get(('module',offer['id']))
    core_rows=K['verify_enrolled_core'](site,role,core,limits)
    independent=M['inventory'](component_rows,R['component_path'])
    R['verify_components'](site,role,independent)
    before,after,baseline,candidate=projection(offer,review,source,core_rows,independent)
    work,common=D['prepare'](root,stage_id,site,role,core,backend,components,component_rows,
        der,openssl,expected_offer_sha256=expected_offer_sha256,limits=limits)
    private={'uid':os.geteuid(),'gid':work.stat().st_gid}
    e=common['native'];ident=e['id']
    try:
        need(e['effect'] in ('migration','configuration','files-only') and e['storage'] in ('sql','records','none'),
             'Module effect or storage not qualified')
        records_sql=None
        if e['storage']=='records':
            path='system/core/module-store.sql'
            records_sql=K['transfer'](site,path,role,core_rows[path],limit=limits['manifest_bytes'])
        base_digest=G['base_digest'](e,records_sql)
        files_only=e['effect']=='files-only'
        if files_only:
            files_only_contract(site,role,work,private,ident,before,after,limits)
        path='system/core/module-defaults.json'
        defaults=C['decode'](K['transfer'](site,path,role,core_rows[path],limit=limits['manifest_bytes']))
        default_state=defaults['@core/module-state.dat'];G['state_map'](default_state)
        archive={'path':'native-module.zip','bytes':e['archive']['bytes'],'sha256':e['archive']['sha256']}
        # Include temporary old/new code, native migration checkpoint and
        # comparison snapshot in the workspace budget.
        total=sum(r['bytes'] for inv in (baseline,before,after) for r in inv.values())+3*snapshot['bytes']
        need(total<=limits['expanded_bytes'] and max(len(baseline),len(candidate))<=limits['members'] and
             shutil.disk_usage(work).free>=total+limits['reserve_bytes'],'Module rehearsal budget exceeded')
        trial=work/'module-trial';trial.mkdir(mode=0o700)
        for name,row in baseline.items():
            K['transfer'](site,name,role,row,dest=trial/name,dest_root=trial)
        for name in ('modules','templates'): (trial/name).mkdir(mode=0o700,exist_ok=True)
        S['private_parents'](trial,(trial/DB).parent)
        S['write_private'](trial/'data/layout.json',b'{"schema":"sps.storage","version":2}\n')
        # Native attach requires the canonical module-state lock parent.
        # Create it empty; never copy live config, credentials or lock files.
        (trial/'data/config').mkdir(mode=0o700)
        K['transfer'](root,snapshot['path'],owner,snapshot,private=True,dest=trial/DB,dest_root=trial)
        def run(action):
            K['transfer'](work,archive['path'],private,archive,private=True)
            result=runner(trial,action,work/archive['path'],archive['sha256'])
            need(type(result) is dict,'Invalid native module runner response')
            K['transfer'](work,archive['path'],private,archive,private=True)
            R['D']['no_sidecars'](trial/DB)
            return result
        def unchanged():
            verify_code(trial,private,baseline)
            K['transfer'](trial,DB,private,snapshot,private=True)
        unchanged()
        need(run('pending')=={'pending':[]},'Unresolved native module transaction')
        unchanged()
        observation=run('review')
        A['check_native_review'](e,observation);unchanged()
        if files_only:
            facts=G['verify_files_only'](backend,root/snapshot['path'],e,base_digest,limits['download_seconds'])
            replace_trial_module(trial,work,private,e,after)
            verify_code(trial,private,candidate)
            # Review the new installed manifest/registry without attaching.
            installed=dict(e,source=e['target'])
            A['check_native_review'](installed,run('review'))
            K['transfer'](trial,DB,private,snapshot,private=True)
            facts['database_unchanged']=True
        else:
            attached=run('apply')
            verify_code(trial,private,candidate)
            facts=G['compare_module_data'](backend,root/snapshot['path'],trial/DB,e,attached,
                                          base_digest,default_state,limits['download_seconds'])
        A['verify_source'](trial,private,ident,after)
        # The final pending check must not change the already verified DB.
        with K['opened'](trial,DB,private,True) as (f,st):
            need(0<st.st_size<=limits['expanded_bytes'],'Module trial database exceeds budget')
            sealed={'path':DB,'bytes':st.st_size,'sha256':hashlib.file_digest(f,'sha256').hexdigest()}
        need(run('pending')=={'pending':[]},'Native module transaction not finalized')
        K['transfer'](trial,DB,private,sealed,private=True)
        verify_code(trial,private,candidate)
        K['verify_tree'](work/'target',private,after,True)
        need(K['verify_enrolled_core'](site,role,core,limits)==core_rows,'Live core changed during rehearsal')
        R['verify_components'](site,role,independent);A['verify_source'](site,role,ident,before)
        R['D']['no_sidecars'](root/snapshot['path'])
        K['transfer'](root,snapshot['path'],owner,snapshot,private=True)
        receipt={'format':FORMAT,'state':'ISOLATED_MODULE_REHEARSAL_PASSED',
                 'operation':work.name,'package_operation':stage_id,'id':ident,
                 'source':source,'target':offer['target'],'core':core,'backend':backend,'effect':e['effect'],
                 'offer_sha256':expected_offer_sha256,'manifest_sha256':e['manifest_sha256'],
                 'native_archive_sha256':archive['sha256'],'snapshot_sha256':snapshot['sha256'],
                 'trial_database_sha256':sealed['sha256'],'base_schema_sha256':base_digest,
                 'component_inventory_sha256':M['inventory_digest'](independent),
                 'candidate_inventory_sha256':M['inventory_digest'](dict(sorted(candidate.items()))),
                 'checks':facts,'activation_requested':False,'host_qualification_required':True,
                 'apply_authorized':False}
        # A transaction may request exactly one sealed result, in its own
        # private recovery job. Never export trial scripts or native checkpoints.
        if transaction_job is not None and not files_only:
            job=Path(transaction_job)
            need(job.parent==root and job.resolve(strict=True)==job and
                 P['digest'](expected_offer_sha256) and
                 job.name.startswith('package-job-') and len(job.name)==44,
                 'Invalid module transaction job')
            with K['directory'](job,[],owner,True): pass
            K['transfer'](trial,DB,private,sealed,private=True,
                          dest=job/'module-after.sqlite3',dest_root=job)
            S['fsync_dir'](job)
        shutil.rmtree(trial)
        S['write_private'](work/'module-rehearsal.json',M['canonical'](receipt)+b'\n')
        S['fsync_dir'](work);S['fsync_dir'](root)
        return work,receipt
    except BaseException:
        shutil.rmtree(work);S['fsync_dir'](root);raise


I=runpy.run_path(str(HERE/'update-agent-package-isolation.py'))
H=I['H']


class ModuleRunner(I['IsolatedRunner']):
    """Protected callback: native attach runs only on a fresh isolated copy.

    Code and DB must be on the same mount for the existing atomic package
    rename. All writable paths belong to the dedicated rehearsal UID, never
    a live role. Import no executable bytes or native checkpoints from that
    copy: compare the full code inventory, reconstruct the selected module
    from the original protected signed inputs, and transfer only the sealed
    DB for the independent module data gate in rehearsal().
    """
    def __call__(self,trial,action,archive,sha):
        need(self.active and action in ('review','pending','apply'),'Invalid module runner action')
        trial=Path(trial);archive=Path(archive);work=trial.parent
        need(trial.name=='module-trial' and work.parent==self.state and
             work.name.startswith('module-review-') and len(work.name)==22 and
             archive==work/'native-module.zip' and P['digest'](sha),
             'Invalid protected module review source')
        H['root_directory'](work,0o700);H['root_directory'](trial,0o700)
        owner={'uid':0,'gid':0};limit=self.limits['expanded_bytes'];metadata=self.limits['manifest_bytes']
        e=C['decode'](K['metadata'](work,'module-review.json',owner,metadata))
        raw=K['metadata'](work,'offer.json',owner,P['OFFER_LIMIT']);offer=P['parse_offer'](raw)
        manifest=K['metadata'](work,'manifest.json',owner,metadata)
        need(e['format']==A['FORMAT'] and e['state']=='MODULE_NATIVE_INPUTS_PREPARED_NOT_REVIEWED' and
             e['operation']==work.name and e['apply_authorized'] is False and
             e['activation_requested'] is False and e['backend']=='sqlite' and
             offer['family']=='module' and e['id']==offer['id'] and e['target']==offer['target'] and
             e['offer_sha256']==M['sha'](raw) and e['manifest_sha256']==M['sha'](manifest) and
             e['effect']==offer['database']['effect'] and e['archive']['sha256']==sha and
             e['archive']['path']==archive.name,'Protected module inputs differ')
        ident=e['id'];review=M['parse_manifest'](manifest,offer)
        match=[t for t in review['transitions'] if t['source']==e['source']]
        need(len(match)==1,'Exact protected module transition required')
        before,after=match[0]['before'],review['target']
        need(e['roots']==A['roots'](ident,after) and
             e['old_roots']==(A['roots'](ident,before) if before else []),
             'Module root receipt differs')
        K['verify_tree'](work/'target',owner,after,True)
        zipped={'path':archive.name,'bytes':e['archive']['bytes'],'sha256':sha}
        K['transfer'](work,archive.name,owner,zipped,private=True)
        args=('module-'+action,ident,sha) if action=='apply' else ('module-'+action,)
        I['native_command'](args,True)
        names=sorted(K['walk'](trial,[],owner,True,lambda name:name=='data'))
        need(len(names)<=self.limits['members'],'Module code member budget exceeded')
        rows={name:I['measure'](trial,name,owner,limit) for name in names}
        verify_code(trial,owner,rows)
        expected=rows
        if action=='apply':
            need(e['effect'] in ('migration','configuration') and
                 all(rows.get(n)==row for n,row in before.items()),
                 'Module attach source differs')
            retained={n:r for n,r in rows.items() if n not in before}
            need(not set(after)&set(retained),'Module attach target overlaps retained code')
            expected={**retained,**after};M['collision_check'](expected)
        data={name:I['measure'](trial,name,owner,limit) for name in ('data/layout.json',DB)}
        R['D']['no_sidecars'](trial/DB)
        total=sum(r['bytes'] for inv in (rows,data,after) for r in inv.values())+zipped['bytes']+2*data[DB]['bytes']
        need(total<=limit and len(expected)<=self.limits['members'] and
             shutil.disk_usage(self.root).free>=total+self.limits['reserve_bytes'],
             'Module workspace budget exceeded')
        folder=Path(tempfile.mkdtemp(prefix='rehearsal-',dir=self.root))
        record=H['mark_workspace'](self.root,self.state,self.site,folder,'rehearsal')
        active=folder/H['ACTIVE'];code=folder/'code';inputs=folder/'inputs'
        def run(command):
            runtime,identity=I['copy_runtime'](self.runtime,self.runtime_rows,folder,self.limits)
            unit='cms-rehearsal-'+uuid.uuid4().hex+'.service'
            S['write_private'](active,M['canonical']({'unit':unit,'folder_id':record['workspace_id']})+b'\n')
            os.chown(active,0,0);S['fsync_dir'](folder)
            try:
                result=I['invoke'](unit,runtime,code,None,inputs,self.role,command,self.limits)
            except I['StopUncertain']:
                raise
            except BaseException:
                active.unlink();S['fsync_dir'](folder);raise
            else:
                active.unlink();S['fsync_dir'](folder)
            I['discard_runtime'](runtime,identity,self.runtime_rows,self.runtime,self.limits)
            K['verify_tree'](inputs,owner,{archive.name:zipped})
            return result
        def database():
            # Descriptor-based opening checks all ancestors, file type and
            # hard links before any host-side sidecar or data inspection.
            result=I['measure'](code,DB,self.role,limit,False)
            R['D']['no_sidecars'](code/DB)
            need(result['bytes']>0,'Empty module database result')
            return result
        try:
            code.mkdir(mode=0o700);inputs.mkdir(mode=0o700)
            for name,row in {**rows,**data}.items():
                K['transfer'](trial,name,owner,row,private=True,dest=code/name,dest_root=code)
            for name in ('modules','templates','data/config'):
                (code/name).mkdir(mode=0o700,exist_ok=True)
            verify_code(code,owner,rows)
            K['transfer'](work,archive.name,owner,zipped,private=True,
                          dest=inputs/archive.name,dest_root=inputs)
            (inputs/archive.name).chmod(0o444);inputs.chmod(0o555)
            for path in [code,*code.rglob('*')]:
                os.chown(path,self.role['uid'],self.role['gid'])
                path.chmod(0o700 if path.is_dir() else 0o600)
            folder.chmod(0o711);S['fsync_dir'](folder);S['fsync_dir'](self.root)
            need(database()==data[DB],'Module database copy differs')
            result=run(args)
            verify_code(code,self.role,expected,private=False)
            sealed=database()
            if action=='apply':
                # Check the real native journal on the same writable copy,
                # not a new site reconstructed after the import.
                need(run(('module-pending',))=={'pending':[]},'Native module transaction is still pending')
                verify_code(code,self.role,expected,private=False)
                need(database()==sealed,'Native pending check changed the database')
                verify_code(trial,owner,rows)
                K['transfer'](trial,DB,owner,data[DB],private=True)
                K['verify_tree'](work/'target',owner,after,True)
                replace_trial_module(trial,work,owner,e,after)
                verify_code(trial,owner,expected)
                tmp=trial/('data/private/core/.module-'+uuid.uuid4().hex)
                try:
                    K['transfer'](code,DB,self.role,sealed,dest=tmp,dest_root=trial)
                    os.replace(tmp,trial/DB);S['fsync_dir'](tmp.parent)
                finally:
                    if tmp.exists(): tmp.unlink()
                K['transfer'](trial,DB,owner,sealed,private=True)
            else:
                need(sealed==data[DB],'Read-only module command changed the database')
                verify_code(trial,owner,rows)
                K['transfer'](trial,DB,owner,data[DB],private=True)
            K['transfer'](work,archive.name,owner,zipped,private=True)
            return result
        finally:
            # Unknown termination keeps the independent writable workspace
            # and lease. The shared recovery path stops its cgroup first.
            if not active.exists(): H['remove_workspace'](self.root,self.state,self.site,folder,record)
