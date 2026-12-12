#!/usr/bin/env python3
"""Signed vendor rehearsal: generic read-only review or typed editor configuration.

Only protected isolated copies are used. No live write or activation grant.
"""
import json
import os
from pathlib import Path
import runpy
import shutil
import time
import uuid

HERE=Path(__file__).resolve().parent
W=runpy.run_path(str(HERE/'update-agent-package-switch.py'))
V=runpy.run_path(str(HERE/'update-agent-package-vendor.py'))
D=runpy.run_path(str(HERE/'update-agent-package-dispatch.py'))
K,S,M,P,R,need=[W[n] for n in ('K','S','M','P','R','need')]
I=runpy.run_path(str(HERE/'update-agent-package-isolation.py'))
H=I['H'];C=P['C'];DATA=R['D'];DB=R['DB']
EDITOR_IDS=('jodit','suneditor')


def composition(offer,review,source,core_rows,independent):
    match=[t for t in review['transitions'] if t['source']==source]
    need(len(match)==1,'Exact vendor source required')
    old,new=match[0]['before'],review['target']
    effect=offer['database']['effect']
    need(offer['family']=='vendor' and (effect=='files-only' or
         effect=='configuration' and offer['id'] in EDITOR_IDS),
         'Unadmitted vendor database lifecycle')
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
    if offer['database']['effect']=='configuration':
        spec=V['registry_spec'](site,role,core_rows,offer['id'])
        need(spec['kind']=='editor' and spec['consumers']==['core:wysiwyg'],'Unadmitted editor registry')
    return W['component_projection'](site,role,old,new,baseline,candidate,core_rows,independent,
                                     privileged,('vendor',))


def rehearsal(root,stage_id,site,role,core,backend,components,component_rows,
              snapshot,der,openssl,runner,*,expected_offer_sha256,limits=None,transaction_job=None):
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
        if e['effect']=='configuration':
            return rehearse_editor(work,e,site,role,core_rows,independent,old,new,baseline,candidate,
                                    snapshot,runner,private,limits,transaction_job)
        archive={'path':'native-vendor.zip','bytes':e['archive']['bytes'],'sha256':e['archive']['sha256']}
        first,second=work/'baseline-site',work/'trial-site'
        for dest,inventory in ((first,baseline),(second,candidate)):
            dest.mkdir(mode=0o700)
            for name,row in inventory.items():
                target=dest==second and name in new
                K['transfer'](work/'target' if target else site,name,private if target else role,row,
                              private=target,dest=dest/name,dest_root=dest,sync=False)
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


def editor_settings(raw):
    value={'enabled':[],'fingerprints':{}} if raw is None else C['decode'](raw.encode('utf-8'))
    P['shape'](value,('enabled','fingerprints'),'Invalid editor settings')
    enabled,approvals=value['enabled'],value['fingerprints']
    need(type(enabled) is list and all(type(n) is str and n in EDITOR_IDS for n in enabled) and
         len(set(enabled))==len(enabled),'Invalid editor selection')
    if approvals==[]: approvals={}
    need(type(approvals) is dict and set(approvals)<=set(enabled) and
         all(P['digest'](h) for h in approvals.values()),'Invalid editor approvals')
    return enabled,approvals


def editor_record(db,ident):
    row=db.execute("SELECT format,payload,revision,updated_at FROM core_records "
                   "WHERE space='core' AND record_key='editors.json'").fetchone()
    if row is not None:
        need(row[0]=='json' and type(row[1]) is str and type(row[2]) is int and row[2]>0 and
             type(row[3]) is int and row[3]>=0,'Invalid editor configuration record')
    raw=None if row is None else row[1]
    enabled,approvals=editor_settings(raw)
    observation={'id':ident,'revision':0 if row is None else row[2],
                 'settings_sha256':None if raw is None else M['sha'](raw.encode('utf-8')),
                 'approval_present':ident in approvals}
    return row,enabled,approvals,observation


def compare_editor_data(before,after,ident,schema,report,seconds):
    """Allow only the selected approval removal; verify every other typed row."""
    need(ident in EDITOR_IDS and P['number'](schema) and type(seconds) is int and seconds>0,
         'Invalid editor data comparison context')
    deadline=time.monotonic()+seconds
    with DATA['readonly'](before,deadline) as a,DATA['readonly'](after,deadline) as b:
        for db in (a,b):
            need(db.execute('PRAGMA user_version').fetchone()==(schema,) and
                 db.execute('PRAGMA integrity_check').fetchall()==[('ok',)] and
                 db.execute('PRAGMA foreign_key_check').fetchone() is None,'Editor database integrity differs')
        query="SELECT type,name,tbl_name,sql FROM main.sqlite_schema ORDER BY type,name"
        need(a.execute(query).fetchall()==b.execute(query).fetchall(),'Editor schema changed')
        tables=DATA['tables'](a)
        need(tables==DATA['tables'](b) and set(tables['core_records'])==
             {'space','record_key','format','payload','revision','updated_at'},'Editor record schema differs')
        old,enabled,approvals,prior=editor_record(a,ident)
        new,selected,confirmed,current=editor_record(b,ident)
        changed=prior['approval_present']
        expected=dict(approvals);expected.pop(ident,None)
        need(selected==enabled and confirmed==expected and current['revision']==prior['revision']+int(changed)
             and not current['approval_present'],'Editor selection or approval transition differs')
        if changed:
            need(new is not None and new[3]>=old[3],'Editor revision timestamp regressed')
        else:
            need(old==new,'No-op editor lifecycle changed its record')
        expected_report={'id':ident,'handler':'revoke-approval','before':prior,'after':current,
                         'changed':changed,'activation_requested':False,
                         'state':'CONFIGURATION_REHEARSED_NOT_ACTIVATED'}
        need(M['canonical'](report)==M['canonical'](expected_report),'Native editor observation differs')
        count=0
        for table,cols in tables.items():
            where,args=('',()) if table!='core_records' else (
                ' WHERE NOT (space=? AND record_key=?)',('core','editors.json'))
            count+=DATA['compare_rows'](DATA['rows'](a,table,cols,where,args),
                                       DATA['rows'](b,table,cols,where,args),deadline)
        need(time.monotonic()<deadline,'Editor database comparison deadline exceeded')
        return {'existing_data_preserved':True,'unrelated_schema_preserved':True,'integrity':True,
                'foreign_keys':True,'approval_revoked':changed,'compared_rows':count}


def editor_asset(ident,receipt,inventory,spec):
    if receipt is None: return None
    prefix='vendor/'+ident+'/';editor=spec['editor']
    license=next(n for n in ('LICENSE','LICENSE.md','LICENSE.txt','LICENSE-MIT','LICENSE-MIT.txt')
                 if prefix+n in inventory and inventory[prefix+n]['bytes']>0)
    names=('package.json',editor['js'],editor['css'],license)
    hashes={n:inventory[prefix+n]['sha256'] for n in names}
    encoded=json.dumps(hashes,separators=(',',':'),ensure_ascii=True).replace('/','\\/')
    return {'version':receipt['version'],'fingerprint':M['sha'](encoded.encode('ascii'))}


def rehearse_editor(work,e,site,role,core_rows,independent,old,new,baseline,candidate,
                    snapshot,runner,private,limits,job):
    need(e['kind']=='editor' and e['backend']=='sqlite' and e['effect']=='configuration' and
         e['native_plan']==V['EDITOR_PLAN'] and e['native_plan']['activate'] is False and
         e['apply_authorized'] is False and callable(getattr(runner,'editor',None)),
         'Qualified specialized editor runner required')
    root=work.parent;ident=e['id']
    spec=V['registry_spec'](site,role,core_rows,ident)
    need(spec['kind']=='editor' and spec['consumers']==['core:wysiwyg'],'Unadmitted editor registry')
    total=sum(r['bytes'] for r in baseline.values())+sum(r['bytes'] for r in new.values())+2*snapshot['bytes']
    need(total<=limits['expanded_bytes'] and shutil.disk_usage(work).free>=total+limits['reserve_bytes'],
         'Editor rehearsal storage budget exceeded')
    trial=work/'baseline-site';trial.mkdir(mode=0o700)
    for name,row in baseline.items():
        K['transfer'](site,name,role,row,dest=trial/name,dest_root=trial,sync=False)
    K['verify_tree'](trial,private,baseline,True)
    S['private_parents'](trial,(trial/DB).parent)
    S['write_private'](trial/'data/layout.json',b'{"schema":"sps.storage","version":2}\n')
    K['transfer'](root,snapshot['path'],private,snapshot,private=True,dest=trial/DB,dest_root=trial,sync=False)
    report=runner.editor(trial,work)
    P['shape'](report,('review','configuration'),'Invalid native editor report')
    expected={'id':ident,'handler':'revoke-approval',
              'source':editor_asset(ident,e['source'],old,spec),
              'target':editor_asset(ident,e['target'],new,spec),
              'state':'REVIEWED_NOT_ACTIVATED','activate':False}
    need(M['canonical'](report['review'])==M['canonical'](expected),'Native editor asset review differs')
    image=work/'editor-after.sqlite3';DATA['no_sidecars'](image)
    sealed=I['measure'](work,image.name,private,limits['expanded_bytes'])
    need(sealed['bytes']>0,'Missing editor result')
    facts=compare_editor_data(root/snapshot['path'],image,ident,e['core']['schema'],
                              report['configuration'],limits['download_seconds'])
    K['transfer'](trial,DB,private,dict(snapshot,path=DB),private=True)
    K['verify_tree'](work/'target',private,new,True)
    need(K['verify_enrolled_core'](site,role,e['core'],limits)==core_rows,'Live core changed during editor rehearsal')
    R['verify_components'](site,role,independent);V['verify_source'](site,role,ident,old)
    K['transfer'](root,snapshot['path'],private,snapshot,private=True)
    if job is not None:
        job=Path(job)
        need(job.parent==root and job.resolve(strict=True)==job and
             job.name.startswith('package-job-') and len(job.name)==44,'Invalid editor transaction job')
        with K['directory'](job,[],private,True): pass
        K['transfer'](work,image.name,private,sealed,private=True,dest=job/'vendor-after.sqlite3',dest_root=job)
        S['fsync_dir'](job)
    receipt={'format':'skybridge.cms.vendor-rehearsal/1','state':'ISOLATED_VENDOR_REHEARSAL_PASSED',
             'operation':work.name,'package_operation':e['package_operation'],'id':ident,
             'source':e['source'],'target':e['target'],'core':e['core'],'backend':'sqlite','effect':'configuration',
             'offer_sha256':e['offer_sha256'],'manifest_sha256':e['manifest_sha256'],
             'snapshot_sha256':snapshot['sha256'],'trial_database_sha256':sealed['sha256'],
             'component_inventory_sha256':M['inventory_digest'](independent),
             'candidate_inventory_sha256':M['inventory_digest'](dict(sorted(candidate.items()))),
             'compatibility':{'state':'EDITOR_NATIVE_REVIEW_MATCHED'},'checks':facts,
             'activation_requested':False,'host_qualification_required':True,'apply_authorized':False}
    shutil.rmtree(trial);image.unlink()
    S['write_private'](work/'vendor-rehearsal.json',M['canonical'](receipt)+b'\n')
    S['fsync_dir'](work);S['fsync_dir'](root)
    return work,receipt


def check_transaction_receipt(receipt,j):
    need(receipt['id']==j['component'] and receipt['core']==j['core'] and receipt['effect']==j['effect'] and
         receipt['activation_requested'] is False and receipt['apply_authorized'] is False,
         'Vendor rehearsal contract differs')
    if j['effect']=='configuration':
        need(j['component'] in EDITOR_IDS and receipt['compatibility']['state']=='EDITOR_NATIVE_REVIEW_MATCHED' and
             P['digest'](receipt['trial_database_sha256']) and receipt['checks']['existing_data_preserved'] is True and
             receipt['checks']['unrelated_schema_preserved'] is True,'Editor rehearsal contract differs')
    else:
        need(j['effect']=='files-only' and receipt['trial_database_sha256']==j['backup_sha'] and
             receipt['compatibility']['state']=='VENDOR_NATIVE_REVIEW_MATCHED','Generic vendor rehearsal contract differs')


class VendorRunner(I['ReadOnlyRunner']):
    """Read-only generic review plus a distinct configuration-only editor command."""
    def editor(self,trial,work):
        need(self.active and self.family=='vendor','Inactive vendor runner')
        trial=self.review_source(trial,'baseline-site','vendor-review-');work=Path(work)
        need(work==trial.parent and trial not in self.copies,'Mismatched or reused editor workspace')
        owner={'uid':0,'gid':0};limit=self.limits['expanded_bytes'];meta=self.limits['manifest_bytes']
        e=C['decode'](K['metadata'](work,'vendor-review.json',owner,meta))
        raw=K['metadata'](work,'offer.json',owner,P['OFFER_LIMIT']);offer=P['parse_offer'](raw)
        manifest=K['metadata'](work,'manifest.json',owner,meta);review=M['parse_manifest'](manifest,offer)
        plan=K['metadata'](work,'editor-database-plan.json',owner,meta)
        need(e['kind']=='editor' and e['backend']=='sqlite' and e['effect']=='configuration' and
             e['operation']==work.name and e['id'] in EDITOR_IDS and e['id']==offer['id'] and
             e['target']==offer['target'] and e['source'] in offer['sources'] and
             offer['family']=='vendor' and offer['database']['effect']=='configuration' and
             offer['database']['backend']=='sqlite' and e['offer_sha256']==M['sha'](raw) and
             e['manifest_sha256']==M['sha'](manifest) and e['database_plan_sha256']==M['sha'](plan) and
             e['native_plan']==V['EDITOR_PLAN'] and
             M['parse_database_plan'](plan,offer,review)['native_plan']==V['EDITOR_PLAN'] and
             e['apply_authorized'] is False and e['activation_requested'] is False,'Editor receipt differs')
        target=review['target'];K['verify_tree'](work/'target',owner,target,True)
        item=self.prepare(trial)
        folder=item['folder'];code,data=folder/'code',folder/'data';extra=folder/'inputs'
        original=I['measure'](trial,DB,owner,limit)
        need(I['measure'](data,I['DB'],self.role,limit)['sha256']==original['sha256'],'Editor DB copy differs')
        extra.mkdir(mode=0o700);candidate=extra/'candidate';candidate.mkdir(mode=0o700)
        for name,row in target.items():
            K['transfer'](work/'target',name,owner,row,private=True,dest=candidate/name,dest_root=candidate)
        K['verify_tree'](candidate,owner,target,True)
        for path in [extra,*extra.rglob('*')]: path.chmod(0o555 if path.is_dir() else 0o444)
        args=('editor-config',e['id'],'-' if e['source'] is None else e['source']['version'],e['target']['version'])
        I['native_command'](args,True)
        runtime,identity=I['copy_runtime'](self.runtime,self.runtime_rows,folder,self.limits)
        unit='cms-rehearsal-'+uuid.uuid4().hex+'.service';active=folder/H['ACTIVE']
        S['write_private'](active,M['canonical']({'unit':unit,'folder_id':item['identity']})+b'\n')
        os.chown(active,0,0);S['fsync_dir'](folder);item['uncertain']=True
        try:
            result=I['invoke'](unit,runtime,code,data,extra,self.role,args,self.limits)
        except I['StopUncertain']:
            raise
        except BaseException:
            active.unlink();S['fsync_dir'](folder);item['uncertain']=False;raise
        else:
            active.unlink();S['fsync_dir'](folder);item['uncertain']=False
        expected=item['code_rows'];dirs=set()
        found=set(K['walk'](code,[],owner,False,lambda n:n=='data',dirs))
        wanted={p.as_posix() for name in expected for p in Path(name).parents if str(p)!='.'}
        need(found==set(expected) and dirs==wanted and not list((code/'data').iterdir()),
             'Editor baseline code changed')
        for name,row in expected.items(): K['transfer'](code,name,owner,row)
        K['verify_tree'](candidate,owner,target)
        DATA['no_sidecars'](data/I['DB'])
        sealed=I['measure'](data,I['DB'],self.role,limit)
        K['transfer'](data,I['DB'],self.role,sealed,private=True,
                      dest=work/'editor-after.sqlite3',dest_root=work)
        I['discard_runtime'](runtime,identity,self.runtime_rows,self.runtime,self.limits)
        return result
