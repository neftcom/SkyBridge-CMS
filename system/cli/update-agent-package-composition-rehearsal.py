#!/usr/bin/env python3
"""Files-only registered template/block strategy for the common transaction.

Review the exact disposable candidate prepared by the existing composition
handler. The native runner has no live site, private database, or agent slot.
No setup recipe, registration change or activation is executed here.
"""
import os
from pathlib import Path
import runpy
import shutil

HERE=Path(__file__).resolve().parent
W=runpy.run_path(str(HERE/'update-agent-package-switch.py'))
A=runpy.run_path(str(HERE/'update-agent-package-composition.py'))
D=runpy.run_path(str(HERE/'update-agent-package-dispatch.py'))
K,S,M,P,R,need=[W[n] for n in ('K','S','M','P','R','need')]


def composition(offer,review,source,core_rows,independent):
    matches=[t for t in review['transitions'] if t['source']==source]
    need(len(matches)==1,'Exact composition source required')
    family,ident=offer['family'],offer['id']
    old,new=matches[0]['before'],review['target']
    need(family in ('block','template') and offer['database']['effect']=='files-only',
         'Composition components are files-only')
    owned=A['owned_root'](family,ident)
    for n in set(old)|set(new): A['owned_member'](offer,n)
    need(not set(core_rows)&set(independent) and
         all(independent.get(n)==row for n,row in old.items()),'Composition source not enrolled')
    if family=='template' and source is None:
        need(not any(n.startswith(owned+'/') for n in independent),'Fragment-only theme requires explicit adoption')
    retained={n:r for n,r in independent.items() if n not in old}
    need(not set(new)&(set(core_rows)|set(retained)),'Overlapping composition target ownership')
    baseline={**core_rows,**independent};candidate={**core_rows,**retained,**new}
    for inv in (baseline,candidate): M['collision_check'](inv)
    return old,new,baseline,candidate


def projection(site,role,offer,review,source,core,component_rows,privileged_rows,limits):
    core_rows=K['verify_enrolled_core'](site,role,core,limits)
    independent=M['inventory'](component_rows,R['component_path'])
    privileged=M['inventory'](privileged_rows,W['privileged_path'])
    R['verify_components'](site,role,independent)
    for n,row in privileged.items(): K['transfer'](site,n,role,row)
    old,new,baseline,candidate=composition(offer,review,source,core_rows,independent)
    family,ident=offer['family'],offer['id']
    A['verify_source'](site,role,family,ident,old)
    block=family=='block'
    return W['component_projection'](site,role,old,new,baseline,candidate,core_rows,independent,
                                     privileged,('system',) if block else ('templates',),
                                     retain_privileged=block)


def rehearsal(root,stage_id,site,role,core,backend,components,component_rows,
              snapshot,der,openssl,runner,*,expected_offer_sha256,limits=None):
    """Runner(candidate,family,id) -> native read-only composition report.

    The caller holds the writer fence and supplies a trusted isolated
    runner, limited to component-package-review.php with fixed arguments.
    Only the code-only candidate is presented to the runner. The private
    snapshot is checked but is never passed to it.
    """
    need(backend=='sqlite' and callable(runner),'Qualified SQLite composition runner required')
    limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    site=K['protected_site'](site,role);root=S['private_root'](root,site)
    owner={'uid':os.geteuid(),'gid':root.stat().st_gid}
    M['file_entry'](snapshot,lambda p:need(R['SNAPSHOT'].fullmatch(p),'Invalid snapshot identity'))
    need(snapshot['bytes']>0,'Empty snapshot')
    R['D']['no_sidecars'](root/snapshot['path'])
    K['transfer'](root,snapshot['path'],owner,snapshot,private=True)
    _,_,offer,review,staged,_=K['reopen_stage'](
        root,stage_id,site,der,openssl,limits,families=('block','template'))
    need(staged['offer_sha256']==expected_offer_sha256,'Composition rehearsal offer differs')
    family,ident=offer['family'],offer['id'];source=components.get((family,ident))
    core_rows=K['verify_enrolled_core'](site,role,core,limits)
    independent=M['inventory'](component_rows,R['component_path'])
    R['verify_components'](site,role,independent)
    old,new,_,candidate=composition(offer,review,source,core_rows,independent)
    work,common=D['prepare'](root,stage_id,site,role,core,backend,components,component_rows,
        der,openssl,expected_offer_sha256=expected_offer_sha256,limits=limits)
    private={'uid':os.geteuid(),'gid':work.stat().st_gid}
    e=common['native'];trial=work/'candidate'
    try:
        K['verify_tree'](trial,private,candidate,True)
        need(e['candidate_inventory_sha256']==M['inventory_digest'](dict(sorted(candidate.items()))),
             'Prepared composition inventory differs')
        report=runner(trial,family,ident)
        proof=A['check_native_review'](e,report)
        K['verify_tree'](trial,private,candidate,True)
        K['verify_tree'](work/'target',private,new,True)
        need(K['verify_enrolled_core'](site,role,core,limits)==core_rows,'Live core changed during composition review')
        R['verify_components'](site,role,independent)
        A['verify_source'](site,role,family,ident,old)
        R['D']['no_sidecars'](root/snapshot['path'])
        K['transfer'](root,snapshot['path'],owner,snapshot,private=True)
        receipt={'format':'skybridge.cms.composition-rehearsal/1','state':'ISOLATED_COMPOSITION_REHEARSAL_PASSED',
                 'operation':work.name,'package_operation':stage_id,'family':family,'id':ident,
                 'source':source,'target':offer['target'],'core':core,'backend':backend,'effect':'files-only',
                 'offer_sha256':expected_offer_sha256,'manifest_sha256':e['manifest_sha256'],
                 'snapshot_sha256':snapshot['sha256'],'trial_database_sha256':snapshot['sha256'],
                 'component_inventory_sha256':M['inventory_digest'](independent),
                 'candidate_inventory_sha256':e['candidate_inventory_sha256'],
                 'compatibility':proof,'module_fragments_preserved':True,'setup_declared':e['setup_declared'],
                 'setup_applied':False,'activation_requested':False,
                 'host_qualification_required':True,'apply_authorized':False}
        shutil.rmtree(trial)
        S['write_private'](work/'composition-rehearsal.json',M['canonical'](receipt)+b'\n')
        S['fsync_dir'](work);S['fsync_dir'](root)
        return work,receipt
    except BaseException:
        shutil.rmtree(work);S['fsync_dir'](root);raise
