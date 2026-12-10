#!/usr/bin/env python3
"""Signed generic vendor review on exact complete disposable code trees.

The trusted host supplies a read-only isolated runner and a sealed snapshot.
No release adapter is executed and no DB, live files or active registration
are writable here. A compatible package is not an execution admission.
"""
import os
from pathlib import Path
import runpy
import shutil

HERE=Path(__file__).resolve().parent
W=runpy.run_path(str(HERE/'update-agent-package-switch.py'))
V=runpy.run_path(str(HERE/'update-agent-package-vendor.py'))
D=runpy.run_path(str(HERE/'update-agent-package-dispatch.py'))
K,S,M,P,R,need=[W[n] for n in ('K','S','M','P','R','need')]


def composition(offer,review,source,core_rows,independent):
    match=[t for t in review['transitions'] if t['source']==source]
    need(len(match)==1,'Exact vendor source required')
    old,new=match[0]['before'],review['target']
    need(offer['family']=='vendor' and offer['database']['effect']=='files-only',
         'Generic vendor database changes require qualified lifecycle')
    for n in set(old)|set(new): M['owned'](offer,n)
    need(not set(core_rows)&set(independent) and
         all(independent.get(n)==row for n,row in old.items()),'Vendor source not enrolled')
    retained={n:r for n,r in independent.items() if n not in old}
    need(not set(new)&(set(core_rows)|set(retained)),'Overlapping vendor target ownership')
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
    V['verify_source'](site,role,offer['id'],old)
    return W['component_projection'](site,role,old,new,baseline,candidate,core_rows,independent,
                                     privileged,('vendor',))


def rehearsal(root,stage_id,site,role,core,backend,components,component_rows,
              snapshot,der,openssl,runner,*,expected_offer_sha256,limits=None):
    """Runner(baseline,candidate,archive,id) -> exact native review observations.

    The host must give the runner read-only disposable copies, no live
    filesystem or DB, bounded fixed CLI commands and proven termination.
    The existing vendor CLI reviews the ZIP and validates the installed
    and candidate trees against the enrolled registry. No activation.
    The private coherent SQLite backup is never passed to the runner.
    """
    need(backend=='sqlite' and callable(runner),'Qualified SQLite vendor runner required')
    limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    site=K['protected_site'](site,role);root=S['private_root'](root,site)
    owner={'uid':os.geteuid(),'gid':root.stat().st_gid}
    M['file_entry'](snapshot,lambda p:need(R['SNAPSHOT'].fullmatch(p),'Invalid snapshot identity'))
    need(snapshot['bytes']>0,'Empty snapshot')
    R['D']['no_sidecars'](root/snapshot['path'])
    K['transfer'](root,snapshot['path'],owner,snapshot,private=True)
    _,_,offer,review,staged,_=K['reopen_stage'](
        root,stage_id,site,der,openssl,limits,families=('vendor',))
    need(staged['offer_sha256']==expected_offer_sha256,'Vendor rehearsal offer differs')
    ident=offer['id'];source=components.get(('vendor',ident))
    core_rows=K['verify_enrolled_core'](site,role,core,limits)
    independent=M['inventory'](component_rows,R['component_path'])
    R['verify_components'](site,role,independent)
    old,new,baseline,candidate=composition(offer,review,source,core_rows,independent)
    total=sum(r['bytes'] for inv in (baseline,candidate) for r in inv.values())
    need(total<=limits['expanded_bytes'] and max(len(baseline),len(candidate))<=limits['members'],
         'Vendor rehearsal composition budget exceeded')
    work,common=D['prepare'](root,stage_id,site,role,core,backend,components,component_rows,
        der,openssl,expected_offer_sha256=expected_offer_sha256,limits=limits)
    private={'uid':os.geteuid(),'gid':work.stat().st_gid}
    e=common['native']
    try:
        need(shutil.disk_usage(work).free>=total+limits['reserve_bytes'],'Vendor rehearsal storage budget exceeded')
        archive={'path':'native-vendor.zip','bytes':e['archive']['bytes'],'sha256':e['archive']['sha256']}
        first,second=work/'baseline-site',work/'trial-site'
        for dest,inventory in ((first,baseline),(second,candidate)):
            dest.mkdir(mode=0o700)
            for name,row in inventory.items():
                target=dest==second and name in new
                K['transfer'](work/'target' if target else site,name,private if target else role,row,
                              private=target,dest=dest/name,dest_root=dest)
            K['verify_tree'](dest,private,inventory,True)
        K['transfer'](work,archive['path'],private,archive,private=True)
        report=runner(first,second,work/archive['path'],ident)
        P['shape'](report,('review','compatible','previous','candidate'),'Invalid native vendor observations')
        proof=V['check_native_review'](e,report['review'],report['compatible'],report['previous'])
        need(report['candidate']==report['compatible'],'Candidate installed compatibility differs')
        for dest,inventory in ((first,baseline),(second,candidate)):
            K['verify_tree'](dest,private,inventory,True)
        K['transfer'](work,archive['path'],private,archive,private=True)
        K['verify_tree'](work/'target',private,new,True)
        need(K['verify_enrolled_core'](site,role,core,limits)==core_rows,'Live core changed during vendor rehearsal')
        R['verify_components'](site,role,independent)
        V['verify_source'](site,role,ident,old)
        R['D']['no_sidecars'](root/snapshot['path'])
        K['transfer'](root,snapshot['path'],owner,snapshot,private=True)
        receipt={'format':'skybridge.cms.vendor-rehearsal/1','state':'ISOLATED_VENDOR_REHEARSAL_PASSED',
                 'operation':work.name,'package_operation':stage_id,'id':ident,
                 'source':source,'target':offer['target'],'core':core,'backend':backend,'effect':'files-only',
                 'offer_sha256':expected_offer_sha256,'manifest_sha256':e['manifest_sha256'],
                 'snapshot_sha256':snapshot['sha256'],'trial_database_sha256':snapshot['sha256'],
                 'component_inventory_sha256':M['inventory_digest'](independent),
                 'candidate_inventory_sha256':M['inventory_digest'](dict(sorted(candidate.items()))),
                 'native_archive_sha256':archive['sha256'],'compatibility':proof,
                 'activation_requested':False,'host_qualification_required':True,'apply_authorized':False}
        shutil.rmtree(first);shutil.rmtree(second)
        S['write_private'](work/'vendor-rehearsal.json',M['canonical'](receipt)+b'\n')
        S['fsync_dir'](work);S['fsync_dir'](root)
        return work,receipt
    except BaseException:
        shutil.rmtree(work);S['fsync_dir'](root);raise
