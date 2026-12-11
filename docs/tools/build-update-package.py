#!/usr/bin/env python3
"""Build a deterministic, unsigned protocol-2 package from reviewed site trees.

The operator supplies exact source/target receipts; no live scan, native
execution, release signature, activation or publication is performed.
The output contains the immutable archive and a separate draft offer.
"""
import argparse
import hashlib
import os
from pathlib import Path
import runpy
import stat
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[2]
CLI=ROOT/'system/cli'
K=runpy.run_path(str(CLI/'update-agent-package-core.py'))
R=runpy.run_path(str(CLI/'update-agent-package-rehearsal.py'))
N=R['N'];S,M,P,C,need=[K[k] for k in ('S','M','P','C','need')]
FORMAT='skybridge.cms.package-build-recipe/1'
DRAFT_REVISION='0'*40


def separate(a,b):
    return a!=b and a not in b.parents and b not in a.parents


def canonical_dir(raw):
    need(type(raw) is str and raw.startswith('/'),'Explicit absolute reviewed tree required')
    p=Path(raw)
    need(str(p)==raw and p.resolve(strict=True)==p and p.is_dir(),'Noncanonical reviewed tree')
    return p


def belongs(path,family,ident):
    parts=path.split('/')
    if family=='module':
        return parts[:2]==['modules',ident] or len(parts)>4 and parts[0]=='templates' and parts[2:4]==['modules',ident]
    if family=='vendor': return parts[:2]==['vendor',ident]
    if family=='block': return parts[:4]==['system','core','service-blocks',ident]
    if family=='template': return parts[:2]==['templates',ident] and len(parts)>2 and parts[2]!='modules'
    return False


def measure(root,path,role,limit):
    with K['opened'](root,path,role) as (f,st):
        need(0<=st.st_size<=limit,'Reviewed file exceeds package budget')
        return {'path':path,'bytes':st.st_size,'sha256':hashlib.file_digest(f,'sha256').hexdigest()}


def checked_tree(desc,family,ident,output,limits):
    P['shape'](desc,('root','receipt'),'Invalid reviewed tree descriptor')
    if desc['receipt'] is None:
        need(desc['root'] is None and family in P['COMPONENTS'],'Invalid absent source')
        return None,None,{}
    receipt=P['receipt'](family,desc['receipt'])
    root=canonical_dir(desc['root'])
    need(separate(root,output),'Output must be outside all reviewed trees')
    st=root.stat();role={'uid':st.st_uid,'gid':st.st_gid}
    K['protected_site'](root,role)
    paths=K['core_paths'](root,role) if family.startswith('core-') else {
        p for p in R['independent_paths'](root,role) if belongs(p,family,ident)}
    need(0<len(paths)<=limits['members'],'Reviewed tree member budget exceeded')
    rows={};remaining=limits['expanded_bytes']
    for path in sorted(paths):
        M['owned']({'family':family,'id':ident},path)
        row=measure(root,path,role,remaining);remaining-=row['bytes'];rows[path]=row
    need(M['inventory_digest'](rows)==receipt['inventory_sha256'],'Reviewed source/target receipt differs')
    if family.startswith('core-'):
        K['verify_core'](root,role,{'family':family,'id':ident},rows,receipt)
    else:
        # Use the same metadata/ownership rules as the recipient, including
        # exact module-owned template fragments. No package PHP is executed.
        review={'target':rows,'members':{'payload/'+p:r for p,r in rows.items()}}
        M['validate_payload_metadata']({'family':family,'id':ident,'target':receipt},review,
            lambda p,limit:K['transfer'](root,p[len('payload/'):],role,rows[p[len('payload/'):]],limit=limit))
    return root,role,rows


def put_zip(z,name,raw):
    info=zipfile.ZipInfo(name,date_time=(1980,1,1,0,0,0))
    info.create_system=3;info.external_attr=(stat.S_IFREG|0o644)<<16
    info.compress_type=zipfile.ZIP_DEFLATED
    if isinstance(raw,bytes):
        z.writestr(info,raw,compresslevel=9)
    else:
        root,role,row=raw
        with K['opened'](root,row['path'],role) as (src,st),z.open(info,'w',force_zip64=True) as dst:
            need(st.st_size==row['bytes'],'Reviewed member length changed')
            h=hashlib.sha256();count=0
            for chunk in iter(lambda:src.read(S['CHUNK']),b''):
                count+=len(chunk);need(count<=row['bytes'],'Reviewed member grew')
                h.update(chunk);dst.write(chunk)
            need(count==row['bytes'] and h.hexdigest()==row['sha256'],'Reviewed member changed')


def build(recipe,output,limits=None):
    """Output is a new canonical directory; existing artifacts never change."""
    limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    P['shape'](recipe,('format','family','id','target','sources','compatible_core','requires','database'),
               'Invalid build recipe')
    need(recipe['format']==FORMAT,'Unsupported build recipe')
    family,ident=recipe['family'],recipe['id'];P['component_id'](family,ident)
    output=Path(output)
    need(output.is_absolute() and output.parent.resolve(strict=True)==output.parent and
         not output.exists() and not output.is_symlink(),'New external package output required')
    need(separate(ROOT,output),'Keep unsigned output outside the source checkout')
    target=recipe['target']['receipt'];P['receipt'](family,target)
    sources=recipe['sources'];need(type(sources) is list and bool(sources),'Reviewed source recipes required')
    root,role,after=checked_tree(recipe['target'],family,ident,output,limits)
    transitions=[]
    for desc in sources:
        _,_,before=checked_tree(desc,family,ident,output,limits)
        transitions.append({'receipt':desc['receipt'],'files':list(before.values()),
                            'delete':sorted(set(before)-set(after))})
    db=recipe['database']
    P['shape'](db,('effect','backend','native_plan','inputs_root','inputs'),'Invalid database build recipe')
    effect,backend=db['effect'],db['backend'];native=db['native_plan'];inputs=db['inputs']
    if family in ('block','template'):
        need(effect=='files-only' and target['schema'] is None,'Block/template packages are files-only')
    if family.startswith('core-'):
        need(effect in ('files-only','migration'),'Unsupported core configuration plan')
    inputs=M['inventory'](inputs,M['migration_path'])
    input_files={}
    if inputs:
        ir=canonical_dir(db['inputs_root']);need(separate(ir,output),'Database inputs overlap output')
        st=ir.stat();irole={'uid':st.st_uid,'gid':st.st_gid};K['protected_site'](ir,irole)
        K['verify_tree'](ir,irole,inputs)
        for path,row in inputs.items():
            K['transfer'](ir,path,irole,row)
            input_files[path]=(ir,irole,row)
    else:
        need(db['inputs_root'] is None,'Unexpected empty migration input root')
    plan=None;plan_raw=None
    offer={'format':P['OFFER_FORMAT'],'family':family,'id':ident,'target':target,
           'sources':[d['receipt'] for d in sources],'compatible_core':recipe['compatible_core'],
           'requires':recipe['requires'],'database':{'effect':effect,'backend':backend,'plan_sha256':None},
           'artifact':{'file':'','bytes':1,'sha256':'0'*64,'manifest_sha256':'0'*64,'revision':DRAFT_REVISION}}
    if effect=='files-only':
        need(native is None and not inputs,'Files-only recipe cannot contain a database plan')
    else:
        need(type(native) is dict and bool(native),'Explicit reviewed native database plan required')
        plan_raw=M['canonical']({'format':M['PLAN_FORMAT'],'family':family,'id':ident,'backend':backend,
            'effect':effect,'target':target,'sources':offer['sources'],'inputs':list(inputs.values()),'native_plan':native})
        plan={'path':'database/plan.json','bytes':len(plan_raw),'sha256':M['sha'](plan_raw)}
        offer['database']['plan_sha256']=plan['sha256']
    manifest=M['canonical']({'format':M['FORMAT'],'family':family,'id':ident,'target':target,
        'files':list(after.values()),'sources':transitions,
        'database':{'effect':effect,'backend':backend,'plan':plan,'inputs':list(inputs.values())}})
    offer['artifact']['manifest_sha256']=M['sha'](manifest)
    offer['artifact']['file']=P['artifact_path'](offer)
    offer=P['parse_offer'](M['canonical'](offer))
    review=M['parse_manifest'](manifest,offer)
    if plan is not None: M['parse_database_plan'](plan_raw,offer,review)
    # The current native SQLite core consumer accepts only the exact
    # declared schema chain. PostgreSQL plan packaging is contract-only.
    if family.startswith('core-') and backend in ('any','sqlite'):
        path='system/core/schema-contract.json'
        need(path in after,'Reviewed core schema contract required')
        contract=C['decode'](K['transfer'](root,path,role,after[path],limit=limits['manifest_bytes']))
        for source in offer['sources']: N['core_inputs'](offer,review,source,contract,native)
    members={'manifest.json':manifest,**input_files}
    if plan is not None: members[plan['path']]=plan_raw
    for name,row in review['members'].items():
        if name.startswith('payload/'): members[name]=(root,role,row)
    need(set(members)=={'manifest.json',*review['members']} and
         len(members)<=limits['members'] and len(manifest)<=limits['manifest_bytes'] and
         (plan_raw is None or len(plan_raw)<=limits['manifest_bytes']) and
         sum(len(x) if isinstance(x,bytes) else x[2]['bytes'] for x in members.values())<=limits['expanded_bytes'],
         'Package construction exceeds budget')
    with tempfile.TemporaryDirectory(prefix='.cms-package-build-',dir=output.parent) as tmp:
        tmp=Path(tmp);out=tmp/'result';out.mkdir(mode=0o700)
        archive=out/'downloads'/offer['artifact']['file'];archive.parent.mkdir(parents=True,mode=0o700)
        with archive.open('xb') as f:
            os.fchmod(f.fileno(),0o600)
            with zipfile.ZipFile(f,'w',compression=zipfile.ZIP_DEFLATED,compresslevel=9) as z:
                for name,data in sorted(members.items()): put_zip(z,name,data)
            f.flush();os.fsync(f.fileno())
        size=archive.stat().st_size;need(size<=limits['archive_bytes'],'Archive exceeds transport budget')
        with archive.open('rb') as f: digest=hashlib.file_digest(f,'sha256').hexdigest()
        offer['artifact'].update(bytes=size,sha256=digest)
        wire=M['canonical'](offer);offer=P['parse_offer'](wire)
        stage=tmp/'review';stage.mkdir(mode=0o700)
        proof=S['stage_verified'](archive,offer,stage,limits)
        S['write_private'](out/'offer-draft.json',wire)
        S['write_private'](out/'build-receipt.json',M['canonical']({
            'format':1,'state':'UNSIGNED_PACKAGE_VERIFIED','offer_draft_sha256':M['sha'](wire),
            'proof':proof,'publication_authorized':False}))
        for directory,_,_ in os.walk(out,topdown=False): S['fsync_dir'](Path(directory))
        need(not output.exists() and not output.is_symlink(),'Output already exists')
        out.rename(output);S['fsync_dir'](output.parent)
    return offer


if __name__=='__main__':
    os.umask(0o077)
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--recipe',required=True,type=Path);parser.add_argument('--output',required=True,type=Path)
    args=parser.parse_args()
    recipe=C['decode'](args.recipe.read_bytes())
    offer=build(recipe,args.output)
    print('UNSIGNED_PACKAGE_VERIFIED '+offer['artifact']['file'])
