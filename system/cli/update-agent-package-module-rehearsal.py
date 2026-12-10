#!/usr/bin/env python3
"""UPDATE-WEB-07: isolated module attach and preservation rehearsal.

A trusted host must hold the shared lock and writer fence and supply a
coherent sealed snapshot and a runner isolated from the installed site.
The existing read-only core sandbox cannot run this writable code fixture.
No live attach, registration, activation or service admission is granted.
"""
import os
from pathlib import Path
import runpy
import shutil

HERE=Path(__file__).resolve().parent
R=runpy.run_path(str(HERE/'update-agent-package-rehearsal.py'))
A=runpy.run_path(str(HERE/'update-agent-package-module.py'))
G=runpy.run_path(str(HERE/'update-agent-package-module-data.py'))
D=runpy.run_path(str(HERE/'update-agent-package-dispatch.py'))
K,S,M,P,C,need=[A[n] for n in ('K','S','M','P','C','need')]
DB=R['DB']
FORMAT='skybridge.cms.module-rehearsal/1'


def verify_code(site,role,expected):
    """Exact disposable code inventory including module-owned theme fragments."""
    dirs=set()
    found=set(K['walk'](site,[],role,True,lambda name:name=='data',dirs))
    wanted={p.as_posix() for name in expected for p in Path(name).parents if str(p)!='.'}
    need(found==set(expected) and dirs==wanted|{'modules','templates'},
         'Isolated module composition differs')
    for name,row in expected.items():
        K['transfer'](site,name,role,row,private=True)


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


def rehearsal(root,stage_id,site,role,core,backend,components,component_rows,
              snapshot,der,openssl,runner,*,expected_offer_sha256,limits=None):
    """Run the actual native review/attach through a trusted disposable runner.

    Runner signature: runner(trial, action, native_zip, archive_sha256).
    Only review, pending, apply are requested; the runner must map those to
    fixed native CLI operations, with the exact archive pin and --offline.
    No shell, host path or environment is supplied by the release.
    The runner must prove termination before returning or raising. A host
    unable to prove termination must retain its independent sandbox for
    recovery, never expose these protected inputs to a still-running task.

    Initial admission covers SQL/stateless modules with native DB effects.
    Records storage and pure code patches need their own qualified path.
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
        need(e['effect'] in ('migration','configuration') and e['storage'] in ('sql','none'),
             'Module native attach effect or storage not yet qualified')
        base_digest=e['base_sql_sha256'] if e['storage']=='sql' else M['sha'](b'')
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
        attached=run('apply')
        verify_code(trial,private,candidate)
        A['verify_source'](trial,private,ident,after)
        facts=G['compare_module_data'](backend,root/snapshot['path'],trial/DB,e,attached,
                                      base_digest,default_state,limits['download_seconds'])
        # The final pending check must not change the already verified DB.
        with K['opened'](trial,DB,private,True) as (f,st):
            import hashlib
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
                 'component_inventory_sha256':M['inventory_digest'](independent),
                 'candidate_inventory_sha256':M['inventory_digest'](dict(sorted(candidate.items()))),
                 'checks':facts,'activation_requested':False,'host_qualification_required':True,
                 'apply_authorized':False}
        # Never retain the writable trial, its private DB or native checkpoint.
        shutil.rmtree(trial)
        S['write_private'](work/'module-rehearsal.json',M['canonical'](receipt)+b'\n')
        S['fsync_dir'](work);S['fsync_dir'](root)
        return work,receipt
    except BaseException:
        shutil.rmtree(work);S['fsync_dir'](root);raise
