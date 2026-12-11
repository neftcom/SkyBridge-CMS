#!/usr/bin/env python3
"""Verify a signed protocol-2 catalogue and construct a publication proposal.

Use exact Git objects and a private temporary index. Never write the live
checkout/index, advance a ref, push, sign, or enroll a service. A successful
development gate is necessary but is NOT full production qualification.
The operator independently reviews the exact catalogue and gate receipt.
"""
import argparse
from collections import Counter
import hashlib
import os
from pathlib import Path
import re
import runpy
import stat
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[2]
Q=runpy.run_path(str(Path(__file__).with_name('sign-package-catalog.py')))
B,S,M,P,C,need=[Q[k] for k in ('B','S','M','P','C','need')]
MANIFEST='docs/release-manifest.json'
CAT='downloads/package-catalog.json'
SIG=CAT+'.sig'
CHANGES={MANIFEST,CAT,SIG}
MAX_GATE=32*2**20


def git(repo,*args,raw=None,index=None):
    env=Q['git_environment']()
    if index is not None: env['GIT_INDEX_FILE']=str(index)
    return subprocess.check_output(['git','--no-replace-objects','-c','commit.gpgsign=false',
                                    '-C',str(repo),*args],input=raw,env=env,timeout=180)


def commit(repo,sha):
    need(type(sha) is str and re.fullmatch(r'[a-f0-9]{40}',sha) and
         git(repo,'rev-parse','--verify',sha+'^{commit}').decode().strip()==sha,
         'Exact immutable commit required')
    return sha


def ancestor(repo,old,new):
    need(git(repo,'merge-base',old,new).decode().strip()==old,'Required artifact/source commit is not retained')


def inventory(repo,sha):
    result={}
    for row in git(repo,'ls-tree','-rlz',sha).split(b'\0'):
        if not row: continue
        meta,name=row.split(b'\t',1);mode,kind,oid,size=meta.decode('ascii').split()
        path=name.decode('utf-8');M['member_path'](path)
        need(mode in ('100644','100755') and kind=='blob' and
             re.fullmatch(r'[a-f0-9]{40}',oid) and size.isdigit() and path not in result,
             'Unexpected Git tree member')
        result[path]=(mode,oid,int(size))
    return result


def blob(repo,sha,path,rows,limit):
    need(path in rows and rows[path][0]=='100644' and 0<rows[path][2]<=limit,
         'Required regular committed file unavailable')
    raw=git(repo,'cat-file','blob',sha+':'+path)
    need(len(raw)==rows[path][2] and
         hashlib.sha1(f'blob {len(raw)}\0'.encode()+raw).hexdigest()==rows[path][1],
         'Committed file identity differs')
    return raw


def reviewed_file(path,limit):
    p=Path(path);need(p.is_absolute() and p.resolve(strict=True)==p,'Canonical reviewed file required')
    fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
    try:
        st=os.fstat(fd)
        need(stat.S_ISREG(st.st_mode) and st.st_nlink==1 and not st.st_mode&0o022 and
             0<st.st_size<=limit,'Unprotected or oversized reviewed file')
        with os.fdopen(os.dup(fd),'rb') as f: raw=f.read(limit+1)
        stamp=B['K']['stamp']
        need(len(raw)==st.st_size and stamp(os.fstat(fd))==stamp(st) and stamp(p.lstat())==stamp(st),
             'Reviewed file changed')
        return raw
    finally:
        os.close(fd)


def compact(value):
    # Source manifest digests use ordered records, not sorted JSON keys.
    import json
    return json.dumps(value,ensure_ascii=False,separators=(',',':'),allow_nan=False).encode()


def manifest(repo,sha,rows):
    value=C['decode'](blob(repo,sha,MANIFEST,rows,4*2**20))
    need(type(value) is dict and value.get('schema')=='sps.release.manifest' and value.get('version')==1 and
         type(value.get('files')) is list,'Invalid source inventory')
    expected=[{'path':p,'bytes':r[2],'git_blob_sha1':r[1]} for p,r in sorted(rows.items()) if p!=MANIFEST]
    need(value['files']==expected and value['inventory_sha256']==M['sha'](compact(expected)),
         'Source inventory differs from exact Git tree')
    return value


def code(rows):
    return {p:r for p,r in rows.items() if p!=MANIFEST and not p.startswith('downloads/')}


def qualification(repo,source,source_rows,directory,receipt_pin):
    need(P['digest'](receipt_pin),'Independent gate receipt digest required')
    d=Path(directory);need(d.is_absolute() and d.resolve(strict=True)==d and d.is_dir() and
                          B['separate'](repo,d),'External gate evidence required')
    receipt_raw=reviewed_file(d/'receipt.json',2**20)
    need(M['sha'](receipt_raw)==receipt_pin,'Gate receipt differs from operator review')
    receipt=C['decode'](receipt_raw)
    report_raw=reviewed_file(d/'report.json',MAX_GATE);log=reviewed_file(d/'gate.log',MAX_GATE)
    version,build=C['release_identity'](blob(repo,source,'VERSION',source_rows,256))
    need(receipt.get('schema')==1 and receipt.get('source_sha')==source and
         receipt.get('version')==version and receipt.get('build')==str(build) and
         receipt.get('profile')=='development-browser' and type(receipt.get('exit')) is int and receipt['exit']==0 and
         receipt.get('gate_failed') is False and receipt.get('report_sha256')==M['sha'](report_raw) and
         receipt.get('log_sha256')==M['sha'](log) and
         log.startswith(('SOURCE_SHA='+source+'\n').encode()) and log.endswith(b'ACCEPTANCE_EXIT=0\n'),
         'Successful exact-source development gate required')
    report=C['decode'](report_raw)
    need(report.get('schema')==1 and report.get('failed') is False and
         type(report.get('results')) is list and bool(report['results']),'Failed or incomplete gate report')
    counts={};passed=set()
    for row in report['results']:
        P['shape'](row,('group','name','status'),'Invalid gate report row')
        group,name,status=row['group'],row['name'],row['status']
        need(all(type(v) is str and v for v in (group,name,status)) and
             (status=='PASS' or status=='NOT_RUN' and group in ('deployment','external')),
             'Required gate check did not pass')
        counts.setdefault(group,Counter())[status]+=1
        if status=='PASS': passed.add((group,name))
    need(dict(counts)==report['groups']==receipt['groups'] and
         all(any(g==group for g,_ in passed) for group in ('syntax','integrity','package','functional','recovery','browser','environment')) and
         {('integrity','source inventory'),('package','installation inventory'),
          ('environment','Chromium and Python Playwright'),('browser','veda-renderer-browser.py')}<=passed,
         'Missing required development/browser qualification checks')
    return {'source':source,'receipt_sha256':receipt_pin,'report_sha256':M['sha'](report_raw),
            'log_sha256':M['sha'](log),'profile':'development-browser',
            'production_qualified':False}


def prepare(repo,base,source,catalogue,signature,catalogue_pin,evidence,receipt_pin,*,openssl='/usr/bin/openssl',limits=None):
    limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    repo=Path(repo)
    need(repo.is_absolute() and repo.resolve(strict=True)==repo and
         git(repo,'rev-parse','--show-toplevel').decode().strip()==str(repo),'Canonical publication checkout required')
    commit(repo,base);commit(repo,source);ancestor(repo,source,base)
    need(git(repo,'rev-parse','--verify','refs/heads/main').decode().strip()==base,'Publication base changed')
    base_rows=inventory(repo,base);source_rows=inventory(repo,source)
    doc=manifest(repo,base,base_rows);manifest(repo,source,source_rows)
    need(code(base_rows)==code(source_rows),'Code differs from qualified source')
    for path in ('downloads/release.pub','downloads/agent.pub'):
        need(path in source_rows and source_rows[path]==base_rows.get(path),
             'Trust keys differ from qualified source; review rotation separately')
    proof=qualification(repo,source,source_rows,evidence,receipt_pin)
    for path in (catalogue,signature):
        need(B['separate'](repo,Path(path)),'Reviewed signed input must be outside checkout')
    raw=reviewed_file(catalogue,P['CATALOG_LIMIT']);sig=reviewed_file(signature,64)
    need(P['digest'](catalogue_pin) and M['sha'](raw)==catalogue_pin and len(sig)==64,
         'Signed catalogue differs from reviewed bytes')
    # Trust is selected from the exact publication base, never from input.
    release=blob(repo,base,'downloads/release.pub',base_rows,8192)
    agent=blob(repo,base,'downloads/agent.pub',base_rows,8192)
    with tempfile.TemporaryDirectory(prefix='cms-publication-review-') as name:
        work=Path(name);release_file=work/'release.pub';agent_file=work/'agent.pub'
        S['write_private'](release_file,release);S['write_private'](agent_file,agent)
        der=C['read_ed25519_public'](release_file,openssl)
        need(der!=C['read_ed25519_public'](agent_file,openssl),'Release and agent trust must differ')
        prior=None;old=set()
        need((CAT in base_rows)==(SIG in base_rows),'Incomplete prior signed catalogue')
        if CAT in base_rows:
            prior,entries=P['verify_catalog'](blob(repo,base,CAT,base_rows,P['CATALOG_LIMIT']),
                blob(repo,base,SIG,base_rows,64),der,openssl)
            old={(message,sign) for _,message,sign in entries}
        receipt,entries=P['verify_catalog'](raw,sig,der,openssl,prior)
        current={(message,sign) for _,message,sign in entries}
        need((prior is None and receipt['generation']==1 or prior is not None and
              receipt['generation']>prior['generation']) and old<current,
             'Publication must retain old signed offers and add new offers')
        checked=[]
        for i,(offer,message,sign) in enumerate(entries):
            artifact=offer['artifact'];rev=commit(repo,artifact['revision'])
            ancestor(repo,rev,base)
            path='downloads/'+artifact['file']
            pinned=git(repo,'ls-tree','-rlz',rev,'--',path)
            meta,sep,name=pinned.partition(b'\t')
            expected=base_rows.get(path)
            need(expected is not None and expected[0]=='100644' and sep==b'\t' and
                 name==path.encode()+b'\0' and meta.decode('ascii').split()==['100644','blob',expected[1],str(expected[2])],
                 'Reviewed artifact must remain unchanged in publication base')
            folder=work/str(i);folder.mkdir(mode=0o700)
            archive=Q['artifact'](repo,offer,folder,limits)
            checked.append({'offer_sha256':M['sha'](message),'artifact':artifact,
                            'new':(message,sign) not in old,'staging':archive})
        updates={CAT:raw,SIG:sig}
        rows=dict(base_rows)
        for path,data in updates.items():
            oid=git(repo,'hash-object','-w','--stdin',raw=data).decode().strip()
            rows[path]=('100644',oid,len(data))
        doc['files']=[{'path':p,'bytes':r[2],'git_blob_sha1':r[1]} for p,r in sorted(rows.items()) if p!=MANIFEST]
        doc['inventory_sha256']=M['sha'](compact(doc['files']))
        doc['local_candidate']='Protocol 2 catalogue publication proposal; development-browser evidence verified; separate production approval required.'
        import json
        updates[MANIFEST]=json.dumps(doc,ensure_ascii=False,indent=2).encode()+b'\n'
        rows[MANIFEST]=('100644',git(repo,'hash-object','-w','--stdin',raw=updates[MANIFEST]).decode().strip(),len(updates[MANIFEST]))
        index=work/'index';git(repo,'read-tree',base,index=index)
        for path in sorted(updates):
            git(repo,'update-index','--add','--cacheinfo','100644,'+rows[path][1]+','+path,index=index)
        tree=git(repo,'write-tree',index=index).decode().strip()
        proposal=git(repo,'commit-tree',tree,'-p',base,'-m',
            'Propose protocol 2 catalogue generation '+str(receipt['generation'])+' for operator review').decode().strip()
        commit(repo,proposal);observed=inventory(repo,proposal)
        need(observed==rows and manifest(repo,proposal,observed)==doc and
             set(p for p in set(base_rows)|set(observed) if base_rows.get(p)!=observed.get(p))==CHANGES and
             git(repo,'rev-parse','--verify','refs/heads/main').decode().strip()==base,
             'Proposed publication tree or expected main differs')
        return {'format':1,'state':'CATALOGUE_PUBLICATION_PROPOSAL_NOT_ACTIVATED','base':base,
                'proposal':proposal,'catalogue':receipt,'qualification':proof,'offers':checked,
                'ref_changed':False,'publication_authorized':False}


if __name__=='__main__':
    os.umask(0o077)
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repository',type=Path,required=True);p.add_argument('--base',required=True)
    p.add_argument('--source',required=True);p.add_argument('--catalogue',type=Path,required=True)
    p.add_argument('--signature',type=Path,required=True);p.add_argument('--catalogue-sha256',required=True)
    p.add_argument('--evidence',type=Path,required=True);p.add_argument('--receipt-sha256',required=True)
    p.add_argument('--openssl',default='/usr/bin/openssl')
    args=p.parse_args()
    import json
    result=prepare(args.repository,args.base,args.source,args.catalogue,args.signature,args.catalogue_sha256,
                   args.evidence,args.receipt_sha256,openssl=args.openssl)
    print(json.dumps(result,ensure_ascii=False,indent=2))
