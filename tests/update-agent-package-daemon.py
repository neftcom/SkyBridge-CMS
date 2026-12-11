#!/usr/bin/env python3
"""Protocol 2 receipt/guard contracts and real protected Unix socket fixture.

The root test uses a signed disposable slot and actual kernel peer
credentials; the transaction host is simulated. It does not replace
systemd service files or claim real FPM deployment qualification.
"""
import fcntl
import io
import os
from pathlib import Path
import pwd
import runpy
import shutil
import socket
import subprocess
import sys
import tempfile
import threading
import time

ROOT=Path(__file__).resolve().parents[1]
F=runpy.run_path(str(ROOT/'tests/update-agent-package-transaction.py'))
D=runpy.run_path(str(ROOT/'system/cli/update-agent-package-deployment.py'))
J=runpy.run_path(str(ROOT/'system/cli/update-agent-package-daemon.py'))
G=J['G'];TX=G['T'];C,E,M,P,S=D['C'],D['E'],D['M'],D['P'],D['S']
old,old_files,new_files,components,privileged=[F[x] for x in ('old','old_files','new_files','components','privileged')]
put,files,make_database,runner=[F[x] for x in ('put','files','make_database','runner')]
fixture=F['F'];openssl=F['openssl'];limits=S['DEFAULT_BUDGET'];n=0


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


def keys(top):
    trust={'format':'skybridge.cms.trust/1','generation':4}
    for purpose in ('release','agent'):
        key=top/(purpose+'.key');pub=top/(purpose+'.pub')
        subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
        subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
        trust[purpose]=C['read_ed25519_public'](pub,openssl).hex()
    def sign(raw,purpose='release'):
        msg=top/'message';sig=top/'sig'
        msg.write_bytes(raw)
        subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(top/(purpose+'.key')),
                        '-rawin','-in',str(msg),'-out',str(sig)],check=True)
        return sig.read_bytes()
    return trust,sign


def catalogue(sign,generation=1):
    raw,archive=fixture['pack']('core-cumulative','core',new_files,[(old,old_files)],
                                '0.2a.3-dev',20261210001,69)
    cat=M['canonical']({'format':P['CATALOG_FORMAT'],'generation':generation,
                        'offers':[{'record':raw.hex(),'signature':sign(raw).hex()}]})
    return raw,archive,cat,sign(cat)


def install_fixture(top,*,web=None):
    state=top/'private';state.mkdir(mode=0o700);site=top/'site';site.mkdir(mode=0o755)
    role={'uid':os.geteuid(),'gid':site.stat().st_gid}
    for path,b in {**old_files,**components,**privileged}.items(): put(site,path,b)
    make_database(site/F['DB'])
    if web is not None:
        for path in (site/'data',site/'data/private',site/'data/private/core',site/F['DB']):
            os.chown(path,web['uid'],web['gid']);path.chmod(0o700 if path.is_dir() else 0o600)
        (site/'vid').mkdir()
    profile={'site':str(site),'state':str(state),'roles':{'code':role},
             'service':{'manager':'systemd','unit':'fpm.service'}}
    initial={'backend':'sqlite','core':old,
             'components':[{'family':'module','component':'fixture',
                            'receipt':fixture['receipt']('1.0.0',20261209023,
                                {p:b for p,b in components.items() if p.startswith('modules/') or '/modules/' in p},1)}],
             'component_rows':fixture['rows'](components),'privileged_rows':fixture['rows'](privileged)}
    legacy={k:old[k] for k in ('build','version','schema')}
    legacy['files']={p:M['sha'](b) for p,b in {**old_files,**components,**privileged}.items()}
    E['atomic'](state/'baseline.json',legacy)
    return state,site,profile,initial,legacy


def contracts():
    with tempfile.TemporaryDirectory(prefix='cms-protocol2-receipt-') as name:
        top=Path(name);state,site,profile,initial,legacy=install_fixture(top)
        store=D['Installation'](profile,limits)
        before=files(site);raw=M['canonical'](initial)
        def enroll(value=raw,pin=None,prior=legacy):
            return store.enroll(value,M['sha'](value) if pin is None else pin,prior)
        reject(lambda:enroll(pin='0'*64))
        reject(lambda:enroll(prior=dict(legacy,build=20261209024)))
        reject(lambda:enroll(M['canonical'](dict(initial,components=[])),prior=dict(legacy,files={})))
        bad=dict(initial,components=[dict(initial['components'][0],receipt=dict(initial['components'][0]['receipt'],inventory_sha256='0'*64))])
        reject(lambda:enroll(M['canonical'](bad)))
        (site/'system/core/keep.php').write_bytes(b'tamper');reject(enroll)
        (site/'system/core/keep.php').write_bytes(old_files['system/core/keep.php'])
        ck(not (state/D['BASELINE']).exists())
        record=enroll();ck(record==store.load() and files(site)==before)
        reject(enroll)
        ck(store.validate(record)[0][('module','fixture')]==initial['components'][0]['receipt'])
        target=fixture['receipt']('0.2a.3-dev',20261210001,new_files,69)
        journal={'id':'1'*32,'format':'skybridge.cms.core-transaction/1','phase':'committed',
                 'source':old,'target':target,'components':{x['path']:x for x in initial['component_rows']},
                 'privileged':{x['path']:x for x in initial['privileged_rows']}}
        reject(lambda:store.publish_core(target,journal))
        for p in set(old_files)-set(new_files): (site/p).unlink()
        for p,b in new_files.items(): put(site,p,b)
        updated=store.publish_core(target,journal)
        ck(updated['core']==target and updated['last_operation']==journal['id'])
        ck(store.publish_core(target,journal)==updated and store.load()==updated)
        ck(updated['component_rows']==record['component_rows'])
        ck(store.read('baseline.json')==legacy)
        reject(lambda:store.publish_core(old,dict(journal,phase='restored')))
        # Cache is signed and bound to the monotonic accepted generation.
        trust,sign=keys(top);der=bytes.fromhex(trust['release'])
        _,_,cat,sig=catalogue(sign,2)
        ck(D['cached_catalogue'](store,der,openssl)==(None,None))
        reject(lambda:D['store_catalogue'](store,cat,b'x'*64,der,openssl))
        receipt,_=D['store_catalogue'](store,cat,sig,der,openssl)
        ck(receipt['generation']==2 and D['cached_catalogue'](store,der,openssl)==(cat,sig))
        _,_,prior,psig=catalogue(sign,1)
        reject(lambda:D['store_catalogue'](store,prior,psig,der,openssl))
        ck(D['cached_catalogue'](store,der,openssl)==(cat,sig))
        cache=store.read(D['CACHE']);E['atomic'](state/D['CACHE'],dict(cache,signature='0'*128))
        reject(lambda:D['cached_catalogue'](store,der,openssl))
        E['atomic'](state/D['CACHE'],cache)
        # No legacy guard fallback or unknown fence can reopen a v2 site.
        units=['fpm.service','writer.service']
        def guard(unit='writer.service'): return J['strict_guard'](profile,unit,units)
        ck(guard() and not guard('foreign.service'))
        for name in ('pending.json','request.json','prune.json','agent-proposal','agent-transition.json'):
            E['atomic'](state/name,{'phase':'committed'})
            ck(not guard() and not guard('fpm.service'));E['remove'](state/name)
        fence=site/'.cms-update-fence';fence.symlink_to(site/'missing')
        ck(not guard());fence.unlink()
        E['atomic'](fence,{'job':'2'*32},0o644)
        ck(not guard())
        pending={'format':TX['FORMATS'][0],'id':'2'*32,'site_id':E['node'](site),'phase':'starting'}
        E['atomic'](state/TX['PENDING'],pending)
        ck(not guard() and guard('fpm.service'))
        E['atomic'](state/TX['PENDING'],dict(pending,phase='committed'))
        ck(guard() and guard('fpm.service'))
        E['atomic'](state/TX['PENDING'],dict(pending,site_id=[0,0]))
        ck(not guard())
        E['remove'](state/TX['PENDING']);E['remove'](fence)
    print(f'PASS: {n} independently enrolled installation, signed cache, core receipt publication and strict service guard assertions.')


class Host(F['Host']):
    def admit_service(self): return True
    def runner_for(self,family):
        ck(family=='core-cumulative')
        return runner


def host_fixture():
    ck(os.geteuid()==0)
    web_account=pwd.getpwnam('nobody');trial_account=pwd.getpwnam('daemon')
    web={'uid':web_account.pw_uid,'gid':web_account.pw_gid}
    isolated={'uid':trial_account.pw_uid,'gid':trial_account.pw_gid}
    with tempfile.TemporaryDirectory(prefix='cms-protocol2-host-',dir='/run') as name:
        top=Path(name);top.chmod(0o755)
        state,site,profile,initial,legacy=install_fixture(top,web=web)
        trust,sign=keys(top);E['atomic'](state/'trust.json',trust)
        profile.update(format=C['PROFILE'],php_cli=str(Path(shutil.which('php')).resolve()),
                       openssl_cli=str(Path(openssl).resolve()),public_key=str(top/'release.pub'))
        profile['roles'].update(web=web,data=web,database=web)
        legacy_cfg={'profile':profile,'fpm_socket':str(top/'fpm.sock'),'writer_units':['writer.service'],
                    'maintenance_dir':'','agent_public_key':str(top/'agent.pub'),'keep_checkpoints':None}
        legacy_path=top/'legacy.json';E['atomic'](legacy_path,legacy_cfg)
        slot=top/'slot';slot.mkdir(mode=0o755)
        for member in D['V']['FILES']:
            shutil.copyfile(ROOT/'system/cli'/member,slot/member);(slot/member).chmod(0o644)
        slot_files={n:M['sha']((slot/n).read_bytes()) for n in D['V']['FILES']}
        bundle={'build':20261210001,'sha256':'b'*64,'files':{'system/cli/'+n:h for n,h in slot_files.items()}}
        manifest={'format':D['V']['FORMAT'],'protocol':2,'generation':4,'build':bundle['build'],
                  'bundle':bundle['sha256'],'files':slot_files}
        raw=M['canonical'](manifest)
        manifest_path=top/'manifest.json';manifest_path.write_bytes(raw)
        sig=top/'manifest.sig';sig.write_bytes(sign(raw,'agent'))
        bootstrap=top/'bootstrap.py';bootstrap.write_text('# independently trusted fixture\n')
        runtime=top/'runtime';runtime.mkdir(mode=0o755)
        handoff=top/'handoff';handoff.mkdir(mode=0o711);handoff.chmod(0o711)
        cfg={'format':D['FORMAT'],'legacy_config':str(legacy_path),'bootstrap':str(bootstrap),
             'slot':str(slot),'manifest':str(manifest_path),'signature':str(sig),'bundle':bundle,
             'handoff':str(handoff),'runtime':str(runtime),'runtime_rows':[],
             'rehearsal_role':isolated,'limits':limits}
        path=top/'host.json';E['atomic'](path,cfg)
        c,l,budget=D['config'](path)
        ck(c==cfg and l==legacy_cfg and budget==limits)
        ck(D['signed_slot'](c,l)['slot_verified'])
        ck(D['component_capabilities'](c,l)==frozenset())
        caps=list(D['COMPONENT_CAPABILITIES'])
        decision=D['component_admission_record'](c,l,caps)
        admitted=dict(cfg,component_admission=decision)
        E['atomic'](path,admitted)
        checked,_,_=D['config'](path)
        ck(D['component_capabilities'](checked,l)==frozenset(caps))
        # Admission is explicit, canonical and scoped to the current host,
        # signed bundle, exact manifest and isolated runtime; no wildcards.
        for change in (
                {'backend':'postgresql'},{'site_id':[0,0]},{'state_id':[0,0]},
                {'bundle_build':20261210002},{'bundle_sha256':'0'*64},
                {'manifest_sha256':'0'*64},{'legacy_sha256':'0'*64},
                {'runtime_sha256':'0'*64},{'capabilities':['*']},
                {'capabilities':['module','module']},{'capabilities':[]},
                {'capabilities':list(reversed(caps))},{'extra':True}):
            E['atomic'](path,dict(cfg,component_admission=dict(decision,**change)))
            reject(lambda:D['config'](path))
        E['atomic'](path,admitted)
        reject(lambda:D['component_capabilities'](dict(checked,runtime_rows=[{'changed':True}]),l))
        reject(lambda:D['component_capabilities'](checked,dict(l,writer_units=['other.service'])))
        E['atomic'](path,cfg)
        ck(D['component_capabilities'](D['config'](path)[0],l)==frozenset())
        sig.write_bytes(sign(raw,'release'));reject(lambda:D['signed_slot'](c,l))
        sig.write_bytes(sign(raw,'agent'))
        candidate=slot/'update-agent-package-daemon.py';original=candidate.read_bytes()
        candidate.write_bytes(original+b'\n# changed')
        reject(lambda:D['signed_slot'](c,l));candidate.write_bytes(original)
        ck(D['signed_slot'](c,l)['slot_verified'])
        plan=D['unit_plan'](path,c,l)
        ck(plan['unit']=='skybridge-cms-updater-'+D['A']['site_tag'](str(site))+'.service')
        ck(len(plan['dropins'])==2 and all('ExecStartPre=+' in x and ' guard --config ' in x for x in plan['dropins'].values()))
        ck(' serve --config ' in plan['service'] and 'KillMode=control-group' in plan['service'])
        # Real gateway, kernel socket identity and worker. The live PHP/FPM
        # operations remain the same isolated synthetic transaction fixture.
        host=Host(site,state,'ok')
        raw,archive,cat,sigbytes=catalogue(sign);pin=M['sha'](raw);downloads=[]
        store=D['Installation'](profile,limits);initial_raw=M['canonical'](initial)
        store.enroll(initial_raw,M['sha'](initial_raw),legacy)
        der=bytes.fromhex(trust['release'])
        def context():
            return {'core':host.baseline,'backend':'sqlite','components':{},
                    'component_rows':initial['component_rows'],'privileged_rows':initial['privileged_rows'],
                    'raw':cat,'signature':sigbytes,'der':der,'openssl':openssl,'limits':None}
        def stream(url): downloads.append(url);return io.BytesIO(archive)
        def gateway(): return G['Gateway'](profile,host,context,open_stream=stream)
        lock=state/'agent.lock'
        fd=os.open(lock,os.O_CREAT|os.O_RDWR,0o600)
        try:
            fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB);reject(gateway)
        finally: os.close(fd)
        sockpath=D['A']['socket_path'](str(site));stop=threading.Event()
        with gateway() as g,J['listener'](profile) as sock:
            reject(lambda:J['listener'](profile))
            def serve(): J['serve_bound'](sock,g,lambda pid,unit:unit=='fpm.service',stop=stop)
            thread=threading.Thread(target=serve);thread.start()
            read={'operation':'package-overview','catalogue_page':1,'history_page':1}
            prepare={'operation':'package-prepare','request_id':'1'*32,'family':'core-cumulative',
                     'component':'core','offer_sha256':pin}
            apply={'operation':'package-apply','request_id':'2'*32,'package_operation':'1'*32,'offer_sha256':pin}
            def call(q,drop=False):
                with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as client:
                    client.settimeout(10);client.connect(str(sockpath));client.sendall(M['canonical'](q)+b'\n')
                    if drop: return None
                    with client.makefile('rb') as f: return C['decode'](f.readline(262145))
            def wait_state():
                deadline=time.monotonic()+30
                while time.monotonic()<deadline:
                    v=call(read)['overview']
                    if v['state']!='busy': return v
                    time.sleep(.05)
                raise AssertionError('Fixture worker did not finish')
            try:
                # The actual unprivileged peer must have the enrolled UID/GID.
                # FPM cgroup membership is deliberately simulated in this fixture.
                script="import socket,sys; s=socket.socket(socket.AF_UNIX);s.connect(sys.argv[1]);s.sendall(sys.argv[2].encode()+b'\\n');print(s.makefile('rb').readline().decode(),end='')"
                def peer(q):
                    return C['decode'](subprocess.check_output([sys.executable,'-I','-c',script,str(sockpath),
                        M['canonical'](q).decode()],user=web['uid'],group=web['gid'],extra_groups=[],cwd='/',timeout=10))
                ck(peer(read)['overview']['state']=='ready')
                ck(peer({'operation':'package-recover'})=={'ok':False,'error':'rejected'})
                ck(call(read)['overview']['catalogue']['rows'][0]['can_prepare'])
                call(prepare,drop=True)
                first=wait_state()
                ck(first['history']['rows'][0]['state']=='prepared' and len(downloads)==1)
                ck(call(prepare)['command']['phase']=='completed')
                ck(call(apply)['command']['phase']=='queued')
                final=wait_state()
                ck(final['history']['rows'][0]['state']=='accepted' and len(downloads)==1)
                ck(call(apply)['command']['phase']=='completed')
                ck(host.baseline==P['parse_offer'](raw)['target'] and host.running)
            finally:
                stop.set();thread.join(35);ck(not thread.is_alive())
        sockpath.unlink();sockpath.parent.rmdir()
    print(f'PASS: {n} root-owned signed launch plan, legacy lock exclusion, real Unix UID peer and worker assertions (simulated transaction host).')



def component_contracts():
    # The receipt publisher is real; no component runner is admitted here.
    specs=(('module','fixture','modules/fixture/module.json',1),
           ('vendor','new-vendor','vendor/new-vendor/receipt.json',None),
           ('block','fixture','system/core/service-blocks/fixture/service.php',None),
           ('template','base-minimal','templates/base-minimal/template.json',None))
    for family,ident,member,schema in specs:
        with tempfile.TemporaryDirectory(prefix='cms-component-publication-') as name:
            top=Path(name);state,site,profile,initial,legacy=install_fixture(top)
            store=D['Installation'](profile,limits)
            source_files={p:components[p] for p in (member,) if p in components}
            if family=='module':
                source_files['templates/admin/modules/fixture/panel.php']=components['templates/admin/modules/fixture/panel.php']
            source=fixture['receipt']('1.0.0',20261209023,source_files,schema) if source_files else None
            if family not in ('module','vendor'):
                initial['components'].append({'family':family,'component':ident,'receipt':source})
                initial['components'].sort(key=lambda row:(row['family'],row['component']))
            raw=M['canonical'](initial)
            baseline=store.enroll(raw,M['sha'](raw),legacy)
            target_files=dict(source_files,**{member:b'new selected component'})
            target=fixture['receipt']('1.1.0',20261210001,target_files,schema)
            before={r['path']:r for r in initial['component_rows']}
            after={r['path']:r for r in fixture['rows']({**components,**target_files})}
            journal={'id':'3'*32,'format':'skybridge.cms.'+family+'-transaction/1',
                     'phase':'restored','site_id':baseline['site_id'],'core':baseline['core'],
                     'component':ident,'source':source,'target':target,'components':before,
                     'components_after':after,'privileged':{r['path']:r for r in initial['privileged_rows']}}
            restored=store.publish_component(family,source,journal)
            ck(restored['components']==baseline['components'] and restored['component_rows']==baseline['component_rows'])
            ck(store.publish_component(family,source,journal)==restored)
            journal=dict(journal,phase='committed',id='4'*32)
            reject(lambda:store.publish_component(family,target,journal)) # live bytes still old
            ck(store.load()==restored)
            unrelated='vendor/.htaccess'
            invalid=dict(after,**{unrelated:dict(after[unrelated],sha256='0'*64)})
            reject(lambda:store.publish_component(family,target,dict(journal,components_after=invalid)))
            reject(lambda:store.publish_component(family,target,dict(journal,site_id=[0,0])))
            put(site,member,target_files[member])
            published=store.publish_component(family,target,journal)
            ck(store.publish_component(family,target,journal)==published)
            ck(store.validate(published)[0][(family,ident)]==target)
            ck(published['core']==baseline['core'] and published['privileged_rows']==baseline['privileged_rows'])
            ck(store.read('baseline.json')==legacy)
            ck(published['component_rows']==list(after.values()))
            reject(lambda:store.publish_component(family,source,dict(journal,phase='restored')))
            ck(store.load()==published)
    print(f'PASS: {n} cumulative protocol 2 component receipt publication assertions (all four families).')


if __name__=='__main__':
    if sys.argv[1:]==[]: contracts();component_contracts()
    elif sys.argv[1:]==['--host']: host_fixture()
    else: raise SystemExit('Unexpected fixture option')
