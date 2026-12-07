#!/usr/bin/env python3
"""Independent signing, privileged-slot startup, durable decisions and retention."""
import argparse
import copy
import hashlib
import io
import json
import os
from pathlib import Path
import runpy
import shutil
import subprocess
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[1]
S=runpy.run_path(str(ROOT/'system/cli/update-agent-supervisor.py'));T=S['T'];E=S['E'];A=S['A']
O=runpy.run_path(str(ROOT/'docs/tools/sign-agent-control.py'))
openssl=shutil.which('openssl')
if not openssl: raise SystemExit('BLOCKED: openssl is required')
n=0


def ck(ok,label='lifecycle assertion'):
    global n
    assert ok,label;n+=1


def denied(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,subprocess.CalledProcessError): n+=1
    else: raise AssertionError('Expected rejection')


def pair(top,name):
    private=top/(name+'.private');public=top/(name+'.public')
    subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(private)],check=True);private.chmod(0o600)
    subprocess.run([openssl,'pkey','-in',str(private),'-pubout','-out',str(public)],check=True);public.chmod(0o644)
    return private,public


def trust(top):
    rp,r=pair(top,'release');ap,a=pair(top,'agent')
    current=O['keys'](0,r,a,openssl)
    return current,(rp,r),(ap,a)


def rotate(current,generation,old_agent,new_release,new_agent):
    record=O['encoded']({'format':T['ROTATION'],'generation':generation,'previous':{'release':current['release'],'agent':current['agent']},
                         'release':T['read_public'](new_release[1],openssl),'agent':T['read_public'](new_agent[1],openssl)})
    return O['encoded']({'record':record.hex(),'old_agent':O['sign'](record,old_agent[0],openssl).hex(),
                         'new_agent':O['sign'](record,new_agent[0],openssl).hex(),'new_release':O['sign'](record,new_release[0],openssl).hex()})


def signed_upgrade(channel,files,current,agent):
    raw=O['encoded']({'format':T['UPGRADE'],'protocol':1,'generation':current['generation'],'build':channel['build'],'bundle':channel['sha256'],
                     'files':{name:files.get('system/cli/'+name) for name in T['AGENT_FILES']}})
    return raw,O['sign'](raw,agent[0],openssl)


with tempfile.TemporaryDirectory(prefix='cms-crypto-') as name:
    top=Path(name);current,release,agent=trust(top);r2=pair(top,'next-release');a2=pair(top,'next-agent')
    raw=rotate(current,1,agent,r2,a2);next_trust=T['rotation'](current,raw,openssl)
    ck(next_trust==O['keys'](1,r2[1],a2[1],openssl));denied(lambda:T['rotation'](next_trust,raw,openssl))
    denied(lambda:T['rotation'](current,rotate(current,2,agent,r2,a2),openssl))
    denied(lambda:T['rotation'](current,rotate(current,1,release,r2,a2),openssl))
    denied(lambda:T['rotation'](current,rotate(current,1,agent,agent,release),openssl))
    denied(lambda:T['rotation'](current,rotate(current,1,agent,r2,r2),openssl))
    denied(lambda:T['rotation'](current,rotate(current,1,agent,release,agent),openssl))
    for field in ('old_agent','new_agent','new_release'):
        bad=json.loads(raw);bad[field]='00'*64;denied(lambda:T['rotation'](current,O['encoded'](bad),openssl))
    channel={'build':2026120102,'version':'0.1b.2-dev','file':'SkyBridge-CMS-0.1b.2-dev.2026120102-folder.zip','bytes':100,'sha256':'a'*64,'changes':'fixture'}
    channel_raw=O['encoded'](channel);old_sig=O['sign'](channel_raw,release[0],openssl)
    ck(T['offer'](channel_raw,old_sig,current,openssl)==channel)
    denied(lambda:T['offer'](channel_raw,old_sig,next_trust,openssl))
    denied(lambda:T['offer'](channel_raw,O['sign'](channel_raw,agent[0],openssl),current,openssl))
    ck(T['offer'](channel_raw,O['sign'](channel_raw,r2[0],openssl),next_trust,openssl)==channel)
    files={'system/cli/'+n:hashlib.sha256(n.encode()).hexdigest() for n in T['AGENT_FILES']}
    manifest,sig=signed_upgrade(channel,files,current,agent)
    ck(T['upgrade'](manifest,sig,current,openssl,channel,files)['protocol']==1)
    denied(lambda:T['upgrade'](manifest,O['sign'](manifest,release[0],openssl),current,openssl,channel,files))
    denied(lambda:T['upgrade'](manifest,sig,next_trust,openssl,channel,files))
    denied(lambda:T['upgrade'](manifest,sig,current,openssl,dict(channel,sha256='b'*64),files))
    denied(lambda:T['upgrade'](manifest,sig,current,openssl,dict(channel,build=2026120103),files))
    denied(lambda:T['upgrade'](manifest,sig,current,openssl,channel,dict(files,**{'system/cli/update-agent.py':'b'*64})))
    for field,value in (('protocol',2),('generation',True),('files',{}),('build',True)):
        bad=json.loads(manifest);bad[field]=value;bad=O['encoded'](bad)
        denied(lambda:T['upgrade'](bad,O['sign'](bad,agent[0],openssl),current,openssl,channel,files))
    out=top/'trust-rotation.1.json'
    args=argparse.Namespace(generation=1,openssl=openssl,old_release_public=release[1],old_agent_public=agent[1],old_agent_private=agent[0],new_release_public=r2[1],new_release_private=r2[0],new_agent_public=a2[1],new_agent_private=a2[0],output=out)
    O['rotation'](args);ck(T['rotation'](current,out.read_bytes(),openssl)==next_trust);denied(lambda:O['rotation'](args))


def receipt(engine,i,phase):
    ident=f'{i:032x}';job,stage=engine.paths({'id':ident});job.mkdir(mode=0o700);stage.mkdir(mode=0o700)
    (job/'before.sqlite3').write_bytes(b'checkpoint');(stage/'VERSION').write_text('previous code')
    result={'id':ident,'site_id':E['node'](engine.site),'parent_id':E['node'](engine.site.parent),'job_id':E['node'](job),'stage_id':E['node'](stage),'phase':phase,'build':2026120100+i,'finished_ns':i,'backup_sha':E['digest'](job/'before.sqlite3')}
    E['atomic'](job/'receipt.json',result);return result


with tempfile.TemporaryDirectory(prefix='cms-retention-') as name:
    top=Path(name);site=top/'site';site.mkdir();state=top/'state';state.mkdir()
    p={'site':str(site),'state':str(state),'roles':{'code':{'uid':os.geteuid(),'gid':os.getegid()}}};engine=E['Engine'](p,None)
    records=[receipt(engine,i,'accepted' if i in (1,2) else 'rolled_back') for i in range(1,6)]
    orphan,_=engine.paths({'id':'f'*32});orphan.mkdir(mode=0o700)
    ck(engine.prune(None)==0);ck(all(engine.paths(r)[0].exists() for r in records))
    E['atomic'](engine.pending,{'incomplete':True});denied(lambda:engine.prune(1));E['remove'](engine.pending)
    denied(lambda:engine.prune(0));ck(engine.prune(2)==2)
    ck([engine.paths(r)[0].exists() for r in records]==[False,True,False,True,True]);ck(orphan.is_dir())
    # Journal replay after the first directory was removed.
    record=records[3];job,stage=engine.paths(record);E['atomic'](state/'prune.json',record);shutil.rmtree(stage)
    ck(engine.prune(None)==0 and not job.exists() and not (state/'prune.json').exists())
    rec=receipt(engine,6,'rolled_back');j,s=engine.paths(rec);s.rename(s.with_name(s.name+'.moved'));s.symlink_to(site)
    denied(lambda:engine.prune(1));ck(site.is_dir() and j.is_dir() and orphan.is_dir())


# Linux/root integration: real filesystem trust and actual subprocess startup.
if '--root-fixture' in __import__('sys').argv[1:]:
    if os.geteuid()!=0: raise SystemExit('BLOCKED: root fixture requires disposable privileged environment')
    base=Path('/srv') if Path('/srv').is_dir() else Path('/var/lib')
    with tempfile.TemporaryDirectory(dir=base,prefix='cms-agent-life-') as name:
        top=Path(name);top.chmod(0o755);state=top/'state';state.mkdir(mode=0o700);home=top/'home';home.mkdir(mode=0o755);(home/'slots').mkdir(mode=0o755)
        current,release,agent=trust(top);ck(T['enroll'](state,release[1],agent[1],openssl)==current);ck(T['load'](state)==current)
        r2=pair(top,'r2');a2=pair(top,'a2');r3=pair(top,'r3');a3=pair(top,'a3');one=rotate(current,1,agent,r2,a2);t1=T['rotation'](current,one,openssl);two=rotate(t1,2,a2,r3,a3)
        seen=[]
        def fetch(name):
            seen.append(name);return {'trust-rotation.1.json':one,'trust-rotation.2.json':two}.get(name)
        trust2=T['refresh'](state,openssl,fetch)
        ck(trust2==O['keys'](2,r3[1],a3[1],openssl) and seen==['trust-rotation.1.json','trust-rotation.2.json','trust-rotation.3.json']);ck(T['load'](state)==trust2)
        denied(lambda:T['refresh'](state,openssl,lambda name:one));ck(T['load'](state)==trust2)
        (state/'trust.json').chmod(0o644);denied(lambda:T['load'](state));(state/'trust.json').chmod(0o600)
        initial=home/'slots/initial';initial.mkdir(mode=0o755)
        for file in T['AGENT_FILES']: (initial/file).write_text('old '+file)
        old={'slot':'initial','build':2026120101,'files':S['slot_hashes'](initial)};E['atomic'](state/'agent-active.json',old);ck(S['active'](state)==old)
        site=top/'site';site.mkdir();c={'profile':{'site':str(site),'state':str(state),'openssl_cli':openssl}}
        # The trial program proves it did not enter work before the commit.
        sentinel=top/'activated';committed=top/'committed'
        trial=("import os,sys,pathlib\n"
               "r=int(sys.argv[sys.argv.index('--ready-fd')+1]);g=int(sys.argv[sys.argv.index('--activate-fd')+1])\n"
               "os.write(r,b'R');os.close(r)\n"
               "assert os.read(g,1)==b'G';os.close(g)\n"
               f"assert pathlib.Path({str(committed)!r}).is_file()\npathlib.Path({str(sentinel)!r}).write_text('activated')\n").encode()
        def pack(files):
            out=io.BytesIO()
            with zipfile.ZipFile(out,'w',zipfile.ZIP_DEFLATED) as z:
                for k,v in files.items(): z.writestr(k,v)
            return out.getvalue()
        files={'VERSION':b'0.1b.2-dev\n2026120102\n','system/core/db.php':b'<?php const CMS_DB_SCHEMA=40;',
               'system/cli/database-update.php':b'<?php','index.php':b'<?php','.htaccess':b'fixture','data/layout.json':b'{}','data/.htaccess':b'fixture'}
        files.update({'system/cli/'+n:trial if n=='update-agent.py' else n.encode() for n in T['AGENT_FILES']})
        payload=pack(files);hashes={k:hashlib.sha256(v).hexdigest() for k,v in files.items()};meta={'base':40,'target':40,'version':'0.1b.2-dev','zip':hashlib.sha256(payload).hexdigest(),'files':hashes,'prior':{}}
        outer=pack({'release.json':json.dumps(meta).encode(),'release.zip':payload,'.htaccess':b'a','folder.php':b'b','index.php':b'c','template.php':b'd'})
        bundle=top/'fixture.zip';bundle.write_bytes(outer);channel={'build':2026120102,'version':'0.1b.2-dev','file':'SkyBridge-CMS-0.1b.2-dev.2026120102-folder.zip','bytes':len(outer),'sha256':hashlib.sha256(outer).hexdigest(),'changes':'fixture'}
        raw=O['encoded'](channel);sig=O['sign'](raw,r3[0],openssl);ch=top/'channel.json';cs=top/'channel.json.sig';ch.write_bytes(raw);cs.write_bytes(sig)
        manifest_path=top/'agent-upgrade.2.json';signature_path=top/'agent-upgrade.2.json.sig'
        O['upgrade'](argparse.Namespace(generation=2,release_public=r3[1],agent_public=a3[1],agent_private=a3[0],openssl=openssl,channel=ch,channel_signature=cs,bundle=bundle,manifest=manifest_path,signature=signature_path))
        proposal=state/'agent-proposal';proposal.mkdir(mode=0o700)
        for file,data in {'bundle.zip':outer,'channel.json':raw,'channel.sig':sig,'manifest.json':manifest_path.read_bytes(),'manifest.sig':signature_path.read_bytes()}.items():
            p=proposal/file;p.write_bytes(data);p.chmod(0o600)
        req={'operation':'apply','build':2026120102,'sha256':channel['sha256']};E['atomic'](state/'request.json',req);E['atomic'](state/'baseline.json',{'build':2026120101})
        original=signature_path.read_bytes();(proposal/'manifest.sig').write_bytes(O['sign'](manifest_path.read_bytes(),r3[0],openssl))
        denied(lambda:S['prepare_slot'](c,home,proposal));ck(not sentinel.exists());(proposal/'manifest.sig').write_bytes(original)
        E['atomic'](state/'request.json',dict(req,sha256='b'*64));denied(lambda:S['prepare_slot'](c,home,proposal));E['atomic'](state/'request.json',req)
        new=S['prepare_slot'](c,home,proposal);ck(S['active'](state)==old and not sentinel.exists());ck(S['prepare_slot'](c,home,proposal)==new)
        slot=S['slot_path'](home,new['slot']);(slot/'update-agent.py').write_bytes(b'raise SystemExit(4)')
        denied(lambda:S['start_child'](home,new,top/'unused',lambda:committed.touch(),timeout=3));ck(not committed.exists())
        bad=dict(new,files=S['slot_hashes'](slot));denied(lambda:S['start_child'](home,bad,top/'unused',lambda:committed.touch(),timeout=3));ck(not committed.exists())
        (slot/'update-agent.py').write_bytes(trial)
        E['atomic'](state/'agent-transition.json',{'old':old,'new':new});S['reconcile'](state)
        ck(S['active'](state)==old and not (state/'request.json').exists() and not proposal.exists() and E['read'](state/'status.json')['reason']=='agent_upgrade')
        E['atomic'](state/'request.json',req);E['atomic'](state/'agent-transition.json',{'old':old,'new':new})
        def commit():
            ck(not sentinel.exists());E['atomic'](state/'agent-active.json',new);committed.touch()
        child=S['start_child'](home,new,top/'unused',commit,timeout=5);ck(child.wait(timeout=5)==0 and sentinel.read_text()=='activated')
        S['reconcile'](state);ck(S['active'](state)==new and E['read'](state/'request.json')==req and not (state/'agent-transition.json').exists())
        ck((initial/'update-agent.py').read_text()=='old update-agent.py')
        # Full stable-supervisor loop with actual child processes. An ordinary
        # release key cannot write the slot; only a verified handoff starts it.
        sentinel.unlink();committed.unlink();E['atomic'](state/'agent-active.json',old)
        proposal.mkdir(mode=0o700)
        for file,data in {'bundle.zip':outer,'channel.json':raw,'channel.sig':sig,'manifest.json':manifest_path.read_bytes(),'manifest.sig':original}.items():
            p=proposal/file;p.write_bytes(data);p.chmod(0o600)
        # The trial reads the durable pointer itself; GO must follow its commit.
        # Existing signed bytes are immutable, so the trial's original external
        # receipt is provided by a hook observing the committed pointer.
        g=S['supervise'].__globals__;start=g['start_child']
        def observed(home,selected,config_path,commit=lambda:None,timeout=30):
            def done():
                commit();ck(S['active'](state)==new);committed.touch()
            return start(home,selected,config_path,done,timeout=5)
        g['start_child']=observed
        try: denied(lambda:S['supervise'](c,top/'unused',home))  # dummy worker exits after GO
        finally: g['start_child']=start
        ck(S['active'](state)==new and sentinel.is_file() and not proposal.exists() and not (state/'agent-transition.json').exists())
        ck(E['read'](state/'request.json')==req)
    print('PASS: root-owned trust generations, separately signed slots, subprocess activation fence and journal replay.')
print(f'PASS: {n} trust, privileged lifecycle and checkpoint retention assertions.')
