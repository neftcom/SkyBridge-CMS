#!/usr/bin/env python3
"""Root-owned trust state. Release and privileged-agent signing are separate purposes."""
import hashlib
import json
from pathlib import Path
import re
import runpy
import subprocess
import tempfile

HERE=Path(__file__).resolve().parent
C=runpy.run_path(str(HERE/'update-agent-contract.py'))
E=runpy.run_path(str(HERE/'update-agent-executor.py'))
need=E['need'];atomic=E['atomic']
AGENT_FILES=('update-agent.py','update-agent-contract.py','update-agent-executor.py','update-agent-db.php','update-agent-trust.py')
TRUST='skybridge.cms.trust/1'
ROTATION='skybridge.cms.key-rotation/1'
UPGRADE='skybridge.cms.agent-upgrade/1'
SIG=re.compile(r'[a-f0-9]{128}\Z')
DER=re.compile(r'[a-f0-9]{88}\Z')


def key(value):
    need(isinstance(value,str) and DER.fullmatch(value),'Invalid Ed25519 key encoding')
    raw=bytes.fromhex(value);need(raw.startswith(C['ED25519_SPKI']),'Not an Ed25519 SPKI key')
    return raw


def read_public(path,openssl):
    der=subprocess.run([openssl,'pkey','-pubin','-in',str(path),'-outform','DER'],check=True,stdout=subprocess.PIPE,stderr=subprocess.PIPE).stdout
    key(der.hex());return der.hex()


def public_der(path,openssl):
    C['trusted_root'](Path(path))
    return read_public(path,openssl)


def verify(raw,signature,public,openssl):
    need(isinstance(signature,bytes) and len(signature)==64,'Invalid signature size')
    with tempfile.TemporaryDirectory(prefix='cms-trust-') as name:
        d=Path(name);(d/'key').write_bytes(key(public));(d/'message').write_bytes(raw);(d/'sig').write_bytes(signature)
        result=subprocess.run([openssl,'pkeyutl','-verify','-pubin','-keyform','DER','-inkey',str(d/'key'),'-rawin','-in',str(d/'message'),'-sigfile',str(d/'sig')],stdout=subprocess.PIPE,stderr=subprocess.PIPE)
        need(result.returncode==0,'Signature verification failed')


def trust_record(value):
    need(isinstance(value,dict) and set(value)=={'format','generation','release','agent'} and value['format']==TRUST and type(value['generation']) is int and value['generation']>=0,'Invalid trust state')
    key(value['release']);key(value['agent']);need(value['release']!=value['agent'],'Release and agent keys must be distinct')
    return value


def enroll(state,release_public,agent_public,openssl):
    path=Path(state)/'trust.json';need(not path.exists() and not path.is_symlink(),'Trust already enrolled')
    record=trust_record({'format':TRUST,'generation':0,'release':public_der(release_public,openssl),'agent':public_der(agent_public,openssl)})
    atomic(path,record);return record


def load(state):
    path=Path(state)/'trust.json';C['trusted_root'](path,private=True)
    return trust_record(C['decode'](path.read_bytes()))


def rotation(current,raw,openssl):
    """The old privileged key authorizes both successors; both new keys prove possession."""
    current=trust_record(current);wrapper=C['decode'](raw)
    need(isinstance(wrapper,dict) and set(wrapper)=={'record','old_agent','new_agent','new_release'},'Invalid rotation envelope')
    need(isinstance(wrapper['record'],str) and re.fullmatch(r'(?:[a-f0-9]{2})+',wrapper['record']),'Invalid rotation bytes')
    for name in ('old_agent','new_agent','new_release'):
        need(isinstance(wrapper[name],str) and SIG.fullmatch(wrapper[name]),'Invalid rotation signature')
    message=bytes.fromhex(wrapper['record']);record=C['decode'](message)
    need(isinstance(record,dict) and set(record)=={'format','generation','previous','release','agent'} and record['format']==ROTATION and type(record['generation']) is int and record['generation']==current['generation']+1,'Non-sequential trust generation')
    need(record['previous']=={'release':current['release'],'agent':current['agent']},'Rotation does not start at current trust')
    next_record=trust_record({'format':TRUST,'generation':record['generation'],'release':record['release'],'agent':record['agent']})
    need((next_record['release'],next_record['agent'])!=(current['release'],current['agent']),'Empty key rotation')
    # Do not let either previous key silently switch signing purpose.
    need(next_record['release']!=current['agent'] and next_record['agent']!=current['release'],'Key purpose swap')
    for label,public in (('old_agent',current['agent']),('new_agent',next_record['agent']),('new_release',next_record['release'])):
        verify(message,bytes.fromhex(wrapper[label]),public,openssl)
    return next_record


def refresh(state,openssl,fetch_optional):
    """Fetch only the next generation; a real 404 terminates the chain. All other failures propagate."""
    current=load(state)
    while True:
        raw=fetch_optional(f"trust-rotation.{current['generation']+1}.json")
        if raw is None: return current
        current=rotation(current,raw,openssl);atomic(Path(state)/'trust.json',current)


def offer(raw,signature,trust,openssl):
    verify(raw,signature,trust_record(trust)['release'],openssl)
    return C['parse_channel'](raw)


def upgrade(raw,signature,trust,openssl,channel,files):
    trust=trust_record(trust);verify(raw,signature,trust['agent'],openssl);m=C['decode'](raw)
    need(isinstance(m,dict) and set(m)=={'format','protocol','generation','build','bundle','files'} and m['format']==UPGRADE and type(m['protocol']) is int and m['protocol']==1,'Unsupported privileged update protocol')
    need(type(m['generation']) is int and m['generation']==trust['generation'] and type(m['build']) is int and m['build']==channel['build'] and m['bundle']==channel['sha256'],'Privileged update is not bound to this release and trust generation')
    expected={name:files.get('system/cli/'+name) for name in AGENT_FILES}
    need(all(isinstance(h,str) and E['HEX'].fullmatch(h) for h in expected.values()) and m['files']==expected,'Privileged component inventory mismatch')
    return m
