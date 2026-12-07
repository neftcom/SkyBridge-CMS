#!/usr/bin/env python3
"""Linux/systemd protected updater, installed outside DocumentRoot by an operator."""
import argparse
import fcntl
import hashlib
import json
import os
from pathlib import Path
import runpy
import shutil
import socket
import ssl
import stat
import struct
import subprocess
import sys
import tempfile
import threading
import time
import traceback
import urllib.request
import urllib.error
import zipfile

HERE=Path(__file__).resolve().parent
C=runpy.run_path(str(HERE/'update-agent-contract.py'))
E=runpy.run_path(str(HERE/'update-agent-executor.py'))
T=runpy.run_path(str(HERE/'update-agent-trust.py'))
need=E['need'];atomic=E['atomic'];read=E['read'];digest=E['digest'];remove=E['remove']
SYSTEMCTL='/usr/bin/systemctl'
ENV={'PATH':'/usr/bin:/bin','LANG':'C.UTF-8','SKYBRIDGE_MAINTENANCE_DIR':'','SKYBRIDGE_UPDATE_AGENT_OFFLINE':'1'}


def site_tag(site): return hashlib.sha256(os.fsencode(site)).hexdigest()[:24]


def socket_path(site): return Path('/run/skybridge-cms-updater')/site_tag(site)/'agent.sock'


def config(path,inspect=False):
    p=Path(path);C['trusted_root'](p,private=True);r=C['decode'](p.read_bytes())
    need(isinstance(r,dict) and set(r)=={'profile','fpm_socket','writer_units','maintenance_dir','agent_public_key','keep_checkpoints'},'Invalid agent configuration')
    q=C['validate_profile'](r['profile']);C['trusted_root'](Path(q['state']),True,True)
    key=C['absolute'](r['agent_public_key']);C['trusted_root'](key)
    C['separate'](Path(q['site']),key);C['separate'](Path(q['state']),key)
    need(key!=Path(q['public_key']),'Separate privileged signing key required')
    keep=r['keep_checkpoints'];need(keep is None or (type(keep) is int and keep>=1),'Invalid checkpoint retention policy')
    C['absolute'](r['fpm_socket']);extra=r['maintenance_dir']
    if extra: C['absolute'](extra)
    units=r['writer_units'];fpm=q['service']['unit'];own='skybridge-cms-updater-'+site_tag(q['site'])+'.service'
    need(isinstance(units,list) and all(isinstance(v,str) and C['UNIT'].fullmatch(v) and v not in (fpm,own) for v in units) and len(set(units))==len(units),'Invalid writer units')
    need(fpm!=own,'Invalid FPM unit')
    if inspect: C['inspect_site'](q)
    return r


def ctl(*args):
    return subprocess.check_output([SYSTEMCTL,*args],text=True,env=ENV,stderr=subprocess.STDOUT).strip()


def in_unit(pid,unit):
    group=ctl('show','-p','ControlGroup','--value',unit)
    if not group or group=='/': return False
    try: paths=[line.split(':',2)[2] for line in Path(f'/proc/{pid}/cgroup').read_text().splitlines()]
    except (OSError,IndexError): return False
    return any(p==group or p.startswith(group+'/') for p in paths)


def peer(sock): return struct.unpack('3i',sock.getsockopt(socket.SOL_SOCKET,socket.SO_PEERCRED,struct.calcsize('3i')))


def guard_file(config_path,unit):
    c=config(config_path);p=c['profile'];fpm=p['service']['unit']
    need(unit in [fpm,*c['writer_units']],'Unknown guarded service')
    return E['guard'](p['state'],p['site'],unit,fpm)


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
        return C['decode'](body)


class Backend:
    def __init__(self,c,agent_dir=HERE):
        self.agent_dir=agent_dir;self.c=c;self.p=c['profile'];self.fpm=self.p['service']['unit'];self.units=[*c['writer_units'],self.fpm];self.dbrole=self.p['roles']['database']

    def inspect(self):
        C['inspect_site'](self.p)
        for unit in self.units:
            need(ctl('show','-p','LoadState','--value',unit)=='loaded','Missing registered service')
            need(ctl('show','-p','KillMode','--value',unit) in ('control-group','mixed'),'Service must stop its whole process group')
            drop=f'/etc/systemd/system/{unit}.d/90-skybridge-cms-{site_tag(self.p["site"])}.conf'
            need(drop in ctl('show','-p','DropInPaths','--value',unit).split(),'Missing persistent service guard')

    def active_units(self):
        active=[]
        for unit in self.units:
            state=ctl('show','-p','ActiveState','--value',unit)
            need(state in ('active','inactive'),'Service is transitioning or failed')
            if state=='active': active.append(unit)
        need(self.fpm in active,'FPM is not active');return active

    def stop_units(self,active):
        need(isinstance(active,list) and self.fpm in active and set(active)<=set(self.units),'Invalid service journal')
        ctl('stop',*self.units)
        for unit in self.units:
            need(ctl('show','-p','ActiveState','--value',unit) in ('inactive','failed') and ctl('show','-p','MainPID','--value',unit)=='0','Could not stop service')

    def start_fpm(self):
        ctl('start',self.fpm);need(ctl('show','-p','ActiveState','--value',self.fpm)=='active','Could not start FPM')
        # Recovery/commit also must wait for the real listener, not only the unit.
        with connect_fpm(self.c['fpm_socket'],lambda p:in_unit(p[0],self.fpm)):
            pass

    def start_units(self,active):
        need(set(active)<=set(self.units),'Invalid service journal')
        for unit in active:
            if unit!=self.fpm: ctl('start',unit);need(ctl('show','-p','ActiveState','--value',unit)=='active','Could not start writer')

    def run(self,args,**kw):
        # Never pass the agent's root environment, groups or working directory to PHP.
        return subprocess.run([self.p['php_cli'],'-d','display_errors=stderr','-d','opcache.enable_cli=0',*map(str,args)],env=ENV,cwd='/',user=self.dbrole['uid'],group=self.dbrole['gid'],extra_groups=[],umask=0o077,check=True,stderr=subprocess.PIPE,**kw)

    def helper(self,op,site,*args,**kw): return self.run([self.agent_dir/'update-agent-db.php',op,site,*args],**kw)

    def cli(self,site,*args,update_root=None):
        extra=[] if update_root is None else ['--update-root',str(update_root)]
        return C['decode'](self.run([site/'system/cli/database-update.php',*args,*extra],stdout=subprocess.PIPE).stdout)

    def idle(self,site): self.helper('idle',site,self.c['maintenance_dir'],stdout=subprocess.PIPE)

    def protected_data(self,site,files):
        actual=C['decode'](self.helper('protected',site,stdout=subprocess.PIPE).stdout)
        need(actual=={n:files[n] for n in E['PROTECTED_DATA']},'Protected data layout differs')

    def snapshot(self,site,dest):
        with dest.open('xb') as f: self.helper('snapshot',site,stdout=f);f.flush();os.fsync(f.fileno())
        need(dest.stat().st_size>0,'Empty snapshot');E['fsync_dir'](dest.parent)

    def restore(self,site,backup,sha):
        with backup.open('rb') as f: self.helper('restore',site,sha,stdin=f,stdout=subprocess.PIPE)

    def current(self,site,schema):
        plan=self.cli(site,'plan');report=self.cli(site,'check')
        need(plan['from']==plan['target']==schema and plan['changed'] is False and report['version']==schema and report['schema'] is True and report['integrity'] is True and report['foreign_keys'] is True,'Database or module verification failed')

    def migrate(self,site,source,target,expected=None,update_root=None):
        plan=self.cli(site,'plan',update_root=update_root);need(plan['from']==source and plan['target']==target and (expected is None or plan['id']==expected),'Migration plan changed')
        if plan['changed']: self.cli(site,'apply',plan['id'],'--offline',update_root=update_root)
        self.current(site,target);return plan['id']

    def rehearse(self,stage,payload,backup,sha,source,target):
        role=self.p['roles']['data'];data=stage/'data';private=data/'private';core=private/'core'
        core.mkdir(parents=True,mode=0o700)
        with zipfile.ZipFile(payload) as z:
            for name in E['PROTECTED_DATA']:
                path=stage/name;path.write_bytes(z.read(name));path.chmod(0o600);os.chown(path,role['uid'],role['gid'])
        for path in (core,private,data): path.chmod(0o700);os.chown(path,role['uid'],role['gid'])
        os.chown(core,self.dbrole['uid'],self.dbrole['gid'])
        self.restore(stage,backup,sha)
        runtime=C['decode'](self.run([stage/'system/cli/runtime-check.php','--release'],stdout=subprocess.PIPE).stdout)
        need(runtime['release_ready'] is True,'Candidate CLI runtime is not ready')
        return self.migrate(stage,source,target,update_root=stage/'migration-work/update')

    def probe(self,site,target):
        result=fcgi_probe(self.c['fpm_socket'],site,lambda p:in_unit(p[0],self.fpm))
        need(result.get('ready') is True and result.get('build')==target['build'] and result.get('schema')==target['schema'],'Candidate FPM probe mismatch')

    def sync_baseline(self,site,target):
        self.helper('baseline',site,self.c['maintenance_dir'],input=json.dumps({'sha':target['payload'],'files':target['files']}).encode(),stdout=subprocess.PIPE)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs): return None


def fetch(name,limit,output=None,exact_size=False):
    need(isinstance(name,str) and '/' not in name and E['valid_name'](name),'Invalid remote member')
    opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect(),urllib.request.HTTPSHandler(context=ssl.create_default_context()))
    request=urllib.request.Request(C['CHANNEL']+name,headers={'Accept-Encoding':'identity','User-Agent':'SkyBridge-CMS-Updater'})
    chunks=[];count=0
    with opener.open(request,timeout=45) as r:
        need(r.status==200 and r.headers.get('Content-Encoding','identity')=='identity','Invalid release transport')
        while True:
            b=r.read(65536)
            if not b: break
            count+=len(b);need(count<=limit,'Release size exceeded signed declaration')
            if output is None: chunks.append(b)
            else: output.write(b)
    need(not exact_size or count==limit,'Incomplete release download');return b''.join(chunks)


def optional_rotation(name):
    try: return fetch(name,65536)
    except urllib.error.HTTPError as error:
        if error.code==404: return None
        raise


def signed_offer(p, evidence=False):
    state=Path(p['state']);trust=T['refresh'](state,p['openssl_cli'],optional_rotation)
    raw=fetch('channel.json',65536);sig=fetch('channel.json.sig',64,exact_size=True)
    offer=T['offer'](raw,sig,trust,p['openssl_cli'])
    return (offer,trust,raw,sig) if evidence else offer


def handoff(p,bundle,channel,trust,raw,sig):
    state=Path(p['state']);proposal=state/'agent-proposal'
    with tempfile.TemporaryDirectory(dir=state,prefix='agent-review-') as name:
        verified=E['verified_bundle'](bundle,channel['sha256'],Path(name))
        need((verified['build'],verified['version'])==(channel['build'],channel['version']),'Release metadata mismatch')
        expected={n:verified['files'].get('system/cli/'+n) for n in T['AGENT_FILES']}
        need(all(isinstance(h,str) and E['HEX'].fullmatch(h) for h in expected.values()),'Release lacks agent component inventory')
        if expected=={n:digest(HERE/n) for n in T['AGENT_FILES']}: return False
        manifest=fetch(f"agent-upgrade.{channel['build']}.json",65536)
        signature=fetch(f"agent-upgrade.{channel['build']}.json.sig",64,exact_size=True)
        T['upgrade'](manifest,signature,trust,p['openssl_cli'],channel,verified['files'])
        need(not proposal.exists() and not proposal.is_symlink(),'Privileged proposal already pending')
        tmp=Path(tempfile.mkdtemp(dir=state,prefix='.agent-proposal-'))
        try:
            with bundle.open('rb') as src,(tmp/'bundle.zip').open('xb') as dst:
                shutil.copyfileobj(src,dst);dst.flush();os.fsync(dst.fileno())
            for n,data in (('channel.json',raw),('channel.sig',sig),('manifest.json',manifest),('manifest.sig',signature)):
                with (tmp/n).open('xb') as f: f.write(data);f.flush();os.fsync(f.fileno())
            E['fsync_dir'](tmp);tmp.rename(proposal);E['fsync_dir'](state)
        finally:
            if tmp.exists(): shutil.rmtree(tmp)
        return True


def bootstrap_path(state,sha):
    need(isinstance(sha,str) and E['HEX'].fullmatch(sha),'Invalid pinned local archive digest')
    return state/('bootstrap-'+sha+'.zip')


def stage_bootstrap(state,source,sha):
    """Operator input is copied and hashed in root-owned storage before queuing."""
    dest=bootstrap_path(state,sha);C['trusted_root'](source)
    if dest.exists() or dest.is_symlink():
        C['trusted_root'](dest,private=True);need(digest(dest)==sha,'Stored bootstrap archive differs');return dest
    with tempfile.NamedTemporaryFile(dir=state,prefix='.bootstrap-',delete=False) as out:
        tmp=Path(out.name)
        try:
            with source.open('rb') as f: shutil.copyfileobj(f,out)
            out.flush();os.fsync(out.fileno());need(digest(tmp)==sha,'Pinned bootstrap digest differs')
            try: os.link(tmp,dest)
            except FileExistsError:
                C['trusted_root'](dest,private=True);need(digest(dest)==sha,'Stored bootstrap archive differs')
            E['fsync_dir'](state)
        finally: tmp.unlink(missing_ok=True)
    return dest


def bootstrap_review(p,req,agent_dir=HERE,supervisor=None):
    """First transition only. No unsigned channel or privileged self-update."""
    C['request'](json.dumps(req).encode(),0,p,operator=True)
    state=Path(p['state']);old=read(state/'baseline.json');active=read(state/'agent-active.json')
    need(old and active and active['slot']=='initial' and active['build']==old['build'] and
         'system/update-agent.php' not in old['files'],'Local bootstrap is only available before first managed release')
    bundle=bootstrap_path(state,req['sha256']);C['trusted_root'](bundle,private=True)
    with tempfile.TemporaryDirectory(dir=state,prefix='bootstrap-review-') as name:
        target=E['verified_bundle'](bundle,req['sha256'],Path(name))
    need(40<=target['base']<=old['schema']<=target['schema'] and target['build']==req['build'] and target['build']>old['build'] and C['VERSION'].fullmatch(target['version']) and
         'system/update-agent.php' in target['files'],'Invalid first managed release')
    expected={n:target['files'].get('system/cli/'+n) for n in T['AGENT_FILES']}
    need(expected==active['files']=={n:digest(agent_dir/n) for n in T['AGENT_FILES']},'Bootstrap cannot replace privileged agent bytes')
    supervisor=supervisor or Path('/opt/skybridge-cms-updater')/site_tag(p['site'])/'update-agent-supervisor.py'
    C['trusted_root'](supervisor)
    need(target['files'].get('system/cli/update-agent-supervisor.py')==digest(supervisor),'Bootstrap cannot replace supervisor')
    prior=None
    if req['installer_sha256'] is not None:
        archive=bootstrap_path(state,req['installer_sha256']);C['trusted_root'](archive,private=True)
        with tempfile.TemporaryDirectory(dir=state,prefix='installer-review-') as name:
            prior=E['verified_bundle'](archive,req['installer_sha256'],Path(name),historical=True)
        need(old['build']<=prior['build']<=target['build'],'Unexpected prior installer build')
    return bundle,target,prior


def queue_bootstrap(c,args):
    p=c['profile'];state=Path(p['state']);need((args.previous_installer is None)==(args.previous_sha256 is None),'Both previous installer and digest required')
    stage_bootstrap(state,Path(args.bundle),args.sha256)
    if args.previous_installer is not None: stage_bootstrap(state,Path(args.previous_installer),args.previous_sha256)
    req={'operation':'bootstrap','build':args.build,'sha256':args.sha256,'installer_sha256':args.previous_sha256}
    bootstrap_review(p,req);operator_request(c,req)


def line(s,limit=4096):
    raw=bytearray()
    while len(raw)<=limit:
        b=s.recv(min(1024,limit+1-len(raw)))
        if not b: break
        raw.extend(b)
        if b'\n' in raw:
            a,sep,tail=raw.partition(b'\n');need(not tail and len(a)<=limit,'Invalid request frame');return bytes(a)
    raise ValueError('Unterminated request')


def socket_dir(path):
    for p in (path.parent.parent,path.parent):
        p.mkdir(mode=0o755,exist_ok=True);C['trusted_root'](p,True);p.chmod(0o755)


def serve(c,ready_fd,activate_fd):
    p=c['profile'];state=Path(p['state']);site=Path(p['site']);backend=Backend(c);engine=E['Engine'](p,backend)
    lock=(state/'agent.lock').open('a+b');fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    request_path=state/'request.json';wake=threading.Event();mutex=threading.Lock()
    backend.inspect();T['load'](state)
    def worker():
        while True:
            wake.wait(15);wake.clear()
            if engine.pending.exists():
                try:
                    with mutex: engine.recover();remove(request_path)
                except Exception as e:
                    print('Recovery requires attention:',repr(e),file=sys.stderr,flush=True);engine.status('recovery_required',0,'recovery');continue
                try: engine.prune(c['keep_checkpoints'])
                except Exception as error: print('Checkpoint retention deferred:',repr(error),file=sys.stderr,flush=True)
                continue
            with mutex: req=read(request_path)
            if req is None: continue
            try:
                engine.status('preparing',req['build'])
                if req['operation']=='bootstrap':
                    bundle,target,prior=bootstrap_review(p,req)
                    engine.apply(bundle,{'build':target['build'],'version':target['version'],'sha256':req['sha256']},prior)
                else:
                    offer,trust,raw,sig=signed_offer(p,True)
                    baseline=read(state/'baseline.json');C['authorize_offer'](req,offer,baseline['build'])
                    with tempfile.TemporaryDirectory(dir=state,prefix='incoming-') as name:
                        bundle=Path(name)/'bundle.zip'
                        with bundle.open('xb') as f: fetch(offer['file'],offer['bytes'],f,True);f.flush();os.fsync(f.fileno())
                        need(digest(bundle)==offer['sha256'],'Bundle digest mismatch');transfer=handoff(p,bundle,offer,trust,raw,sig)
                        if not transfer: engine.apply(bundle,offer)
                    if transfer: os._exit(75)  # supervisor owns the durable proposal; retain request
                try: engine.prune(c['keep_checkpoints'])
                except Exception as error: print('Checkpoint retention deferred:',repr(error),file=sys.stderr,flush=True)
            except Exception as e:
                if (state/'agent-proposal').exists() and not engine.pending.exists(): os._exit(75)
                print('Update stopped:',repr(e),file=sys.stderr,flush=True)
                traceback.print_exc(file=sys.stderr)
                if engine.pending.exists(): engine.status('recovery_required',req['build'],'recovery')
                elif (read(state/'status.json') or {}).get('phase') not in ('rolled_back','failed'): engine.status('failed',req['build'],'package')
            finally:
                with mutex: remove(request_path)
    def worker_entry():
        try: worker()
        except BaseException as error:
            print('Updater worker stopped:',repr(error),file=sys.stderr,flush=True);os._exit(1)
    path=socket_path(site);socket_dir(path)
    if path.exists(): need(stat.S_ISSOCK(path.lstat().st_mode) and path.lstat().st_uid==0,'Unexpected socket path');path.unlink()
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as listener:
        listener.bind(str(path));os.chown(path,0,p['roles']['web']['gid']);path.chmod(0o660);listener.listen(16)
        # No recovery, site write, or request processing before the stable
        # supervisor commits this slot. EOF means the trial was abandoned.
        try: os.write(ready_fd,b'R');need(os.read(activate_fd,1)==b'G','Privileged slot not activated')
        finally: os.close(ready_fd);os.close(activate_fd)
        wake.set();threading.Thread(target=worker_entry,daemon=True).start()
        while True:
            conn,_=listener.accept()
            with conn:
                conn.settimeout(5)
                try:
                    pid,uid,gid=peer(conn);need((site/'.cms-update-agent').is_file() and (uid==0 or in_unit(pid,backend.fpm)),'Peer is outside enrolled FPM service')
                    raw=line(conn);req=C['request'](raw,uid,p,operator=uid==0)
                    if req['operation']=='status': result={'ok':True,'status':read(state/'status.json') or {'phase':'idle','build':0,'reason':''}}
                    elif req['operation']=='check':
                        with mutex:
                            need(not engine.pending.exists() and not request_path.exists(),'Update already pending')
                            result={'ok':True,'offer':signed_offer(p)}
                    else:
                        with mutex:
                            need(not engine.pending.exists() and not request_path.exists(),'Update already pending')
                            baseline=read(state/'baseline.json');need(req['build']>baseline['build'],'Release is not newer')
                            if req['operation']=='bootstrap': bootstrap_review(p,req)
                            atomic(request_path,req);engine.status('queued',req['build']);wake.set()
                        result={'ok':True,'status':{'phase':'queued','build':req['build'],'reason':''}}
                except Exception as e:
                    print('Request rejected:',repr(e),file=sys.stderr,flush=True);result={'ok':False,'error':'rejected'}
                try: conn.sendall(json.dumps(result,ensure_ascii=False,separators=(',',':')).encode()+b'\n')
                except OSError: pass


def unit_text(p,config_path,program,python):
    tag=site_tag(p['site']);name='skybridge-cms-updater-'+tag+'.service'
    # Paths generated by enrollment are fixed operator paths, not HTTP inputs.
    for s in (str(config_path),str(program),str(python)): need(not any(c in s for c in ' \t\r\n"\\%$'),'Unsupported systemd argument path')
    service=f'[Unit]\nDescription=SkyBridge CMS protected updater {tag}\nAfter=network-online.target\nWants=network-online.target\n[Service]\nType=simple\nExecStart={python} -I {program} serve --config {config_path}\nRestart=on-failure\nRestartSec=2\nUMask=0077\nKillMode=control-group\nPrivateTmp=yes\nNoNewPrivileges=yes\n[Install]\nWantedBy=multi-user.target\n'
    return name,service


def install(args):
    # One-time operator enrollment. Require a trusted initial package digest;
    # the future release channel always needs the pinned Ed25519 signature.
    c=config(args.config,True);p=c['profile'];site=Path(p['site']);state=Path(p['state']);tag=site_tag(site)
    need(not (state/'baseline.json').exists() and not (state/'pending.json').exists() and not (site/'.cms-update-agent').exists(),'Deployment is already enrolled')
    C['trusted_root'](Path(args.config),private=True)
    dest=Path('/opt/skybridge-cms-updater')/tag;conf=Path('/etc/skybridge-cms-updater')/(tag+'.json')
    program=dest/'update-agent-supervisor.py';python=Path(sys.executable).resolve();C['trusted_root'](python)
    name,service=unit_text(p,conf,program,python);unitdir=Path('/etc/systemd/system')
    drops=[(unitdir/(u+'.d')/('90-skybridge-cms-'+tag+'.conf'),f'[Service]\nExecStartPre=+{python} -I {program} guard --config {conf} --unit {u}\n') for u in [p['service']['unit'],*c['writer_units']]]
    need(not dest.exists() and not conf.exists() and not (unitdir/name).exists() and not any(x.exists() for x,_ in drops),'Agent installation conflict')
    backend=Backend(c,dest)
    for u in backend.units:
        need(ctl('show','-p','LoadState','--value',u)=='loaded','Missing registered service')
        need(ctl('show','-p','KillMode','--value',u) in ('control-group','mixed'),'Service must stop its whole process group')
    need(ctl('show','-p','ActiveState','--value',backend.fpm)=='active','FPM not active')
    # Connect to the operator-selected actual socket and bind it to the unit.
    fpm=Path(c['fpm_socket']);need(fpm.resolve(strict=True)==fpm and stat.S_ISSOCK(fpm.lstat().st_mode),'Invalid FPM socket')
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as s:
        s.settimeout(5);s.connect(str(fpm));need(in_unit(peer(s)[0],backend.fpm),'FPM socket/unit mismatch')
    for parent in (dest.parent,conf.parent):
        if not parent.exists(): parent.mkdir(mode=0o755);parent.chmod(0o755)
        C['trusted_root'](parent,True)
    created=[]
    def write(path,text):
        if not path.parent.exists(): path.parent.mkdir(mode=0o755);path.parent.chmod(0o755)
        C['trusted_root'](path.parent,True)
        with path.open('x') as f: created.append(path);f.write(text);f.flush();os.fsync(f.fileno())
        path.chmod(0o644);E['fsync_dir'](path.parent)
    try:
        dest.mkdir(mode=0o755);dest.chmod(0o755)
        for member in (*T['AGENT_FILES'],'update-agent-supervisor.py'):
            src=HERE/member;C['trusted_root'](src);shutil.copyfile(src,dest/member);(dest/member).chmod(0o644)
        slots=dest/'slots';slots.mkdir(mode=0o755);slots.chmod(0o755)
        initial=slots/'initial';initial.mkdir(mode=0o755);initial.chmod(0o755)
        for member in T['AGENT_FILES']:
            shutil.copyfile(dest/member,initial/member);(initial/member).chmod(0o644)
        E['sync_tree'](dest);E['fsync_dir'](dest.parent)
        with tempfile.TemporaryDirectory(dir=state,prefix='enroll-') as name_tmp:
            baseline=E['verified_bundle'](Path(args.baseline),args.sha256,Path(name_tmp),historical=True);E['verify_code'](site,baseline,p['roles']['code']);backend.protected_data(site,baseline['files']);backend.current(site,baseline['schema']);backend.idle(site)
        T['enroll'](state,p['public_key'],c['agent_public_key'],p['openssl_cli']);created.append(state/'trust.json')
        atomic(state/'agent-active.json',{'slot':'initial','build':baseline['build'],'files':{n:digest(initial/n) for n in T['AGENT_FILES']}});created.append(state/'agent-active.json')
        atomic(conf,c);created.append(conf);atomic(state/'baseline.json',baseline);created.append(state/'baseline.json')
        write(unitdir/name,service)
        for path,text in drops: write(path,text)
        ctl('daemon-reload');backend.inspect();ctl('enable','--now',name)
        path=socket_path(site)
        for _ in range(50):
            if path.exists() and stat.S_ISSOCK(path.lstat().st_mode): break
            time.sleep(.1)
        need(path.exists() and stat.S_ISSOCK(path.lstat().st_mode) and ctl('show','-p','ActiveState','--value',name)=='active','Agent did not start')
        atomic(site/'.cms-update-agent',{'version':1},0o644);print('ENROLLED',name,flush=True)
    except Exception:
        # Never leave a half-installed guard on the live service. No requests
        # are accepted before the persistent enrollment marker is written.
        try: ctl('disable','--now',name)
        except Exception: pass
        for path in reversed(created): remove(path)
        if dest.exists(): shutil.rmtree(dest)
        ctl('daemon-reload');raise


def operator_request(c,request):
    p=c['profile'];path=socket_path(p['site'])
    need(path.resolve(strict=True)==path and stat.S_ISSOCK(path.lstat().st_mode) and path.lstat().st_uid==0,'Untrusted updater socket')
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as s:
        s.settimeout(100);s.connect(str(path));need(peer(s)[1]==0,'Unexpected updater peer')
        s.sendall(json.dumps(request,separators=(',',':')).encode()+b'\n')
        reply=C['decode'](line(s,262144));need(reply.get('ok') is True,'Operator request rejected')
        print(json.dumps(reply,ensure_ascii=False,indent=2),flush=True)


def main():
    os.umask(0o077);need(os.geteuid()==0,'Operator agent must run as root');C['trusted_root'](Path(__file__).resolve())
    parser=argparse.ArgumentParser(description=__doc__);subs=parser.add_subparsers(dest='operation',required=True)
    for action in ('serve','guard','install','offer','queue','status','queue-bootstrap'):
        s=subs.add_parser(action);s.add_argument('--config',required=True)
        if action=='guard': s.add_argument('--unit',required=True)
        if action=='serve':
            s.add_argument('--ready-fd',type=int,required=True);s.add_argument('--activate-fd',type=int,required=True)
        if action=='install': s.add_argument('--baseline',required=True);s.add_argument('--sha256',required=True)
        if action in ('queue','queue-bootstrap'): s.add_argument('--build',type=int,required=True);s.add_argument('--sha256',required=True)
        if action=='queue-bootstrap':
            s.add_argument('--bundle',required=True);s.add_argument('--previous-installer');s.add_argument('--previous-sha256')
    args=parser.parse_args()
    if args.operation=='guard': return 0 if guard_file(args.config,args.unit) else 1
    if args.operation=='install': install(args)
    elif args.operation=='offer': operator_request(config(args.config),{'operation':'check'})
    elif args.operation=='status': operator_request(config(args.config),{'operation':'status'})
    elif args.operation=='queue-bootstrap': queue_bootstrap(config(args.config),args)
    elif args.operation=='queue': operator_request(config(args.config),{'operation':'apply','build':args.build,'sha256':args.sha256})
    else: serve(config(args.config),args.ready_fd,args.activate_fd)
    return 0


if __name__=='__main__':
    try: sys.exit(main())
    except Exception as exc: print('Agent:',repr(exc),file=sys.stderr);sys.exit(1)
