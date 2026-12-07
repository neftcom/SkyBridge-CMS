#!/usr/bin/env python3
"""Stable root bootstrap: separately authorized privileged slots, trial and recovery."""
import argparse
import fcntl
import json
import os
from pathlib import Path
import re
import runpy
import select
import shutil
import subprocess
import sys
import tempfile
import zipfile

HERE=Path(__file__).resolve().parent
A=runpy.run_path(str(HERE/'update-agent.py'))
C=A['C'];E=A['E'];T=A['T'];need=E['need'];atomic=E['atomic'];read=E['read'];remove=E['remove'];digest=E['digest']
SLOT=re.compile(r'(?:initial|build-[1-9][0-9]*-[a-f0-9]{16})\Z')
HANDOFF=75


def active(state):
    p=Path(state)/'agent-active.json';C['trusted_root'](p,private=True);v=C['decode'](p.read_bytes())
    need(isinstance(v,dict) and set(v)=={'slot','build','files'} and isinstance(v['slot'],str) and SLOT.fullmatch(v['slot']) and C['integer'](v['build']) and isinstance(v['files'],dict) and set(v['files'])==set(T['AGENT_FILES']) and all(isinstance(h,str) and E['HEX'].fullmatch(h) for h in v['files'].values()),'Invalid active agent slot')
    return v


def slot_path(home,slot):
    need(isinstance(slot,str) and SLOT.fullmatch(slot),'Invalid agent slot name')
    path=home/'slots'/slot;C['trusted_root'](path,True)
    need({p.name for p in path.iterdir()}==set(T['AGENT_FILES']),'Unexpected agent slot files')
    for name in T['AGENT_FILES']: C['trusted_root'](path/name)
    return path


def slot_hashes(path): return {name:digest(path/name) for name in T['AGENT_FILES']}


def proposal_path(state): return state/'agent-proposal'


def write_file(path,data):
    with path.open('xb') as f: f.write(data);f.flush();os.fsync(f.fileno())


def prepare_slot(c,home,proposal):
    p=c['profile'];state=Path(p['state']);current=active(state);baseline=read(state/'baseline.json');req=read(state/'request.json')
    need(req is not None and not (state/'pending.json').exists() and E['node'](Path(p['site'])/'.cms-update-fence') is None,'Site transaction already started')
    C['trusted_root'](proposal,True,True)
    names={'bundle.zip','channel.json','channel.sig','manifest.json','manifest.sig'}
    need({q.name for q in proposal.iterdir()}==names,'Unexpected privileged proposal members')
    for name in names: C['trusted_root'](proposal/name,private=True)
    trust=T['load'](state);openssl=p['openssl_cli']
    channel=T['offer']((proposal/'channel.json').read_bytes(),(proposal/'channel.sig').read_bytes(),trust,openssl)
    C['authorize_offer'](req,channel,baseline['build']);need((proposal/'bundle.zip').stat().st_size==channel['bytes'],'Privileged proposal size mismatch')
    need(C['build_key'](channel['build'])>C['build_key'](current['build']),'Privileged component downgrade')
    with tempfile.TemporaryDirectory(dir=state,prefix='agent-verify-') as name:
        work=Path(name);bundle=E['verified_bundle'](proposal/'bundle.zip',channel['sha256'],work)
        need((bundle['build'],bundle['version'])==(channel['build'],channel['version']),'Agent proposal build mismatch')
        manifest=T['upgrade']((proposal/'manifest.json').read_bytes(),(proposal/'manifest.sig').read_bytes(),trust,openssl,channel,bundle['files'])
        new={'slot':f"build-{channel['build']}-{channel['sha256'][:16]}",'build':channel['build'],'files':manifest['files']};C['trusted_root'](home/'slots',True);dest=home/'slots'/new['slot']
        if dest.exists() or dest.is_symlink():
            need(slot_hashes(slot_path(home,new['slot']))==manifest['files'],'Existing privileged slot differs')
        else:
            tmp=Path(tempfile.mkdtemp(dir=home/'slots',prefix='.candidate-'))
            try:
                with zipfile.ZipFile(work/'payload.zip') as archive:
                    for component,sha in manifest['files'].items():
                        target=tmp/component
                        with archive.open('system/cli/'+component) as src,target.open('xb') as dst:
                            shutil.copyfileobj(src,dst);dst.flush();os.fsync(dst.fileno())
                        need(digest(target)==sha,'Privileged slot bytes differ');target.chmod(0o644)
                tmp.chmod(0o755);E['fsync_dir'](tmp);tmp.rename(dest);E['fsync_dir'](dest.parent)
            finally:
                if tmp.exists(): shutil.rmtree(tmp)
        return new


def start_child(home,slot,config_path,commit=lambda:None,timeout=30):
    """The child binds and validates its socket but does not process work before GO."""
    path=slot_path(home,slot['slot']);need(slot_hashes(path)==slot['files'],'Active privileged slot bytes differ');program=path/'update-agent.py';rr,rw=os.pipe();gr,gw=os.pipe();child=None
    try:
        child=subprocess.Popen([sys.executable,'-I',str(program),'serve','--config',str(config_path),'--ready-fd',str(rw),'--activate-fd',str(gr)],pass_fds=(rw,gr),cwd='/',env=A['ENV'])
        os.close(rw);rw=None;os.close(gr);gr=None
        need(bool(select.select([rr],[],[],timeout)[0]) and os.read(rr,1)==b'R' and child.poll() is None,'Agent startup trial failed')
        commit();os.write(gw,b'G');return child
    except BaseException:
        if child is not None and child.poll() is None:
            child.terminate()
            try: child.wait(timeout=5)
            except subprocess.TimeoutExpired: child.kill();child.wait()
        raise
    finally:
        for fd in (rr,rw,gr,gw):
            if fd is not None: os.close(fd)


def clear_proposal(state):
    path=proposal_path(state)
    if path.exists() or path.is_symlink():
        C['trusted_root'](path,True,True);shutil.rmtree(path);E['fsync_dir'](state)


def failed_trial(state,build):
    # No site transaction may be abandoned by a privileged-component failure.
    need(not (state/'pending.json').exists(),'Site recovery required before discarding request')
    remove(state/'request.json');atomic(state/'status.json',{'phase':'failed','build':build,'reason':'agent_upgrade'});clear_proposal(state)


def reconcile(state):
    """On reboot, a persisted active pointer is the sole commit decision."""
    transition=read(state/'agent-transition.json')
    if transition is None: return
    current=active(state);need(set(transition)=={'old','new'} and current in (transition['old'],transition['new']),'Invalid privileged transition journal')
    if current==transition['old']: failed_trial(state,transition['new']['build'])
    else: clear_proposal(state)
    remove(state/'agent-transition.json')


def supervise(c,config_path,home=HERE):
    state=Path(c['profile']['state']);lock=(state/'supervisor.lock').open('a+b');fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    reconcile(state)
    # A proposal alone can survive a kill after durable publication but before
    # the child exits. Process it before launching any worker on reboot.
    child=None
    while True:
        current=active(state);proposal=proposal_path(state)
        if proposal.exists() or proposal.is_symlink():
            new=None
            try:
                new=prepare_slot(c,home,proposal);atomic(state/'agent-transition.json',{'old':current,'new':new})
                child=start_child(home,new,config_path,lambda:atomic(state/'agent-active.json',new))
                clear_proposal(state);remove(state/'agent-transition.json')
            except Exception as error:
                print('Privileged agent trial stopped:',repr(error),file=sys.stderr,flush=True)
                # Once the pointer is committed, never start the old agent on
                # a site the new one might already have begun to update.
                if active(state)!=current: raise
                req=read(state/'request.json') or {};failed_trial(state,req.get('build',0));remove(state/'agent-transition.json');child=None
        if child is None: child=start_child(home,active(state),config_path)
        result=child.wait();child=None
        if result!=HANDOFF: raise RuntimeError('Agent child stopped: '+str(result))
        need(proposal_path(state).is_dir(),'Agent handoff without durable proposal')


def main():
    os.umask(0o077);need(os.geteuid()==0,'Supervisor requires operator authority');C['trusted_root'](Path(__file__).resolve())
    parser=argparse.ArgumentParser(description=__doc__);subs=parser.add_subparsers(dest='operation',required=True)
    for op in ('serve','guard'):
        sub=subs.add_parser(op);sub.add_argument('--config',required=True)
        if op=='guard': sub.add_argument('--unit',required=True)
    args=parser.parse_args()
    if args.operation=='guard': return 0 if A['guard_file'](args.config,args.unit) else 1
    supervise(A['config'](args.config),Path(args.config));return 0


if __name__=='__main__':
    try: sys.exit(main())
    except Exception as error: sys.exit('Updater supervisor: '+str(error))
