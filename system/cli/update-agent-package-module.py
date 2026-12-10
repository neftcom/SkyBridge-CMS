#!/usr/bin/env python3
"""UPDATE-WEB-04: admit signed module inputs to the existing native ZIP review.

Preparation only. No PHP execution, live DB access, activation, registration,
filesystem switch or apply authority. Native review must run on an isolated
copy. The eventual protected host must recheck the complete deployment,
catalogue, database state, native plan and writer fences before application.
"""
import os
from pathlib import Path
import re
import runpy
import shutil
import stat
import tempfile
import zipfile

K=runpy.run_path(str(Path(__file__).with_name('update-agent-package-core.py')))
S,M,P,C,need=[K[n] for n in ('S','M','P','C','need')]
FORMAT='skybridge.cms.native-module/1'
THEME=re.compile(r'[a-z][a-z0-9_-]*\Z')
TEMPLATE=re.compile(r'templates/[a-z][a-z0-9_-]*/modules/[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*/'
                    r'(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-][a-zA-Z0-9._-]*'
                    r'\.(?:php|css|js|svg|png|jpg|jpeg|webp|gif|woff2|json|txt)\Z')


def module_member(ident,path):
    parts=M['member_path'](path)
    need(all(not p.startswith('.') for p in parts),'Native module archive rejects hidden members')
    M['owned']({'family':'module','id':ident},path)
    if parts[0]=='modules':
        need(parts[2].casefold() not in ('migrations','update'),
             'Temporary migration material cannot be part of installed module inventory')
    else:
        need(TEMPLATE.fullmatch(path),'Invalid native module template member')
    return path


def roots(ident,inventory):
    return sorted({'/'.join(n.split('/')[:4]) for n in inventory if n.startswith('templates/')})+['modules/'+ident]


def child_directory(fd,name):
    names=K['list_names'](fd)
    M['collision_check'](names)
    aliases=[n for n in names if n.casefold()==name.casefold()]
    if not aliases:
        return False
    need(aliases==[name] and K['entry_type'](fd,name)=='directory','Conflicting module-owned directory')
    return True


def module_paths(site,role,ident):
    """Enumerate all owned roots including orphan fragments in other themes.

    Only namespace parents are inspected outside this module; unrelated
    module contents and live data are never read.
    """
    found=set();dirs=set()
    with K['directory'](site,[],role) as fd:
        need(child_directory(fd,'modules') and child_directory(fd,'templates'),
             'Missing installed component namespace')
    def include(parts):
        dirs.add('/'.join(parts))
        found.update(K['walk'](site,parts,role,False,lambda _:False,dirs))
    with K['directory'](site,['modules'],role) as fd:
        if child_directory(fd,ident):
            include(['modules',ident])
    with K['directory'](site,['templates'],role) as fd:
        names=K['list_names'](fd);M['collision_check'](names)
        themes=[n for n in names if THEME.fullmatch(n)]
        for theme in themes:
            need(K['entry_type'](fd,theme)=='directory','Invalid theme namespace')
            with K['directory'](site,['templates',theme],role) as t:
                if not child_directory(t,'modules'):
                    continue
            with K['directory'](site,['templates',theme,'modules'],role) as t:
                if child_directory(t,ident):
                    include(['templates',theme,'modules',ident])
    M['collision_check'](found)
    return found,dirs


def verify_source(site,role,ident,before):
    expected_dirs={p.as_posix() for name in before for p in Path(name).parents
                   if (len(p.parts)>=2 and p.parts[:2]==('modules',ident)) or
                      (len(p.parts)>=4 and p.parts[0]=='templates' and p.parts[2:4]==('modules',ident))}
    found,dirs=module_paths(site,role,ident)
    need(found==set(before) and dirs==expected_dirs,'Exact installed module inventory differs')
    for name,row in before.items():
        module_member(ident,name);K['transfer'](site,name,role,row)


def manifest_contract(raw,ident,receipt,inventory):
    m=C['decode'](raw)
    need(type(m) is dict and m.get('id')==ident and m.get('version')==receipt['version'] and
         type(m.get('api')) is int and m['api']==receipt['api'],'Module manifest identity differs')
    storage=m.get('storage');target=m.get('schema_version');base=m.get('schema_base',1)
    need(storage in ('none','records','sql') and P['number'](base,1,999999) and
         P['number'](target,base,999999) and (storage=='sql' or base==target==1) and
         receipt['schema']==(target if storage=='sql' else None),
         'Invalid module storage declaration')
    steps=m.get('schema_steps',{})
    if steps==[]: steps={}
    need(type(steps) is dict and len(steps)==target-base and
         all(P['digest'](steps.get(str(v))) for v in range(base+1,target+1)),
         'Invalid module forward schema receipt chain')
    need(m.get('requires',[])==[],'Cross-module dependencies are not supported by native CMS')
    templates=m.get('template_files',[])
    need(type(templates) is list and all(type(n) is str for n in templates) and
         sorted(templates)==sorted(n for n in inventory if n.startswith('templates/')),
         'Module template inventory differs')
    prefix='modules/'+ident+'/'
    for name in inventory: module_member(ident,name)
    if storage=='sql':
        need(prefix+'schema.sql' in inventory and
             (base==target or prefix+'schema-current.sql' in inventory),'Missing module installation schema')
    else:
        need(not any(n.startswith(prefix) and n.lower().endswith('.sql') for n in inventory),
             'Non-SQL module contains SQL material')
    return {'storage':storage,'schema':target,'base':base,'steps':steps,'manifest':m}


def check_block_pins(offer,contract):
    pins=contract['manifest'].get('core_blocks',{})
    if pins==[]: pins={}
    need(type(pins) is dict,'Invalid thematic block pin catalogue')
    signed={r['id']:r for r in offer['requires'] if r['family']=='block'}
    need(set(pins)==set(signed),'Signed thematic dependencies differ from module manifest')
    for name,pin in pins.items():
        P['shape'](pin,('api','min_version'),'Invalid thematic block pin')
        d=signed[name]
        need(type(pin['api']) is int and d['api']==pin['api'] and
             P['version_key']('block',d['min_version'])>=P['version_key']('block',pin['min_version']),
             'Signed thematic dependency is weaker than native requirement')
    # The native module layer currently forbids dependencies on other modules.
    need(not any(r['family']=='module' for r in offer['requires']),
         'Cross-module dependencies are not supported by native CMS')


def selected_inputs(offer,review,installed,previous,target,native):
    storage=target['storage'];schema=target['schema'];base=target['base'];steps=target['steps']
    sources=[r['schema'] for r in offer['sources'] if r is not None]
    if storage=='sql':
        need(all(type(v) is int and base<=v<=schema for v in sources),
             'Unsupported module source schema')
        oldest=min(sources,default=schema)
        union={str(v):steps[str(v)] for v in range(oldest+1,schema+1)}
        current=0 if installed is None else installed['schema']
    else:
        need(all(v is None for v in sources),'Module storage transition is not admitted')
        union={};current=0 if installed is None else 1
    if previous is not None:
        need(previous['storage']==storage and previous['schema']==current and
             previous['base']==base and all(steps.get(v)==d for v,d in previous['steps'].items()),
             'Installed module storage or schema history differs')
    effect=offer['database']['effect']
    need(offer['database']['backend'] in ('any','sqlite'),'Native PostgreSQL modules not qualified')
    # Native attach writes the module registration, operation receipt and
    # disabled state even for stateless packages. A new component or attach
    # must not be presented as a pure byte-only update.
    required='migration' if union or (None in offer['sources'] and storage in ('sql','records')) else 'configuration'
    if effect=='files-only':
        need(installed is not None and None not in offer['sources'] and not union and
             native is None and not review['database_inputs'],'Files-only module cannot register or migrate')
    else:
        need(effect==required,'Module database effect differs from native lifecycle')
        P['shape'](native,('format','storage','steps','activate'),'Invalid signed native module plan')
        need(native=={'format':FORMAT,'storage':storage,'steps':union,'activate':False},
             'Signed native module plan differs')
    expected={f'database/migrations/{int(v):06d}.sql':h for v,h in union.items()}
    inputs=review['database_inputs']
    need(set(inputs)==set(expected) and all(inputs[p]['sha256']==h and inputs[p]['bytes']>0
                                          for p,h in expected.items()),'Module SQL inventory differs')
    selected={str(v):union[str(v)] for v in range(current+1,schema+1)} if current and union else {}
    return current,selected


def native_zip(work,ident,inventory,selected,inputs,role,limits):
    """Translate verified bytes to the existing root-relative ZIP contract."""
    members={n:(n,row) for n,row in inventory.items()}
    for version,digest in selected.items():
        name=f'{int(version):06d}.sql';src='database/migrations/'+name
        dest=f'modules/{ident}/migrations/'+name
        need(inputs[src]['sha256']==digest,'Native ZIP migration differs')
        members[dest]=(src,inputs[src])
    M['collision_check'](members)
    total=sum(row['bytes'] for _,row in members.values())
    need(total<=limits['expanded_bytes'] and len(members)<=limits['members'] and
         shutil.disk_usage(work).free>=total+limits['reserve_bytes'],'Native ZIP budget exceeded')
    path=work/'native-module.zip'
    with path.open('xb') as f:
        os.fchmod(f.fileno(),0o600)
        with zipfile.ZipFile(f,'w',compression=zipfile.ZIP_STORED,allowZip64=True) as z:
            for dest,(src,row) in sorted(members.items()):
                root=work if src.startswith('database/') else work/'target'
                info=zipfile.ZipInfo(dest,(1980,1,1,0,0,0));info.create_system=3
                info.external_attr=(stat.S_IFREG|0o644)<<16
                info.file_size=row['bytes']
                with K['opened'](root,src,role,True) as (inp,st),z.open(info,'w',force_zip64=row['bytes']>=2**31) as out:
                    need(st.st_size==row['bytes'],'Native ZIP source size differs')
                    h=K['hashlib'].sha256();count=0
                    while True:
                        block=inp.read(S['CHUNK'])
                        if not block: break
                        count+=len(block);need(count<=row['bytes'],'Native ZIP source grew')
                        h.update(block);out.write(block)
                    need(count==row['bytes'] and h.hexdigest()==row['sha256'],'Native ZIP source digest differs')
        f.flush();os.fsync(f.fileno())
    size=path.stat().st_size
    need(size<=limits['archive_bytes'],'Native ZIP exceeds archive budget')
    with path.open('rb') as f: digest=K['hashlib'].file_digest(f,'sha256').hexdigest()
    return {'bytes':size,'sha256':digest,'files':{n:r['bytes'] for n,(_,r) in sorted(members.items())}}


def prepare_module(root,stage_id,site,role,installed,core,backend,components,der,openssl,limits=None):
    """Reopen signed stage, check exact source and derive native review ZIP.

    The caller supplies independently enrolled core/component receipts.
    This is still preparation; native read-only review and isolated rehearsal
    must prove the database/registration state before applying anything.
    """
    need(backend=='sqlite','Native PostgreSQL modules not qualified')
    limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    site=K['protected_site'](site,role);root=S['private_root'](root,site)
    stage,owner,offer,review,saved,evidence=K['reopen_stage'](
        root,stage_id,site,der,openssl,limits,families=('module',))
    ident=offer['id']
    need(P['select_offer']([(offer,evidence[0],evidence[1])],'module',ident,installed,core,backend,components)
         is not None,'No exact compatible module transition')
    # Check the real core identity rather than relying solely on caller data.
    raw=K['opened']
    with raw(site,'VERSION',role) as (f,st):
        need(st.st_size<=256,'Invalid installed core VERSION')
        need(C['release_identity'](f.read(257))==(core['version'],core['build']),'Installed core VERSION differs')
    with raw(site,'system/core/db.php',role) as (f,st):
        need(st.st_size<=1048576,'Invalid installed core schema source')
        v=re.findall(rb'const CMS_DB_SCHEMA=(\d+);',f.read(1048577))
        need(len(v)==1 and int(v[0])==core['schema'],'Installed core schema differs')
    matches=[t for t in review['transitions'] if t['source']==installed]
    need(len(matches)==1,'Exact signed module source required')
    before=matches[0]['before'];after=review['target']
    verify_source(site,role,ident,before)
    member=f'modules/{ident}/module.json'
    previous=None
    if installed is not None:
        need(member in before,'Installed module manifest absent')
        previous=manifest_contract(K['transfer'](site,member,role,before[member],limit=1048576),
                                   ident,installed,before)
    target=manifest_contract(K['transfer'](stage/'tree','payload/'+member,owner,after[member],
                                          private=True,limit=1048576),ident,offer['target'],after)
    check_block_pins(offer,target)
    native=None
    if review['database_plan'] is not None:
        data=K['transfer'](stage/'tree','database/plan.json',owner,review['database_plan'],
                           private=True,limit=limits['manifest_bytes'])
        native=M['parse_database_plan'](data,offer,review)['native_plan']
    current,selected=selected_inputs(offer,review,installed,previous,target,native)
    total=sum(r['bytes'] for r in after.values())+sum(r['bytes'] for r in review['database_inputs'].values())
    need(2*total<=limits['expanded_bytes'] and shutil.disk_usage(root).free>=2*total+limits['reserve_bytes'],
         'Module preparation budget exceeded')
    work=Path(tempfile.mkdtemp(prefix='module-review-',dir=root));private={'uid':os.geteuid(),'gid':work.stat().st_gid}
    try:
        payload=work/'target';payload.mkdir(mode=0o700)
        for name,row in after.items():
            K['transfer'](stage/'tree','payload/'+name,owner,row,private=True,dest=payload/name,dest_root=payload)
        K['verify_tree'](payload,private,after,True)
        for version in selected:
            name=f'database/migrations/{int(version):06d}.sql'
            K['transfer'](stage/'tree',name,owner,review['database_inputs'][name],private=True,
                          dest=work/name,dest_root=work)
        archive=native_zip(work,ident,after,selected,review['database_inputs'],private,limits)
        verify_source(site,role,ident,before)
        receipt={'format':FORMAT,'state':'MODULE_NATIVE_INPUTS_PREPARED_NOT_REVIEWED',
                 'operation':work.name,'package_operation':stage_id,'id':ident,'source':installed,'target':offer['target'],
                 'offer_sha256':saved['offer_sha256'],'manifest_sha256':offer['artifact']['manifest_sha256'],
                 'core':core,'backend':backend,'effect':offer['database']['effect'],
                 'storage':target['storage'],'native_from':current,'native_target':target['schema'],
                 'native_steps':selected,'native_base':target['base'],'native_chain':target['steps'],
                 'base_sql_sha256':after[f'modules/{ident}/schema.sql']['sha256'] if target['storage']=='sql' else None,
                 'roots':roots(ident,after),'old_roots':roots(ident,before) if before else [],
                 'block_pins':target['manifest'].get('core_blocks',{}),'archive':archive,
                 'activation_requested':False,'native_review_required':True,'apply_authorized':False}
        for name,data in zip(('offer.json','offer.sig','manifest.json'),evidence): S['write_private'](work/name,data)
        S['write_private'](work/'module-review.json',M['canonical'](receipt)+b'\n')
        S['fsync_dir'](work);S['fsync_dir'](root)
        return work,receipt
    except BaseException:
        shutil.rmtree(work);S['fsync_dir'](root);raise


def check_native_review(evidence,review):
    """Bind the existing PHP ZIP observation to the exact admitted input."""
    need(evidence['apply_authorized'] is False and evidence['activation_requested'] is False,
         'Invalid preparation authority')
    P['shape'](review,('id','version','current','api','schema','installed','requires',
                      'core_blocks','files','roots','migrations','sha256'),'Invalid native module review')
    source=evidence['source'];target=evidence['target'];ident=evidence['id'];steps=evidence['native_steps']
    need((review['id'],review['version'],review['current'],review['api'],review['schema'],review['installed'])==
         (ident,target['version'],None if source is None else source['version'],target['api'],
          evidence['native_target'],evidence['native_from']) and
         review['sha256']==evidence['archive']['sha256'] and review['files']==evidence['archive']['files'] and
         review['roots']==evidence['roots'] and review['requires']==[],'Native module review differs from signed preparation')
    expected={v:{'member':f'modules/{ident}/migrations/{int(v):06d}.sql','sha256':h} for v,h in steps.items()}
    need(({} if review['migrations']==[] else review['migrations'])==expected,'Native module migration review differs')
    pins=evidence['block_pins'] or {};actual=review['core_blocks']
    if actual==[]: actual={}
    need(type(actual) is dict and set(actual)==set(pins),'Native thematic block review differs')
    for name,pin in pins.items():
        r=actual[name]
        need(type(r) is dict and r.get('state')=='ready' and r.get('required')==pin,
             'Native thematic block not ready')
    return {'state':'MODULE_NATIVE_REVIEW_MATCHED','operation':evidence['operation'],
            'package_operation':evidence['package_operation'],'id':ident,'native_archive_sha256':review['sha256'],
            'activation_requested':False,'isolated_apply_rehearsal_required':True,'apply_authorized':False}
