#!/usr/bin/env python3
"""UPDATE-WEB-03 isolated native rehearsal candidate, not an active agent.

A trusted host supplies a coherent sealed snapshot, independently verified
component inventory and a runner with process/filesystem/network isolation.
The runner must never execute release code as root or reach the live site.
This library neither grants that isolation nor activates a release.
"""
import os
from pathlib import Path
import re
import runpy
import shutil

N=runpy.run_path(str(Path(__file__).with_name('update-agent-package-native.py')))
D=runpy.run_path(str(Path(__file__).with_name('update-agent-package-data.py')))
K,S,M,P,C,need=N['K'],N['S'],N['M'],N['P'],N['C'],N['need']
SNAPSHOT=re.compile(r'snapshot-[a-f0-9]{32}\.sqlite3\Z')
DB='data/private/core/site.sqlite3'


def independent_paths(site,role):
    """Enumerate component-owned code, never site data or privileged agent."""
    out=set()
    with K['directory'](site,[],role) as fd:
        roots=K['list_names'](fd)
        for name in ('modules','vendor'):
            if name in roots:
                need(K['entry_type'](fd,name)=='directory','Invalid component root')
                out.update(K['walk'](site,[name],role,False,lambda _:False))
    with K['directory'](site,['system','core'],role) as fd:
        if 'service-blocks' in K['list_names'](fd):
            out.update(K['walk'](site,['system','core','service-blocks'],role,False,lambda _:False))
    with K['directory'](site,['templates'],role) as fd:
        for name in K['list_names'](fd):
            if name in K['TEMPLATE_FILES']:
                continue
            if name=='admin':
                with K['directory'](site,['templates','admin'],role) as admin:
                    if 'modules' in K['list_names'](admin):
                        out.update(K['walk'](site,['templates','admin','modules'],role,False,lambda _:False))
                continue
            need(K['entry_type'](fd,name)=='directory','Unclassified template member')
            out.update(K['walk'](site,['templates',name],role,False,lambda _:False))
    M['collision_check'](out)
    return out


def component_path(path):
    parts=M['member_path'](path)
    need((len(parts)>1 and parts[0] in ('modules','vendor')) or
         (len(parts)>3 and parts[:3]==['system','core','service-blocks']) or
         (len(parts)>2 and parts[0]=='templates' and parts[1] not in K['TEMPLATE_FILES'] and
          (parts[1]!='admin' or len(parts)>3 and parts[2]=='modules')),
         'Unexpected independent component path')
    return path


def verify_components(site,role,expected):
    need(independent_paths(site,role)==set(expected),'Independent composition inventory differs')
    for name,row in expected.items():
        K['transfer'](site,name,role,row)


def verify_code_copy(site,role,expected):
    found=set(K['walk'](site,[],role,True,lambda name:name=='data'))
    need(found==set(expected),'Isolated executable inventory differs')
    for name,row in expected.items():
        K['transfer'](site,name,role,row,private=True)


def check_report(report,schema):
    need(type(report) is dict and report.get('version')==schema and
         all(report.get(k) is True for k in ('full','schema','integrity','foreign_keys')),
         'Native database check did not pass')
    modules=report.get('modules')
    need(type(modules) is dict and all(type(modules.get(k)) is int and modules[k]==0
         for k in ('invalid','pending','unavailable')),'Native module health did not pass')
    smoke=report.get('smoke')
    need(type(smoke) is dict and type(smoke.get('checks')) is dict and set(smoke['checks'])=={'pages','materials','navigation','placements','files','scheduler'} and
         all(type(x) is dict and x.get('state')=='ok' and x.get('failed')==0 and x.get('skipped')==0
             for x in smoke['checks'].values()),'Native functional sample did not pass')


def rehearsal(root,stage_id,site,role,installed,backend,der,openssl,
              component_rows,snapshot,runner,limits=None):
    """Run fixed native CLI operations through a trusted host isolation adapter.

    component_rows are the independently trusted installed inventory, not
    values learned from an unverified live scan. snapshot is a protected
    receipt for a SQLite backup already made outside DocumentRoot. The caller
    owns maintenance/writer fencing and the isolation adapter. Never call this
    with a production snapshot and an unrestricted local subprocess runner.
    """
    need(callable(runner),'Trusted rehearsal runner required')
    limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    root=S['private_root'](root,site)
    site=K['protected_site'](site,role)
    M['file_entry'](snapshot,lambda p:need(SNAPSHOT.fullmatch(p),'Invalid snapshot identity'))
    need(snapshot['bytes']>0,'Empty snapshot')
    D['no_sidecars'](root/snapshot['path'])
    private_root={'uid':os.geteuid(),'gid':root.stat().st_gid}
    K['transfer'](root,snapshot['path'],private_root,snapshot,private=True)
    independent=M['inventory'](component_rows,component_path)
    verify_components(site,role,independent)
    work,e=N['prepare_native_core'](root,stage_id,site,role,installed,backend,der,openssl,limits)
    private={'uid':os.geteuid(),'gid':work.stat().st_gid}
    try:
        raw=K['metadata'](work,'offer.json',private,P['OFFER_LIMIT'])
        sig=K['metadata'](work,'offer.sig',private,64)
        offer=P['verify_offer'](raw,sig,der,openssl)
        manifest=K['metadata'](work,'manifest.json',private,limits['manifest_bytes'])
        review=M['parse_manifest'](manifest,offer)
        match=[t for t in review['transitions'] if t['source']==installed]
        need(len(match)==1,'Exact rehearsal source required')
        before,after=match[0]['before'],review['target']
        need(not (set(before)|set(after))&set(independent),'Overlapping code ownership')
        baseline={**before,**independent};candidate={**after,**independent}
        for inventory in (baseline,candidate):
            M['collision_check'](inventory)
        total=sum(r['bytes'] for inv in (baseline,candidate) for r in inv.values())+3*snapshot['bytes']
        need(total<=limits['expanded_bytes'] and max(len(baseline),len(candidate))<=limits['members'] and
             shutil.disk_usage(work).free>=total+limits['reserve_bytes'],'Rehearsal storage budget exceeded')
        base,trial=work/'baseline-site',work/'trial-site'
        for dest,inventory,core in ((base,baseline,before),(trial,candidate,after)):
            dest.mkdir(mode=0o700)
            for path,row in inventory.items():
                from_target=dest==trial and path in core
                K['transfer'](work/'target' if from_target else site,path,private if from_target else role,row,
                              private=from_target,dest=dest/path,dest_root=dest,sync=False)
            K['verify_tree'](dest,private,inventory,True)
            S['private_parents'](dest,(dest/DB).parent)
            S['write_private'](dest/'data/layout.json',b'{"schema":"sps.storage","version":2}\n')
            K['transfer'](root,snapshot['path'],private_root,snapshot,private=True,dest=dest/DB,dest_root=dest,sync=False)
        K['verify_core'](site,role,offer,before,installed)
        verify_components(site,role,independent)
        def run(dest,*args,update=None):
            value=runner(dest,args,update)
            need(type(value) is dict,'Invalid native runner response')
            return value
        source,target=installed['schema'],offer['target']['schema']
        for dest in (base,trial):
            need(run(dest,'runtime')['release_ready'] is True,'Native release runtime not ready')
        original=run(base,'plan')
        check_report(run(base,'check'),source)
        update=work/'update' if e['core_steps'] else None
        planned=run(trial,'plan',update=update)
        plan_id=N['compare_native_plans'](e,original,planned)
        checkpoint=None
        if e['core_steps']:
            result=run(trial,'apply',plan_id,'--offline',update=update)
            checkpoint=result.get('checkpoint')
            need(result.get('status')=='UPDATED' and result.get('schema')==target and
                 type(checkpoint) is str and D['CHECKPOINT'].fullmatch(checkpoint),'Native migration did not complete')
            saved=run(trial,'verify',checkpoint)
            need(saved.get('id')==checkpoint and saved.get('plan')==planned and
                 saved.get('database',{}).get('schema')==source,'Native checkpoint verification differs')
        final_plan=run(trial,'plan',update=update)
        N['compare_native_plans'](e,original,planned,final_plan)
        check_report(run(trial,'check'),target)
        for dest,inventory in ((base,baseline),(trial,candidate)):
            verify_code_copy(dest,private,inventory)
            D['no_sidecars'](dest/DB)
        # Native check/plan must never modify the baseline, and files-only
        # rehearsal must leave the trial database byte-for-byte unchanged.
        K['transfer'](base,DB,private,snapshot,private=True)
        if not e['core_steps']:
            K['transfer'](trial,DB,private,snapshot,private=True)
        facts=D['compare_data'](base/DB,trial/DB,source,target,e['core_steps'],checkpoint,
                                plan_id,limits['download_seconds'])
        # Check the immutable input again. It is the independent recovery
        # source, not the native sanitized checkpoint (which revokes sessions).
        D['no_sidecars'](root/snapshot['path'])
        K['transfer'](root,snapshot['path'],private_root,snapshot,private=True)
        K['verify_core'](site,role,offer,before,installed)
        verify_components(site,role,independent)
        receipt={'format':'skybridge.cms.core-rehearsal/1','state':'ISOLATED_NATIVE_REHEARSAL_PASSED',
                 'operation':work.name,'package_operation':stage_id,'offer_sha256':e['offer_sha256'],
                 'manifest_sha256':e['manifest_sha256'],'source':installed,'target':offer['target'],
                 'backend':backend,'effect':e['effect'],'core_steps':e['core_steps'],
                 'component_inventory_sha256':M['inventory_digest'](independent),
                 'snapshot_sha256':snapshot['sha256'],'plan_id':plan_id,
                 'native_checkpoint_verified':checkpoint is not None,'checks':facts,
                 'host_qualification_required':True,'apply_authorized':False}
        # Never retain private database copies, checkpoint data or raw native
        # reports in a successful receipt. A hard interruption leaves no
        # completed receipt; the trusted host must clean its abandoned work.
        shutil.rmtree(base);shutil.rmtree(trial)
        S['write_private'](work/'rehearsal.json',M['canonical'](receipt)+b'\n')
        S['fsync_dir'](work);S['fsync_dir'](root)
        return work,receipt
    except BaseException:
        shutil.rmtree(work);S['fsync_dir'](root)
        raise
