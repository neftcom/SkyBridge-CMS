#!/usr/bin/env python3
"""Real core application over the unified Linux service and actual PHP-FPM.

Run only as root in the disposable standalone CI VM, using the separately
prepared pinned PHP/SQLite image. Synthetic site and signing keys. No
network access to a deployment, no production service or database.
"""
from contextlib import contextmanager, closing
import io
import os
from pathlib import Path
import pwd
import runpy
import shutil
import socket
import sqlite3
import struct
import subprocess
import sys
import tempfile
import time

ROOT=Path(__file__).resolve().parents[1]
J=runpy.run_path(str(ROOT/'system/cli/update-agent-package-daemon.py'))
D,A,E,C,M,P,K,S,I=[J[n] for n in ('D','A','E','C','M','P','K','S','I')]
R=D['R'];F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
B=runpy.run_path(str(ROOT/'tests/update-agent-package-runtime-fixture.py'))
V=D['V'];N=R['N'];DB=R['DB'];n=0
limits=dict(S['DEFAULT_BUDGET'],download_seconds=120)
openssl=str(Path(shutil.which('openssl')).resolve())


def ck(ok,label):
    global n
    if not ok: raise AssertionError(label)
    n+=1


def put(root,name,raw,mode=0o644):
    path=root/name;path.parent.mkdir(parents=True,exist_ok=True)
    with path.open('wb') as f: f.write(raw)
    path.chmod(mode);return path


def ctl(*args):
    return subprocess.check_output(['/usr/bin/systemctl',*args],stderr=subprocess.STDOUT,
                                   text=True,timeout=120).strip()


def active(unit):
    return ctl('show','-p','ActiveState','--value',unit)=='active'


def account(name):
    u=pwd.getpwnam(name)
    return {'uid':u.pw_uid,'gid':u.pw_gid}


def call_socket(path,q):
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as s:
        s.settimeout(30);s.connect(str(path))
        s.sendall(M['canonical'](q)+b'\n')
        with s.makefile('rb') as f:
            raw=f.readline(262145)
        ck(raw.endswith(b'\n'),'Invalid socket response')
        return C['decode'](raw)


def poll(fn,seconds=180):
    deadline=time.monotonic()+seconds;last=None
    while time.monotonic()<deadline:
        try:
            result=fn()
            if result: return result
        except (OSError,ValueError,KeyError,subprocess.CalledProcessError) as error: last=error
        time.sleep(.2)
    raise RuntimeError('Native fixture deadline exceeded: '+repr(last))


def fcgi(path,site,script,q):
    payload=M['canonical'](q)
    params={'SCRIPT_FILENAME':str(site/script),'SCRIPT_NAME':'/'+script,'REQUEST_METHOD':'POST',
            'CONTENT_TYPE':'application/json','CONTENT_LENGTH':len(payload),'REQUEST_URI':'/'+script,
            'DOCUMENT_ROOT':str(site),'SERVER_PROTOCOL':'HTTP/1.1','REMOTE_ADDR':'127.0.0.1'}
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as s:
        s.settimeout(30);s.connect(str(path))
        s.sendall(E['record'](1,struct.pack('!HB5x',1,0))+E['record'](4,b''.join(
            E['param'](k,v) for k,v in params.items()))+E['record'](4)+E['record'](5,payload)+E['record'](5))
        out=bytearray();err=bytearray()
        while True:
            ver,kind,ident,size,pad,_=struct.unpack('!BBHHBB',E['exact'](s,8))
            ck(ver==1 and ident==1,'Invalid FastCGI frame')
            raw=E['exact'](s,size);E['exact'](s,pad)
            if kind==6: out.extend(raw)
            elif kind==7: err.extend(raw)
            elif kind==3:
                ck(len(raw)==8,'Invalid FastCGI END_REQUEST length')
                # Only appStatus and protocolStatus are defined; the
                # three reserved bytes are ignored, as in the live probe.
                app,protocol=struct.unpack('!IB3x',raw)
                ck((app,protocol)==(0,0),
                   f'FastCGI request failed: app={app} protocol={protocol} '
                   f'stderr={err.decode(errors="replace")[:1000]!r} '
                   f'output={out.decode(errors="replace")[:1000]!r}')
                break
            else: raise ValueError('Unexpected FastCGI frame')
            ck(len(out)+len(err)<=262144,'Oversized FastCGI output')
        ck(not err,'FPM fixture stderr: '+err.decode(errors='replace')[:1000])
        headers,sep,body=bytes(out).partition(b'\r\n\r\n')
        ck(bool(sep),'Missing FastCGI headers')
        return C['decode'](body)


def sign_keys(top,state):
    trust={'format':'skybridge.cms.trust/1','generation':0}
    for purpose in ('release','agent'):
        key=top/(purpose+'.key');pub=top/(purpose+'.pub')
        subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
        key.chmod(0o600)
        subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
        trust[purpose]=C['read_ed25519_public'](pub,openssl).hex()
    E['atomic'](state/'trust.json',trust)
    def sign(raw,purpose='release'):
        msg=top/'message';sig=top/'signature'
        msg.write_bytes(raw)
        subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(top/(purpose+'.key')),
                        '-rawin','-in',str(msg),'-out',str(sig)],check=True)
        return sig.read_bytes()
    return sign


def main(prefix,prepared,*,transactions=False):
    component_fixture=runpy.run_path(str(ROOT/'tests/update-agent-package-linux-components.py')) if transactions else None
    ck(os.geteuid()==0,'Native qualification needs root in disposable CI')
    os.umask(0o022)
    builder={'uid':prefix.stat().st_uid,'gid':prefix.stat().st_gid}
    ck(builder['uid']!=0 and builder['gid']!=0,'Unprivileged runtime builder required')
    web=account('www-data');isolated=account('nobody')
    with tempfile.TemporaryDirectory(prefix='cms-native-agent-',dir='/run') as name:
        top=Path(name);top.chmod(0o755)
        site=top/'site';site.mkdir(mode=0o755);state=top/'state';state.mkdir(mode=0o700)
        handoff=top/'handoff';handoff.mkdir(mode=0o711);handoff.chmod(0o711)
        runtime=top/'runtime';rows=B['import_image'](prepared,runtime,builder,limits)
        ck('usr/bin/php-fpm' in {x['path'] for x in rows},'FPM missing from pinned image')
        # Host PHP executable is root-owned. The copied pinned library
        # closure and an explicit ini avoid the mutable builder prefix.
        ini=top/'php.ini'
        ini.write_text((runtime/'etc/php.ini').read_text().replace(
            '/usr/lib/skybridge-extensions',str(runtime/'usr/lib/skybridge-extensions')))
        ini.chmod(0o644)
        lib=runtime/'usr/lib/skybridge-runtime'
        cli=put(top,'php-cli',('#!/bin/sh\nexport LD_LIBRARY_PATH='+str(lib)+
            '\nexport PHP_INI_SCAN_DIR=\nexec '+str(runtime/'usr/bin/php')+' -c '+str(ini)+' "$@"\n').encode(),0o755)
        env={'PATH':'/usr/bin:/bin','LANG':'C.UTF-8','LD_LIBRARY_PATH':str(lib),'PHP_INI_SCAN_DIR':''}
        def php(*args):
            return subprocess.check_output([str(cli),*map(str,args)],env=env,cwd=site,user=web['uid'],
                group=web['gid'],extra_groups=[],umask=0o077,timeout=120)
        actual=php('-r','echo PHP_VERSION," ",(new PDO("sqlite::memory:"))->query("select sqlite_version()")->fetchColumn();')
        ck(actual==b'8.4.28 3.54.1','Unexpected host PHP/SQLite version')
        source_role={'uid':ROOT.stat().st_uid,'gid':ROOT.stat().st_gid}
        current={p:(ROOT/p).read_bytes() for p in K['core_paths'](ROOT,source_role)}
        core=dict(current)
        components={p:(ROOT/p).read_bytes() for p in R['independent_paths'](ROOT,source_role)}
        schema=F['schema_of'](core)
        core['VERSION']=b'0.2a.3-dev\n20261209023\n'
        # Direct FPM transport probe is synthetic and only exists in this
        # disposable site's independently enrolled core inventory.
        endpoint='system/fixture-agent-command.php'
        core[endpoint]=b"""<?php
if(PHP_SAPI!=='fpm-fcgi'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1') {http_response_code(404);exit;}
require __DIR__.'/update-agent.php';
header('Content-Type: application/json');
try {echo json_encode(sps_agent_request(dirname(__DIR__),json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR)),JSON_THROW_ON_ERROR);}
catch(Throwable $e){echo '{"ok":false}';}
"""
        selected=[]
        if transactions:
            component_fixture['probe_fixture'](core)
            selected,_,_=component_fixture['selected_components'](core,components)
        privileged={p.relative_to(ROOT).as_posix():p.read_bytes() for p in (ROOT/'system/cli').iterdir()
                    if p.name in M['PRIVILEGED']}
        for p,raw in {**core,**components,**privileged}.items(): put(site,p,raw)
        data=site/'data';data.mkdir(mode=0o700);os.chown(data,web['uid'],web['gid'])
        for p in ('data/layout.json','data/.htaccess'):
            raw=(ROOT/p).read_bytes() if (ROOT/p).is_file() else (
                b'{"schema":"sps.storage","version":2}\n' if p.endswith('layout.json') else b'Require all denied\nOptions -Indexes\n')
            dest=put(site,p,raw,0o600);os.chown(dest,web['uid'],web['gid'])
        seed=r"""
define('DR',$argv[1]);require DR.'/system/install-site.php';require DR.'/system/core/db-update.php';
$db=cms_db();
$plan=sps_install_choice(['mode'=>'manual','blocks'=>['geometry','position','astronomy'],'modules'=>['payments','sitemap']]);
cms_transaction($db,static function(PDO $db) use($plan) {
    cms_owner_create_inside($db,'fixture-owner@example.test','fixture-password-only');
    sps_install_components_inside($db,$plan,'https://fixture.example.test');
});
cms_query($db,'INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,?)',
          ['rehearsal-fixture','rehearsal@example.test','fixture-hash',1,1]);
$id=(int)$db->lastInsertId();
cms_query($db,'INSERT INTO core_user_sessions VALUES(?,?,?,?)',
          [str_repeat('a',64),$id,'https://fixture.example.test',2000000000]);
cms_query($db,'INSERT INTO mod_payments__services(service_id,origin,revision,title,currency,amount_minor,access_mode,duration_seconds,units,state,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
          [str_repeat('b',32),'https://fixture.example.test',1,'Fixture service','EUR',100,'once',0,1,'draft',1]);
// Preserve current payment and usage rows during an unrelated future update.
cms_query($db,'INSERT INTO core_paid_entitlements(entitlement_id,receipt_sha256,account_id,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,units_total,units_left) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
          [str_repeat('c',32),str_repeat('d',64),$id,'https://fixture.example.test',str_repeat('b',32),1,str_repeat('e',64),'calculation','fixture','metered',1,1,3,3]);
cms_query($db,'INSERT INTO core_paid_uses(request_key,entitlement_id,used_at) VALUES(?,?,?)',[str_repeat('f',32),str_repeat('c',32),2]);
echo json_encode(cms_core_objects($db),JSON_THROW_ON_ERROR);
"""
        objects=C['decode'](php('-r',seed,site))
        initial_db=site/DB;R['D']['no_sidecars'](initial_db)
        ck(initial_db.stat().st_uid==web['uid'],'Database not owned by DB role')
        old=F['receipt']('0.2a.3-dev',20261209023,core,schema)
        initial={'backend':'sqlite','core':old,'components':selected,
                 'component_rows':F['rows'](components),'privileged_rows':F['rows'](privileged)}
        prior={k:old[k] for k in ('build','version','schema')}
        prior['files']={p:M['sha'](b) for p,b in {**core,**components,**privileged}.items()}
        E['atomic'](state/'baseline.json',prior)
        marker=site/'.cms-update-agent';E['atomic'](marker,{'version':1},0o644)
        sign=sign_keys(top,state)
        # Root-owned operator verifier and independently signed slot are separate.
        slot=top/'slot';slot.mkdir(mode=0o755)
        operator=top/'operator';verifier=operator/'system/cli';verifier.mkdir(parents=True,mode=0o755)
        for member in V['FILES']:
            for root in (slot,verifier): put(root,member,(ROOT/'system/cli'/member).read_bytes())
        real_bootstrap=put(operator,'docs/tools/launch-package-agent.py',(ROOT/'docs/tools/launch-package-agent.py').read_bytes())
        bootstrap=put(top,'bootstrap.py',(ROOT/'tests/update-agent-package-linux-entry.py').read_bytes())
        slot_files={name:M['sha']((slot/name).read_bytes()) for name in V['FILES']}
        bundle={'build':20261210001,'sha256':'b'*64,'files':{'system/cli/'+k:v for k,v in slot_files.items()}}
        manifest={'format':V['FORMAT'],'protocol':2,'generation':0,'build':bundle['build'],
                  'bundle':bundle['sha256'],'files':slot_files}
        wire=M['canonical'](manifest)
        manifest_path=put(top,'manifest.json',wire);sig_path=put(top,'manifest.sig',sign(wire,'agent'))
        tag=A['site_tag'](str(site));fpm='cms-native-fpm-'+tag+'.service';writer='cms-native-writer-'+tag+'.service'
        fpm_dir=top/'fpm';fpm_dir.mkdir(mode=0o700);os.chown(fpm_dir,web['uid'],web['gid'])
        fpm_socket=fpm_dir/'php.sock';fpm_config=top/'fpm.conf'
        # A non-root master and worker share the enrolled DB UID/GID.
        fpm_config.write_text('[global]\nerror_log='+str(fpm_dir/'fpm.log')+
            '\ndaemonize=no\n[fixture]\nlisten='+str(fpm_socket)+'\nlisten.mode=0600\npm=static\npm.max_children=2\n'+
            'user=www-data\ngroup=www-data\nclear_env=yes\ncatch_workers_output=yes\nsecurity.limit_extensions=.php\n')
        fpm_config.chmod(0o644)
        profile={'format':C['PROFILE'],'site':str(site),'state':str(state),'php_cli':str(cli),
                 'openssl_cli':openssl,'public_key':str(top/'release.pub'),'service':{'manager':'systemd','unit':fpm},
                 'roles':{'code':{'uid':0,'gid':0},'database':web,'data':web,'web':web}}
        legacy={'profile':profile,'fpm_socket':str(fpm_socket),'writer_units':[writer],
                'maintenance_dir':'','agent_public_key':str(top/'agent.pub'),'keep_checkpoints':None}
        legacy_config=top/'legacy.json';E['atomic'](legacy_config,legacy)
        cfg={'format':D['FORMAT'],'legacy_config':str(legacy_config),'bootstrap':str(real_bootstrap),
             'slot':str(slot),'manifest':str(manifest_path),'signature':str(sig_path),'bundle':bundle,
             'handoff':str(handoff),'runtime':str(runtime),'runtime_rows':rows,
             'rehearsal_role':isolated,'limits':limits}
        config_path=top/'host.json';E['atomic'](config_path,cfg)
        initial_path=put(top,'initial.json',M['canonical'](initial),0o600)
        def bootstrap_call(*args):
            return subprocess.check_output([sys.executable,'-I',str(real_bootstrap),*args,
                                          '--config',str(config_path)],timeout=120)
        ck(C['decode'](bootstrap_call('unit-plan'))['unit']=='skybridge-cms-updater-'+tag+'.service',
           'Independent signed bootstrap plan')
        ck(b'PROTOCOL2_BASELINE_ENROLLED_NOT_ACTIVATED' in bootstrap_call('enroll','--baseline',
            str(initial_path),'--sha256',M['sha'](initial_path.read_bytes())),'Independent baseline enrollment')
        if transactions:
            # Exercise the actual operator bootstrap and default closed
            # admission. No subclass or monkeypatch of LinuxHost methods.
            ck(D['component_capabilities'](cfg,legacy)==frozenset(),'Components default closed')
            args=[v for cap in D['COMPONENT_CAPABILITIES'] for v in ('--capability',cap)]
            decision=C['decode'](bootstrap_call('component-admission-plan',*args))
            cfg['component_admission']=decision
            E['atomic'](config_path,cfg)
            checked,_,_=D['config'](config_path)
            ck(D['component_capabilities'](checked,legacy)==frozenset(D['COMPONENT_CAPABILITIES']),
               'Actual protected operator component decision')
        cfg['bootstrap']=str(bootstrap);E['atomic'](config_path,cfg)
        c,l,budget=D['config'](config_path);D['signed_slot'](c,l)
        plan=D['unit_plan'](config_path,c,l);unit=plan['unit']
        releases=top/'releases';releases.mkdir(mode=0o700)
        if not transactions:
            patch=dict(core,VERSION=b'0.2a.3-dev\n20261210001\n')
            after_patch=F['receipt']('0.2a.3-dev',20261210001,patch,schema)
            bad=dict(patch,VERSION=b'0.2a.3-dev\n20261210002\n',
                     **{'system/update-agent-probe.php':b'<?php http_response_code(503);echo "{\\"ready\\":false}";'})
            sql=F['PROSPECTIVE_DDL']
            ck(schema==70 and 'core_fixture_future' not in objects,'Current baseline differs')
            migration,steps=F['prospective_core'](core,objects,sql)
            migration['VERSION']=b'0.2a.3-dev\n20261210003\n'
        def release(name,generation,raw,archive):
            folder=releases/name;folder.mkdir(mode=0o700)
            put(folder,'offer.json',raw,0o600);put(folder,'package.zip',archive,0o600)
            cat=M['canonical']({'format':P['CATALOG_FORMAT'],'generation':generation,
                 'offers':[{'record':raw.hex(),'signature':sign(raw).hex()}]})
            put(folder,'catalog.json',cat,0o600);put(folder,'catalog.sig',sign(cat),0o600)
            return M['sha'](raw)
        pins={}
        if not transactions:
            pins['patch']=release('patch',1,*F['pack']('core-cumulative','core',patch,[(old,core)],'0.2a.3-dev',20261210001,schema))
            pins['rejected']=release('rejected',2,*F['pack']('core-cumulative','core',bad,[(after_patch,patch)],'0.2a.3-dev',20261210002,schema))
            pins['migration']=release('migration',3,*F['pack']('core-full','core',migration,[(after_patch,patch)],
                '0.2a.3-dev',20261210003,schema+1,'migration','sqlite',
                native_plan={'format':N['FORMAT'],'steps':steps},migrations={f'database/migrations/{schema+1:06d}.sql':sql}))
        def select(name):
            path=releases/'selected';tmp=releases/'next'
            put(releases,tmp.name,name.encode(),0o600);os.replace(tmp,path);E['fsync_dir'](releases)
        specs=component_fixture['prepare_transactions'](core,components,release) if transactions else []
        if transactions: pins.update({spec['name']:spec['pin'] for spec in specs})
        select(specs[0]['name'] if transactions else 'patch')
        unitdir=Path('/etc/systemd/system')
        paths={unitdir/unit:plan['service'],
            unitdir/fpm:'[Service]\nType=simple\nUser=www-data\nGroup=www-data\nKillMode=control-group\n'+
                'Environment=LD_LIBRARY_PATH='+str(lib)+'\nEnvironment=PHP_INI_SCAN_DIR=\n'+
                'ExecStart='+str(runtime/'usr/bin/php-fpm')+' --nodaemonize --fpm-config '+str(fpm_config)+' -c '+str(ini)+'\n',
            unitdir/writer:'[Service]\nType=simple\nUser=www-data\nGroup=www-data\nKillMode=control-group\nExecStart=/usr/bin/sleep infinity\n'}
        paths.update({Path(p):v for p,v in plan['dropins'].items()})
        installed=[];parents=[];sockpath=A['socket_path'](str(site))
        try:
            for path,text in paths.items():
                ck(not path.exists() and not path.is_symlink(),'Fixture unit collision')
                if not path.parent.exists(): path.parent.mkdir();parents.append(path.parent)
                with path.open('x') as out: installed.append(path);out.write(text)
                path.chmod(0o644)
            ctl('daemon-reload');ctl('start',fpm,writer)
            poll(lambda: fpm_socket.is_socket() and active(fpm),30)
            ck(active(writer),'Registered writer not active')
            ctl('start',unit)
            q={'operation':'package-overview','catalogue_page':1,'history_page':1}
            def view():
                reply=call_socket(sockpath,q)
                return reply.get('overview')
            poll(lambda: sockpath.is_socket() and active(unit),30)
            def available(pin):
                # Restarting the daemon refreshes the signed catalogue
                # promptly without changing the existing operation journal.
                return poll(lambda: (v if any(x['offer_sha256']==pin and x['can_prepare'] for x in v['catalogue']['rows']) else None)
                    if (v:=view()) is not None else None,120)
            def wait_state(operation,state_name,seconds=240):
                def checked():
                    v=view()
                    if not v: return None
                    if v['state']=='recovery_required': raise AssertionError('Unexpected recovery_required: '+repr(v))
                    for row in v['history']['rows']:
                        if row['operation']==operation:
                            if row['state']==state_name: return v
                            if row['state'] in ('failed','interrupted','rolled_back','accepted') and row['state']!=state_name:
                                raise AssertionError('Unexpected terminal result: '+repr(v))
                    command=v.get('command')
                    if command and command['package_operation']==operation and command['phase'] in ('failed','interrupted'):
                        raise AssertionError('Command failed: '+repr(v))
                    return None
                return poll(checked,seconds)
            def operation(name,family,component,ident,result):
                preparation=f'{int(ident):032x}';application=f'{int(ident)+1:032x}'
                pin=pins[name];select(name)
                ctl('restart',unit);poll(lambda: sockpath.is_socket() and active(unit),30)
                available(pin)
                # Same actual PHP socket transport as the administrator.
                v=fcgi(fpm_socket,site,endpoint,q)
                ck(v['ok'] and v['overview']['catalogue']['rows'][0]['offer_sha256']==pin,'Real FPM peer/catalogue')
                request={'operation':'package-prepare','request_id':preparation,'family':family,'component':component,'offer_sha256':pin}
                response=fcgi(fpm_socket,site,endpoint,request)
                ck(response['ok'] and response['command']['phase']=='queued','Real FPM preparation rejected')
                wait_state(preparation,'prepared')
                request={'operation':'package-apply','request_id':application,
                         'package_operation':preparation,'offer_sha256':pin}
                # Apply via the same protected root socket; FPM itself is
                # stopped by the worker, so root polls the durable result.
                ck(call_socket(sockpath,request)['command']['phase']=='queued','Application rejected')
                wait_state(preparation,result)
                ck(active(fpm) and active(writer) and active(unit),'Enrolled services not restored')
                ck(not (site/'.cms-update-fence').exists() and not (state/J['TX']['PENDING']).exists() and not list(handoff.iterdir()),
                   'Transaction or handoff still pending')
                ck(call_socket(sockpath,request)['command']['phase']==('completed' if result=='accepted' else 'rolled_back'),
                   'Durable application replay differs')
                return preparation
            if transactions:
                component_fixture['exercise_transactions'](specs,operation,site,state,D['Installation'](profile,limits),prior,initial,php)
                return
            before=initial_db.read_bytes()
            operation('patch','core-cumulative','core','1','accepted')
            ck((site/'VERSION').read_bytes()==patch['VERSION'] and initial_db.read_bytes()==before,'Files-only transition changed DB')
            print('NATIVE_SYSTEMD_FPM_PATCH=PASS',flush=True)
            operation('rejected','core-cumulative','core','3','rolled_back')
            ck((site/'VERSION').read_bytes()==patch['VERSION'] and initial_db.read_bytes()==before and
               (site/'system/update-agent-probe.php').read_bytes()==patch['system/update-agent-probe.php'],'FPM failure rollback differs')
            print('NATIVE_SYSTEMD_FPM_ROLLBACK=PASS',flush=True)
            operation('migration','core-full','core','5','accepted')
            with closing(sqlite3.connect(initial_db.as_uri()+'?mode=ro',uri=True)) as db:
                ck(db.execute('PRAGMA user_version').fetchone()==(schema+1,),'Prospective migration schema differs')
                ck(db.execute("SELECT 1 FROM sqlite_schema WHERE name='core_fixture_future' AND type='index'").fetchone()==(1,),
                   'Prospective index missing')
                ck(db.execute('SELECT version FROM core_schema_migrations').fetchall()==[(schema+1,)],
                   'Unexpected migration history')
                ck(db.execute("SELECT title FROM mod_payments__services").fetchone()==('Fixture service',) and
                   db.execute("SELECT count(*) FROM core_user_sessions").fetchone()==(1,),'Migration changed existing business data')
                ck(db.execute("SELECT grant_source,units_total,units_left,trial_grant_id FROM core_paid_entitlements").fetchall()==
                   [('payment',3,2,None)] and db.execute("SELECT used_at,service_id,resource_kind,resource_id FROM core_paid_uses").fetchall()==
                   [(2,None,None,None)] and db.execute("SELECT count(*) FROM core_service_trials").fetchone()==(0,),
                   'Prospective update altered an existing payment, usage receipt or created a trial')
            store=D['Installation'](profile,limits)
            final=store.load();ck(final['core']['schema']==schema+1 and final['core']['build']==20261210003 and
                                  final['component_rows']==initial['component_rows'],'Published independent receipt differs')
            store.verify(final)
            ck(store.read('baseline.json')==prior,'Legacy baseline was implicitly replaced')
            print(f'NATIVE_SYSTEMD_FPM_MIGRATION=PASS checks={n}',flush=True)
        except BaseException:
            for service in (unit,fpm,writer):
                subprocess.run(['/usr/bin/journalctl','--no-pager','-o','short','-n','100','-u',service],
                               timeout=15,check=False)
            if (fpm_dir/'fpm.log').is_file(): print((fpm_dir/'fpm.log').read_text()[-8000:],flush=True)
            raise
        finally:
            subprocess.run(['/usr/bin/systemctl','stop',unit,fpm,writer],timeout=120,check=False)
            for path in reversed(installed): path.unlink(missing_ok=True)
            for parent in reversed(parents): parent.rmdir()
            subprocess.run(['/usr/bin/systemctl','daemon-reload'],timeout=60,check=True)
            subprocess.run(['/usr/bin/systemctl','reset-failed',unit,fpm,writer],timeout=30,check=False)
            if sockpath.is_socket(): sockpath.unlink()
            if sockpath.parent.is_dir(): sockpath.parent.rmdir()



if __name__=='__main__':
    args=sys.argv[1:];mode=args.pop(0) if args[:1] in (['--readonly'],['--transactions']) else ''
    if len(args)!=2: raise SystemExit('Specify pinned runtime prefix and prepared image')
    inputs=[Path(arg).resolve(strict=True) for arg in args]
    if mode=='--readonly':
        runpy.run_path(str(ROOT/'tests/update-agent-package-linux-components.py'))['readonly_components'](*inputs)
    else:
        main(*inputs,transactions=mode=='--transactions')
