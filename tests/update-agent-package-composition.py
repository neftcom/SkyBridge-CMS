#!/usr/bin/env python3
"""Signed template/block preparation; actual native review on disposable code."""
import io
import json
import os
from pathlib import Path
import runpy
import shutil
import sqlite3
import stat
import subprocess
import sys
import tempfile

ROOT=Path(__file__).resolve().parents[1]
A=runpy.run_path(str(ROOT/'system/cli/update-agent-package-composition.py'))
R,K,S,M,P,C=[A[n] for n in ('R','K','S','M','P','C')]
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
THEME='templates/base-minimal/'
BLOCK='system/core/service-blocks/geometry/'
n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,KeyError,TypeError):
        n+=1
    else: raise AssertionError('Invalid composition transition accepted')


def put(root,name,raw):
    p=root/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)


def files(root):
    return {p.relative_to(root).as_posix():p.read_bytes() for p in root.rglob('*') if p.is_file()}


class Fixture:
    def __init__(self,top,core,independent):
        self.top=top;self.root=top/'private';self.root.mkdir(mode=0o700)
        self.site=top/'site';self.site.mkdir()
        self.role={'uid':os.geteuid(),'gid':self.site.stat().st_gid}
        self.core=F['receipt']('0.2a.3-dev',20261209023,core,F['schema_of'](core))
        for p,b in {**core,**independent}.items(): put(self.site,p,b)
        self.independent=independent
        self.openssl=shutil.which('openssl')
        if not self.openssl: raise SystemExit('BLOCKED: openssl is required')
        self.key=top/'key';pub=top/'public'
        subprocess.run([self.openssl,'genpkey','-algorithm','ED25519','-out',str(self.key)],check=True)
        self.key.chmod(0o600)
        subprocess.run([self.openssl,'pkey','-in',str(self.key),'-pubout','-out',str(pub)],check=True)
        self.der=C['read_ed25519_public'](pub,self.openssl)

    def stage(self,family,ident,target,sources,version,requires=None,effect='files-only'):
        raw,archive=F['pack'](family,ident,target,sources,version,20261210001,None,effect,
                              'any' if effect=='files-only' else 'sqlite')
        if requires is not None:
            offer=P['parse_offer'](raw);offer['requires']=requires;raw=M['canonical'](offer)
        msg=self.top/'message';sig=self.top/'signature';msg.write_bytes(raw)
        subprocess.run([self.openssl,'pkeyutl','-sign','-inkey',str(self.key),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
        return S['prepare'](raw,sig.read_bytes(),self.der,self.openssl,self.root,self.site,
                            open_stream=lambda url:io.BytesIO(archive))[0]

    def prepare(self,stage,source,backend='sqlite',components=None,rows=None,core=None):
        return A['prepare_composition'](self.root,stage.name,self.site,self.role,source,core or self.core,backend,
            components or {},F['rows'](self.independent) if rows is None else rows,self.der,self.openssl)

    def bad(self,stage,source,**kw):
        previous=set(self.root.iterdir());live=files(self.site)
        reject(lambda:self.prepare(stage,source,**kw))
        ck(set(self.root.iterdir())==previous and files(self.site)==live)


def observations(e):
    return {'family':e['family'],'id':e['id'],'version':e['target']['version'],'api':e['target']['api'],
            'files':e['target_files'],'setup_declared':e['setup_declared'],'state':'REVIEWED_NOT_ACTIVATED'}


def verify(work,e,target,retained):
    ck(files(work/'target')==target)
    trial=files(work/'candidate')
    ck(all(trial[p]==v for p,v in {**target,**retained}.items()))
    ck(not any(p.startswith('data/') for p in trial))
    ck(not e['setup_applied'] and not e['activation_requested'] and not e['apply_authorized'])
    ck(A['check_native_review'](e,observations(e))['state']=='COMPOSITION_NATIVE_REVIEW_MATCHED')
    for key,value in (('files',{}),('state','ACTIVATED'),('api',2),('setup_declared',not e['setup_declared'])):
        r=observations(e);r[key]=value
        reject(lambda r=r:A['check_native_review'](e,r))


def contracts():
    with tempfile.TemporaryDirectory(prefix='cms-composition-package-') as name:
        theme_catalog={'base-minimal':'Minimal','other':'Other'}
        spec={'api':1,'version':'1.0.0','operations':{'angle':{'version':1}},'dependencies':{},
              'sources':['extra.php'],'assets':['data.json']}
        block_catalog={'format':2,'selected':['geometry'],'blocks':{'geometry':spec}}
        core=dict(F['OLD_FILES'],**{'templates/themes.json':M['canonical'](theme_catalog),
            'system/core/service-blocks.json':M['canonical'](block_catalog)})
        old={THEME+'template.json':M['canonical']({'schema':'sps.theme','version':'1.0.0','files':{}}),
             THEME+'style.css':b'old',THEME+'obsolete.js':b'old'}
        target={THEME+'template.json':M['canonical']({'schema':'sps.theme','version':'1.1.0','files':{},
                'setup':{'format':2,'modules':{'fixture':{'activate':True}}}}),THEME+'style.css':b'new'}
        block={BLOCK+n:b'<?php /* fixture */' if n.endswith('.php') else b'{}'
               for n in ('service.php','api.php','extra.php','data.json')}
        next_block=dict(block,**{BLOCK+'extra.php':b'<?php /* repaired */'})
        retained={THEME+'modules/fixture/block.php':b'module fragment',
                  'modules/fixture/module.json':b'fixture', 'vendor/fixture/library/file':b'vendor',
                  'templates/other/template.json':b'other'}
        f=Fixture(Path(name),core,{**retained,**old,**block})
        put(f.site,'data/private/core/site.sqlite3',b'live database untouched')
        live=files(f.site)
        source=F['receipt']('1.0.0',20261209023,old)
        stage=f.stage('template','base-minimal',target,[(source,old)],'1.1.0')
        for backend in ('sqlite','postgresql'):
            w,e=f.prepare(stage,source,backend)
            verify(w,e,target,{**retained,**block,**core})
            ck(e['backend']==backend and e['setup_declared'] and not (w/'candidate'/THEME/'obsolete.js').exists())
            ck(files(f.site)==live)
            dw,de=F['dispatch'](f.root,stage,f.site,f.role,f.core,backend,
                {('template','base-minimal'):source},F['rows'](f.independent),f.der,f.openssl)
            ck(de['family']=='template' and de['backend']==backend and not de['native']['setup_applied'])
            verify(dw,de['native'],target,{**retained,**block,**core})
            ck(files(f.site)==live)
        f.bad(stage,source,backend='bad')
        f.bad(stage,source,core=dict(f.core,inventory_sha256='0'*64))
        f.bad(stage,source,rows=F['rows']({p:r for p,r in f.independent.items() if p!=THEME+'modules/fixture/block.php'}))
        (f.site/THEME/'style.css').write_bytes(b'tamper');f.bad(stage,source)
        (f.site/THEME/'style.css').write_bytes(old[THEME+'style.css'])
        empty=f.site/THEME/'empty';empty.mkdir();f.bad(stage,source);empty.rmdir()
        bad_theme={p.replace(THEME,'templates/missing/'):b for p,b in target.items()}
        f.bad(f.stage('template','missing',bad_theme,[(None,{})],'1.1.0'),None)
        # Exact registered block release; a new release must update its
        # independently pinned core catalogue, not lie about the version.
        bsource=F['receipt']('1.0.0',20261209023,block)
        p=f.stage('block','geometry',next_block,[(bsource,block)],'1.0.0')
        w,e=f.prepare(p,bsource)
        verify(w,e,next_block,{**retained,**old,**core});ck(not e['setup_declared'])
        ck(e['contract']['deployed'])
        dw,de=F['dispatch'](f.root,p,f.site,f.role,f.core,'postgresql',
            {('block','geometry'):bsource},F['rows'](f.independent),f.der,f.openssl)
        ck(de['family']=='block' and de['backend']=='postgresql')
        verify(dw,de['native'],next_block,{**retained,**old,**core})
        f.bad(f.stage('block','geometry',next_block,[(bsource,block)],'1.1.0'),bsource)
        upgrade={**next_block,BLOCK+'block.json':M['canonical'](dict(spec,format=1,id='geometry',version='1.1.0'))}
        w,e=f.prepare(f.stage('block','geometry',upgrade,[(bsource,block)],'1.1.0'),bsource)
        verify(w,e,upgrade,{**retained,**old,**core})
        prefix='system/core/service-blocks/independent-fixture/'
        package={k.replace(BLOCK,prefix):v for k,v in block.items()}
        descriptor=dict(spec,format=1,id='independent-fixture')
        package[prefix+'block.json']=M['canonical'](descriptor)
        fresh=f.stage('block','independent-fixture',package,[(None,{})],'1.0.0')
        w,e=f.prepare(fresh,None)
        verify(w,e,package,{**retained,**old,**block,**core})
        ck(e['contract']['deployed'])
        for key,value in [('id','geometry'),('version','1.0.1'),('sources',[])]:
            bad=dict(package)
            bad[prefix+'block.json']=M['canonical'](dict(descriptor,**{key:value}))
            f.bad(f.stage('block','independent-fixture',bad,[(None,{})],'1.0.0'),None)
        del package[prefix+'block.json']
        f.bad(f.stage('block','independent-fixture',package,[(None,{})],'1.0.0'),None)
        extra=dict(next_block,**{BLOCK+'unknown.php':b'<?php'});f.bad(f.stage('block','geometry',extra,[(bsource,block)],'1.0.0'),bsource)
        missing={p:b for p,b in next_block.items() if p!=BLOCK+'api.php'}
        f.bad(f.stage('block','geometry',missing,[(bsource,block)],'1.0.0'),bsource)
        f.bad(f.stage('block','geometry',next_block,[(bsource,block)],'1.0.0',effect='configuration'),bsource)
        ck(files(f.site)==live)
    print(f'PASS: {n} signed template/block, exact catalogue, independent fragment preservation and backend assertions.')


def native():
    if os.geteuid()==0: raise SystemExit('Non-root disposable native composition fixture required')
    role={'uid':os.geteuid(),'gid':ROOT.stat().st_gid}
    core={p:(ROOT/p).read_bytes() for p in K['core_paths'](ROOT,role)}
    core['VERSION']=b'0.2a.3-dev\n20261209023\n'
    independent={p:(ROOT/p).read_bytes() for p in R['independent_paths'](ROOT,role)}
    with tempfile.TemporaryDirectory(prefix='cms-native-composition-') as name:
        f=Fixture(Path(name),core,independent)
        Q=runpy.run_path(str(ROOT/'system/cli/update-agent-package-composition-rehearsal.py'))
        snap=f.root/('snapshot-'+'b'*32+'.sqlite3')
        db=sqlite3.connect(snap)
        try:
            db.execute('PRAGMA user_version='+str(f.core['schema']))
            db.execute('CREATE TABLE fixture(value TEXT)')
            db.execute("INSERT INTO fixture VALUES('preserve')")
            db.commit()
        finally: db.close()
        snap.chmod(0o600)
        snapshot={'path':snap.name,'bytes':snap.stat().st_size,'sha256':M['sha'](snap.read_bytes())}
        def run(family,ident,old,target,version):
            source=F['receipt'](version if family=='block' else json.loads(old[THEME+'template.json'])['version'],
                                20261209023,old) if old else None
            stage=f.stage(family,ident,target,[(source,old)],version)
            work,e=f.prepare(stage,source);before=files(f.site)
            trial=work/'candidate'
            report=json.loads(subprocess.check_output(['php','-d','opcache.enable_cli=0',
               str(trial/'system/cli/component-package-review.php'),family,ident],cwd=trial,timeout=120))
            ck(A['check_native_review'](e,report)['state']=='COMPOSITION_NATIVE_REVIEW_MATCHED')
            ck(files(f.site)==before)
            verify(work,e,target,{p:b for p,b in independent.items() if p not in old})
            def runner(candidate,kind,name):
                ck(candidate!=f.site and not (candidate/'data').exists())
                ck((kind,name)==(family,ident))
                return json.loads(subprocess.check_output(['php','-d','opcache.enable_cli=0',
                    str(candidate/'system/cli/component-package-review.php'),kind,name],cwd=candidate,timeout=120))
            trial,proof=Q['rehearsal'](f.root,stage.name,f.site,f.role,f.core,'sqlite',{(family,ident):source} if source else {},
                F['rows'](independent),snapshot,f.der,f.openssl,runner,
                expected_offer_sha256=M['sha']((stage/'offer.json').read_bytes()))
            ck(proof['state']=='ISOLATED_COMPOSITION_REHEARSAL_PASSED' and
               proof['compatibility']['state']=='COMPOSITION_NATIVE_REVIEW_MATCHED')
            ck(proof['snapshot_sha256']==proof['trial_database_sha256']==snapshot['sha256'])
            ck(proof['module_fragments_preserved'] and not proof['setup_applied'] and not proof['activation_requested'])
            ck(files(f.site)==before and M['sha'](snap.read_bytes())==snapshot['sha256'])
            ck(not (trial/'candidate').exists())
        old={p:b for p,b in independent.items() if p.startswith(THEME) and not p.startswith(THEME+'modules/')}
        m=json.loads(old[THEME+'template.json']);m['version']='9.0.0'
        target=dict(old,**{THEME+'template.json':M['canonical'](m)})
        run('template','base-minimal',old,target,'9.0.0')
        old={p:b for p,b in independent.items() if p.startswith(BLOCK)}
        version=json.loads(core['system/core/service-blocks.json'])['blocks']['geometry']['version']
        run('block','geometry',old,old,version)
        ident='independent-fixture'
        prefix='system/core/service-blocks/'+ident+'/'
        descriptor={'id':ident,'format':1,'api':1,'version':'1.0.0','dependencies':{},
            'operations':{'value':{'version':1,'description':'Return a fixture value.',
                                   'required':[],'fields':{},'result':{'value':'integer'}}}}
        run('block',ident,{},{
            prefix+'block.json':M['canonical'](descriptor),prefix+'service.php':b'<?php\n',
            prefix+'api.php':b"<?php return ['value'=>static fn(array $in):array=>['value'=>42]];\n"
        },'1.0.0')
    print(f'PASS: {n} actual native theme/block catalogue, file, locale and setup review assertions.')


if __name__=='__main__':
    if sys.argv[1:]==[]: contracts()
    elif sys.argv[1:]==['--native']: native()
    else: raise SystemExit('Unexpected fixture option')
