#!/usr/bin/env python3
"""Signed template/thematic-block preparation with common composition review.

No database access, activation, registration mutation or live switch.
The core catalogue holds distribution defaults. Signed block manifests can
supply their own contracts without claiming ownership of a core file.
"""
import os
from pathlib import Path
import re
import runpy
import shutil
import tempfile

R=runpy.run_path(str(Path(__file__).with_name('update-agent-package-rehearsal.py')))
K,S,M,P,C,need=[R[n] for n in ('K','S','M','P','C','need')]
FORMAT='skybridge.cms.native-composition/1'
THEME=re.compile(r'[a-z][a-z0-9-]*\Z')
CATALOGUES={'template':'templates/themes.json','block':'system/core/service-blocks.json'}


def owned_root(family,ident):
    need(family in CATALOGUES and type(ident) is str and THEME.fullmatch(ident) and ident!='admin',
         'Unsupported native composition identity')
    return ('templates/' if family=='template' else 'system/core/service-blocks/')+ident


def owned_member(offer,name):
    M['owned'](offer,name)
    need(not M['db_material'](name),'Technical block/template cannot own database material')
    return name


def component_tree(site,role,family,ident):
    """Enumerate the owned files and directories; never adopt module fragments."""
    root=owned_root(family,ident);parts=root.split('/')
    with K['directory'](site,parts[:-1],role) as fd:
        names=K['list_names'](fd)
        M['collision_check'](names)
        aliases=[n for n in names if n.casefold()==ident.casefold()]
        if not aliases: return set(),set()
        need(aliases==[ident] and K['entry_type'](fd,ident)=='directory','Conflicting component root')
    def skip(name):
        return family=='template' and name==root+'/modules'
    dirs={root};found=set(K['walk'](site,parts,role,False,skip,dirs))
    return found,dirs


def verify_source(site,role,family,ident,expected):
    root=owned_root(family,ident)
    wanted={p.as_posix() for name in expected for p in Path(name).parents
            if p.as_posix()==root or p.as_posix().startswith(root+'/')}
    found,dirs=component_tree(site,role,family,ident)
    need(found==set(expected) and dirs==wanted,'Exact installed composition component differs')
    for n,row in expected.items(): K['transfer'](site,n,role,row)


def packaged_block_contract(catalog, path, descriptor):
    ident=path.split('/')[-2]
    need(type(descriptor) is dict and descriptor.get('format')==1 and descriptor.get('id')==ident and
         path==owned_root('block',ident)+'/block.json','Invalid packaged block identity')
    spec={k:v for k,v in descriptor.items() if k not in ('format','id')}
    version=P['version_key']('block',spec.get('version'))
    baseline=catalog['blocks'].get(ident)
    if baseline is None:
        catalog['selected'].append(ident)
    else:
        need(version>P['version_key']('block',baseline['version']) or spec==baseline,
             'Conflicting packaged block release')
    catalog['blocks'][ident]=spec


def catalogue_contract(offer,catalog,after,components):
    family,ident=offer['family'],offer['id'];target=offer['target'];root=owned_root(family,ident)
    need(target['schema'] is None and offer['database']['effect']=='files-only',
         'Templates and pure thematic blocks require a files-only transition')
    for name in after: owned_member(offer,name)
    if family=='template':
        need(type(catalog) is dict and type(catalog.get(ident)) is str and catalog[ident].strip(),
             'Theme is not registered by the enrolled core')
        need(target['api']==1 and not offer['requires'],'Unsupported theme core contract')
        return {'label':catalog[ident]}
    need(type(catalog) is dict and catalog.get('format')==2 and type(catalog.get('blocks')) is dict and
         type(catalog.get('selected')) is list,'Invalid enrolled block catalogue')
    spec=catalog['blocks'].get(ident)
    need(type(spec) is dict and spec.get('api')==target['api'] and spec.get('version')==target['version'],
         'Block target contract needs a coordinated core catalogue transition')
    operations=spec.get('operations');deps=spec.get('dependencies')
    need(type(operations) is dict and (type(deps) is dict or deps==[]),'Invalid block catalogue contract')
    deps=deps or {}
    members=['service.php']+(['api.php'] if operations else [])+spec.get('sources',[])+spec.get('assets',[])
    if root+'/block.json' in after: members.append('block.json')
    need(len(members)==len(set(members)) and
         set(after)=={root+'/'+n for n in members},'Block files differ from native catalogue')
    signed={r['id']:r for r in offer['requires'] if r['family']=='block'}
    need(set(signed)==set(deps) and len(offer['requires'])==len(signed),
         'Block signed dependencies differ from native catalogue')
    for name,pin in deps.items():
        d=signed[name];installed=components.get(('block',name));actual=catalog['blocks'].get(name)
        need(installed is not None and type(actual) is dict and
             installed['api']==actual['api']==pin['api']==d['api'] and
             installed['version']==actual['version'] and
             P['version_key']('block',d['min_version'])>=P['version_key']('block',pin['min_version']) and
             all(actual['operations'].get(op,{}).get('version')==v for op,v in pin['operations'].items()),
             'Block dependency contract differs')
    return {'version':spec['version'],'api':spec['api'],'deployed':ident in catalog['selected'],
            'dependencies':deps,'operations':{n:r['version'] for n,r in operations.items()}}


def prepare_composition(root,stage_id,site,role,installed,core,backend,components,component_rows,der,openssl,limits=None):
    """Compose a complete disposable code-only candidate, never the live DB.

    component_rows is the independently enrolled inventory of all independent
    components, including module-owned presentation fragments. Exact sources
    and complete target are verified; no component can write core catalogues.
    """
    need(backend in P['BACKENDS'],'Invalid installed backend')
    limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    site=K['protected_site'](site,role);root=S['private_root'](root,site)
    stage,owner,offer,review,saved,evidence=K['reopen_stage'](
        root,stage_id,site,der,openssl,limits,families=('block','template'))
    family,ident=offer['family'],offer['id'];owned=owned_root(family,ident)
    need(P['select_offer']([(offer,evidence[0],evidence[1])],family,ident,installed,core,backend,components)
         is not None,'No exact compatible component transition')
    core_rows=K['verify_enrolled_core'](site,role,core,limits)
    independent=M['inventory'](component_rows,R['component_path'])
    R['verify_components'](site,role,independent)
    path=CATALOGUES[family]
    need(path in core_rows,'Missing enrolled composition catalogue')
    catalog=C['decode'](K['transfer'](site,path,role,core_rows[path],limit=limits['manifest_bytes']))
    matches=[t for t in review['transitions'] if t['source']==installed]
    need(len(matches)==1,'Exact signed component source required')
    before,after=matches[0]['before'],review['target']
    for n in before: owned_member(offer,n)
    verify_source(site,role,family,ident,before)
    need(all(independent.get(n)==row for n,row in before.items()),'Source absent from enrolled composition')
    if family=='template':
        # Existing module-owned fragments are retained unchanged, even if a
        # complete replacement of theme-owned files deletes old resources.
        need(not any(n.startswith(owned+'/modules/') for n in after),'Module fragment claimed by theme')
        if installed is None:
            need(not any(n.startswith(owned+'/') for n in independent),
                 'Unregistered or fragment-only theme root requires explicit adoption')
    retained={n:r for n,r in independent.items() if n not in before}
    if family=='block':
        # Read only files in the enrolled inventory or the verified target.
        for inventory,source,source_role,staged in ((retained,site,role,False),(after,stage/'tree',owner,True)):
            for name,row in inventory.items():
                if not re.fullmatch(r'system/core/service-blocks/[^/]+/block\.json',name): continue
                member='payload/'+name if staged else name
                descriptor=C['decode'](K['transfer'](source,member,source_role,row,private=staged,
                                                     limit=limits['manifest_bytes']))
                packaged_block_contract(catalog,name,descriptor)
    spec=catalogue_contract(offer,catalog,after,components)
    setup_declared=False
    if family=='template':
        member=owned+'/template.json'
        meta=C['decode'](K['transfer'](stage/'tree','payload/'+member,owner,after[member],
                                      private=True,limit=1048576))
        setup_declared='setup' in meta
    need(not set(after)&(set(retained)|set(core_rows)),'Overlapping component ownership')
    candidate={**core_rows,**retained,**after}
    M['collision_check'](candidate)
    total=sum(r['bytes'] for r in candidate.values())+sum(r['bytes'] for r in after.values())
    need(total<=limits['expanded_bytes'] and len(candidate)<=limits['members'] and
         shutil.disk_usage(root).free>=total+limits['reserve_bytes'],'Composition review budget exceeded')
    work=Path(tempfile.mkdtemp(prefix='composition-review-',dir=root));private={'uid':os.geteuid(),'gid':work.stat().st_gid}
    try:
        target=work/'target';target.mkdir(mode=0o700)
        for n,row in after.items():
            K['transfer'](stage/'tree','payload/'+n,owner,row,private=True,dest=target/n,dest_root=target)
        K['verify_tree'](target,private,after,True)
        trial=work/'candidate';trial.mkdir(mode=0o700)
        for n,row in candidate.items():
            from_target=n in after
            K['transfer'](target if from_target else site,n,private if from_target else role,row,
                          private=from_target,dest=trial/n,dest_root=trial)
        K['verify_tree'](trial,private,candidate,True)
        need(K['verify_enrolled_core'](site,role,core,limits)==core_rows,'Core changed during preparation')
        verify_source(site,role,family,ident,before);R['verify_components'](site,role,independent)
        receipt={'format':FORMAT,'state':'COMPOSITION_NATIVE_INPUTS_PREPARED_NOT_REVIEWED',
                 'operation':work.name,'package_operation':stage_id,'family':family,'id':ident,
                 'source':installed,'target':offer['target'],'core':core,'backend':backend,'effect':'files-only',
                 'offer_sha256':saved['offer_sha256'],'manifest_sha256':offer['artifact']['manifest_sha256'],
                 'catalogue_sha256':core_rows[path]['sha256'],'contract':spec,
                 'candidate_inventory_sha256':M['inventory_digest'](dict(sorted(candidate.items()))),
                 'target_files':{n:r['sha256'] for n,r in after.items()},
                 'module_fragments_preserved':True,'setup_declared':setup_declared,'setup_applied':False,
                 'activation_requested':False,'apply_authorized':False}
        for name,data in zip(('offer.json','offer.sig','manifest.json'),evidence): S['write_private'](work/name,data)
        S['write_private'](work/'composition-review.json',M['canonical'](receipt)+b'\n')
        S['fsync_dir'](work);S['fsync_dir'](root)
        return work,receipt
    except BaseException:
        shutil.rmtree(work);S['fsync_dir'](root);raise


def check_native_review(e,report):
    need(e['state']=='COMPOSITION_NATIVE_INPUTS_PREPARED_NOT_REVIEWED' and
         e['apply_authorized'] is False and e['setup_applied'] is False and e['activation_requested'] is False,
         'Invalid composition preparation authority')
    P['shape'](report,('family','id','version','api','files','setup_declared','state'),
               'Invalid native composition report')
    need(report['family']==e['family'] and report['id']==e['id'] and
         report['version']==e['target']['version'] and report['api']==e['target']['api'] and
         report['files']==e['target_files'] and report['state']=='REVIEWED_NOT_ACTIVATED' and
         type(report['setup_declared']) is bool and report['setup_declared']==e['setup_declared'],
         'Native composition review differs')
    return {'state':'COMPOSITION_NATIVE_REVIEW_MATCHED','family':e['family'],'id':e['id'],
            'operation':e['operation'],'backend':e['backend'],'setup_applied':False,
            'activation_requested':False,'protected_switch_required':True,'apply_authorized':False}
