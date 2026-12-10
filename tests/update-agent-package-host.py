#!/usr/bin/env python3
"""Unified host boundary contracts and real Linux UID permission fixture.

Normal mode is unprivileged and exercises actual Ed25519 signatures, input
validation and fixed sandbox argv. --host is an isolated root CI fixture
for UID/GID handoff and a real transient systemd unit using a static probe,
not the production PHP runtime or host enrollment.
"""
from copy import deepcopy
import json
import os
from pathlib import Path
import pwd
import re
import runpy
import shutil
import stat
import subprocess
import sys
import tempfile

ROOT=Path(__file__).resolve().parents[1]
I=runpy.run_path(str(ROOT/'system/cli/update-agent-package-isolation.py'))
V=runpy.run_path(str(ROOT/'system/cli/update-agent-package-privileged.py'))
H,K,S,M,P,C=[I[n] for n in ('H','K','S','M','P','C')]
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
n=0
limits=dict(S['DEFAULT_BUDGET'],download_seconds=30)


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,KeyError,TypeError,subprocess.CalledProcessError):
        n+=1
    else: raise AssertionError('Invalid host operation accepted')


def put(root,name,raw,mode=0o600):
    path=root/name
    S['private_parents'](root,path.parent)
    S['write_private'](path,raw);path.chmod(mode)
    return path


def rows(root):
    return F['rows']({p.relative_to(root).as_posix():p.read_bytes() for p in root.rglob('*') if p.is_file()})


def keys(root):
    openssl=shutil.which('openssl')
    if not openssl: raise SystemExit('BLOCKED: openssl is required')
    trust={'format':'skybridge.cms.trust/1','generation':4}
    for purpose in ('release','agent'):
        key=root/(purpose+'.key');pub=root/(purpose+'.pub')
        subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
        key.chmod(0o600)
        subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
        trust[purpose]=C['read_ed25519_public'](pub,openssl).hex()
    def sign(raw,purpose='agent'):
        msg=root/'msg';sig=root/'sig'
        msg.write_bytes(raw)
        subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(root/(purpose+'.key')),
                        '-rawin','-in',str(msg),'-out',str(sig)],check=True)
        return sig.read_bytes()
    return openssl,trust,sign


sql=b'CREATE INDEX core_fixture_idx ON core_accounts(login);'
digest=M['sha'](sql);steps={'70':digest}


def prepare_update(work):
    update=work/'update';update.mkdir(mode=0o700)
    put(update,'core/000070.sql',sql)
    put(update,'manifest.json',M['canonical']({'format':1,'files':{'core/000070.sql':digest}})+b'\n')
    return update


def contracts():
    with tempfile.TemporaryDirectory(prefix='cms-host-contract-') as name:
        top=Path(name)
        openssl,trust,sign=keys(top)
        files={p:M['sha']((ROOT/'system/cli'/p).read_bytes()) for p in V['FILES']}
        bundle={'system/cli/'+p:h for p,h in files.items()}
        channel={'build':20261210001,'sha256':'b'*64}
        manifest={'format':V['FORMAT'],'protocol':2,'generation':4,'build':channel['build'],
                  'bundle':channel['sha256'],'files':files}
        def verify(value=manifest,purpose='agent',channel=channel,source=bundle):
            raw=M['canonical'](value)
            return V['verify_upgrade'](raw,sign(raw,purpose),trust,openssl,channel,source)
        ck(verify()==manifest)
        reject(lambda:verify(purpose='release'))
        for field,value in (('protocol',1),('generation',3),('build',20261210002),
                            ('bundle','c'*64),('format','skybridge.cms.agent-upgrade/1')):
            reject(lambda:verify(dict(manifest,**{field:value})))
        for p in files:
            reject(lambda:verify(dict(manifest,files={k:v for k,v in files.items() if k!=p})))
            reject(lambda:M['owned']({'family':'core-full','id':'core'},'system/cli/'+p))
        reject(lambda:verify(dict(manifest,files=dict(files,**{'extra.py':'a'*64}))))
        reject(lambda:verify(source=dict(bundle,**{'system/cli/'+V['FILES'][0]:'a'*64})))
        ck(set(V['T']['AGENT_FILES'])<set(V['FILES']))
        ck('update-agent-supervisor.py' not in V['FILES'])
        work=top/'core-review-fixture0';work.mkdir(mode=0o700)
        update=prepare_update(work)
        inventory,owner=H['selected_files'](update,steps,limits)
        ck(set(inventory)=={'manifest.json','core/000070.sql'})
        ck(inventory['core/000070.sql']['sha256']==digest)
        reject(lambda:H['selected_files'](update,{'70':'0'*64},limits))
        reject(lambda:H['selected_files'](update,{'070':digest},limits))
        reject(lambda:H['selected_files'](update,{},limits))
        reject(lambda:H['selected_files'](update,{'70':digest,'71':digest},limits))
        (update/'core/000070.sql').write_bytes(b'tampered')
        reject(lambda:H['selected_files'](update,steps,limits))
        (update/'core/000070.sql').write_bytes(sql)
        (update/'core/extra.sql').write_bytes(b'extra')
        reject(lambda:H['selected_files'](update,steps,limits))
        (update/'core/extra.sql').unlink()
        (update/'core/000070.sql').chmod(0o644)
        reject(lambda:H['selected_files'](update,steps,limits))
        (update/'core/000070.sql').chmod(0o600)
        # Exact command allowlist; no arbitrary script, shell or path.
        ck(I['native_command'](('runtime',),False)==['/site/system/cli/runtime-check.php','--release'])
        ck(I['native_command'](('plan',),True)[-2:]==['--update-root','/update'])
        ck(I['native_command'](('apply','e'*64,'--offline'),True)[1:4]==['apply','e'*64,'--offline'])
        for args,has in ((('apply','e'*64,'--offline'),False),(('check',),True),
                         (('verify','../../secret'),False),(('runtime',),True),
                         (('optimize','1'),False),(('php','/tmp/evil.php'),False),
                         (('plan','--update-root','/etc'),False)):
            reject(lambda:I['native_command'](args,has))
        ck(I['native_command'](('component-review','block','geometry'),False)==
           ['/site/system/cli/component-package-review.php','block','geometry'])
        ck(I['native_command'](('vendor-compatible','phpmailer'),True)[1:]==
           ['check-tree','/update/candidate','/site','phpmailer'])
        for args,has in ((('component-review','module','fixture'),False),
                         (('component-review','template','admin'),False),
                         (('component-review','block','../geometry'),False),
                         (('component-review','block','geometry'),True),
                         (('vendor-review',),False),
                         (('vendor-compatible','../etc'),True),
                         (('vendor-stage','phpmailer'),True)):
            reject(lambda:I['native_command'](args,has))
        ck(I['native_command'](('module-review',),True)==
           ['/site/system/cli/module-package-review.php','/update/native-module.zip'])
        ck(I['native_command'](('module-pending',),True)==
           ['/site/system/cli/module-package.php','pending'])
        ck(I['native_command'](('module-apply','update-fixture','e'*64),True)[1:]==
           ['apply','/update/native-module.zip','e'*64,'--offline'])
        for args,has in ((('module-review',),False),(('module-pending','/tmp'),True),
                         (('module-apply','../etc','e'*64),True),
                         (('module-apply','update-fixture','not-a-digest'),True),
                         (('module-apply','update-fixture','e'*64),False),
                         (('module-recover','update-fixture'),True)):
            reject(lambda:I['native_command'](args,has))
        paths=[top/n for n in ('runtime','code','data')]
        for p in paths: p.mkdir()
        unit='cms-rehearsal-'+'a'*32+'.service';role={'uid':65534,'gid':65534}
        argv=I['launch_args'](unit,*paths,update,role,('plan',),limits)
        ck(argv[0]=='/usr/bin/systemd-run' and '--service-type=exec' in argv and '--pipe' in argv)
        for prop in ('PrivateNetwork=yes','PrivateIPC=yes','NoNewPrivileges=yes','RestrictAddressFamilies=AF_UNIX',
                     'CapabilityBoundingSet=','ExitType=cgroup','ReadWritePaths=+/site/data +/tmp',
                     'User=65534','Group=65534','SystemCallErrorNumber=EPERM'):
            ck('--property='+prop in argv)
        ck('--property=SystemCallFilter=~@network-io @mount @reboot @swap @privileged socket socketpair io_uring_setup io_uring_enter io_uring_register' in argv)
        ck('--property=Environment=LD_LIBRARY_PATH=/usr/lib/skybridge-runtime' in argv)
        ck('--property=UnsetEnvironment=LD_PRELOAD LD_AUDIT LD_DEBUG LD_PROFILE LD_ORIGIN_PATH LD_TRACE_LOADED_OBJECTS' in argv)
        ck(argv[-3:]==['plan','--update-root','/update'])
        ck(sum(x.startswith('--property=BindReadOnlyPaths=') for x in argv)==1)
        ro=I['launch_args'](unit,paths[0],paths[1],None,None,role,
                            ('component-review','template','base-minimal'),limits)
        ck('--property=ReadWritePaths=+/tmp' in ro and
           not any(x.startswith('--property=BindPaths=') for x in ro))
        ck(ro[-3:]==['/site/system/cli/component-package-review.php','template','base-minimal'])
        ro=I['launch_args'](unit,paths[0],paths[1],None,update,role,('vendor-review',),limits)
        ck(ro[-3:]==['/site/system/cli/vendor-package.php','review','/update/native-vendor.zip'])
        reject(lambda:I['launch_args'](unit,*paths,None,role,('component-review','block','geometry'),limits))
        reject(lambda:I['launch_args'](unit,paths[0],paths[1],None,None,role,('check',),limits))
        mod=I['launch_args'](unit,paths[0],paths[1],None,update,role,
                             ('module-apply','update-fixture','e'*64),limits)
        ck('--property=BindPaths='+str(paths[1])+':/site:norbind' in mod)
        ck('--property=BindReadOnlyPaths='+str(update)+':/update:norbind' in mod)
        ck('--property=ReadWritePaths=+/site +/tmp' in mod and '--property=NoExecPaths=+/site +/tmp' in mod)
        ck(not any('/site/data:norbind' in arg for arg in mod))
        ck('SKYBRIDGE_MODULE_PINS='+M['canonical']({'update-fixture':'e'*64}).decode() in mod)
        ck(mod[-4:]==['apply','/update/native-module.zip','e'*64,'--offline'])
        reject(lambda:I['launch_args'](unit,*paths,update,role,('module-review',),limits))

        reject(lambda:I['launch_args']('malicious.service',*paths,update,role,('plan',),limits))
        reject(lambda:I['launch_args'](unit,*paths,update,{'uid':0,'gid':0},('plan',),limits))
        reject(lambda:I['launch_args'](unit,paths[0],paths[0],paths[2],None,role,('check',),limits))
        bad=top/'bad:mount';bad.mkdir()
        reject(lambda:I['launch_args'](unit,bad,paths[1],paths[2],None,role,('check',),limits))
        ck(not (top/'live').exists())


PROBE=r"""
#include <sys/types.h>
#include <sys/socket.h>
#include <sys/syscall.h>
#include <linux/io_uring.h>
#include <sys/stat.h>
#include <fcntl.h>
#include <unistd.h>
#include <stdlib.h>
#include <stdio.h>
#include <string.h>
int main(int argc,char **argv) {
    if (strstr(argv[0],"/env")) {
        if (argc<3 || strcmp(argv[1],"-i")) return 21;
        char *envp[64]; int i=2,n=0;
        while(i<argc && strchr(argv[i],'=') && n<63) envp[n++]=argv[i++];
        envp[n]=0;
        if(i>=argc) return 22;
        execve(argv[i],argv+i,envp);return 23;
    }
    if (!geteuid() || !getegid()) return 24;
    if (access("/etc/shadow",F_OK)==0 || access("/run/systemd/private",F_OK)==0) return 25;
    if (socket(AF_INET,SOCK_STREAM,0)>=0 || socket(AF_INET6,SOCK_STREAM,0)>=0 ||
        socket(AF_UNIX,SOCK_STREAM,0)>=0) return 26;
    int pair[2];
    if (socketpair(AF_UNIX,SOCK_STREAM,0,pair)>=0) return 34;
#ifdef SYS_io_uring_setup
    struct io_uring_params params={0};
    if (syscall(SYS_io_uring_setup,1,&params)>=0) return 35;
#endif
    const char *review=NULL;
    for(int i=1;i<argc;i++) {
        if(!strcmp(argv[i],"/site/system/cli/component-package-review.php") ||
           !strcmp(argv[i],"/site/system/cli/vendor-package.php")) review=argv[i];
    }
    if(review) {
        int f=open(review,O_RDONLY);
        if(f<0) return 36; close(f);
        if(open(review,O_WRONLY)>=0 || access("/site/data",F_OK)==0 ||
           access("/update/candidate/data",F_OK)==0 ||
           open("/site/rogue",O_WRONLY|O_CREAT,0600)>=0) return 37;
        if(strstr(review,"vendor-package")) {
            f=open("/update/native-vendor.zip",O_RDONLY);
            if(f<0) return 38; close(f);
            if(open("/update/native-vendor.zip",O_WRONLY)>=0 ||
               access("/update/candidate/index.php",R_OK)!=0 ||
               open("/update/candidate/index.php",O_WRONLY)>=0) return 39;
            for(int i=1;i+2<argc;i++) {
                if(!strcmp(argv[i],"check-installed") && !strcmp(argv[i+1],"/site")) {
                    puts("null"); return 0;
                }
            }
        }
        puts("{\"sandbox_probe\":true}");
        return 0;
    }
    int fd=open("/site/system/cli/database-update.php",O_RDONLY);
    if(fd<0) return 27; close(fd);
    if(open("/site/system/cli/database-update.php",O_WRONLY)>=0) return 28;
    fd=open("/site/data/layout.json",O_RDONLY);if(fd<0) return 29;close(fd);
    fd=open("/site/data/probe",O_CREAT|O_WRONLY|O_TRUNC,0600);if(fd<0) return 30;close(fd);
    int apply=0;
    for(int i=1;i<argc;i++) {
        if(!strcmp(argv[i],"--update-root")) {
            fd=open("/update/core/000070.sql",O_RDONLY);if(fd<0) return 31;close(fd);
            if(open("/update/core/000070.sql",O_WRONLY)>=0) return 32;
        }
        if(!strcmp(argv[i],"apply")) apply=1;
    }
    if(apply) {
        fd=open("/site/data/private/core/site.sqlite3",O_WRONLY|O_TRUNC);
        if(fd<0 || write(fd,"trial-after",11)!=11) return 33;
        fsync(fd);close(fd);
    }
    puts("{\"sandbox_probe\":true}");
    return 0;
}
"""


def dynamic_env_fixture(runtime):
    """Use the host's trusted dynamic env in a disposable image.

    The static probe remains our PHP stand-in. Libraries live only in the
    same fixed path as the real PHP fixture, so the first exec tests the
    loader boundary instead of hiding it with a static env stand-in.
    """
    binary=Path('/usr/bin/env').resolve(strict=True);C['trusted_root'](binary)
    shutil.copyfile(binary,runtime/'usr/bin/env');(runtime/'usr/bin/env').chmod(0o755)
    result=subprocess.check_output(['/usr/bin/ldd',str(binary)],text=True,
                                   env={'PATH':'/usr/bin:/bin','LANG':'C','LC_ALL':'C'},timeout=30)
    for line in result.splitlines():
        line=line.strip()
        if re.fullmatch(r'linux-vdso\.so(?:\.\d+)?\s+\(0x[0-9a-fA-F]+\)',line): continue
        link=re.fullmatch(r'([A-Za-z0-9_.+\-]+)\s+=>\s+(/[^\s]+)\s+\(0x[0-9a-fA-F]+\)',line)
        if link:
            name,source=link.groups();dest=runtime/'usr/lib/skybridge-runtime'/name;mode=0o644
        else:
            loader=re.fullmatch(r'(/(?:lib|lib64|usr/lib|usr/lib64)/[^\s]+)\s+\(0x[0-9a-fA-F]+\)',line)
            ck(loader is not None and Path(loader[1]).name.startswith(('ld-linux','ld-musl')))
            source=loader[1];dest=runtime/source.lstrip('/');mode=0o755
        source=Path(source).resolve(strict=True);C['trusted_root'](source)
        dest.parent.mkdir(parents=True,exist_ok=True)
        shutil.copyfile(source,dest);dest.chmod(mode)


def host_fixture():
    need=I['need'];need(os.geteuid()==0,'Host fixture requires root in a disposable CI VM')
    account=pwd.getpwnam('nobody');role={'uid':account.pw_uid,'gid':account.pw_gid}
    with tempfile.TemporaryDirectory(prefix='cms-host-fixture-',dir='/run') as name:
        top=Path(name);top.chmod(0o755)
        state,root,site,runtime=[top/n for n in ('state','handoff','site','runtime')]
        for path,mode in ((state,0o700),(root,0o711),(site,0o755),(runtime,0o755)):
            path.mkdir(mode=mode);path.chmod(mode)
        work=state/'core-review-fixture0';work.mkdir(mode=0o700)
        update=prepare_update(work)
        put(state,'before.sqlite3',b'private recovery sentinel')
        put(site,'live-secret',b'live secret')
        check_code=r"""
import os,sys
from pathlib import Path
update,state,root=map(Path,sys.argv[1:])
assert os.geteuid()!=0 and os.getegid()!=0
assert (update/'core/000070.sql').read_bytes().startswith(b'CREATE INDEX')
for fn in (lambda:(update/'core/000070.sql').write_bytes(b'changed'),
           lambda:(update/'new.sql').write_bytes(b'new'),
           lambda:(state/'before.sqlite3').read_bytes(),
           lambda:list(root.iterdir())):
    try: fn()
    except PermissionError: pass
    else: raise AssertionError('Private boundary was not enforced')
"""
        with H['migration_handoff'](root,state,site,work,steps,role,limits) as exposed:
            subprocess.run([sys.executable,'-I','-c',check_code,str(exposed),str(state),str(root)],
                           user=role['uid'],group=role['gid'],extra_groups=[],cwd='/',check=True)
            ck((exposed/'core/000070.sql').read_bytes()==sql)
            ck(stat.S_IMODE((exposed/'core/000070.sql').stat().st_mode)==0o440)
            outsider="from pathlib import Path; import sys; p=Path(sys.argv[1]);\ntry: p.read_bytes()\nexcept PermissionError: sys.exit(0)\nsys.exit(1)"
            subprocess.run([sys.executable,'-I','-c',outsider,str(exposed/'core/000070.sql')],
                           user=65533,group=65533,extra_groups=[],cwd='/',check=True)
        ck(not list(root.iterdir()))
        ck((state/'before.sqlite3').read_bytes()==b'private recovery sentinel')
        reject(lambda:H['root_directory'](root,0o700))
        reject(lambda:H['database_role']({'uid':0,'gid':0}))
        print('LINUX_UID_SQL_HANDOFF=PASS',flush=True)
        # Actual root-owned slot verification, with no source execution.
        slot=top/'slot';slot.mkdir(mode=0o755)
        openssl,trust,sign=keys(top)
        files={}
        for p in V['FILES']:
            raw=(ROOT/'system/cli'/p).read_bytes();(slot/p).write_bytes(raw)
            (slot/p).chmod(0o644);files[p]=M['sha'](raw)
        channel={'build':20261210001,'sha256':'b'*64}
        manifest={'format':V['FORMAT'],'protocol':2,'generation':4,'build':channel['build'],
                  'bundle':channel['sha256'],'files':files}
        bundle={'system/cli/'+p:h for p,h in files.items()}
        raw=M['canonical'](manifest)
        receipt=V['authorize_slot'](raw,sign(raw),trust,openssl,channel,bundle,slot)
        ck(receipt['slot_verified'] and not receipt['apply_authorized'])
        tamper=slot/V['FILES'][0];original=tamper.read_bytes();tamper.write_bytes(b'wrong')
        reject(lambda:V['verify_slot'](slot,manifest));tamper.write_bytes(original)
        (slot/'extra.py').write_bytes(b'extra')
        reject(lambda:V['verify_slot'](slot,manifest))
        print('ROOT_OWNED_V2_SLOT=PASS',flush=True)
        # Persist an interrupted workspace and an SQL handoff; prove that
        # uncertain termination leaves both intact. Recovery scans and
        # validates all identities before stopping or deleting anything.
        folder=root/'rehearsal-abcd1234';folder.mkdir(mode=0o700)
        record=H['mark_workspace'](root,state,site,folder,'rehearsal')
        unit='cms-rehearsal-'+'9'*32+'.service'
        put(folder,H['ACTIVE'],M['canonical']({'unit':unit,'folder_id':record['workspace_id']}))
        try:
            with H['migration_handoff'](root,state,site,work,steps,role,limits) as exposed:
                preserved=exposed.parent
                raise H['TerminationUncertain']('fixture stop not confirmed')
        except H['TerminationUncertain']:
            ck(preserved.is_dir() and folder.is_dir())
        original_stop=I['recover_workspaces'].__globals__['stop_unit']
        stopped=[]
        def stop_failed(name):
            stopped.append(name);raise RuntimeError('Fixture stop not confirmed')
        I['recover_workspaces'].__globals__['stop_unit']=stop_failed
        try:
            reject(lambda:I['recover_workspaces'](root,state,site))
            ck(folder.exists() and preserved.exists() and stopped==[unit])
            def stopped_ok(name): stopped.append(name)
            I['recover_workspaces'].__globals__['stop_unit']=stopped_ok
            foreign=root/'unrecognized';foreign.mkdir(mode=0o700)
            reject(lambda:I['recover_workspaces'](root,state,site))
            ck(folder.exists() and preserved.exists() and len(stopped)==1)
            foreign.rmdir()
            ck(I['recover_workspaces'](root,state,site)==2)
            ck(stopped==[unit,unit] and not list(root.iterdir()))
            ck(I['recover_workspaces'](root,state,site)==0)
            # Simulate interruption after deleting the in-tree receipt,
            # and after removing the directory but before retiring its
            # external cleanup decision.
            partial=root/'rehearsal-ijkl5678';partial.mkdir(mode=0o700)
            r=H['mark_workspace'](root,state,site,partial,'rehearsal')
            journal=H['cleanup_path'](root,partial.name)
            put(root,journal.name,M['canonical'](r))
            (partial/H['LEASE']).unlink()
            (partial/'remaining').write_bytes(b'disposable')
            ck(I['recover_workspaces'](root,state,site)==1 and not list(root.iterdir()))
            partial.mkdir(mode=0o700);r=H['mark_workspace'](root,state,site,partial,'rehearsal')
            put(root,journal.name,M['canonical'](r));shutil.rmtree(partial)
            ck(I['recover_workspaces'](root,state,site)==1 and not list(root.iterdir()))
        finally:
            I['recover_workspaces'].__globals__['stop_unit']=original_stop
        print('HOST_WORKSPACE_RECOVERY=PASS',flush=True)

        # Static probe qualifies actual mount/UID/socket isolation separately
        # from the real CMS PHP lifecycle, which runs in the native matrix.
        source=top/'probe.c';source.write_text(PROBE)
        binary=top/'probe'
        subprocess.run(['cc','-static','-O2',str(source),'-o',str(binary)],check=True)
        for p in I['MOUNTPOINTS']:
            (runtime/p).mkdir(mode=0o755);(runtime/p).chmod(0o755)
        (runtime/'usr/bin').mkdir(parents=True,mode=0o755)
        (runtime/'etc').mkdir(mode=0o755)
        shutil.copyfile(binary,runtime/'usr/bin/php');(runtime/'usr/bin/php').chmod(0o755)
        dynamic_env_fixture(runtime)
        (runtime/'etc/php.ini').write_bytes(b'; isolated fixture\n')
        (runtime/'etc/php.ini').chmod(0o644)
        runtime_rows=rows(runtime)
        ck(I['verify_runtime'](runtime,runtime_rows,limits)==runtime)
        (runtime/'site/foreign').write_bytes(b'foreign')
        reject(lambda:I['verify_runtime'](runtime,runtime_rows,limits))
        (runtime/'site/foreign').unlink()
        dest=work/'trial-site';dest.mkdir(mode=0o700)
        put(dest,'system/cli/database-update.php',b'fixture code')
        put(dest,'system/cli/runtime-check.php',b'fixture runtime')
        put(dest,'data/layout.json',b'{"schema":"sps.storage","version":2}')
        put(dest,'data/private/core/site.sqlite3',b'trial-before')
        put(work,'native-inputs.json',M['canonical']({'state':'NATIVE_INPUTS_PREPARED_NOT_REHEARSED',
                                                  'apply_authorized':False,'core_steps':steps}))
        live_roles={'code':{'uid':0,'gid':0},'database':{'uid':1001,'gid':1001},
                    'data':{'uid':1001,'gid':1001},'web':{'uid':1001,'gid':1001}}
        # Only this synthetic fixture may print service output. Production
        # invocation never includes release stderr or database data in logs.
        original_run=subprocess.run
        def diagnostic_run(argv,*args,**kwargs):
            result=original_run(argv,*args,**kwargs)
            if argv[0]==I['SYSTEMD_RUN'] and result.returncode:
                stream=kwargs.get('stderr')
                if hasattr(stream,'seek'):
                    stream.seek(0)
                    print('STATIC_PROBE_STDERR='+stream.read(8192).decode(errors='replace'),flush=True)
                unit=next(x.split('=',1)[1] for x in argv if x.startswith('--unit='))
                original_run(['/usr/bin/journalctl','--no-pager','-o','short','-n','40','-u',unit],
                             timeout=20,check=False)
                original_run(['/usr/bin/systemctl','--version'],timeout=10,check=False)
                # Probe transient-property admission individually on a trusted
                # harmless command. No release code or private DB is involved.
                for prop in (x for x in argv if x.startswith('--property=')):
                    p=original_run([I['SYSTEMD_RUN'],'--quiet','--wait','--pipe','--collect',
                                    '--service-type=exec',prop,'--','/usr/bin/true'],
                                   stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=10,check=False)
                    if b'Failed to set unit properties' in p.stderr or b'Unknown assignment' in p.stderr or b'Failed to parse' in p.stderr:
                        print('PROPERTY_REJECTED='+prop+' '+p.stderr.decode(errors='replace')[:1024],flush=True)
            return result
        launched=[]
        def record_run(argv,*args,**kwargs):
            if argv[0]==I['SYSTEMD_RUN'] and any(x.startswith('--unit=cms-rehearsal-') for x in argv):
                rootarg=next(x.split('=',2)[2] for x in argv if x.startswith('--property=RootDirectory='))
                used=Path(rootarg)
                ck(used!=runtime and used.name=='runtime-root' and used.parent.parent==root)
                launched.append(used)
            return diagnostic_run(argv,*args,**kwargs)
        subprocess.run=record_run
        with I['IsolatedRunner'](state,site,root,runtime,runtime_rows,role,live_roles,limits) as runner:
            ck(runner(dest,('runtime',),None)=={'sandbox_probe':True})
            ck(runner(dest,('plan',),update)=={'sandbox_probe':True})
            ck((dest/'data/private/core/site.sqlite3').read_bytes()==b'trial-before')
            ck(runner(dest,('apply','e'*64,'--offline'),update)=={'sandbox_probe':True})
            ck((dest/'data/private/core/site.sqlite3').read_bytes()==b'trial-after')
            ck(runner(dest,('check',),None)=={'sandbox_probe':True})
            ck(not (dest/'data/probe').exists())
            ck(len(launched)==4 and all(not p.exists() for p in launched))
            ck(I['verify_runtime'](runtime,runtime_rows,limits)==runtime)
            ck(rows(runtime)==runtime_rows)
        # Reuse the actual transient service probe, with no data binding.
        comp=state/'composition-review-abcd1234';comp.mkdir(mode=0o700)
        candidate=comp/'candidate';candidate.mkdir(mode=0o700)
        put(candidate,'system/cli/component-package-review.php',b'fixture review')
        args=(state,site,root,runtime,runtime_rows,role,live_roles,limits)
        for family,ident in (('block','geometry'),('template','base-minimal')):
            with I['ReadOnlyRunner'](*args,family=family) as runner:
                ck(runner(candidate,family,ident)=={'sandbox_probe':True})
                reject(lambda:runner(candidate,'module',ident))
                put(candidate,'data/secret',b'not admitted')
                reject(lambda:runner(candidate,family,ident))
                shutil.rmtree(candidate/'data')
        work=state/'vendor-review-abcd1234';work.mkdir(mode=0o700)
        first=work/'baseline-site';first.mkdir(mode=0o700)
        second=work/'trial-site';second.mkdir(mode=0o700)
        put(first,'system/cli/vendor-package.php',b'fixture vendor')
        put(second,'index.php',b'fixture candidate')
        archive=put(work,'native-vendor.zip',b'fixture archive')
        with I['ReadOnlyRunner'](*args,family='vendor') as runner:
            report=runner(first,second,archive,'phpmailer')
            ck(report=={'review':{'sandbox_probe':True},'compatible':{'sandbox_probe':True},
                        'previous':None,'candidate':{'sandbox_probe':True}})
            reject(lambda:runner(first,second,archive,'../etc'))
        ck(len(launched)==10 and all(not p.exists() for p in launched))
        ck(rows(runtime)==runtime_rows and not list(root.iterdir()))
        subprocess.run=original_run
        print('DISPOSABLE_RUNTIME_ROOT=PASS',flush=True)
        print('READ_ONLY_COMPONENT_SANDBOX=PASS',flush=True)
        ck(not list(root.iterdir()))
        ck((site/'live-secret').read_bytes()==b'live secret' and
           (state/'before.sqlite3').read_bytes()==b'private recovery sentinel')


if sys.argv[1:]==[]:
    contracts()
    print(f'PASS: {n} unified privileged signature, exact SQL handoff and fixed isolation argv assertions.')
elif sys.argv[1:]==['--host']:
    host_fixture()
    print(f'PASS: {n} root-owned slot, real Linux UID handoff and transient systemd sandbox probe assertions.')
else:
    raise SystemExit('Unexpected fixture option')
