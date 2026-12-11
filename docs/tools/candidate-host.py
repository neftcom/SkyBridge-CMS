#!/usr/bin/env python3
"""Root-approved development updates; never a signed-agent fallback."""
import argparse
from contextlib import ExitStack
import fcntl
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
import sys
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[2]
M=runpy.run_path(str(ROOT/'docs/tools/managed-code-update.py'))
DIGEST=M['digest']
IDENTITY=M['IDENTITY']
SHA=re.compile(r'[a-f0-9]{64}\Z')
REV=re.compile(r'[a-f0-9]{40}\Z')
PATH=re.compile(r'/[A-Za-z0-9_./-]+\Z')
UNIT=re.compile(r'[A-Za-z0-9][A-Za-z0-9_.@-]*\.service\Z')
LIMIT=268435456
MEMBERS={'.htaccess','folder.php','index.php','release.json','release.zip','template.php'}


def require(ok,message):
    if not ok:
        raise ValueError(message)


def trusted(path,directory=False,private=False):
    st=path.lstat()
    require(path.resolve(strict=True)==path and st.st_uid==0
            and not st.st_mode & (0o077 if private else 0o022)
            and (stat.S_ISDIR(st.st_mode) if directory else stat.S_ISREG(st.st_mode)),
            'Unsafe operator path: '+str(path))
    return path


def read(path):
    trusted(path,private=True)
    require(path.stat().st_size<=65536,'Oversized operator record')
    value=json.loads(path.read_bytes())
    require(isinstance(value,dict),'Invalid operator record')
    return value


def save(path,value):
    with tempfile.NamedTemporaryFile(dir=path.parent,delete=False) as out:
        name=Path(out.name)
        try:
            out.write(json.dumps(value,ensure_ascii=False).encode())
            out.flush()
            os.fsync(out.fileno())
            name.replace(path)
        finally:
            name.unlink(missing_ok=True)
    M['sync_dir'](path.parent)


def key(site):
    return hashlib.sha256(os.fsencode(site)).hexdigest()[:24]


def state_path(site):
    return Path('/var/lib/skybridge-cms-candidates')/key(site)


def safe_site(site):
    require(PATH.fullmatch(str(site)) and site==site.resolve(strict=True),'Canonical site required')
    trusted(site,True)
    require(not any(os.path.lexists(site/n) for n in ('.cms-update-agent','.cms-update-fence')),
            'Enrolled or fenced site is not supported')
    return site


def current(site):
    safe_site(site)
    return M['installed_identity'](site)


def offer_record(o):
    fields=('build','version','file','bytes','sha256','changes','status','source_commit')
    require(isinstance(o,dict) and all(k in o for k in fields),'Incomplete offer')
    o={k:o[k] for k in fields}
    require(type(o['build']) is int and type(o['bytes']) is int and 0<o['bytes']<=LIMIT
            and o['status']=='candidate' and isinstance(o['changes'],str) and len(o['changes'])<=8192
            and all(isinstance(o[k],str) for k in ('version','file','sha256','source_commit'))
            and SHA.fullmatch(o['sha256']) and REV.fullmatch(o['source_commit']),'Invalid offer')
    IDENTITY['version_key'](o['version'])
    IDENTITY['build_key'](o['build'])
    require(o['file']==M['folder_name'](o['build'],o['version']),'Incorrect package filename')
    return o


def extract_folder(folder,pin,dest,offer=None,*,installed_contract=None):
    require(SHA.fullmatch(pin) and folder.is_file() and folder.stat().st_size<=LIMIT
            and DIGEST(folder)==pin,'Folder archive SHA-256 differs')
    if offer:
        require(folder.stat().st_size==offer['bytes'],'Folder archive size differs')
    with zipfile.ZipFile(folder) as z:
        names=z.infolist()
        require(len(names)==len(MEMBERS) and {i.filename for i in names}==MEMBERS
                and all(not i.flag_bits & 1 and not i.is_dir()
                        and stat.S_IFMT(i.external_attr>>16) in (0,stat.S_IFREG)
                        and 0<i.file_size<=(LIMIT if i.filename=='release.zip' else 4194304)
                        for i in names),'Unexpected folder members')
        meta=json.loads(z.read('release.json'))
        with z.open('release.zip') as inp,dest.open('xb') as out:
            shutil.copyfileobj(inp,out)
        require(DIGEST(dest)==meta['zip'],'Payload checksum differs')
        if installed_contract is None:
            require(meta['base']==meta['target'],'Not a same-schema payload')
        else:
            contract=json.loads(installed_contract)
            require((meta['base'],meta['target'])==(contract['base'],contract['target']),
                    'Installed schema range differs')
    with zipfile.ZipFile(dest) as z:
        require(M['members'](z)==meta['files'],'Payload inventory differs')
        if installed_contract is not None:
            require(z.read('system/core/schema-contract.json')==installed_contract,'Installed schema contract differs')
        identity=IDENTITY['release_identity'](z.read('VERSION'))
    require(meta['version']==identity[0],'Payload version differs')
    if offer:
        require(identity==(offer['version'],offer['build']),'Payload identity differs')
    return identity


def config(state):
    trusted(state,True,True)
    c=read(state/'config.json')
    site=safe_site(Path(c['site']))
    require(state==state_path(site) and UNIT.fullmatch(c['service']) and PATH.fullmatch(c['php'])
            and c['no_external_writers'] is True and type(c['uid']) is int and c['uid']>0,
            'Invalid site configuration')
    trusted(Path(c['php']))
    return c,site


def pending(site):
    path=site.parent/('.managed-update-'+site.name)
    return any(os.path.lexists(path/n) for n in ('pending.json','vendor-pending.json'))


def approval(state):
    return read(state/'approval.json') if (state/'approval.json').exists() else None


def set_phase(state,phase):
    save(state/'status.json',{'phase':phase})


def report(state,a,site,active=False):
    p=read(state/'status.json')['phase'] if (state/'status.json').exists() else 'unapproved'
    if not a:
        p='unapproved'
    elif not active and pending(site):
        p='recovery_required'
    elif not active and p in ('preparing','applying'):
        p='failed'
    result={'ok':True,'phase':p,'offer':a['offer'] if a else None}
    if a and 'visualizer_test' in a:
        result['visualizer_operator']=subprocess.check_output(
            ['/usr/bin/git','-C',ROOT,'rev-parse','HEAD'],text=True).strip()
    return result


def prepare(state,a):
    o=offer_record(a['offer'])
    if 'visualizer_test' in a:
        require(DIGEST(trusted(state/'visualizer-folder.zip',private=True))==o['sha256'],'Prepared visualizer folder changed')
        return
    require(REV.fullmatch(a['revision']),'Invalid reviewed revision')
    with tempfile.TemporaryDirectory(dir=state,prefix='prepare-') as name:
        work=Path(name)
        folder=work/'folder.zip'
        url='https://raw.githubusercontent.com/neftcom/SkyBridge-CMS/'+a['revision']+'/downloads/'+o['file']
        subprocess.run(['/usr/bin/curl','--proto','=https','--proto-redir','=https',
                        '--fail','--silent','--show-error','--location','--retry','2',
                        '--max-time','120','--max-filesize',str(o['bytes']),'-o',str(folder),url],check=True)
        extract_folder(folder,o['sha256'],work/'target.zip',o)
        target_sha=DIGEST(work/'target.zip')
        (work/'target.zip').replace(state/'target.zip')
        folder.replace(state/'folder.zip')
        save(state/'prepared.json',{'sha256':o['sha256'],'payload':target_sha})


def switch(site,php,service,old,old_sha,target,target_sha,baseline,identity):
    require(current(site)==baseline,'Installed baseline differs')
    args=argparse.Namespace(site=site,service=service,php=php,original=old,
                            original_sha=old_sha,payload=target,target_sha=target_sha)
    with ExitStack() as locks:
        dirs=M['folder_deployments'](site,locks)
        safe_site(site)
        require(M['run'](args) is not False,'Earlier transition rolled back')
        require(current(site)==identity,'Target not installed')
        M['refresh_folder_baselines'](dirs,target,target_sha,
            M['as_owner'](site/'data/private/core/site.sqlite3'))


def apply(state,c,site,a):
    o=offer_record(a['offer'])
    if 'visualizer_test' in a:
        runner=runpy.run_path(str(ROOT/'docs/tools/visualizer-test-offer.py'))
        runner['apply_reviewed'](state,c,site,a)
        return
    p=read(state/'prepared.json')
    require(p['sha256']==o['sha256'] and SHA.fullmatch(p['payload']),'Prepared package differs')
    old=trusted(state/'baseline.zip',private=True)
    target=trusted(state/'target.zip',private=True)
    require(DIGEST(trusted(state/'folder.zip',private=True))==o['sha256']
            and DIGEST(target)==p['payload'] and DIGEST(old)==a['baseline_sha256'],'Approved archive changed')
    switch(site,c['php'],c['service'],old,a['baseline_sha256'],target,p['payload'],
           tuple(a['baseline']),(o['version'],o['build']))


def receive(conn):
    conn.settimeout(4)
    line=conn.makefile('rb').readline(4097)
    require(len(line)<=4096 and line.endswith(b'\n'),'Invalid request frame')
    r=json.loads(line)
    require(isinstance(r,dict),'Invalid request')
    return r


def send(conn,value):
    raw=json.dumps(value,ensure_ascii=False).encode()+b'\n'
    require(len(raw)<=65536,'Oversized reply')
    conn.sendall(raw)


def serve(state):
    c,site=config(state)
    with socket.socket(fileno=0) as conn:
        peer=struct.unpack('3i',conn.getsockopt(socket.SOL_SOCKET,socket.SO_PEERCRED,12))
        require(peer[1]==c['uid'],'Unexpected socket peer')
        r=receive(conn)
        op=r.get('operation')
        require(op in ('status','prepare','apply') and set(r)==({'operation'} if op=='status'
                else {'operation','build','sha256'}),'Unknown operation or fields')
        with (state/'control.lock').open('a+b') as lock:
            try: fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
            except BlockingIOError:
                require(op=='status','Operation busy')
                send(conn,report(state,approval(state),site,True))
                return
            a=approval(state)
            if op=='status':
                send(conn,report(state,a,site))
                return
            require(a is not None,'No root-approved candidate')
            o=offer_record(a['offer'])
            require(type(r['build']) is int and r['build']==o['build'] and r['sha256']==o['sha256'],
                    'Stale or unapproved selection')
            require(current(site)==tuple(a['baseline']) and not pending(site),'Baseline or recovery conflict')
            p=report(state,a,site)['phase']
            require((op=='prepare' and p in ('available','failed')) or (op=='apply' and p=='prepared'),
                    'Operation out of sequence')
            set_phase(state,'preparing' if op=='prepare' else 'applying')
            # The fixed operation continues if the HTTP/FPM connection closes.
            try: send(conn,report(state,a,site,True))
            except OSError: pass
            try: conn.shutdown(socket.SHUT_RDWR)
            except OSError: pass
            try:
                if op=='prepare':
                    prepare(state,a)
                    set_phase(state,'prepared')
                else:
                    apply(state,c,site,a)
                    set_phase(state,'accepted')
            except BaseException:
                recovering=pending(site) or (op=='apply' and current(site)!=tuple(a['baseline']))
                set_phase(state,'recovery_required' if recovering else 'failed')
                raise


if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('operation',choices=['serve'])
    parser.add_argument('--state',required=True,type=Path)
    try:
        require(os.geteuid()==0,'Root operator required')
        os.umask(0o077)
        serve(parser.parse_args().state)
    except Exception as error:
        sys.exit('Candidate host refused: '+str(error))
