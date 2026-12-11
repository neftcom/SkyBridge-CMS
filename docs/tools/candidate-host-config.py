#!/usr/bin/env python3
"""Configure or approve the exact root-owned development candidate service."""
import argparse
import fcntl
import grp
import json
import os
from pathlib import Path
import pwd
import runpy
import subprocess
import sys
import tempfile

ROOT=Path(__file__).resolve().parents[2]
G=runpy.run_path(str(ROOT/'docs/tools/candidate-host.py'))
require=G['require'];trusted=G['trusted'];save=G['save'];read=G['read']
key=G['key'];state_path=G['state_path'];current=G['current'];DIGEST=G['DIGEST']


def configure(args):
    site=G['safe_site'](args.site)
    require(args.no_external_writers and G['UNIT'].fullmatch(args.service)
            and G['PATH'].fullmatch(args.php) and G['PATH'].fullmatch(str(ROOT)),
            'Dedicated reviewed deployment required')
    trusted(Path(args.php));trusted(ROOT,True)
    user=pwd.getpwnam(args.web_user)
    group=grp.getgrnam(args.web_group)
    require(user.pw_uid>0 and group.gr_gid>0 and (user.pw_gid==group.gr_gid or args.web_user in group.gr_mem),
            'Web account/group mismatch')
    require((site/'data/private/core/site.sqlite3').stat().st_uid==user.pw_uid,'Database owner differs')
    subprocess.run(['/usr/bin/systemctl','is-active',args.service],check=True)
    state=state_path(site)
    state.parent.mkdir(mode=0o700,exist_ok=True)
    trusted(state.parent,True,True)
    state.mkdir(mode=0o700,exist_ok=True)
    trusted(state,True,True)
    with (state/'control.lock').open('a+b') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        value={'site':str(site),'php':args.php,'service':args.service,'uid':user.pw_uid,'no_external_writers':True}
        if (state/'config.json').exists():
            require(read(state/'config.json')==value,'Existing gate configuration differs')
        else:
            save(state/'config.json',value)
        unit='skybridge-cms-candidate-'+key(site)
        sock='/run/skybridge-cms-candidates/'+key(site)+'/candidate.sock'
        units={
            unit+'.socket':'[Unit]\nDescription=Reviewed CMS development candidate socket\n[Socket]\nListenStream='+sock+
                '\nAccept=yes\nSocketUser=root\nSocketGroup='+args.web_group+'\nSocketMode=0660\nDirectoryMode=0755\nMaxConnections=8\nRemoveOnStop=yes\n[Install]\nWantedBy=sockets.target\n',
            unit+'@.service':'[Unit]\nDescription=Reviewed CMS development candidate operation\n[Service]\nType=exec\nUser=root\nUMask=0077\nStandardInput=socket\nStandardOutput=journal\nStandardError=journal\nExecStart=/usr/bin/python3 -I -B '+str(ROOT/'docs/tools/candidate-host.py')+' serve --state '+str(state)+'\n'}
        for name,content in units.items():
            dest=Path('/etc/systemd/system')/name
            if os.path.lexists(dest):
                trusted(dest)
                require(dest.read_text()==content,'Existing unit differs; operator review required')
            else:
                with dest.open('x') as out: out.write(content)
                dest.chmod(0o644)
    subprocess.run(['/usr/bin/systemctl','daemon-reload'],check=True)
    subprocess.run(['/usr/bin/systemctl','enable','--now',unit+'.socket'],check=True)
    print('CANDIDATE_HOST_READY',unit+'.socket')


def approve(args):
    state=state_path(args.site)
    _,site=G['config'](state)
    require(G['SHA'].fullmatch(args.sha256) and G['SHA'].fullmatch(args.baseline_sha256)
            and G['REV'].fullmatch(args.revision),'Exact independently reviewed pins required')
    o=G['offer_record'](json.loads(args.offer.read_bytes()))
    require(o['sha256']==args.sha256,'Offer differs from independent pin')
    with (state/'control.lock').open('a+b') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        require(not G['pending'](site),'Operator recovery required')
        with tempfile.TemporaryDirectory(dir=state,prefix='approve-') as name:
            path=Path(name)/'baseline.zip'
            baseline=G['extract_folder'](args.baseline_folder,args.baseline_sha256,path)
            require(current(site)==baseline and G['IDENTITY']['build_key'](baseline[1])<
                    G['IDENTITY']['build_key'](o['build']),'Exact earlier installed baseline required')
            (state/'approval.json').unlink(missing_ok=True)
            G['M']['sync_dir'](state)
            for n in ('prepared.json','target.zip','folder.zip'):
                (state/n).unlink(missing_ok=True)
            path.replace(state/'baseline.zip')
            save(state/'approval.json',{'offer':o,'revision':args.revision,'baseline':list(baseline),
                                        'baseline_sha256':DIGEST(state/'baseline.zip')})
            G['set_phase'](state,'available')
    print('CANDIDATE_APPROVED',o['build'])


def local(args):
    site=G['safe_site'](args.site)
    require(args.no_external_writers and G['UNIT'].fullmatch(args.service)
            and G['PATH'].fullmatch(args.php),'Dedicated reviewed deployment required')
    trusted(Path(args.php))
    require(not G['pending'](site),'Recover pending deployment before applying')
    with tempfile.TemporaryDirectory(prefix='cms-reviewed-local-') as name:
        work=Path(name);old=work/'old.zip';target=work/'new.zip'
        contract=None
        if args.installed_schema_contract:
            contract=trusted(site/'system/core/schema-contract.json').read_bytes()
            owner=G['M']['as_owner'](site/'data/private/core/site.sqlite3')
            require(G['M']['check_plan'](args.php,site,owner)==json.loads(contract)['target'],
                    'Installed database is not at the target schema')
        baseline=G['extract_folder'](args.baseline_folder,args.baseline_sha256,old,installed_contract=contract)
        identity=G['extract_folder'](args.target_folder,args.sha256,target,installed_contract=contract)
        require(G['IDENTITY']['build_key'](baseline[1])<G['IDENTITY']['build_key'](identity[1]),
                'Target must be newer')
        G['switch'](site,args.php,args.service,old,DIGEST(old),target,DIGEST(target),baseline,identity)
    print('COMBINED_CODE_UPDATE=PASS',identity[1])


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    sub=parser.add_subparsers(dest='operation',required=True)
    for name in ('configure','approve','local'):
        p=sub.add_parser(name);p.add_argument('--site',type=Path,required=True)
        if name in ('configure','local'):
            p.add_argument('--php',required=True);p.add_argument('--service',required=True)
            p.add_argument('--no-external-writers',action='store_true')
        if name=='configure':
            p.add_argument('--web-user',required=True);p.add_argument('--web-group',required=True)
        else:
            p.add_argument('--sha256',required=True)
            p.add_argument('--baseline-folder',type=Path,required=True)
            p.add_argument('--baseline-sha256',required=True)
            if name=='approve':
                p.add_argument('--offer',type=Path,required=True);p.add_argument('--revision',required=True)
            else:
                p.add_argument('--target-folder',type=Path,required=True)
                p.add_argument('--installed-schema-contract',action='store_true')
    args=parser.parse_args()
    require(os.geteuid()==0,'Root operator required')
    os.umask(0o077)
    {'configure':configure,'approve':approve,'local':local}[args.operation](args)


if __name__=='__main__':
    try: main()
    except Exception as error: sys.exit('Candidate operator refused: '+str(error))
