#!/usr/bin/env python3
"""Root-side transaction engine. Never execute release Python or PHP as root."""
import ctypes
import hashlib
import json
import os
from pathlib import Path
import re
import runpy
import shutil
import socket
import stat
import struct
import subprocess
import tempfile
import time
import uuid
import zipfile

HEX = re.compile(r'[a-f0-9]{64}\Z')
ID = re.compile(r'[a-f0-9]{32}\Z')
OUTER = {'.htaccess','folder.php','index.php','release.json','release.zip','template.php'}
EXCLUDED = {'data','install','update','migration-work','.git','.well-known','docs','tests','downloads','demo','.cms-update-fence','.cms-update-agent'}
PROTECTED_DATA = {'data/layout.json','data/.htaccess'}
IDENTITY = runpy.run_path(str(Path(__file__).resolve().with_name('update-agent-contract.py')))


def need(ok, message):
    if not ok:
        raise ValueError(message)


def peer(sock): return struct.unpack('3i',sock.getsockopt(socket.SOL_SOCKET,socket.SO_PEERCRED,struct.calcsize('3i')))


def record(kind,data=b''):
    need(len(data)<=65535,'Oversized FastCGI record')
    return struct.pack('!BBHHBB',1,kind,1,len(data),0,0)+data


def param(name,value):
    a,b=name.encode(),str(value).encode()
    def size(n): return bytes([n]) if n<128 else struct.pack('!I',n|0x80000000)
    return size(len(a))+size(len(b))+a+b


def exact(s,n):
    b=bytearray()
    while len(b)<n:
        part=s.recv(n-len(b));need(part,'Truncated socket response');b.extend(part)
    return bytes(b)


def connect_fpm(path,check_peer,timeout=30):
    """Type=simple may be active before FPM has bound and started listening.

    Retry only transient socket startup failures. Never retry a wrong peer,
    invalid socket path, permission failure or application/protocol failure.
    """
    p=Path(path);deadline=time.monotonic()+timeout;last=None
    while True:
        remaining=deadline-time.monotonic()
        if remaining<=0:
            raise TimeoutError(f'FPM socket not ready within {timeout:g}s: {p}') from last
        s=socket.socket(socket.AF_UNIX,socket.SOCK_STREAM)
        try:
            need(p.is_absolute() and p.resolve(strict=False)==p,'Invalid FPM socket path')
            need(stat.S_ISSOCK(p.lstat().st_mode),'Invalid FPM socket')
            s.settimeout(min(1,remaining));s.connect(str(p))
        except (FileNotFoundError,ConnectionRefusedError,BlockingIOError,TimeoutError) as error:
            s.close();last=error
            time.sleep(min(.1,max(0,deadline-time.monotonic())))
            continue
        except BaseException:
            s.close();raise
        try:
            need(check_peer(peer(s)),'FPM socket belongs to another service')
            s.settimeout(30);return s
        except BaseException:
            s.close();raise


def fcgi_probe(path,site,check_peer,timeout=30):
    script=str(site/'system/update-agent-probe.php')
    params={'SCRIPT_FILENAME':script,'SCRIPT_NAME':'/system/update-agent-probe.php','REQUEST_METHOD':'GET','REQUEST_URI':'/system/update-agent-probe.php','DOCUMENT_ROOT':str(site),'SERVER_PROTOCOL':'HTTP/1.1','REMOTE_ADDR':'127.0.0.1','SKYBRIDGE_UPDATE_PROBE':'1'}
    with connect_fpm(path,check_peer,timeout) as s:
        s.sendall(record(1,struct.pack('!HB5x',1,0))+record(4,b''.join(param(k,v) for k,v in params.items()))+record(4)+record(5))
        out=bytearray();err=bytearray()
        while True:
            v,t,r,n,pad,res=struct.unpack('!BBHHBB',exact(s,8));need(v==1 and r==1,'Invalid FastCGI response')
            b=exact(s,n);exact(s,pad)
            if t==6: out.extend(b)
            elif t==7: err.extend(b)
            elif t==3:
                need(len(b)==8 and struct.unpack('!IB3x',b)==(0,0),'FPM probe failed');break
            else: raise ValueError('Unexpected FastCGI response')
            need(len(out)+len(err)<=65536,'Oversized FPM probe response')
        need(not err,'FPM probe emitted errors')
        h,sep,body=bytes(out).partition(b'\r\n\r\n');need(sep and all(not line.lower().startswith(b'status:') or line.split()[1]==b'200' for line in h.split(b'\r\n')),'FPM probe HTTP failure')
        return IDENTITY['decode'](body)


def fsync_dir(path):
    fd = os.open(path, os.O_RDONLY | os.O_DIRECTORY)
    try: os.fsync(fd)
    finally: os.close(fd)


def atomic(path, value, mode=0o600):
    with tempfile.NamedTemporaryFile(dir=path.parent, delete=False) as f:
        tmp = Path(f.name)
        try:
            os.fchmod(f.fileno(), mode)
            f.write(json.dumps(value, ensure_ascii=False, separators=(',',':')).encode()); f.flush(); os.fsync(f.fileno())
            os.replace(tmp,path); fsync_dir(path.parent)
        finally: tmp.unlink(missing_ok=True)


def read(path):
    if not path.exists(): return None
    need(path.is_file() and not path.is_symlink(),'Invalid private state')
    return json.loads(path.read_bytes())


def digest(path):
    with path.open('rb') as f: return hashlib.file_digest(f,'sha256').hexdigest()


def remove(path):
    path.unlink(missing_ok=True); fsync_dir(path.parent)


def valid_name(name):
    return isinstance(name,str) and bool(name) and all(p not in ('','.','..') for p in name.split('/')) and not any(c in name for c in ('\\',':','\0')) and all(32<=ord(c)!=127 for c in name)


def zip_members(z):
    files={}
    for i in z.infolist():
        n=i.filename
        need(n==i.orig_filename and valid_name(n) and not i.is_dir() and not i.flag_bits&1 and stat.S_IFMT(i.external_attr>>16) in (0,stat.S_IFREG) and n not in files,'Unsafe ZIP member')
        files[n]=i
    for n in files:
        need(not any(str(p) in files for p in Path(n).parents if str(p)!='.'),'ZIP path collision')
    return files


def verified_bundle(outer, sha, work, *, historical=False):
    need(HEX.fullmatch(sha) and digest(outer)==sha,'Bundle digest mismatch')
    payload=work/'payload.zip'
    with zipfile.ZipFile(outer) as z:
        need(set(zip_members(z))==OUTER,'Unexpected folder bundle')
        meta=json.loads(z.read('release.json'))
        need(set(meta)=={'base','target','version','zip','files','prior'} and type(meta['base']) is int and type(meta['target']) is int and 0<meta['base']<=meta['target'] and isinstance(meta['version'],str) and HEX.fullmatch(meta['zip']),'Invalid release manifest')
        launchers={n:hashlib.sha256(z.read(n)).hexdigest() for n in OUTER-{'release.zip'}}
        with z.open('release.zip') as inp,payload.open('xb') as out:
            shutil.copyfileobj(inp,out);out.flush();os.fsync(out.fileno())
    need(digest(payload)==meta['zip'],'Payload digest mismatch')
    with zipfile.ZipFile(payload) as z:
        names=zip_members(z); files=meta['files']
        need(isinstance(files,dict) and set(names)==set(files),'Payload inventory mismatch')
        need(PROTECTED_DATA|{'VERSION','system/core/db.php','system/cli/database-update.php','index.php','.htaccess'}<=set(files),'Incomplete package')
        need(historical or 'system/build-id.txt' not in files,'Obsolete split build metadata')
        for name,sha256 in files.items():
            need(name.split('/')[0] not in EXCLUDED-{'data','update'} and isinstance(sha256,str) and HEX.fullmatch(sha256),'Unexpected payload path')
            with z.open(name) as f: need(hashlib.file_digest(f,'sha256').hexdigest()==sha256,'Payload member digest mismatch')
        need(z.getinfo('VERSION').file_size<=256,'Excessive application identity')
        if historical and 'system/build-id.txt' in files:
            need(z.getinfo('system/build-id.txt').file_size<=12,'Excessive archived build identity')
            version, build = IDENTITY['archived_release_identity'](z.read('VERSION'), z.read('system/build-id.txt'))
        else:
            version, build = IDENTITY['release_identity'](z.read('VERSION'))
        need(version==meta['version'],'Build metadata mismatch')
        match=re.search(rb'const CMS_DB_SCHEMA=(\d+);',z.read('system/core/db.php'))
        need(match and int(match[1])==meta['target'],'Schema metadata mismatch')
        updates={n:h for n,h in files.items() if n.startswith('update/')}
        if updates:
            need({'update/.htaccess','update/manifest.json'}<=set(updates),'Missing temporary update manifest')
            manifest=json.loads(z.read('update/manifest.json'))
            need(isinstance(manifest,dict) and set(manifest)=={'format','files'} and manifest['format']==1 and isinstance(manifest['files'],dict),'Invalid migration manifest')
            need(updates=={'update/.htaccess':updates['update/.htaccess'],'update/manifest.json':updates['update/manifest.json']}|
                 {'update/'+n:h for n,h in manifest['files'].items()},'Temporary update inventory mismatch')
            for n,h in manifest['files'].items():
                need(re.fullmatch(r'(?:core|modules/[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*)/[0-9]{6}\.sql',n) and isinstance(h,str) and HEX.fullmatch(h),'Invalid migration member')
            need(z.read('update/.htaccess')==b'Require all denied\nOptions -Indexes\n','Unprotected update source')
        files={n:h for n,h in files.items() if n not in updates}
    return {'build':build,'version':meta['version'],'schema':meta['target'],'base':meta['base'],'files':files,'bundle':sha,'payload':meta['zip'],'launchers':launchers|{'release.zip':meta['zip']},'update_files':updates}


# Static admission for a files-only transition. A same-number core schema is
# not enough: SQL, shipped data, migration tools and module storage contracts
# must also remain unchanged. Actual installed module receipts are checked
# separately by the native read-only database plan.
def patch_storage_inventory(record):
    fixed = {'system/core/db.php','system/core/db-update.php',
             'system/core/db-migrations.php','system/cli/database-update.php',
             'system/core/schema-contract.json','system/core/module-defaults.json','system/core/page-seed.json'}
    return {n:h for n,h in record['files'].items()
            if n in fixed or n.startswith(('data/','system/database/'))
            or n.endswith('.sql') or re.fullmatch(r'system/core/(?:module-schema-|schema-)[^/]+',n)}


def transition_kind(offer, old, target):
    transition = IDENTITY['transition_contract'](offer)
    if transition is None:
        return 'database-update'
    need(transition['schema']==target['schema']
         and IDENTITY['version_key'](target['version'])>=IDENTITY['version_key'](old['version']),
         'Signed transition schema or version differs')
    kind=transition['kind']
    if kind=='database-update':
        need(transition['base_schema']==target['base'],'Signed migration base differs')
    if kind=='file-patch':
        need((transition['base_build'],transition['base_sha256'],transition['schema'])==
             (old['build'],old['bundle'],old['schema']), 'File patch baseline differs')
        need(old.get('update_files',{})==target.get('update_files',{})
             and patch_storage_inventory(old)==patch_storage_inventory(target),
             'File patch changes data, SQL or migration contracts')
    return kind


def patch_module_contracts(old,target,read_old,read_new):
    def names(record):
        return {n for n in record['files'] if re.fullmatch(r'(?:modules|system/core)/[^/]+/module\.json',n)}
    def storage(raw):
        need(len(raw)<=1048576,'Oversized module contract')
        doc=IDENTITY['decode'](raw);need(isinstance(doc,dict),'Invalid module storage contract')
        return {k:v for k,v in doc.items() if k in ('id','storage') or k.startswith(('schema','database_'))}
    before,after=names(old),names(target)
    need(before==after,'File patch changes module inventory')
    for n in sorted(before):
        if old['files'][n]!=target['files'][n]:
            need(storage(read_old(n))==storage(read_new(n)), 'File patch changes module storage: '+n)


def code_files(record): return {n:h for n,h in record['files'].items() if not n.startswith(('data/','update/'))}


def node(path):
    try: s=path.lstat()
    except FileNotFoundError: return None
    need(not stat.S_ISLNK(s.st_mode),'Linked code path')
    return [s.st_dev,s.st_ino]


def secure_tree(path, role):
    s=path.lstat()
    need(s.st_uid==role['uid'] and s.st_gid==role['gid'] and not s.st_mode&0o7022,'Unprotected code: '+path.name)
    if stat.S_ISDIR(s.st_mode):
        for child in path.iterdir(): secure_tree(child,role)
    else: need(stat.S_ISREG(s.st_mode) and s.st_nlink==1,'Special or hard-linked code')


def verify_code(site, record, role):
    files=code_files(record)
    for root in sorted({n.split('/')[0] for n in files}): secure_tree(site/root,role)
    for n,h in files.items():
        path=site/n
        need(path.resolve()==path and path.is_file() and digest(path)==h,'Local code conflict: '+n)


def code_stamp(site,roots,role):
    seen={}
    for name in roots:
        top=site/name
        if node(top) is None: continue
        secure_tree(top,role)
        for path in [top,*top.rglob('*')] if top.is_dir() else [top]:
            v=path.lstat();seen[str(path.relative_to(site))]=(v.st_dev,v.st_ino,v.st_mode,v.st_uid,v.st_gid,v.st_size,v.st_ctime_ns)
    return seen


def sync_tree(path):
    if path.is_dir():
        for child in path.iterdir(): sync_tree(child)
        fsync_dir(path)
    else:
        with path.open('rb') as f: os.fsync(f.fileno())


def stage_updates(stage,payload,target,role):
    # Keep migration sources separate from code-switch roots and from FPM.
    root=stage/'migration-work';root.mkdir(mode=0o755)
    with zipfile.ZipFile(payload) as z:
        for name,h in target.get('update_files',{}).items():
            path=root/name;path.parent.mkdir(parents=True,exist_ok=True)
            data=z.read(name);need(hashlib.sha256(data).hexdigest()==h,'Migration staging digest mismatch')
            with path.open('xb') as f: f.write(data);f.flush();os.fsync(f.fileno())
            path.chmod(0o644)
    if not (root/'update').exists(): (root/'update').mkdir(mode=0o755)
    for path in [root,*root.rglob('*')]:
        if path.is_dir(): path.chmod(0o755)
        os.chown(path,role['uid'],role['gid'],follow_symlinks=False)
    secure_tree(root,role);sync_tree(root);fsync_dir(stage)
    return root/'update'


def installed_update(site,target,role):
    path=site/'update'
    if node(path) is None: return False
    need(path.is_dir() and not path.is_symlink(),'Unexpected update directory')
    secure_tree(path,role)
    expected=target.get('update_files',{})
    found={str(p.relative_to(site)):digest(p) for p in path.rglob('*') if p.is_file()}
    need(bool(expected) and found==expected,'Update directory is not the verified release; preserve it')
    dirs={str(p.relative_to(site)) for p in path.rglob('*') if p.is_dir()}
    allowed={str(p) for n in expected for p in Path(n).parents if str(p) not in ('.','update')}
    need(dirs==allowed,'Unexpected update subdirectory')
    return True


def prepare_code(site, stage, old, target, payload, role):
    verify_code(site,old,role)
    before,after=code_files(old),code_files(target)
    roots=sorted({n.split('/')[0] for n in before.keys()|after.keys()})
    initial=code_stamp(site,roots,role)
    for name in roots:
        live=site/name
        if node(live) is None: continue
        secure_tree(live,role)
        if live.is_dir(): shutil.copytree(live,stage/name)
        else: shutil.copy2(live,stage/name)
    with zipfile.ZipFile(payload) as z:
        for name in sorted(before.keys()-after.keys()): (stage/name).unlink()
        for name,h in after.items():
            path=stage/name
            if path.exists():
                need(path.is_file(),'Local code conflict: '+name)
                actual=digest(path)
                need(actual in (before.get(name),h),'Local code conflict: '+name)
                if actual==h: continue
            missing=[];parent=path.parent
            while not parent.exists(): missing.append(parent);parent=parent.parent
            for parent in reversed(missing): parent.mkdir();parent.chmod(0o755)
            if path.exists(): path.unlink()
            with z.open(name) as inp,path.open('xb') as out: shutil.copyfileobj(inp,out)
            path.chmod(0o644)
    for root in roots:
        top=stage/root
        if node(top) is None: continue
        for path in [top,*top.rglob('*')] if top.is_dir() else [top]:
            os.chown(path,role['uid'],role['gid'],follow_symlinks=False)
        secure_tree(top,role);sync_tree(top)
    fsync_dir(stage);verify_code(stage,target,role)
    # The protected FPM trial must run only a version implementing the fence and probe.
    need((stage/'system/update-agent-probe.php').is_file() and '.cms-update-fence' in (stage/'.htaccess').read_text() and '.cms-update-fence' in (stage/'system/site-maintenance.php').read_text(),'Candidate lacks protected trial contract')
    return [[n,node(site/n),node(stage/n)] for n in roots],initial


def exchange(a,b):
    fn=ctypes.CDLL(None,use_errno=True).renameat2
    if fn(-100,os.fsencode(a),-100,os.fsencode(b),2)!=0:
        e=ctypes.get_errno();raise OSError(e,os.strerror(e))


def switch(site,stage,entries,forward):
    for name,old,new in entries if forward else reversed(entries):
        need(valid_name(name) and '/' not in name and name not in EXCLUDED-{'install','update'},'Invalid journal entry')
        a,b=site/name,stage/name
        src=(old,new) if forward else (new,old)
        seen=(node(a),node(b))
        if seen==src[::-1]: continue
        need(seen==src,'Unexpected switch identity: '+name)
        if seen[0] is None: b.rename(a)
        elif seen[1] is None: a.rename(b)
        else: exchange(a,b)
        fsync_dir(site);fsync_dir(stage)


def installed_folder(site,old,target,role,previous_installer=None):
    p=site/'install'
    if node(p) is None: return False
    secure_tree(p,role)
    need(p.is_dir(),'Invalid install directory')
    names={f.name for f in p.iterdir()}
    if '.unpack.lock' in names:
        need((p/'.unpack.lock').is_file() and (p/'.unpack.lock').stat().st_size==0,'Unexpected installer lock')
        names.remove('.unpack.lock')
    need(names==OUTER,'Unknown files in install directory')
    actual={n:digest(p/n) for n in names}
    known=[old['launchers'],target['launchers']]
    if previous_installer is not None: known.append(previous_installer['launchers'])
    need(actual in known,'Install directory belongs to another package')
    return True


class Engine:
    def __init__(self,profile,backend):
        self.profile=profile;self.backend=backend;self.site=Path(profile['site']);self.state=Path(profile['state'])
        self.role=profile['roles']['code'];self.pending=self.state/'pending.json';self.fence=self.site/'.cms-update-fence'
        self.tag=hashlib.sha256(os.fsencode(self.site)).hexdigest()[:24]

    def status(self,phase,build,reason=''):
        atomic(self.state/'status.json',{'phase':phase,'build':build,'reason':reason})

    def paths(self,j):
        ident=j['id'];need(isinstance(ident,str) and ID.fullmatch(ident),'Invalid journal identity')
        return self.state/('job-'+ident),self.site.parent/('.cms-update-'+self.tag+'-'+ident)

    def save(self,j,phase):
        j['phase']=phase;atomic(self.pending,j);self.status(phase,j['target']['build'])

    def apply(self,bundle,offer,previous_installer=None):
        need(not self.pending.exists() and node(self.fence) is None,'Recovery required')
        self.backend.inspect();old=read(self.state/'baseline.json');need(old is not None,'Missing trusted baseline')
        ident=uuid.uuid4().hex;job=self.state/('job-'+ident);job.mkdir(mode=0o700)
        stage=self.site.parent/('.cms-update-'+self.tag+'-'+ident);stage.mkdir(mode=0o711);stage.chmod(0o711)
        journal=None
        try:
            target=verified_bundle(bundle,offer['sha256'],job)
            need(target['build']==offer['build'] and target['version']==offer['version'] and IDENTITY['build_key'](target['build'])>IDENTITY['build_key'](old['build']) and 40<=target['base']<=old['schema']<=target['schema'],'Release downgrade or mismatch')
            need(all(old['files'].get(n)==target['files'].get(n) for n in PROTECTED_DATA),'Storage layout requires an explicit migration')
            kind=transition_kind(offer,old,target)
            entries,initial=prepare_code(self.site,stage,old,target,job/'payload.zip',self.role)
            if kind=='file-patch':
                def bounded(root,name):
                    with (root/name).open('rb') as stream: return stream.read(1048577)
                patch_module_contracts(old,target,lambda n:bounded(self.site,n),lambda n:bounded(stage,n))
            migration_root=None if kind=='file-patch' else stage_updates(stage,job/'payload.zip',target,self.role)
            has_update=installed_update(self.site,target,self.role)
            if has_update:
                initial.update(code_stamp(self.site,['update'],self.role));entries.append(['update',node(self.site/'update'),None])
            has_install=installed_folder(self.site,old,target,self.role,previous_installer)
            if has_install:
                initial.update(code_stamp(self.site,['install'],self.role));entries.append(['install',node(self.site/'install'),None])
            journal={'id':ident,'site_id':node(self.site),'parent_id':node(self.site.parent),'old':old,'target':target,'entries':entries,'services':self.backend.active_units(),'backup_sha':None,'kind':kind}
            self.save(journal,'quiescing');atomic(self.fence,{'job':ident},0o644)
            self.backend.stop_units(journal['services']);self.backend.idle(self.site)
            self.backend.protected_data(self.site,old['files']);verify_code(self.site,old,self.role)
            need(code_stamp(self.site,[r[0] for r in entries],self.role)==initial and installed_folder(self.site,old,target,self.role,previous_installer)==has_install and installed_update(self.site,target,self.role)==has_update,'Code changed during preparation')
            self.backend.current(self.site,old['schema'])
            self.backend.snapshot(self.site,job/'before.sqlite3');journal['backup_sha']=digest(job/'before.sqlite3');self.save(journal,'backup')
            rehearsal=(stage,job/'payload.zip',job/'before.sqlite3',journal['backup_sha'],old['schema'],target['schema'])
            plan_id=(self.backend.rehearse(*rehearsal,files_only=True) if kind=='file-patch'
                     else self.backend.rehearse(*rehearsal))
            self.save(journal,'switching');switch(self.site,stage,entries,True)
            if kind!='file-patch':
                self.save(journal,'migrating');self.backend.migrate(self.site,old['schema'],target['schema'],plan_id,update_root=migration_root)
            verify_code(self.site,target,self.role);self.backend.current(self.site,target['schema'])
            self.save(journal,'starting');self.backend.start_fpm();self.backend.probe(self.site,target)
            if kind=='file-patch':
                need(self.same_database(job,journal['backup_sha']),'File patch unexpectedly changed database snapshot')
            self.save(journal,'committed');self.finish(journal)
        except Exception:
            if self.pending.exists(): self.recover()
            else:
                self.status('failed',offer['build'],'prepare');shutil.rmtree(stage);shutil.rmtree(job);fsync_dir(self.state);fsync_dir(self.site.parent)
            raise

    def same_database(self,job,expected):
        # The trusted helper makes a fresh, read-only SQLite backup. Compare
        # exact snapshot bytes while all external writers remain fenced.
        with tempfile.TemporaryDirectory(dir=job,prefix='patch-check-') as name:
            check=Path(name)/'database.sqlite3'
            self.backend.snapshot(self.site,check)
            return digest(check)==expected

    def check_journal(self,j):
        need(j.get('kind','database-update') in ('file-patch','database-update'),'Unknown journal transition')
        self.backend.inspect();need(node(self.site)==j['site_id'] and node(self.site.parent)==j['parent_id'],'Deployment identity changed')
        job,stage=self.paths(j)
        need(stage.is_dir() and stage.resolve()==stage and stage.stat().st_uid==os.geteuid(),'Missing private switch stage')
        return job,stage

    def finish(self,j):
        job,stage=self.check_journal(j)
        if j['phase']=='committed':
            atomic(self.state/'baseline.json',j['target']);self.backend.sync_baseline(self.site,j['target'])
            # The verified, superseded installer is not kept after success.
            for name in ('install','update','migration-work'):
                if (stage/name).is_dir(): shutil.rmtree(stage/name)
            fsync_dir(stage)
            remove(job/'payload.zip')
            final='accepted'
        else:
            need(j['phase']=='restored','Not a terminal journal');final='rolled_back'
        stage.chmod(0o700);self.backend.start_fpm();remove(self.fence)
        self.backend.start_units(j['services']);self.status(final,j['target']['build'])
        receipt={'id':j['id'],'site_id':j['site_id'],'parent_id':j['parent_id'],'job_id':node(job),'stage_id':node(stage),
                 'phase':final,'build':j['target']['build'],'finished_ns':time.time_ns(),'backup_sha':j['backup_sha']}
        if not (job/'receipt.json').exists(): atomic(job/'receipt.json',receipt)
        remove(self.pending)

    def recover(self):
        j=read(self.pending)
        if j is None: return
        job,stage=self.check_journal(j)
        if j['phase'] in ('committed','restored'): self.finish(j);return
        self.save(j,'reverting');self.backend.stop_units(j['services'])
        switch(self.site,stage,j['entries'],False)
        if j['backup_sha'] is not None:
            backup=job/'before.sqlite3';need(digest(backup)==j['backup_sha'],'Rollback snapshot mismatch')
            # A normal file-patch rollback never rewrites live SQLite.
            # Only an unexpected snapshot difference requires the preserved
            # database checkpoint, with the site still fenced.
            if j.get('kind','database-update')!='file-patch' or not self.same_database(job,j['backup_sha']):
                self.backend.restore(self.site,backup,j['backup_sha'])
        verify_code(self.site,j['old'],self.role);self.backend.current(self.site,j['old']['schema'])
        self.save(j,'restored');self.finish(j)


    def prune_record(self,record):
        need(isinstance(record,dict) and set(record)=={'id','site_id','parent_id','job_id','stage_id','phase','build','finished_ns','backup_sha'}
             and record['phase'] in ('accepted','rolled_back') and type(record['finished_ns']) is int,'Invalid checkpoint receipt')
        need(record['site_id']==node(self.site) and record['parent_id']==node(self.site.parent),'Checkpoint belongs to another deployment')
        return self.paths(record)

    def private_checkpoint(self,path,expected):
        actual=node(path)
        if actual is None: return False
        st=path.lstat();need(actual==expected and path.resolve()==path and stat.S_ISDIR(st.st_mode) and st.st_uid==os.geteuid() and stat.S_IMODE(st.st_mode)==0o700,'Checkpoint identity or protection changed')
        return True

    def complete_prune(self,record):
        job,stage=self.prune_record(record)
        need(shutil.rmtree.avoids_symlink_attacks,'Safe recursive removal unavailable')
        # Check both before removing either. Missing paths are accepted only
        # while replaying the durable, root-owned deletion decision.
        has_job=self.private_checkpoint(job,record['job_id']);has_stage=self.private_checkpoint(stage,record['stage_id'])
        if has_stage: shutil.rmtree(stage);fsync_dir(stage.parent)
        if has_job: shutil.rmtree(job);fsync_dir(job.parent)
        remove(self.state/'prune.json')

    def prune(self,keep):
        need(not self.pending.exists() and node(self.fence) is None,'Active site transaction prevents retention')
        pending=read(self.state/'prune.json')
        if pending is not None: self.complete_prune(pending)
        if keep is None: return 0
        need(type(keep) is int and keep>=1,'Invalid operator retention policy')
        receipts=[]
        for job in self.state.glob('job-*'):
            if not ID.fullmatch(job.name[4:]): continue
            # No receipt means an incomplete or unrecognized job: never remove it.
            if node(job) is None or not job.is_dir(): continue
            path=job/'receipt.json';record=read(path)
            if record is None: continue
            expected,stage=self.prune_record(record);need(expected==job,'Checkpoint name mismatch')
            need(self.private_checkpoint(job,record['job_id']) and self.private_checkpoint(stage,record['stage_id']),'Missing checkpoint component')
            receipts.append(record)
        # Keep the latest accepted recovery point.
        receipts.sort(key=lambda r:(r['finished_ns'],r['id']),reverse=True)
        retained={r['id'] for r in receipts[:keep]}
        latest=max((r for r in receipts if r['phase']=='accepted'),key=lambda r:(IDENTITY['build_key'](r['build']),r['finished_ns']),default=None)
        if latest: retained.add(latest['id'])
        removed=0
        for record in receipts:
            if record['id'] in retained: continue
            atomic(self.state/'prune.json',record);self.complete_prune(record);removed+=1
        return removed


def guard(state,site,unit,fpm):
    j=read(Path(state)/'pending.json');fence=Path(site)/'.cms-update-fence'
    if j is None: return not fence.exists()
    return j['phase'] in ('committed','restored') or (j['phase']=='starting' and unit==fpm and fence.is_file())
