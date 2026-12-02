#!/usr/bin/env python3
"""Offline signing of privileged agent manifests and sequential key transitions."""
import argparse
import json
import os
from pathlib import Path
import runpy
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[2]
T=runpy.run_path(str(ROOT/'system/cli/update-agent-trust.py'));E=T['E'];C=T['C'];need=T['need']


def encoded(value): return json.dumps(value,ensure_ascii=False,sort_keys=True,separators=(',',':')).encode()+b'\n'


def sign(raw,private,openssl):
    p=Path(private);need(p.resolve(strict=True)==p and p.is_file() and not p.stat().st_mode&0o077 and ROOT not in p.parents,'Private signing key must be protected and outside source tree')
    with tempfile.TemporaryDirectory() as name:
        d=Path(name);(d/'message').write_bytes(raw)
        signature=subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(p),'-rawin','-in',str(d/'message')],check=True,stdout=subprocess.PIPE).stdout
        need(len(signature)==64,'Expected Ed25519 signature');return signature


def put(path,raw):
    with Path(path).open('xb') as f: f.write(raw);f.flush();os.fsync(f.fileno())
    E['fsync_dir'](Path(path).parent)


def keys(generation,release_public,agent_public,openssl):
    return T['trust_record']({'format':T['TRUST'],'generation':generation,'release':T['read_public'](release_public,openssl),'agent':T['read_public'](agent_public,openssl)})


def upgrade(args):
    trust=keys(args.generation,args.release_public,args.agent_public,args.openssl)
    raw=args.channel.read_bytes();channel=T['offer'](raw,args.channel_signature.read_bytes(),trust,args.openssl)
    need(args.bundle.stat().st_size==channel['bytes'],'Outer archive size differs from channel')
    with tempfile.TemporaryDirectory() as name:
        record=E['verified_bundle'](args.bundle,channel['sha256'],Path(name))
    need((record['build'],record['version'])==(channel['build'],channel['version']),'Release version differs from channel')
    files={n:record['files'].get('system/cli/'+n) for n in T['AGENT_FILES']}
    manifest=encoded({'format':T['UPGRADE'],'protocol':1,'generation':args.generation,'build':channel['build'],'bundle':channel['sha256'],'files':files})
    sig=sign(manifest,args.agent_private,args.openssl);T['upgrade'](manifest,sig,trust,args.openssl,channel,record['files'])
    need(args.manifest.name==f"agent-upgrade.{channel['build']}.json" and args.signature.name==args.manifest.name+'.sig','Use canonical privileged sidecar names')
    need(not args.manifest.exists() and not args.signature.exists() and not args.manifest.is_symlink() and not args.signature.is_symlink(),'Choose new signature destinations')
    need(args.channel.read_bytes()==raw and E['digest'](args.bundle)==channel['sha256'],'Release changed while signing')
    put(args.manifest,manifest);put(args.signature,sig)
    print('PASS: independently signed privileged agent manifest',args.manifest)


def rotation(args):
    current=keys(args.generation-1,args.old_release_public,args.old_agent_public,args.openssl)
    new=keys(args.generation,args.new_release_public,args.new_agent_public,args.openssl)
    record=encoded({'format':T['ROTATION'],'generation':args.generation,'previous':{'release':current['release'],'agent':current['agent']},'release':new['release'],'agent':new['agent']})
    raw=encoded({'record':record.hex(),'old_agent':sign(record,args.old_agent_private,args.openssl).hex(),'new_agent':sign(record,args.new_agent_private,args.openssl).hex(),'new_release':sign(record,args.new_release_private,args.openssl).hex()})
    need(T['rotation'](current,raw,args.openssl)==new,'Rotation failed verification')
    need(args.output.name==f'trust-rotation.{args.generation}.json','Use canonical rotation name')
    put(args.output,raw);print('PASS: cross-signed trust generation',args.generation)


if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__);subs=p.add_subparsers(dest='operation',required=True)
    commands={'upgrade':('channel','channel-signature','bundle','release-public','agent-public','agent-private','manifest','signature'),
              'rotation':('old-release-public','old-agent-public','old-agent-private','new-release-public','new-release-private','new-agent-public','new-agent-private','output')}
    for op,names in commands.items():
        sub=subs.add_parser(op);sub.add_argument('--generation',type=int,required=True);sub.add_argument('--openssl',default='/usr/bin/openssl')
        for name in names: sub.add_argument('--'+name,type=Path,required=True)
    args=p.parse_args()
    try: (upgrade if args.operation=='upgrade' else rotation)(args)
    except (ValueError,OSError,KeyError,subprocess.CalledProcessError) as error: p.exit(1,'Signing rejected: '+str(error)+'\n')
