#!/usr/bin/env python3
"""Verify a site-bound PostgreSQL generation against an independent Ed25519 key."""
import base64
import hashlib
import json
from pathlib import Path
import runpy
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
checkpoint=runpy.run_path(str(ROOT/'tests/update-agent-package-checkpoint.py'))
D,OPEN,OP,PIN,put,journal,reject=[checkpoint[k] for k in ('D','OPEN','OP','PIN','put','journal','reject')]
scope_test=runpy.run_path(str(ROOT/'tests/postgresql-site-scope.py'))
scope_fixture=scope_test['fixture_scope']
verify_ed25519=runpy.run_path(str(ROOT/'system/cli/update-agent-contract.py'))['verify_ed25519']


def contract(root):
    key=root/'test.pem'
    subprocess.run(['openssl','genpkey','-algorithm','ED25519','-out',str(key)],check=True)
    public=subprocess.check_output(['openssl','pkey','-in',str(key),'-pubout','-outform','DER'])
    def verify(message,signature):
        verify_ed25519(message,signature,public,'openssl')
        return True
    def envelope(payload,domain):
        raw=json.dumps(payload,separators=(',',':')).encode()
        message=root/'message';message.write_bytes(domain+raw)
        signature=subprocess.check_output(['openssl','pkeyutl','-sign','-rawin','-inkey',str(key),'-in',str(message)])
        return json.dumps({'payload':base64.b64encode(raw).decode(),'signature':signature.hex()}).encode()
    names=scope_fixture();job=root/('package-job-'+OP);job.mkdir(mode=0o700)
    state={'backend':'postgresql','database':names['active'],'operation_id':OP,'offer_sha256':PIN,
           'logical_schema':70,'site_id':names['site_id'],'roles':{k:names[k] for k in ('owner','runtime')},
           'plan_sha256':'1'*64,'schema_sha256':'2'*64,'state':{'tables':{},'sequences':{}}}
    source=envelope(state,D['PG_STATE_DOMAIN'])
    target=envelope(dict(state,database=names['candidate']),D['PG_STATE_DOMAIN'])
    archive=b'opaque checkpoint for binding test'
    put(job,'before.json',source);put(job,'candidate.json',target);put(job,'before.zip',archive)
    digest=lambda b:hashlib.sha256(b).hexdigest()
    binding={'format':'skybridge.cms.native-generation-binding/3','operation_id':OP,'offer_sha256':PIN,
             'scope':names,'cluster_id':names['cluster_id'],'before_state_sha256':digest(source),
             'candidate_state_sha256':digest(target),'archive_sha256':digest(archive),'archive_bytes':len(archive),
             'source_schema':70,'target_schema':70,'source_oid':11,'candidate_oid':12}
    def bind(value,domain=D['PG_SITE_DOMAIN']):
        put(job,'generation.json',envelope(value,domain))
    bind(binding)
    record=D['checkpoint_record'](job,'postgresql',OP,PIN,70,4096,OPEN)
    j=journal('postgresql',record,70)
    def plan(enrolled=names,verifier=verify):
        return D['generation_plan'](job,j,names['cluster_id'],11,12,OPEN,verify_native=verifier,enrolled_scope=enrolled)
    actual=plan()
    assert actual['scope']==names
    j['database_generation']=actual
    put(root,'package-pending.json',json.dumps(j).encode())
    assert D['verified_generation'](job,j,OPEN,verify_native=verify,enrolled_scope=names)==actual
    # Exercise the controller's binding without opening a network connection.
    class Transport:
        _spec={'cluster_id':names['cluster_id'],'scope':dict(names)}
        def callbacks(self,verified):
            assert verified==actual
            return lambda _:None,lambda _:'0'
    host=Transport()
    context=scope_test['C']['_Connection'].transaction_context
    session=context(host,job,j,OPEN,verify)
    assert session['enrolled_scope']==names and callable(session['execute'])
    session['enrolled_scope']['connection_limit']=1
    assert host._spec['scope']==names
    host._spec['scope']=dict(names,previous='other_prior')
    reject(lambda:context(host,job,j,OPEN,verify))
    reject(lambda:plan(None));reject(lambda:plan(verifier=None))
    for k,bad in [('admin','other_admin'),('previous','cms_other_old'),('runtime','other_runtime'),
                  ('connection_limit',8),('cluster_id','987654'),('site_id','c'*32)]:
        reject(lambda:plan(dict(names,**{k:bad})))
    for k,bad in [('archive_bytes',1),('source_oid',13),('candidate_state_sha256','0'*64),('target_schema',69)]:
        bind(dict(binding,**{k:bad}));reject(plan)
    bind(binding,D['PG_BINDING_DOMAIN']);reject(plan)
    bind(binding)
    put(job,'before.zip',b'changed');reject(plan)
    print('POSTGRESQL_SIGNED_SITE_GENERATION=PASS independent key, journal replay, domain, namespace and archive')


if __name__=='__main__':
    with tempfile.TemporaryDirectory() as tmp:
        contract(Path(tmp))
