#!/usr/bin/env python3
"""UPDATE-WEB-05: bridge signed vendor packages to existing native review.

No live code switch, database write, vendor execution or activation. The
first admitted vendor profile is files-only and the existing generic
registry contract. Editor/browser sets and DB effects need their existing
specialized native adapters and separate qualification.
"""
import os
from pathlib import Path
import runpy
import shutil
import tempfile

K=runpy.run_path(str(Path(__file__).with_name('update-agent-package-core.py')))
S,M,P,C,need=[K[n] for n in ('S','M','P','C','need')]
FORMAT='skybridge.cms.native-vendor/1'


def verify_source(site,role,ident,expected):
    root='vendor/'+ident;parts=root.split('/')
    with K['directory'](site,['vendor'],role) as fd:
        names=K['list_names'](fd)
        M['collision_check'](names)
        aliases=[n for n in names if n.casefold()==ident.casefold()]
        need(not aliases or aliases==[ident],'Conflicting vendor root')
        if not aliases:
            need(not expected,'Installed vendor absent')
            return
        need(bool(expected) and K['entry_type'](fd,ident)=='directory','Unmanaged vendor root')
    dirs={root};found=set(K['walk'](site,parts,role,False,lambda _:False,dirs))
    wanted={p.as_posix() for name in expected for p in Path(name).parents
            if len(p.parts)>=2 and p.parts[:2]==tuple(parts)}
    need(found==set(expected) and dirs==wanted,'Exact installed vendor inventory differs')
    for name,row in expected.items(): K['transfer'](site,name,role,row)


def contract(raw,ident,receipt,inventory):
    m=C['decode'](raw);prefix='vendor/'+ident+'/'
    need(type(m) is dict and m.get('format')==1 and m.get('id')==ident and
         m.get('version')==receipt['version'] and type(m.get('core_api')) is int and
         m['core_api']==receipt['api'] and receipt['schema'] is None and m.get('requires')==[],
         'Invalid vendor identity or autonomous contract')
    # Native package reviewer checks all metadata, dependency manifests,
    # licenses and SBOM. Bind its declared file inventory to the signed
    # external inventory here, before constructing the native archive.
    declared=M['inventory'](sorted(m['files'],key=lambda x:x['path']),M['member_path'])
    actual={n[len(prefix):]:dict(row,path=n[len(prefix):]) for n,row in inventory.items()
            if n!=prefix+'vendor.json'}
    need(declared==actual and bool(actual),'Vendor inner and signed inventories differ')
    need(all(not any(part.startswith('.') for part in M['member_path'](n)) and
             not M['db_material'](n) for n in inventory),'Unsupported hidden or database vendor member')
    for field in ('upstream_version','license','adapter_license'):
        need(type(m.get(field)) is str and m[field],'Missing vendor metadata')
    for field in ('capabilities','php_extensions'):
        need(type(m.get(field)) is list and all(type(v) is str for v in m[field]),
             'Invalid vendor metadata list')
    return m


def registered_spec(site,role,core_inventory,ident):
    path='system/core/vendor-registry.json'
    need(path in core_inventory,'Installed core vendor registry absent')
    raw=K['transfer'](site,path,role,core_inventory[path],limit=1048576)
    registry=C['decode'](raw)
    need(registry.get('format')==1 and type(registry.get('vendors')) is dict,
         'Invalid enrolled vendor registry')
    spec=registry['vendors'].get(ident)
    need(type(spec) is dict and (spec.get('kind')=='php-tree' or
         spec.get('kind')=='candidate' and spec.get('consumers')==[]),
         'Vendor requires specialized registered consumer adapter')
    return spec


def prepare_vendor(root,stage_id,site,role,installed,core,backend,components,der,openssl,limits=None):
    need(backend in P['BACKENDS'],'Invalid installed backend')
    limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    site=K['protected_site'](site,role);root=S['private_root'](root,site)
    stage,owner,offer,review,saved,evidence=K['reopen_stage'](
        root,stage_id,site,der,openssl,limits,families=('vendor',))
    ident=offer['id']
    need(offer['database']['effect']=='files-only' and offer['target']['schema'] is None and
         not offer['requires'] and review['database_plan'] is None and not review['database_inputs'],
         'Vendor database/configuration lifecycle requires native qualification')
    need(P['select_offer']([(offer,evidence[0],evidence[1])],'vendor',ident,installed,core,backend,components)
         is not None,'No exact compatible vendor transition')
    core_inventory=K['verify_enrolled_core'](site,role,core,limits)
    spec=registered_spec(site,role,core_inventory,ident)
    matches=[t for t in review['transitions'] if t['source']==installed]
    need(len(matches)==1,'Exact signed vendor source required')
    before=matches[0]['before'];after=review['target']
    verify_source(site,role,ident,before)
    member=f'vendor/{ident}/vendor.json';previous=None
    if installed is not None:
        previous=contract(K['transfer'](site,member,role,before[member],limit=1048576),
                          ident,installed,before)
        need(P['version_key']('vendor',installed['version'])<P['version_key']('vendor',offer['target']['version']),
             'Native managed vendor version must increase')
    manifest=contract(K['transfer'](stage/'tree','payload/'+member,owner,after[member],
                                    private=True,limit=1048576),ident,offer['target'],after)
    total=sum(r['bytes'] for r in after.values())
    need(2*total<=limits['expanded_bytes'] and shutil.disk_usage(root).free>=2*total+limits['reserve_bytes'],
         'Vendor preparation budget exceeded')
    work=Path(tempfile.mkdtemp(prefix='vendor-review-',dir=root));private={'uid':os.geteuid(),'gid':work.stat().st_gid}
    try:
        payload=work/'target';payload.mkdir(mode=0o700)
        for name,row in after.items():
            K['transfer'](stage/'tree','payload/'+name,owner,row,private=True,dest=payload/name,dest_root=payload)
        K['verify_tree'](payload,private,after,True)
        archive=K['build_native_zip'](work,'native-vendor.zip',
                                     {n:(payload,n,r) for n,r in after.items()},private,limits)
        verify_source(site,role,ident,before)
        need(K['verify_enrolled_core'](site,role,core,limits)==core_inventory,'Core changed during preparation')
        fields=('upstream_version','license','adapter_license','capabilities','php_extensions')
        receipt={'format':FORMAT,'state':'VENDOR_NATIVE_INPUTS_PREPARED_NOT_REVIEWED',
                 'operation':work.name,'package_operation':stage_id,'id':ident,
                 'source':installed,'target':offer['target'],'core':core,'backend':backend,
                 'offer_sha256':saved['offer_sha256'],'manifest_sha256':offer['artifact']['manifest_sha256'],
                 'registry_sha256':core_inventory['system/core/vendor-registry.json']['sha256'],
                 'kind':spec['kind'],'roots':['vendor/'+ident],
                 'metadata':{k:manifest[k] for k in fields},
                 'previous_upstream':None if previous is None else previous['upstream_version'],
                 'archive':archive,'effect':'files-only','native_review_required':True,
                 'activation_requested':False,'apply_authorized':False}
        for name,data in zip(('offer.json','offer.sig','manifest.json'),evidence): S['write_private'](work/name,data)
        S['write_private'](work/'vendor-review.json',M['canonical'](receipt)+b'\n')
        S['fsync_dir'](work);S['fsync_dir'](root)
        return work,receipt
    except BaseException:
        shutil.rmtree(work);S['fsync_dir'](root);raise


def check_native_review(e,review,compatible,previous):
    """Match native read-only archive/tree reports, not an activation grant."""
    need(e['state']=='VENDOR_NATIVE_INPUTS_PREPARED_NOT_REVIEWED' and
         e['apply_authorized'] is False and e['activation_requested'] is False,
         'Invalid vendor preparation authority')
    meta=e['metadata'];target=e['target'];ident=e['id']
    expected={'id':ident,'version':target['version'],'core_api':target['api'],
              **meta,'roots':e['roots'],'files':e['archive']['files'],
              'bytes':e['archive']['bytes'],'sha256':e['archive']['sha256'],
              'status':'REVIEWED_NOT_QUALIFIED'}
    need(review==expected,'Native vendor archive review differs')
    def shape(version,upstream):
        return {'id':ident,'version':version,'upstream_version':upstream,
                'kind':e['kind'],'status':'COMPATIBLE_NOT_ACTIVATED'}
    need(compatible==shape(target['version'],meta['upstream_version']),'Native vendor consumer compatibility differs')
    want=None if e['source'] is None else shape(e['source']['version'],e['previous_upstream'])
    need(previous==want,'Native installed vendor review differs')
    return {'state':'VENDOR_NATIVE_REVIEW_MATCHED','operation':e['operation'],'id':ident,
            'archive_sha256':review['sha256'],'backend':e['backend'],'effect':'files-only',
            'activation_requested':False,'protected_switch_required':True,'apply_authorized':False}
