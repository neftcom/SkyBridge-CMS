#!/usr/bin/env python3
"""Candidate protocol 2 daemon on the existing protected Unix socket.

Run only from a separately authorized slot through a trusted operator
bootstrap. Core SQLite packages retain the existing default. Component
runners require a separate exact-slot operator opt-in. No automatic deployment,
v1 handoff, unit installation or supervisor replacement from a web request.
"""
import argparse
import os
from pathlib import Path
import runpy
import socket
import stat
import sys
import threading
import time

HERE=Path(__file__).resolve().parent
D=runpy.run_path(str(HERE/'update-agent-package-deployment.py'))
G=runpy.run_path(str(HERE/'update-agent-package-service.py'))
A,T,E,C,I,H,K,S,M,P,need=[D[n] for n in ('A','T','E','C','I','H','K','S','M','P','need')]
TX=G['T']


def strict_guard(profile,unit,units):
    """Never let an old or foreign journal select the unified service guard."""
    try:
        site,state=Path(profile['site']),Path(profile['state']);fpm=profile['service']['unit']
        need(unit in units,'Unknown guarded service')
        D['legacy_idle'](state,site,fence=False)
        # node rejects even dangling symlinks, unlike Path.exists().
        E['node'](site/'.cms-update-fence')
        return TX['package_guard'](state,site,unit,fpm)
    except (OSError,ValueError,TypeError,KeyError):
        return False


def verify_units(path,c,legacy,*,running=True):
    plan=D['unit_plan'](path,c,legacy);unit=plan['unit']
    path=Path('/etc/systemd/system')/unit
    need(D['root_bytes'](path,65536)==plan['service'].encode(),'Unified service unit differs')
    ctl=A['ctl']
    need(ctl('show','-p','FragmentPath','--value',unit)==str(path) and
         ctl('show','-p','NeedDaemonReload','--value',unit)=='no' and
         ctl('show','-p','DropInPaths','--value',unit)=='' and
         ('argv[]='+plan['start']+' ;') in ctl('show','-p','ExecStart','--value',unit),
         'Effective unified service unit differs')
    for file,content in plan['dropins'].items():
        name=Path(file).parent.name[:-2]
        need(D['root_bytes'](file,65536)==content.encode() and
             file in ctl('show','-p','DropInPaths','--value',name).split() and
             ctl('show','-p','NeedDaemonReload','--value',name)=='no' and
             ('argv[]='+plan['guard'][name]+' ;') in ctl('show','-p','ExecStartPre','--value',name) and
             'update-agent-supervisor.py' not in ctl('show','-p','ExecStartPre','--value',name),
             'Effective writer guard differs')
    if running: need(A['in_unit'](os.getpid(),unit),'Daemon is outside the enrolled service')
    return plan


class LinuxHost(A['Backend']):
    """Reuse the actual enrolled service, DB helper and isolated core runner."""
    def __init__(self,path,c,legacy,limits):
        super().__init__(legacy,HERE)
        self.path=Path(path);self.cfg=c;self.limits=limits
        self.state=Path(self.p['state']);self.site=Path(self.p['site'])
        self.installation=D['Installation'](self.p,limits)
        self.capabilities=D['component_capabilities'](c,legacy)
        self.runner=None

    def admit_service(self):
        need(os.geteuid()==0 and Path(self.cfg['slot'])==HERE,'Unverified service slot path')
        D['legacy_idle'](self.state,self.site,fence=False)
        verify_units(self.path,self.cfg,self.c)
        # The marker is operator-owned and not editable by the web role.
        marker=self.site/'.cms-update-agent';st=marker.lstat()
        need(marker.resolve(strict=True)==marker and stat.S_ISREG(st.st_mode) and
             st.st_uid==0 and st.st_nlink==1 and stat.S_IMODE(st.st_mode)==0o644,
             'Missing protected enrollment marker')
        return True

    def admit_unified(self): return self.admit_service()

    def database_backend(self): return self.installation.load()['backend']

    def admit_component_capability(self,capability):
        return capability in self.capabilities and self.database_backend()=='sqlite'

    def admit_module(self): return self.admit_component_capability('module')
    def admit_vendor(self): return self.admit_component_capability('vendor-files')
    def admit_vendor_configuration(self): return self.admit_component_capability('vendor-configuration')
    def admit_composition(self,family):
        return family in ('block','template') and self.admit_component_capability(family+'-files')

    def inspect(self):
        super().inspect()
        self.installation.load()
        I['isolated_role'](self.cfg['rehearsal_role'],self.p['roles'])

    def trust(self):
        trust=T['load'](self.state)
        return T['key'](trust['release']),self.p['openssl_cli']

    def context(self):
        j=self.installation.load();components,_,_=self.installation.validate(j)
        der,openssl=self.trust()
        raw,signature=D['cached_catalogue'](self.installation,der,openssl)
        return {'core':j['core'],'backend':j['backend'],'components':components,
                'component_rows':j['component_rows'],'privileged_rows':j['privileged_rows'],
                'raw':raw,'signature':signature,'der':der,'openssl':openssl,'limits':self.limits}

    def refresh_catalogue(self,*,command=None):
        raw,signature=D['fetch_catalogue']()
        with TX['Transaction'](self.p,self).lock(preparation=True,command=command):
            der,openssl=self.trust()
            D['store_catalogue'](self.installation,raw,signature,der,openssl)
        return True

    def revalidate_package(self,stage_id,installed,pin):
        # The common transaction holds the lock. A new signed catalogue
        # can revoke the selected offer even after a preparation was made.
        der,openssl=self.trust()
        raw,signature=D['fetch_catalogue']()
        _,entries=D['store_catalogue'](self.installation,raw,signature,der,openssl)
        j=self.installation.load();components,_,_=self.installation.validate(j)
        _,_,offer,_,stage,_=K['reopen_stage'](
            self.state,stage_id,self.site,der,openssl,self.limits,
            families=('core-full','core-cumulative',*P['COMPONENTS']))
        family,ident=offer['family'],offer['id']
        source=j['core'] if family.startswith('core-') else components.get((family,ident))
        need(installed==source,'Installed package receipt changed')
        selected=P['select_offer'](entries,family,ident,source,j['core'],j['backend'],components)
        return selected is not None and M['sha'](selected[1])==pin==stage['offer_sha256']

    def recover_host_workspaces(self):
        I['recover_workspaces'](Path(self.cfg['handoff']),self.state,self.site)
        return True

    def runner_for(self,family):
        need(self.runner is None,'Host runner already active')
        args=(self.state,self.site,self.cfg['handoff'],self.cfg['runtime'],
              self.cfg['runtime_rows'],self.cfg['rehearsal_role'],self.p['roles'],self.limits)
        if family in ('core-full','core-cumulative'):
            self.runner=I['IsolatedRunner'](*args)
        elif family=='vendor':
            need(self.admit_vendor() or self.admit_vendor_configuration(),'Vendor host admission required')
            self.runner=TX['VENDOR']['VendorRunner'](*args,family='vendor')
        elif family in ('block','template'):
            need(self.admit_composition(family),'Composition host admission required')
            self.runner=I['ReadOnlyRunner'](*args,family=family)
        elif family=='module':
            need(self.admit_module(),'Module host admission required')
            self.runner=TX['MODULE']['Q']['ModuleRunner'](*args)
        else:
            raise ValueError('Unqualified host runner')
        return self.runner

    def close_rehearsal(self,runner):
        need(runner is self.runner,'Unexpected native runner')
        try: runner.close()
        finally: self.runner=None

    def release_runner(self,runner):
        if self.runner is runner: self.close_rehearsal(runner)
        else: need(self.runner is None,'Foreign isolated runner')

    def migrate_core(self,site,work,steps,source,target,plan_id,limits):
        return H['apply_core_migration'](self,Path(self.cfg['handoff']),self.state,site,work,
                                         steps,self.dbrole,source,target,plan_id,limits)

    def install_module_snapshot(self,site,image,sha):
        self.install_component_snapshot(site,image,sha,'module')

    def install_vendor_snapshot(self,site,image,sha):
        self.install_component_snapshot(site,image,sha,'vendor')

    def install_component_snapshot(self,site,image,sha,family):
        """Install the independently verified component image through the DB UID.

        The shared transaction owns the lock, stopped services and durable
        undo decision. Bind the input to that decision before streaming
        anything; the existing helper independently checks the digest and
        uses SQLite's backup API. Never copy a trial file as root into data.
        """
        j=TX['protected_record'](self.state/TX['PENDING'])
        need(family in ('module','vendor') and Path(site)==self.site and j is not None and
             j['format']==TX['FORMAT_BY_FAMILY'][family] and j['phase']=='migrating' and j['mutating'] is True and
             (j['effect'] in ('migration','configuration') if family=='module' else j['effect']=='configuration') and
             TX['Transaction'](self.p,self).admit_component(family,j['effect']) and
             j[family+'_after_sha256']==sha and P['digest'](sha) and
             TX['fence_matches'](self.site/'.cms-update-fence',j['id']),
             'Module database installation lacks durable admission')
        tx=TX['Transaction'](self.p,self)
        job,_=tx.validate(j)
        need(Path(image)==tx.module_image(job,j),'Unexpected module database image')
        # The helper is deliberately the same non-root snapshot restore
        # primitive used by recovery, with the exact admitted SHA-256.
        for unit in self.units:
            need(A['ctl']('show','-p','ActiveState','--value',unit) in ('inactive','failed') and
                 A['ctl']('show','-p','MainPID','--value',unit)=='0' and
                 A['ctl']('show','-p','Job','--value',unit) in ('','0'),
                 'Module database writer is not stopped')
        self.idle(site)
        self.restore(site,image,sha)

    def publish_core(self,receipt,journal):
        self.installation.publish_core(receipt,journal)

    def publish_module(self,receipt,journal):
        self.installation.publish_component('module',receipt,journal)

    def publish_vendor(self,receipt,journal):
        self.installation.publish_component('vendor',receipt,journal)

    def publish_composition(self,family,receipt,journal):
        need(family in ('block','template'),'Invalid composition family')
        self.installation.publish_component(family,receipt,journal)

    def snapshot(self,site,dest):
        super().snapshot(site,dest);dest.chmod(0o600)
        # Existing helper runs as the database UID and streams only bytes.
        need(dest.stat().st_size<=self.limits['expanded_bytes'],'Snapshot budget exceeded')

    def stop_units(self,active):
        # Capture cgroup paths before stopping: systemd may clear the
        # ControlGroup property once the unit has become inactive.
        root=Path('/sys/fs/cgroup')
        need((root/'cgroup.controllers').is_file(),'Unified cgroup hierarchy required')
        groups={}
        for unit in self.units:
            group=A['ctl']('show','-p','ControlGroup','--value',unit)
            if group:
                need(group.startswith('/') and group!='/' and '..' not in Path(group).parts and
                     Path(group).name==unit,'Invalid service cgroup')
                groups[unit]=root/group.lstrip('/')
        super().stop_units(active)
        for unit,folder in groups.items():
            events=folder/'cgroup.events'
            if events.exists():
                need(folder.resolve(strict=True)==folder and
                     'populated 0' in events.read_text().splitlines(),'Writer cgroup still populated')
        for unit in self.units:
            need(A['ctl']('show','-p','Job','--value',unit) in ('','0'),'Writer service job still pending')


def listener(profile):
    path=A['socket_path'](profile['site']);A['socket_dir'](path)
    if E['node'](path) is not None:
        st=path.lstat()
        need(stat.S_ISSOCK(st.st_mode) and st.st_uid==0,'Unexpected protected socket path')
        # Never unlink a listening old or foreign socket. Enrollment uses
        # the same service name; the gateway also rejects a held v1 lock.
        with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as check:
            check.settimeout(1)
            try: check.connect(str(path))
            except ConnectionRefusedError: pass
            else: raise ValueError('Another updater owns the socket')
        need(E['node'](path)==[st.st_dev,st.st_ino],'Protected socket replaced')
        path.unlink()
    sock=socket.socket(socket.AF_UNIX,socket.SOCK_STREAM)
    try:
        sock.bind(str(path));os.chown(path,0,profile['roles']['web']['gid'])
        path.chmod(0o660);sock.listen(16)
        return sock
    except BaseException:
        sock.close();raise


def serve_bound(sock,gateway,in_unit,*,stop=None,refresh=None):
    """Actual Unix listener and worker. No request is replayed on startup."""
    stop=stop if stop is not None else threading.Event()
    wake=threading.Event()
    def worker():
        next_refresh=0
        while not stop.is_set():
            wake.wait(1);wake.clear()
            try:
                result=gateway.work_once()
                if result is None and refresh is not None and not gateway.active.exists() and time.monotonic()>=next_refresh:
                    next_refresh=time.monotonic()+60
                    try: refresh()
                    except Exception as error:
                        # Keep only verified cache, never fall back to unsigned metadata.
                        print('Signed catalogue refresh deferred: '+type(error).__name__,file=sys.stderr,flush=True)
            except BaseException:
                # A surviving command/journal requires explicit recovery.
                # Fail the actual service rather than leave a dead worker.
                stop.set();return
    thread=threading.Thread(target=worker,daemon=True);thread.start()
    sock.settimeout(1)
    try:
        while not stop.is_set():
            try: conn,_=sock.accept()
            except TimeoutError: continue
            with conn: G['serve_connection'](conn,gateway,in_unit)
            wake.set()
    finally:
        stop.set();wake.set();thread.join()
    need(not thread.is_alive(),'Protected worker did not stop')


def main():
    os.umask(0o077);need(os.geteuid()==0,'Protected daemon requires root')
    parser=argparse.ArgumentParser(description=__doc__)
    subs=parser.add_subparsers(dest='operation',required=True)
    for action in ('serve','guard'):
        sub=subs.add_parser(action);sub.add_argument('--config',required=True)
        if action=='guard': sub.add_argument('--unit',required=True)
    args=parser.parse_args();path=C['absolute'](args.config)
    c,legacy,limits=D['config'](path);p=legacy['profile']
    need(Path(c['slot'])==HERE,'Daemon not running from the reviewed slot')
    D['signed_slot'](c,legacy)
    if args.operation=='guard':
        return 0 if strict_guard(p,args.unit,[p['service']['unit'],*legacy['writer_units']]) else 1
    return serve_host(path,c,legacy,limits)


def serve_host(path,c,legacy,limits,*,open_stream=None):
    """Trusted slot entry; fixture may inject a signed local artifact stream.

    Only main() is reachable from the deployed command line. No transport
    or callable can be selected by a socket request or host configuration.
    """
    p=legacy['profile']
    I['verify_runtime'](c['runtime'],c['runtime_rows'],limits)
    host=LinuxHost(path,c,legacy,limits)
    host.inspect()
    # During recovery the durable journal, not a new scan, decides which
    # side of a switching operation is authoritative.
    if E['node'](host.state/TX['PENDING']) is None: host.installation.verify(host.installation.load())
    with G['Gateway'](p,host,host.context,refresh=host.refresh_catalogue,open_stream=open_stream) as gateway:
        with listener(p) as sock:
            serve_bound(sock,gateway,A['in_unit'],refresh=host.refresh_catalogue)
    return 1


if __name__=='__main__':
    try: sys.exit(main())
    except Exception as error: sys.exit('Unified updater stopped: '+type(error).__name__)
