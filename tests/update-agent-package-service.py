#!/usr/bin/env python3
"""Signed gateway end-to-end commands, replay and restart recovery (simulated host)."""
import io
import os
from pathlib import Path
import runpy
import socket
import subprocess
import tempfile
import threading

ROOT=Path(__file__).resolve().parents[1]
F=runpy.run_path(str(ROOT/'tests/update-agent-package-transaction.py'))
G=runpy.run_path(str(ROOT/'system/cli/update-agent-package-service.py'))
M,P,E,C=G['M'],G['P'],G['E'],G['C']
old,old_files,new_files,components,privileged=[F[x] for x in
    ('old','old_files','new_files','components','privileged')]
put,files,make_database,runner,Interrupted=[F[x] for x in
    ('put','files','make_database','runner','Interrupted')]
fixture=F['F'];openssl=F['openssl'];n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn,errors=(ValueError,OSError,RuntimeError,KeyError,TypeError)):
    global n
    try: fn()
    except errors: n+=1
    else: raise AssertionError('Invalid command accepted')


class Host(F['Host']):
    def admit_service(self): return True
    def runner_for(self,family):
        ck(family=='core-cumulative')
        return runner


def scenario(mode):
    with tempfile.TemporaryDirectory(prefix='cms-protected-service-') as name:
        top=Path(name);root=top/'private';root.mkdir(mode=0o700);site=top/'site';site.mkdir()
        role={'uid':os.geteuid(),'gid':site.stat().st_gid}
        web={'uid':65534 if role['uid']!=65534 else 65533,'gid':65534}
        for path,raw in {**old_files,**components,**privileged}.items(): put(site,path,raw)
        make_database(site/F['DB']);before=files(site)
        key=top/'release.key';pub=top/'release.pub';msg=top/'message';sig=top/'signature'
        subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
        subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
        der=C['read_ed25519_public'](pub,openssl)
        def sign(message):
            msg.write_bytes(message)
            subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(key),'-rawin','-in',str(msg),
                            '-out',str(sig)],check=True)
            return sig.read_bytes()
        def pair(target,build,generation):
            raw,archive=fixture['pack']('core-cumulative','core',target,[(old,old_files)],
                                        '0.2a.3-dev',build,69)
            cat=M['canonical']({'format':P['CATALOG_FORMAT'],'generation':generation,
                'offers':[{'record':raw.hex(),'signature':sign(raw).hex()}]})
            return raw,archive,cat,sign(cat)
        raw,archive,cat,signature=pair(new_files,20261210001,1)
        pin=M['sha'](raw);payload=[cat,signature];downloads=[]
        host=Host(site,root,mode if mode in ('probe-fail','snapshot-crash','commit-crash') else 'ok')
        profile={'format':C['PROFILE'],'site':str(site),'state':str(root),'php_cli':'/usr/bin/php',
                 'openssl_cli':str(Path(openssl).resolve()),'public_key':str(pub),
                 'service':{'manager':'systemd','unit':'fpm.service'},
                 'roles':{'code':role,'web':web,'data':web,'database':web}}
        def context():
            return {'core':host.baseline,'backend':'sqlite','components':{},
                    'component_rows':fixture['rows'](components),'privileged_rows':fixture['rows'](privileged),
                    'raw':payload[0],'signature':payload[1],'der':der,'openssl':openssl,'limits':None}
        def stream(url):
            downloads.append(url)
            if mode=='prepare-crash': raise Interrupted()
            return io.BytesIO(archive)
        def start(): return G['Gateway'](profile,host,context,open_stream=stream)
        gateway=start()
        read={'operation':'package-overview','catalogue_page':1,'history_page':1}
        prepare={'operation':'package-prepare','request_id':'1'*32,'family':'core-cumulative',
                 'component':'core','offer_sha256':pin}
        apply={'operation':'package-apply','request_id':'2'*32,'package_operation':'1'*32,'offer_sha256':pin}
        def call(q): return gateway.dispatch(M['canonical'](q),web['uid'],web['gid'],True)
        def recover(): return gateway.dispatch(M['canonical']({'operation':'package-recover'}),0,0,False)['command']
        def view(): return call(read)['overview']
        try:
            reject(start)
            ck(view()['catalogue']['rows'][0]['can_prepare'] and view()['format']==G['OVERVIEW'])
            ck(view()['catalogue']['rows'][0]['offer_sha256']==pin and files(site)==before)
            reject(lambda:gateway.dispatch(M['canonical'](read),web['uid'],web['gid'],False))
            reject(lambda:gateway.dispatch(M['canonical'](read),web['uid'],web['gid']+1,True))
            reject(lambda:call({'operation':'package-recover'}))
            reject(lambda:call(dict(prepare,url='https://invalid.test/')))
            reject(lambda:call(dict(prepare,offer_sha256='0'*64)))
            reject(lambda:call(apply))
            reject(lambda:G['request'](b'{"operation":"package-overview","operation":"package-prepare"}'))
            if mode=='ok':
                # Real Unix framing and kernel peer, with operator UID or
                # enrolled test peer supplied by the actual local socket.
                left,right=socket.socketpair()
                try:
                    left.sendall(M['canonical'](read)+b'\n')
                    G['serve_connection'](right,gateway,lambda pid,unit:False)
                    reply=C['decode'](left.recv(262144))
                    if os.geteuid()==0: ck(reply['ok'] is True)
                    else: ck(reply=={'ok':False,'error':'rejected'})
                finally: left.close();right.close()
            queued=call(prepare)['command']
            ck(queued['phase']=='queued' and queued['package_operation']==prepare['request_id'])
            ck(call(prepare)['command']==queued and not downloads and view()['state']=='busy')
            reject(lambda:call(dict(prepare,component='other')))
            reject(lambda:call(dict(prepare,request_id='3'*32)))
            reject(lambda:gateway.tx.recover())
            reject(recover)
            if mode=='queued-restart':
                gateway.close();gateway=start()
                ck(gateway.work_once() is None and not downloads and view()['state']=='recovery_required')
                ck(call(prepare)['command']['phase']=='recovery_required')
                ck(recover()['phase']=='interrupted' and recover() is None)
                ck(call(prepare)['command']['phase']=='interrupted' and files(site)==before)
                return
            if mode=='stale':
                newer=dict(new_files,VERSION=b'0.2a.3-dev\n20261210002\n')
                _,_,newcat,newsig=pair(newer,20261210002,2);payload[:]=[newcat,newsig]
                ck(gateway.work_once()['phase']=='failed' and not downloads and files(site)==before)
                ck(call(prepare)['command']['phase']=='failed')
                return
            if mode=='prepare-crash':
                reject(gateway.work_once,(Interrupted,))
                ck(view()['state']=='recovery_required')
                gateway.close();gateway=start()
                ck(gateway.work_once() is None and len(downloads)==1)
                ck(recover()['phase']=='interrupted' and recover() is None)
                ck(view()['history']['rows'][0]['state']=='interrupted' and files(site)==before)
                return
            done=gateway.work_once()
            ck(done['phase']=='completed' and len(downloads)==1 and files(site)==before)
            ck(call(prepare)['command']==done and gateway.work_once() is None)
            v=view();ck(v['history']['rows'][0]['state']=='prepared' and v['history']['rows'][0]['can_apply'])
            q=call(apply)['command'];ck(q['phase']=='queued' and q['package_operation']==prepare['request_id'])
            ck(call(apply)['command']==q and view()['state']=='busy')
            if mode in ('snapshot-crash','commit-crash'):
                reject(gateway.work_once,(Interrupted,))
                gateway.close();gateway=start()
                ck(gateway.work_once() is None and view()['state']=='recovery_required')
                done=recover();ck(recover() is None)
            else: done=gateway.work_once()
            accepted=mode in ('ok','commit-crash')
            ck(done['phase']==('completed' if accepted else 'rolled_back'))
            row=view()['history']['rows'][0]
            ck(row['state']==('accepted' if accepted else 'rolled_back') and not row['can_apply'])
            ck(not gateway.active.exists() and not gateway.tx.pending.exists() and host.running)
            ck(call(apply)['command']==done and gateway.work_once() is None and len(downloads)==1)
            reject(lambda:call(dict(apply,request_id='4'*32)))
            ck((site/F['DB']).read_bytes()==before[F['DB']])
            if accepted:
                ck({k:v for k,v in files(site).items() if not k.startswith('data/')}==
                   {**new_files,**components,**privileged})
            else: ck(files(site)==before)
        finally: gateway.close()


for mode in ('ok','queued-restart','stale','prepare-crash','snapshot-crash','commit-crash','probe-fail'):
    scenario(mode)
print(f'PASS: {n} protected command gateway, peer checks, reservation/replay, signed preparation/application and restart recovery assertions (simulated host).')
