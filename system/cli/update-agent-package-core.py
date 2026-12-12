#!/usr/bin/env python3
"""UPDATE-WEB-03: revalidate a prepared core package and reconstruct target.

The output is an isolated core candidate, not an installed site. No live
SQL, activation, directory switch or maintenance/service command is issued.
A subsequent native rehearsal and the protected executor are mandatory.
"""
from contextlib import contextmanager
import hashlib
import os
from pathlib import Path
import re
import runpy
import shutil
import stat
import tempfile
import zipfile

S = runpy.run_path(str(Path(__file__).with_name('update-agent-package-stage.py')))
M = S['M']; P = S['P']; C = P['C']; need = C['require']
STAGE_ID = re.compile(r'package-[a-z0-9_]{8}')
# Reuse the reviewed root definitions; omit independent component roots.
ROOT_FILES = M['CORE_ROOT_FILES']
TEMPLATE_FILES = M['CORE_TEMPLATE_FILES']
PRIVILEGED = M['PRIVILEGED']


def role_ok(s,role,directory,private=False):
    need((s.st_uid,s.st_gid)==(role['uid'],role['gid']) and not s.st_mode&0o7022,
         'Unprotected package path')
    need(stat.S_ISDIR(s.st_mode) if directory else
         stat.S_ISREG(s.st_mode) and s.st_nlink==1,'Special or linked package path')
    if private:
        need(stat.S_IMODE(s.st_mode)==(0o700 if directory else 0o600),
             'Private package mode changed')


def stamp(s):
    return (s.st_dev,s.st_ino,s.st_mode,s.st_uid,s.st_gid,s.st_size,s.st_mtime_ns,s.st_ctime_ns,s.st_nlink)


@contextmanager
def directory(root,parts,role,private=False):
    fd=os.open(root,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
    try:
        role_ok(os.fstat(fd),role,True,private)
        for part in parts:
            child=os.open(part,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW,dir_fd=fd)
            os.close(fd);fd=child
            role_ok(os.fstat(fd),role,True,private)
        yield fd
    finally:
        os.close(fd)


@contextmanager
def opened(root,relative,role,private=False):
    parts=M['member_path'](relative)
    with directory(root,parts[:-1],role,private) as parent:
        fd=os.open(parts[-1],os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK,dir_fd=parent)
        with os.fdopen(fd,'rb') as f:
            start=os.fstat(f.fileno());role_ok(start,role,False,private)
            yield f,start
            need(stamp(os.fstat(f.fileno()))==stamp(start),'Package file changed while reading')
            need(stamp(os.stat(parts[-1],dir_fd=parent,follow_symlinks=False))==stamp(start),
                 'Package file replaced while reading')


def transfer(root,relative,role,expected,*,private=False,dest=None,dest_root=None,limit=None,sync=True):
    """Read or copy a single protected, exact receipt. Never follow links.

    Durable copies are the default. Only disposable rehearsal copies and
    an unpublished switch tree with its own final sync barrier may defer
    the per-file fsync. No receipt, rollback input or published file may
    rely on an unsynchronized copy.
    """
    need(type(sync) is bool and (sync or dest is not None),'Invalid copy durability')
    with opened(root,relative,role,private) as (f,start):
        need(start.st_size==expected['bytes'],'Package file size differs')
        if limit is not None:
            need(start.st_size<=limit,'Package metadata budget exceeded')
        h=hashlib.sha256();count=0;parts=[] if limit is not None else None
        out=None
        try:
            if dest is not None:
                need(dest_root is not None,'Missing private destination root')
                S['private_parents'](dest_root,dest.parent)
                out=dest.open('xb');os.fchmod(out.fileno(),0o600)
            while True:
                b=f.read(S['CHUNK'])
                if not b: break
                count+=len(b);need(count<=expected['bytes'],'Package file grew')
                h.update(b)
                if parts is not None: parts.append(b)
                if out is not None: out.write(b)
            need(count==expected['bytes'] and h.hexdigest()==expected['sha256'],
                 'Package file digest differs')
            if out is not None:
                out.flush()
                if sync: os.fsync(out.fileno())
        finally:
            if out is not None: out.close()
        return b''.join(parts) if parts is not None else None


def metadata(root,name,role,limit):
    with opened(root,name,role,True) as (f,s):
        need(s.st_size<=limit,'Oversized staging metadata')
        raw=f.read(limit+1)
        need(len(raw)==s.st_size and not f.read(1),'Staging metadata length differs')
        return raw


def entry_type(fd,name):
    s=os.stat(name,dir_fd=fd,follow_symlinks=False)
    return 'directory' if stat.S_ISDIR(s.st_mode) else 'file'


def list_names(fd):
    with os.scandir(fd) as entries:
        return sorted(e.name for e in entries)


def walk(root,parts,role,private,skip,dirs=None):
    """Descriptor-based path enumeration; excluded subtrees are never opened."""
    with directory(root,parts,role,private) as fd:
        before=stamp(os.fstat(fd));names=list_names(fd)
        M['collision_check'](names)
        for name in names:
            path='/'.join([*parts,name]);M['member_path'](path)
            if skip(path):
                continue
            if entry_type(fd,name)=='directory':
                if dirs is not None: dirs.add(path)
                yield from walk(root,[*parts,name],role,private,skip,dirs)
            else:
                # The subsequent byte pass checks file type, mode and digest.
                yield path
        need(stamp(os.fstat(fd))==before,'Package directory changed while enumerating')


def verify_tree(root,role,expected,private=False):
    dirs=set()
    actual=set(walk(root,[],role,private,lambda _:False,dirs))
    expected_dirs={p.as_posix() for name in expected for p in Path(name).parents if str(p)!='.'}
    need(actual==set(expected) and dirs==expected_dirs,
         'Staged tree contains missing or unexpected members')
    for path,row in expected.items():
        transfer(root,path,role,row,private=private)


def core_paths(root,role):
    # Read only exact core-owned roots. Independently installed components,
    # site data and privileged updater source stay outside the projection.
    def exclude(path):
        return (path=='system/core/service-blocks' or
                path=='templates/admin/modules' or
                (path.startswith('system/cli/') and path.split('/')[-1] in PRIVILEGED))
    with directory(root,[],role) as fd:
        names=list_names(fd)
        for n in names:
            if n.casefold() in {p.casefold() for p in ROOT_FILES|{'system','vid','templates'}}:
                need(n in ROOT_FILES|{'system','vid','templates'},'Case-colliding core root')
        files={n for n in names if n in ROOT_FILES}
        for name in ('system','vid'):
            if name in names:
                need(entry_type(fd,name)=='directory','Invalid core directory')
                files.update(walk(root,[name],role,False,exclude))
        if 'templates' in names:
            with directory(root,['templates'],role) as t:
                tn=list_names(t)
                for n in tn:
                    if n.casefold() in {p.casefold() for p in TEMPLATE_FILES|{'admin'}}:
                        need(n in TEMPLATE_FILES|{'admin'},'Case-colliding core template')
                files.update('templates/'+n for n in tn if n in TEMPLATE_FILES)
                if 'admin' in tn:
                    need(entry_type(t,'admin')=='directory','Invalid admin template')
                    files.update(walk(root,['templates','admin'],role,False,exclude))
    return files


CORE_IDENTITY_LIMITS={'VERSION':256,'system/core/db.php':1048576}


def verify_core_identity(identity,receipt):
    need(set(identity)==set(CORE_IDENTITY_LIMITS),'Missing core identity files')
    need(C['release_identity'](identity['VERSION'])==(receipt['version'],receipt['build']),
         'Installed core VERSION differs')
    schemas=re.findall(rb'const CMS_DB_SCHEMA=(\d+);',identity['system/core/db.php'])
    need(len(schemas)==1 and int(schemas[0])==receipt['schema'],'Core schema declaration differs')


def verify_core(root,role,offer,expected,receipt):
    actual=core_paths(root,role)
    need(actual==set(expected),'Installed core inventory differs from signed source')
    M['collision_check'](actual)
    for path in actual: M['owned'](offer,path)
    identity={}
    for path,row in expected.items():
        raw=transfer(root,path,role,row,limit=CORE_IDENTITY_LIMITS.get(path))
        if path in CORE_IDENTITY_LIMITS: identity[path]=raw
    verify_core_identity(identity,receipt)


def verify_enrolled_core(site,role,receipt,limits):
    """Hash every protected file once per check; revalidate the same tree."""
    P['receipt']('core-full',receipt)
    site=protected_site(site,role)
    rows={};stamps={};identity={};total=0
    paths=sorted(core_paths(site,role))
    need(len(paths)<=limits['members'],'Core inventory budget exceeded')
    M['collision_check'](paths)
    for name in paths:
        M['owned']({'family':'core-full','id':'core'},name)
        with opened(site,name,role) as (f,st):
            total+=st.st_size
            need(total<=limits['expanded_bytes'],'Core inventory byte budget exceeded')
            h=hashlib.sha256();count=0
            if name in CORE_IDENTITY_LIMITS:
                limit=CORE_IDENTITY_LIMITS[name]
                need(st.st_size<=limit,'Package metadata budget exceeded')
                raw=f.read(limit+1);count=len(raw);h.update(raw)
                identity[name]=raw
            else:
                while True:
                    block=f.read(S['CHUNK'])
                    if not block: break
                    count+=len(block);need(count<=st.st_size,'Core source grew');h.update(block)
            need(count==st.st_size,'Core source size changed')
            rows[name]={'path':name,'bytes':count,'sha256':h.hexdigest()}
            stamps[name]=stamp(st)
    need(M['inventory_digest'](rows)==receipt['inventory_sha256'],'Enrolled core inventory differs')
    verify_core_identity(identity,receipt)
    # The first pass has already checked every byte against the enrolled
    # digest. Do not reread it: independently enumerate and check the same
    # protected inode, ownership, size, mtime and ctime for every member.
    # This is scoped to this call only; no persistent hash/stamp cache.
    need(core_paths(site,role)==set(paths),'Core inventory changed during verification')
    for name in paths:
        with opened(site,name,role) as (_,st):
            need(stamp(st)==stamps[name],'Core member changed during verification')
    return rows


def build_native_zip(work,filename,members,role,limits):
    """Deterministic root-relative archive from independently verified rows.

    members maps destination -> (protected source root, relative path, row).
    No payload execution, no compression expansion or live-path extraction.
    """
    need(filename in ('native-module.zip','native-vendor.zip'),'Invalid native archive name')
    M['collision_check'](members)
    total=sum(row['bytes'] for _,_,row in members.values())
    need(total<=limits['expanded_bytes'] and len(members)<=limits['members'] and
         shutil.disk_usage(work).free>=total+limits['reserve_bytes'],'Native ZIP budget exceeded')
    path=work/filename
    with path.open('xb') as f:
        os.fchmod(f.fileno(),0o600)
        with zipfile.ZipFile(f,'w',compression=zipfile.ZIP_STORED,allowZip64=True) as z:
            for dest,(root,src,row) in sorted(members.items()):
                info=zipfile.ZipInfo(dest,(1980,1,1,0,0,0));info.create_system=3
                info.external_attr=(stat.S_IFREG|0o644)<<16
                info.file_size=row['bytes']
                with opened(root,src,role,True) as (inp,st),z.open(info,'w',force_zip64=row['bytes']>=2**31) as out:
                    need(st.st_size==row['bytes'],'Native ZIP source size differs')
                    h=hashlib.sha256();count=0
                    while True:
                        block=inp.read(S['CHUNK'])
                        if not block: break
                        count+=len(block);need(count<=row['bytes'],'Native ZIP source grew')
                        h.update(block);out.write(block)
                    need(count==row['bytes'] and h.hexdigest()==row['sha256'],'Native ZIP source digest differs')
        f.flush();os.fsync(f.fileno())
    size=path.stat().st_size
    need(size<=limits['archive_bytes'],'Native ZIP exceeds archive budget')
    with path.open('rb') as f: digest=hashlib.file_digest(f,'sha256').hexdigest()
    return {'bytes':size,'sha256':digest,'files':{n:r['bytes'] for n,(_,_,r) in sorted(members.items())}}


def read_stage_offer(root,stage_id,site,der,openssl,*,families):
    """Select a signed offer only; this does not verify its payload or receipt.

    Callers must never authorize, copy or execute payload from this result.
    The chosen native handler must independently call reopen_stage before
    preparing anything. No validation result is cached across calls.
    """
    root=S['private_root'](root,site)
    need(type(stage_id) is str and STAGE_ID.fullmatch(stage_id),'Invalid package operation identity')
    stage=root/stage_id
    need(stage.resolve(strict=True)==stage,'Invalid private package location')
    role={'uid':os.geteuid(),'gid':stage.stat().st_gid}
    with directory(stage,[],role,True) as fd:
        need(set(list_names(fd))=={'package.zip','offer.json','offer.sig','manifest.json','tree','stage.json'},
             'Incomplete or unexpected staging operation')
    raw=metadata(stage,'offer.json',role,P['OFFER_LIMIT'])
    sig=metadata(stage,'offer.sig',role,64)
    offer=P['verify_offer'](raw,sig,der,openssl)
    need(offer['family'] in families,'Unexpected retained package family')
    return stage,role,offer,raw,sig


def reopen_stage(root,stage_id,site,der,openssl,limits,*,families=('core-full','core-cumulative')):
    stage,role,offer,raw,sig=read_stage_offer(root,stage_id,site,der,openssl,families=families)
    a=offer['artifact']
    need(a['bytes']<=limits['archive_bytes'],'Archive exceeds preparation budget')
    transfer(stage,'package.zip',role,a,private=True)
    manifest=metadata(stage,'manifest.json',role,limits['manifest_bytes'])
    review=M['parse_manifest'](manifest,offer)
    total=len(manifest)+sum(r['bytes'] for r in review['members'].values())
    need(total<=limits['expanded_bytes'] and len(review['members'])+1<=limits['members'],
         'Retained package exceeds staging budget')
    expected={'format':'skybridge.cms.package-stage/1','state':'STAGED_NOT_INSTALLED',
        'operation':stage_id,'offer_sha256':M['sha'](raw),'target':offer['target'],
        'family':offer['family'],'id':offer['id'],'database_effect':offer['database']['effect'],
        'database_backend':offer['database']['backend'],'archive_sha256':a['sha256'],
        'manifest_sha256':a['manifest_sha256'],'archive_bytes':a['bytes'],'expanded_bytes':total,
        'payload_members':len(review['members']),
        'transitions':[{'source':t['source'],'changes':{k:len(v) for k,v in t['changes'].items()}}
                       for t in review['transitions']],
        'native_review_required':True,'apply_authorized':False}
    saved=metadata(stage,'stage.json',role,limits['manifest_bytes'])
    need(M['canonical'](C['decode'](saved))==M['canonical'](expected),'Staging receipt differs')
    with directory(stage,['tree'],role,True):
        pass
    verify_tree(stage/'tree',role,review['members'],True)
    if review['database_plan'] is not None:
        plan=transfer(stage/'tree','database/plan.json',role,review['database_plan'],
                      private=True,limit=limits['manifest_bytes'])
        M['parse_database_plan'](plan,offer,review)
    return stage,role,offer,review,expected,(raw,sig,manifest)


def protected_site(site,role):
    site=Path(site)
    P['shape'](role,('uid','gid'),'Invalid trusted code role')
    need(all(P['number'](v,0) for v in role.values()),'Invalid trusted code identity')
    need(site.is_absolute() and site.resolve(strict=True)==site,'Invalid site root')
    for parent in site.parents:
        s=parent.stat()
        need(stat.S_ISDIR(s.st_mode) and s.st_uid in (0,role['uid']) and
             (not s.st_mode&0o022 or (s.st_uid==0 and s.st_mode&stat.S_ISVTX)),
             'Unprotected site ancestor')
    role_ok(site.stat(),role,True)
    return site


def prepare_core(root,stage_id,site,role,installed,backend,der,openssl,limits=None):
    """Materialize exact target code from a signed baseline and private stage.

    installed/role/backend are independently trusted host observations, not
    request fields. The actual live schema is not attested by this code
    preparation. The future executor must hold maintenance and writer fences,
    revalidate catalogue, baseline and native DB plan before switching.
    """
    limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    site=protected_site(site,role);root=S['private_root'](root,site)
    stage,stage_role,offer,review,stage_receipt,evidence=reopen_stage(root,stage_id,site,der,openssl,limits)
    P['receipt'](offer['family'],installed)
    need(backend in P['BACKENDS'] and offer['database']['backend'] in ('any',backend) and
         P['core_matches'](offer['compatible_core'],installed),'Core source incompatible')
    need(not offer['requires'],'Dependent component plan requires separate review')
    matching=[t for t in review['transitions'] if t['source']==installed]
    need(len(matching)==1,'Exact signed core baseline required')
    source=matching[0];before=source['before'];after=review['target']
    need({'VERSION','system/core/db.php','index.php','.htaccess'}<=set(before),'Incomplete installed core baseline')
    verify_core(site,role,offer,before,installed)
    extra={p:r for p,r in review['members'].items() if p.startswith('database/')}
    total=sum(r['bytes'] for r in after.values())+sum(r['bytes'] for r in extra.values())
    need(len(after)+len(extra)<=limits['members'] and total<=limits['expanded_bytes'] and
         shutil.disk_usage(root).free>=total+limits['reserve_bytes'],'Core preparation budget exceeded')
    work=Path(tempfile.mkdtemp(prefix='core-review-',dir=root))
    try:
        target=work/'target';target.mkdir(mode=0o700)
        for path,row in after.items():
            remote='payload/'+path
            if remote in review['members']:
                transfer(stage/'tree',remote,stage_role,row,private=True,dest=target/path,dest_root=target)
            else:
                need(offer['family']=='core-cumulative' and before.get(path)==row,
                     'Unshipped target file differs from source')
                transfer(site,path,role,row,dest=target/path,dest_root=target)
        for path,row in extra.items():
            transfer(stage/'tree',path,stage_role,row,private=True,dest=work/path,dest_root=work)
        work_role={'uid':os.geteuid(),'gid':work.stat().st_gid}
        verify_tree(target,work_role,after,True)
        version=transfer(target,'VERSION',work_role,after['VERSION'],private=True,limit=256)
        need(C['release_identity'](version)==(offer['target']['version'],offer['target']['build']),
             'Reconstructed target VERSION differs')
        db=transfer(target,'system/core/db.php',work_role,after['system/core/db.php'],private=True,limit=1048576)
        schemas=re.findall(rb'const CMS_DB_SCHEMA=(\d+);',db)
        need(len(schemas)==1 and int(schemas[0])==offer['target']['schema'],'Target schema declaration differs')
        # A concurrent official deployment can invalidate a review. Recheck
        # exact live bytes after reconstruction. This is still not a writer
        # fence or permission to apply the candidate later without rechecking.
        verify_core(site,role,offer,before,installed)
        plan={'format':'skybridge.cms.core-review/1','state':'CORE_PREPARED_NOT_INSTALLED',
              'operation':work.name,'package_operation':stage_id,
              'offer_sha256':stage_receipt['offer_sha256'],
              'archive_sha256':offer['artifact']['sha256'],'manifest_sha256':offer['artifact']['manifest_sha256'],
              'source':installed,'target':offer['target'],'family':offer['family'],
              'backend':backend,'database':offer['database'],'changes':source['changes'],
              'target_bytes':total,'scope':'core-owned-files-only',
              'live_database_verified':False,'native_rehearsal_required':True,
              'catalogue_revalidation_required':True,'apply_authorized':False}
        for filename,raw in zip(('offer.json','offer.sig','manifest.json'),evidence):
            S['write_private'](work/filename,raw)
        for directory_name,_,_ in os.walk(work,topdown=False):
            S['fsync_dir'](Path(directory_name))
        S['write_private'](work/'review.json',M['canonical'](plan)+b'\n')
        S['fsync_dir'](work);S['fsync_dir'](root)
        return work,plan
    except BaseException:
        shutil.rmtree(work);S['fsync_dir'](root)
        raise
