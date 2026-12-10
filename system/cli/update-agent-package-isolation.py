#!/usr/bin/env python3
"""Candidate systemd isolation adapter for the native rehearsal interface.

Only a disposable copy of a separately admitted minimal runtime is mounted.
No host filesystem, live site, agent state or recovery snapshot is mounted.
Release code runs under a dedicated non-root rehearsal identity. This is
not enrolled in the active supervisor; real host qualification is required.
"""
from contextlib import contextmanager
import hashlib
import os
from pathlib import Path
import pwd
import re
import runpy
import shutil
import stat
import subprocess
import tempfile
import uuid

H=runpy.run_path(str(Path(__file__).with_name('update-agent-package-handoff.py')))
K,S,M,P,C,need=[H[n] for n in ('K','S','M','P','C','need')]
D=runpy.run_path(str(Path(__file__).with_name('update-agent-package-data.py')))
SAFE_PATH=re.compile(r'/[A-Za-z0-9._/-]+\Z')
MOUNTPOINTS={'site','update','dev','proc','sys','run','tmp','home','root'}
DB='private/core/site.sqlite3'
SYSTEMD_RUN='/usr/bin/systemd-run'
SYSTEMCTL='/usr/bin/systemctl'
HOST_ENV={'PATH':'/usr/bin:/bin','LANG':'C.UTF-8'}


def path_token(path):
    path=Path(path)
    need(path.is_absolute() and SAFE_PATH.fullmatch(str(path)) and
         path.resolve(strict=True)==path,'Unsafe systemd mount path')
    return str(path)


def runtime_member(name):
    parts=M['member_path'](name)
    need(parts[0] not in MOUNTPOINTS,'Runtime contains a writable mountpoint payload')
    return name


def verify_runtime(root,rows,limits):
    """Use a separately trusted exact inventory, not a scan of host /usr.

    Operator supplies a minimal, secret-free runtime root with its own
    pinned PHP, executable env, dynamic loader, libraries and configuration.
    All links must be materialized as regular files in this candidate.
    """
    root=H['root_directory'](root,0o755)
    inv=M['inventory'](rows,runtime_member)
    need({'usr/bin/php','usr/bin/env','etc/php.ini'}<=set(inv) and
         len(inv)<=limits['members'] and sum(r['bytes'] for r in inv.values())<=limits['expanded_bytes'],
         'Incomplete or oversized isolated runtime')
    owner={'uid':0,'gid':0};dirs=set()
    found=set(K['walk'](root,[],owner,False,lambda _:False,dirs))
    expected_dirs={p.as_posix() for name in inv for p in Path(name).parents if str(p)!='.'}
    need(found==set(inv) and dirs==expected_dirs|MOUNTPOINTS,'Unexpected runtime tree member')
    for name in MOUNTPOINTS:
        need(stat.S_IMODE((root/name).lstat().st_mode)==0o755,'Invalid empty runtime mountpoint')
    for name,row in inv.items():
        K['transfer'](root,name,owner,row)
    for name in ('usr/bin/php','usr/bin/env'):
        need((root/name).stat().st_mode&0o111,'Runtime executable unavailable')
    return root


def copy_runtime(source,rows,folder,limits):
    """Create a fresh disposable root before systemd sets up its mounts.

    RootDirectory preparation can create mount scaffolding in its backing
    tree. Never pass the admitted runtime itself as RootDirectory, and
    never reuse a root that has been exposed to a service.
    """
    verify_runtime(source,rows,limits)
    root=folder/'runtime-root'
    owner={'uid':0,'gid':0}
    inv=M['inventory'](rows,runtime_member)
    total=sum(r['bytes'] for r in inv.values())
    need(shutil.disk_usage(folder).free>=total+limits['reserve_bytes'],
         'Insufficient disposable runtime space')
    root.mkdir(mode=0o700)
    for name,row in inv.items():
        with K['opened'](source,name,owner) as (_,st):
            mode=0o755 if st.st_mode&0o111 else 0o644
        K['transfer'](source,name,owner,row,dest=root/name,dest_root=root)
        (root/name).chmod(mode)
    for name in MOUNTPOINTS:
        (root/name).mkdir(mode=0o700)
    dirs={p for n in inv for p in (root/n).parents if p!=root and root in p.parents}
    dirs.update(root/n for n in MOUNTPOINTS)
    for p in sorted(dirs,key=lambda p:len(p.parts),reverse=True):
        p.chmod(0o755);S['fsync_dir'](p)
    root.chmod(0o755);S['fsync_dir'](root);S['fsync_dir'](folder)
    verify_runtime(root,rows,limits)
    return root,H['identity'](root)


def discard_runtime(root,identity,rows,source,limits):
    """Only after confirmed stop; verify admitted bytes and discard all
    transient scaffolding, never import it into the enrolled runtime.
    """
    need(root.name=='runtime-root' and H['identity'](root)==identity and
         root.resolve(strict=True)==root and stat.S_ISDIR(root.lstat().st_mode) and
         root.lstat().st_uid==0 and not H['mountpoints_below'](root) and
         shutil.rmtree.avoids_symlink_attacks,'Unsafe disposable runtime cleanup')
    for row in rows:
        K['transfer'](root,row['path'],{'uid':0,'gid':0},row)
    verify_runtime(source,rows,limits)
    shutil.rmtree(root);S['fsync_dir'](root.parent)


def isolated_role(role,live_roles):
    role=H['database_role'](role)
    need(type(live_roles) is dict and {'code','data','database','web'}<=set(live_roles),
         'Complete installed role inventory required')
    need(all(role['uid']!=r['uid'] and role['gid']!=r['gid'] for r in live_roles.values()),
         'Rehearsal identity overlaps an installed role')
    account=pwd.getpwuid(role['uid'])
    need(account.pw_gid==role['gid'] and set(os.getgrouplist(account.pw_name,role['gid']))=={role['gid']},
         'Dedicated rehearsal account must have no supplementary groups')
    return role


def native_command(args,has_update):
    need(type(args) is tuple and args,'Invalid isolated CLI arguments')
    cli='/site/system/cli/database-update.php'
    if args==('runtime',):
        need(not has_update,'Unexpected runtime migration input')
        return ['/site/system/cli/runtime-check.php','--release']
    op=args[0]
    if args==('plan',):
        pass
    elif args==('check',):
        need(not has_update,'Unexpected check migration input')
    elif op=='apply':
        need(len(args)==3 and P['digest'](args[1]) and args[2]=='--offline' and has_update,
             'Invalid isolated migration command')
    elif op=='verify':
        need(len(args)==2 and type(args[1]) is str and D['CHECKPOINT'].fullmatch(args[1]) and
             not has_update,'Invalid isolated checkpoint command')
    else:
        raise ValueError('Unadmitted isolated CLI operation')
    return [cli,*args,*(['--update-root','/update'] if has_update else [])]


def launch_args(unit,runtime,code,data,update,role,args,limits):
    """Fixed argv, no shell and no caller-provided command or systemd property."""
    need(re.fullmatch(r'cms-rehearsal-[a-f0-9]{32}\.service',unit),'Invalid transient unit')
    role=H['database_role'](role)
    runtime,code,data=map(path_token,(runtime,code,data))
    paths=[Path(runtime),Path(code),Path(data)]
    if update is not None:
        update=path_token(update);paths.append(Path(update))
    for i,a in enumerate(paths):
        for b in paths[i+1:]: H['separate'](a,b)
    command=native_command(args,update is not None)
    props=[
        'RootDirectory='+runtime,'WorkingDirectory=/site','MountAPIVFS=yes',
        'BindReadOnlyPaths='+code+':/site:norbind'+(' '+update+':/update:norbind' if update else ''),
        'BindPaths='+data+':/site/data:norbind',
        'User='+str(role['uid']),'Group='+str(role['gid']),'SupplementaryGroups=',
        'ProtectSystem=strict','ReadWritePaths=+/site/data +/tmp',
        'TemporaryFileSystem=/tmp:rw,nosuid,nodev,noexec,mode=1777,size='+str(limits['expanded_bytes']),
        'PrivateDevices=yes','PrivateNetwork=yes','PrivateIPC=yes','ProtectHome=yes',
        # systemd 259.9 rejects the special `none` value through its
        # transient-unit D-Bus interface. The socket syscall denial below
        # remains authoritative; AF_UNIX is only a second restriction.
        'RestrictAddressFamilies=AF_UNIX','NotifyAccess=none',
        'NoNewPrivileges=yes','CapabilityBoundingSet=','AmbientCapabilities=',
        'RestrictNamespaces=yes','RestrictSUIDSGID=yes','LockPersonality=yes',
        'ProtectKernelTunables=yes','ProtectKernelModules=yes','ProtectControlGroups=yes',
        'ProtectProc=invisible','ProcSubset=pid','SystemCallArchitectures=native',
        'SystemCallFilter=~@network-io @mount @reboot @swap @privileged '
        'socket socketpair io_uring_setup io_uring_enter io_uring_register',
        'SystemCallErrorNumber=EPERM','NoExecPaths=+/site/data +/tmp',
        'UMask=0077','KillMode=control-group','ExitType=cgroup','SendSIGKILL=yes',
        'Slice=system.slice','Delegate=no',
        'RuntimeMaxSec='+str(limits['download_seconds'])+'s','TimeoutStopSec=15s',
        'LimitFSIZE='+str(limits['expanded_bytes']),'PassEnvironment=',
        # The admitted env executable itself may be dynamically linked.
        # Its loader must find the image's libraries before env -i
        # constructs the explicitly fixed PHP environment.
        'Environment=LD_LIBRARY_PATH=/usr/lib/skybridge-runtime',
        'UnsetEnvironment=LD_PRELOAD LD_AUDIT LD_DEBUG LD_PROFILE LD_ORIGIN_PATH LD_TRACE_LOADED_OBJECTS',
    ]
    # env -i is an admitted binary from the runtime image, not the host.
    return [SYSTEMD_RUN,'--quiet','--wait','--pipe','--collect','--service-type=exec',
            '--unit='+unit,*['--property='+p for p in props],'--',
            '/usr/bin/env','-i','PATH=/usr/bin:/bin','LANG=C.UTF-8','HOME=/tmp',
            'TMPDIR=/tmp','SKYBRIDGE_MAINTENANCE_DIR=','SKYBRIDGE_UPDATE_AGENT_OFFLINE=1',
            'PHP_INI_SCAN_DIR=','LD_LIBRARY_PATH=/usr/lib/skybridge-runtime',
            '/usr/bin/php','-c','/etc/php.ini',
            '-d','opcache.enable_cli=0','-d','display_errors=stderr',*command]


def stop_unit(unit):
    need(type(unit) is str and H['UNIT'].fullmatch(unit),'Invalid isolated unit identity')
    C['trusted_root'](Path(SYSTEMCTL))
    need(Path('/sys/fs/cgroup/cgroup.controllers').is_file(),'Unified cgroup hierarchy required')
    # systemd-run --collect may already have removed the unit. Do not remove
    # a writable handoff until the whole transient service is inactive.
    subprocess.run([SYSTEMCTL,'stop',unit],env=HOST_ENV,stdout=subprocess.DEVNULL,
                   stderr=subprocess.DEVNULL,timeout=30,check=False)
    report=subprocess.run([SYSTEMCTL,'show',unit,'--property=LoadState',
                           '--property=ActiveState','--property=MainPID','--property=ControlGroup','--property=Job'],
                          env=HOST_ENV,timeout=15,text=True,stdout=subprocess.PIPE,
                          stderr=subprocess.DEVNULL,check=False)
    state=dict(line.split('=',1) for line in report.stdout.splitlines() if '=' in line)
    need(state.get('LoadState')=='not-found' or
         (state.get('ActiveState') in ('inactive','failed') and state.get('MainPID')=='0'),
         'Cannot prove isolated unit has stopped')
    need(state.get('Job','') in ('','0'),'Isolated unit still has a pending job')
    group=state.get('ControlGroup','')
    expected='/system.slice/'+unit
    need(not group or group==expected,'Unexpected isolated control group')
    # A collected unit may have no ControlGroup property; inspect the
    # deterministic cgroup path as well, and fail if it remains populated.
    events=Path('/sys/fs/cgroup')/expected.lstrip('/')/'cgroup.events'
    if events.exists():
        need('populated 0' in events.read_text().splitlines(),'Isolated control group still populated')


StopUncertain=H['TerminationUncertain']


def invoke(unit,runtime,code,data,update,role,args,limits):
    need(os.geteuid()==0,'Systemd isolation requires the enrolled host owner')
    for exe in (SYSTEMD_RUN,SYSTEMCTL):
        s=C['trusted_root'](Path(exe));need(s.st_mode&0o111,'Missing trusted systemd executable')
    argv=launch_args(unit,runtime,code,data,update,role,args,limits)
    with tempfile.TemporaryFile() as out,tempfile.TemporaryFile() as err:
        try:
            result=subprocess.run(argv,env=HOST_ENV,cwd='/',stdin=subprocess.DEVNULL,stdout=out,stderr=err,
                                  timeout=limits['download_seconds']+40,check=False)
            need(result.returncode==0,'Isolated native command failed: exit='+str(result.returncode))
            need(out.tell()<=limits['manifest_bytes'],'Isolated native report exceeds budget')
            out.seek(0)
            value=C['decode'](out.read(limits['manifest_bytes']+1))
            need(type(value) is dict,'Invalid isolated native report')
            return value
        finally:
            # Even timeout or an ordinary interruption must stop all
            # descendants before the owner can inspect mutable trial data.
            try: stop_unit(unit)
            except BaseException as e: raise StopUncertain('Isolated unit termination unconfirmed') from e


def recover_workspaces(root,state,site):
    """Recover a dedicated handoff root under the shared agent lock.

    The enrolled supervisor must first reap all previous launchers (including
    systemd-run children). Validate the whole recovery set, stop all recorded
    transient units, then and only then delete disposable copies. This does
    not touch recovery snapshots or the installed site.
    """
    need(os.geteuid()==0,'Host-owned workspace recovery required')
    root,state,site=H['deployment_paths'](root,state,site)
    original=set(root.iterdir());items={};units=set()
    # Read external cleanup decisions first. They survive interrupted
    # recursive deletion and identify even a partially deleted workspace.
    for path in sorted(original):
        match=H['CLEANUP'].fullmatch(path.name)
        if not match:
            continue
        record=H['protected_json'](path)
        folder=H['validate_cleanup'](root,state,site,record,match[1])
        items[folder]=(record,True)
    for folder in sorted(original):
        if H['CLEANUP'].fullmatch(folder.name):
            continue
        if folder in items:
            record,_=items[folder]
        else:
            record=H['inspect_workspace'](root,state,site,folder)
            items[folder]=(record,False)
        active=folder/H['ACTIVE']
        if active.exists() or active.is_symlink():
            need(record['kind']=='rehearsal','Unexpected active migration marker')
            value=H['protected_json'](active)
            P['shape'](value,('unit','folder_id'),'Invalid active isolated unit receipt')
            unit=value['unit']
            need(type(unit) is str and H['UNIT'].fullmatch(unit) and
                 value['folder_id']==record['workspace_id'] and unit not in units,
                 'Foreign or duplicate isolated unit receipt')
            units.add(unit)
        need(not H['mountpoints_below'](folder),'Unexpected mounted workspace')
    for unit in sorted(units):
        stop_unit(unit)
    need(set(root.iterdir())==original,'Workspace set changed during recovery')
    for folder,(record,cleaning) in items.items():
        if cleaning:
            need(H['protected_json'](H['cleanup_path'](root,folder.name))==record,
                 'Cleanup receipt changed during recovery')
            H['validate_cleanup'](root,state,site,record,folder.name)
        else:
            need(H['inspect_workspace'](root,state,site,folder)==record and
                 not H['mountpoints_below'](folder),'Workspace changed during recovery')
    for folder,(record,_) in items.items():
        H['remove_workspace'](root,state,site,folder,record)
    return len(items)

def measure(root,name,role,limit,private=True):
    with K['opened'](root,name,role,private) as (f,st):
        need(0<=st.st_size<=limit,'Isolated file budget exceeded')
        h=hashlib.sha256();count=0
        while True:
            raw=f.read(S['CHUNK'])
            if not raw: break
            count+=len(raw);need(count<=st.st_size,'Isolated input grew');h.update(raw)
        need(count==st.st_size,'Isolated input length changed')
        return {'path':name,'bytes':count,'sha256':h.hexdigest()}


class IsolatedRunner:
    """Bridge the existing rehearsal callback to a distinct systemd user.

    A private protected core-review tree is the source. Keep a disposable
    sandbox copy for plan/apply/check/verify. Import only the single sealed
    trial database after successful apply, never its scripts or directory
    tree. Operator must enroll and qualify the runtime image and UID.
    """
    def __init__(self,state,site,handoff,runtime,runtime_rows,role,live_roles,limits=None):
        need(os.geteuid()==0,'Host-owned rehearsal adapter required')
        self.state=H['root_directory'](state,0o700);self.root=H['root_directory'](handoff,0o711)
        self.site=Path(site);path_token(self.site)
        self.limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
        self.runtime=verify_runtime(runtime,runtime_rows,self.limits);self.runtime_rows=runtime_rows
        for i,a in enumerate((self.state,self.root,self.site,self.runtime)):
            for b in (self.state,self.root,self.site,self.runtime)[i+1:]: H['separate'](a,b)
        self.role=isolated_role(role,live_roles);self.copies={};self.active=True

    def close(self):
        # A failed systemd stop must never result in deleting an active
        # service's writable tree. Preserve such a tree for host recovery.
        if not self.active: return
        for item in self.copies.values():
            if item['uncertain'] or (item['folder']/'active-unit.json').exists():
                continue
            folder=item['folder']
            H['remove_workspace'](self.root,self.state,self.site,folder,item['record'])
        self.active=False

    def __enter__(self): return self

    def __exit__(self,*exc): self.close()

    def source(self,dest):
        dest=Path(dest)
        need(dest.name in ('baseline-site','trial-site') and dest.parent.parent==self.state and
             H['IDENT'].fullmatch(dest.parent.name),'Not a protected disposable review')
        H['root_directory'](dest.parent,0o700);H['root_directory'](dest,0o700)
        return dest

    def prepare(self,dest):
        private={'uid':0,'gid':0};limit=self.limits['expanded_bytes']
        names=sorted(K['walk'](dest,[],private,True,lambda name:name=='data'))
        need(len(names)<=self.limits['members'],'Isolated code member budget exceeded')
        rows={n:measure(dest,n,private,limit) for n in names}
        data_rows={n:measure(dest/'data',n,private,limit) for n in ('layout.json',DB)}
        total=sum(r['bytes'] for r in [*rows.values(),*data_rows.values()])
        need(total<=limit and shutil.disk_usage(self.root).free>=total+self.limits['reserve_bytes'],
             'Isolated handoff storage budget exceeded')
        folder=Path(tempfile.mkdtemp(prefix='rehearsal-',dir=self.root))
        record=H['mark_workspace'](self.root,self.state,self.site,folder,'rehearsal')
        item={'folder':folder,'identity':record['workspace_id'],'record':record,'uncertain':False,'code_rows':rows}
        try:
            code,data=folder/'code',folder/'data'
            code.mkdir(mode=0o700);data.mkdir(mode=0o700)
            for root,inventory,source in ((code,rows,dest),(data,data_rows,dest/'data')):
                for name,row in inventory.items():
                    K['transfer'](source,name,private,row,private=True,dest=root/name,dest_root=root)
                K['verify_tree'](root,private,inventory,True)
            (code/'data').mkdir(mode=0o700)
            for p in [code,*code.rglob('*')]: p.chmod(0o555 if p.is_dir() else 0o444)
            for p in [data,*data.rglob('*')]:
                os.chown(p,self.role['uid'],self.role['gid']);p.chmod(0o700 if p.is_dir() else 0o600)
            folder.chmod(0o711)
            S['fsync_dir'](folder);S['fsync_dir'](self.root)
            self.copies[dest]=item
            return item
        except BaseException:
            H['remove_workspace'](self.root,self.state,self.site,folder,record);raise

    def __call__(self,dest,args,update):
        need(self.active,'Isolated rehearsal adapter closed')
        dest=self.source(dest);private={'uid':0,'gid':0};limit=self.limits['expanded_bytes']
        native_command(args,update is not None)
        need(args[0]!='apply' or dest.name=='trial-site','Baseline apply forbidden')
        item=self.copies.get(dest) or self.prepare(dest)
        folder=item['folder'];code,data=folder/'code',folder/'data'
        D['no_sidecars'](data/DB);D['no_sidecars'](dest/'data'/DB)
        original=measure(dest/'data',DB,private,limit)
        need(measure(data,DB,self.role,limit)==original,'Isolated database changed between invocations')
        # Verify the read-only code copy (the data directory is only an
        # empty bind target), not just the original review tree.
        def verify_code():
            expected=item['code_rows'];owner={'uid':0,'gid':0}
            dirs=set()
            found=set(K['walk'](code,[],owner,False,lambda n: n=='data',dirs))
            wanted={p.as_posix() for name in expected for p in Path(name).parents if str(p)!='.'}
            need(found==set(expected) and dirs==wanted and
                 not (code/'data').is_symlink() and (code/'data').is_dir() and
                 not list((code/'data').iterdir()),'Isolated code copy changed')
            for n,row in expected.items(): K['transfer'](code,n,owner,row)
        verify_code()
        runtime,runtime_identity=copy_runtime(self.runtime,self.runtime_rows,folder,self.limits)
        @contextmanager
        def migration():
            if update is None:
                yield None;return
            need(Path(update)==dest.parent/'update','Unexpected isolated migration source')
            evidence=C['decode'](K['metadata'](dest.parent,'native-inputs.json',private,self.limits['manifest_bytes']))
            need(evidence['state']=='NATIVE_INPUTS_PREPARED_NOT_REHEARSED' and
                 evidence['apply_authorized'] is False,'Invalid protected native input receipt')
            with H['migration_handoff'](self.root,self.state,self.site,dest.parent,
                                        evidence['core_steps'],self.role,self.limits) as path:
                yield path
        with migration() as source:
            unit='cms-rehearsal-'+uuid.uuid4().hex+'.service'
            active=folder/H['ACTIVE']
            # Persist the exact transient unit before starting it. Recovery
            # must stop this unit and verify its cgroup before cleanup.
            S['write_private'](active,M['canonical']({'unit':unit,'folder_id':item['identity']})+b'\n')
            os.chown(active,0,0)
            S['fsync_dir'](folder)
            item['uncertain']=True
            try:
                value=invoke(unit,runtime,code,data,source,self.role,args,self.limits)
            except StopUncertain:
                raise
            except BaseException:
                # The invoke finally block confirmed termination.
                active.unlink();S['fsync_dir'](folder);item['uncertain']=False
                raise
            else:
                active.unlink();S['fsync_dir'](folder);item['uncertain']=False
        verify_code()
        discard_runtime(runtime,runtime_identity,self.runtime_rows,self.runtime,self.limits)
        D['no_sidecars'](data/DB)
        after=measure(data,DB,self.role,limit)
        if args[0]=='apply':
            root=dest/'data';tmp=root/'private/core'/('.trial-'+uuid.uuid4().hex)
            try:
                K['transfer'](data,DB,self.role,after,private=True,dest=tmp,dest_root=root)
                os.replace(tmp,root/DB);S['fsync_dir'](tmp.parent)
            finally:
                if tmp.exists(): tmp.unlink()
        else:
            need(after==original,'Read-only rehearsal command changed the database')
        verify_runtime(self.runtime,self.runtime_rows,self.limits)
        return value
