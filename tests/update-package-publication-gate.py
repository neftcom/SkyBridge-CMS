#!/usr/bin/env python3
"""Publication proposal contracts; synthetic evidence, no production authority."""
from copy import deepcopy
import hashlib
import json
import os
from pathlib import Path
import runpy
import shutil
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
G=runpy.run_path(str(ROOT/'docs/tools/prepare-package-publication.py'))
Q,B,M,P,C=[G[k] for k in ('Q','B','M','P','C')]
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
openssl=str(Path(shutil.which('openssl')).resolve(strict=True))
n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,KeyError,TypeError,subprocess.CalledProcessError):
        n+=1
    else: raise AssertionError('Invalid publication proposal accepted')


def put(root,name,raw):
    p=root/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
    return p


def wire(value):
    return json.dumps(value,ensure_ascii=False,separators=(',',':')).encode()


def git(repo,*args):
    return subprocess.check_output(['git','-C',str(repo),*args],stderr=subprocess.PIPE,timeout=60)


def head(repo):
    return git(repo,'rev-parse','refs/heads/main').decode().strip()


def inventory(repo):
    records=[]
    for p in sorted(repo.rglob('*')):
        if not p.is_file(): continue
        name=p.relative_to(repo).as_posix()
        if name.startswith('.git/') or name==G['MANIFEST']: continue
        raw=p.read_bytes()
        records.append({'path':name,'bytes':len(raw),
            'git_blob_sha1':hashlib.sha1(f'blob {len(raw)}\0'.encode()+raw).hexdigest()})
    return {'schema':'sps.release.manifest','version':1,'release':'fixture',
            'local_candidate':'fixture','inventory_sha256':M['sha'](wire(records)),'files':records}


def save(repo,message):
    put(repo,G['MANIFEST'],wire(inventory(repo)))
    git(repo,'add','-A');git(repo,'commit','-qm',message)
    return head(repo)


def evidence(top,sha,*,bad=None):
    rows=[{'group':g,'name':name,'status':'PASS'} for g,name in (
        ('syntax','fixture.php'),('integrity','source inventory'),
        ('package','installation inventory'),('functional','fixture'),
        ('recovery','fixture'),('browser','veda-renderer-browser.py'),
        ('environment','Chromium and Python Playwright'))]
    rows.append({'group':'external','name':'external acceptance','status':'NOT_RUN'})
    if bad=='failed': rows[4]['status']='FAIL'
    if bad=='no-browser': rows[5]['status']='NOT_RUN'
    groups={}
    for row in rows:
        counts=groups.setdefault(row['group'],{})
        counts[row['status']]=counts.get(row['status'],0)+1
    failed=bad=='failed'
    log=('SOURCE_SHA='+sha+'\nACCEPTANCE_EXIT='+('1' if failed else '0')+'\n').encode()
    report=wire({'schema':1,'failed':failed,'groups':groups,'results':rows})
    receipt=wire({'schema':1,'source_sha':sha,'version':'0.2a.3-dev',
        'build':'20261210050','profile':'development-browser','exit':int(failed),
        'gate_failed':failed,'groups':groups,'report_sha256':M['sha'](report),
        'log_sha256':M['sha'](log)})
    folder=top/('gate-'+(bad or 'pass'));folder.mkdir(mode=0o700)
    for name,raw in (('receipt.json',receipt),('report.json',report),('gate.log',log)):
        put(folder,name,raw)
    return folder,M['sha'](receipt)


def fixture_offer(top,repo,ident,build):
    theme={'templates/'+ident+'/template.json':M['canonical']({'schema':'sps.theme','version':'1.0.0'}),
           'templates/'+ident+'/style.css':b'body{}'}
    raw,archive=F['pack']('template',ident,theme,[(None,{})],'1.0.0',build,None)
    offer=P['parse_offer'](raw);offer['artifact']['revision']=B['DRAFT_REVISION']
    put(repo,'downloads/'+offer['artifact']['file'],archive)
    return put(top,ident+'-draft.json',M['canonical'](offer)),offer


def main():
    os.umask(0o077)
    with tempfile.TemporaryDirectory(prefix='cms-publication-gate-') as name:
        top=Path(name);repo=top/'repo';repo.mkdir(mode=0o700)
        git(repo,'init','-q','-b','main')
        git(repo,'config','user.name','CMS test');git(repo,'config','user.email','fixture@example.test')
        key=top/'release.key';public=top/'release.pub';agent=top/'agent.key';agent_public=top/'agent.pub'
        for private,pub in ((key,public),(agent,agent_public)):
            subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(private)],check=True)
            private.chmod(0o600)
            subprocess.run([openssl,'pkey','-in',str(private),'-pubout','-out',str(pub)],check=True)
        for path,raw in (('VERSION',b'0.2a.3-dev\n20261210050\n'),
                         ('index.php',b'fixture reviewed code'),
                         ('downloads/release.pub',public.read_bytes()),
                         ('downloads/agent.pub',agent_public.read_bytes()),
                         ('downloads/channel.json',b'legacy channel unchanged'),
                         ('downloads/channel.json.sig',b'legacy signature unchanged')):
            put(repo,path,raw)
        source=save(repo,'Fixture source')
        good,receipt_pin=evidence(top,source)
        failed,failed_pin=evidence(top,source,bad='failed')
        skipped,skipped_pin=evidence(top,source,bad='no-browser')
        draft1,offer1=fixture_offer(top,repo,'fixture-one',20261210001)
        base=save(repo,'Immutable first archive')
        def sign(revision,drafts,generation,out,previous=None):
            output=top/out
            Q['catalog'](repo,revision,drafts,generation,key,public,output,
                         previous=previous,openssl=openssl)
            return output
        first=sign(base,[draft1],1,'signed-one')
        def prepare(output,*,at=None,src=source,gate=good,pin=receipt_pin,cat_pin=None):
            catalogue=output/'package-catalog.json';signature=output/'package-catalog.json.sig'
            return G['prepare'](repo,at or head(repo),src,catalogue,signature,
                 M['sha'](catalogue.read_bytes()) if cat_pin is None else cat_pin,gate,pin,openssl=openssl)
        reject(lambda:prepare(first,gate=failed,pin=failed_pin))
        reject(lambda:prepare(first,gate=skipped,pin=skipped_pin))
        reject(lambda:prepare(first,pin='0'*64))
        reject(lambda:prepare(first,cat_pin='0'*64))
        reject(lambda:prepare(first,at=source))
        status=git(repo,'status','--porcelain');index=git(repo,'write-tree')
        proposal=prepare(first)
        ck(proposal['base']==base and not proposal['publication_authorized'] and not proposal['ref_changed'])
        ck(proposal['qualification']['production_qualified'] is False)
        ck(head(repo)==base and git(repo,'status','--porcelain')==status and git(repo,'write-tree')==index)
        ck(set(git(repo,'diff','--name-only',base,proposal['proposal']).decode().splitlines())==G['CHANGES'])
        ck(git(repo,'show',proposal['proposal']+':'+G['CAT'])==(first/'package-catalog.json').read_bytes())
        ck(git(repo,'show',proposal['proposal']+':downloads/channel.json')==b'legacy channel unchanged')
        # Activate ONLY the disposable fixture's reviewed proposal so the
        # next test can exercise retention of a previously signed generation.
        git(repo,'reset','--hard',proposal['proposal'])
        reject(lambda:prepare(first))
        draft2,offer2=fixture_offer(top,repo,'fixture-two',20261210002)
        base2=save(repo,'Immutable second archive')
        previous=[first/'package-catalog.json',first/'package-catalog.json.sig']
        second=sign(base2,[draft2],2,'signed-two',previous=previous)
        proposed2=prepare(second)
        ck(len(proposed2['offers'])==2 and sum(x['new'] for x in proposed2['offers'])==1)
        ck(head(repo)==base2 and not git(repo,'status','--porcelain'))
        # A correctly signed newer catalogue still cannot discard old offers.
        drop=top/'dropped';drop.mkdir(mode=0o700)
        raw2=(second/'package-catalog.json').read_bytes();parsed=C['decode'](raw2)
        parsed['offers']=parsed['offers'][1:]
        raw=M['canonical'](parsed);der=C['read_ed25519_public'](public,openssl)
        put(drop,'package-catalog.json',raw)
        put(drop,'package-catalog.json.sig',Q['sign'](raw,key,der,openssl,drop))
        reject(lambda:prepare(drop))
        # Unchanged signed bytes must not publish after code drift.
        put(repo,'index.php',b'unqualified source changed');save(repo,'Changed source')
        reject(lambda:prepare(second))
        git(repo,'reset','--hard',base2)
        # Nor after archive removal, even though its old commit still exists.
        (repo/'downloads'/offer1['artifact']['file']).unlink()
        save(repo,'Removed retained artifact')
        reject(lambda:prepare(second))
        git(repo,'reset','--hard',base2)
        put(repo,'downloads/release.pub',agent_public.read_bytes());save(repo,'Changed release trust')
        reject(lambda:prepare(second))
        git(repo,'reset','--hard',base2)
        # A changed working tree/index must not leak into a proposal built
        # from exact objects and the private index.
        put(repo,'index.php',b'local uncommitted code');git(repo,'add','index.php')
        index=git(repo,'write-tree');status=git(repo,'status','--porcelain')
        proposed2=prepare(second)
        ck(head(repo)==base2 and git(repo,'write-tree')==index and git(repo,'status','--porcelain')==status)
        ck(git(repo,'show',proposed2['proposal']+':index.php')==b'fixture reviewed code')
        ck((repo/'index.php').read_bytes()==b'local uncommitted code')
    print(f'PACKAGE_PUBLICATION_GATE=PASS checks={n}; fixture evidence and disposable keys only',flush=True)


if __name__=='__main__': main()
