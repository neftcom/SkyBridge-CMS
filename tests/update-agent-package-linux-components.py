#!/usr/bin/env python3
"""Read-only native reviews and full protected component transaction fixtures.

Called only from the disposable root CI host. The fixture controls its
own signed catalogue and injects one deliberate FastCGI failure.
"""
from contextlib import closing
import os
from pathlib import Path
import runpy
import sqlite3
import tempfile

ROOT=Path(__file__).resolve().parents[1]
J=runpy.run_path(str(ROOT/'system/cli/update-agent-package-daemon.py'))
D,A,E,C,M,P,K,S,I=[J[n] for n in ('D','A','E','C','M','P','K','S','I')]
R=D['R'];F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
B=runpy.run_path(str(ROOT/'tests/update-agent-package-runtime-fixture.py'))
limits=dict(S['DEFAULT_BUDGET'],download_seconds=120)
n=0


def ck(ok,label):
    global n
    if not ok: raise AssertionError(label)
    n+=1


def account(name):
    import pwd
    u=pwd.getpwnam(name)
    return {'uid':u.pw_uid,'gid':u.pw_gid}


def readonly_components(prefix,prepared):
    """Real signed component reviews in a code-only pinned PHP namespace."""
    ck(os.geteuid()==0,'Native component qualification requires root')
    os.umask(0o022)
    builder={'uid':prefix.stat().st_uid,'gid':prefix.stat().st_gid}
    ck(builder['uid']!=0 and builder['gid']!=0,'Unprivileged runtime builder required')
    source_role={'uid':ROOT.stat().st_uid,'gid':ROOT.stat().st_gid}
    core={p:(ROOT/p).read_bytes() for p in K['core_paths'](ROOT,source_role)}
    core['VERSION']=b'0.2a.3-dev\n20261209023\n'
    independent={p:(ROOT/p).read_bytes() for p in R['independent_paths'](ROOT,source_role)}
    roles={'code':{'uid':0,'gid':0},'database':account('www-data'),
           'data':account('www-data'),'web':account('www-data')}
    isolated=account('nobody')
    with tempfile.TemporaryDirectory(prefix='cms-native-components-',dir='/run') as name:
        top=Path(name);top.chmod(0o755)
        runtime=top/'runtime';rows=B['import_image'](prepared,runtime,builder,limits)
        handoff=top/'handoff';handoff.mkdir(mode=0o711);handoff.chmod(0o711)
        def snapshot(f):
            path=f.root/('snapshot-'+'c'*32+'.sqlite3')
            with closing(sqlite3.connect(path)) as db:
                db.execute('PRAGMA user_version='+str(f.core['schema']))
                db.execute('CREATE TABLE fixture(value TEXT)')
                db.execute("INSERT INTO fixture VALUES('preserve')")
                db.commit()
            path.chmod(0o600)
            return {'path':path.name,'bytes':path.stat().st_size,'sha256':M['sha'](path.read_bytes())}
        def runner(f,family):
            return I['ReadOnlyRunner'](f.root,f.site,handoff,runtime,rows,isolated,roles,limits,family=family)
        VF=runpy.run_path(str(ROOT/'tests/update-agent-package-vendor.py'))
        Q=runpy.run_path(str(ROOT/'system/cli/update-agent-package-vendor-rehearsal.py'))
        fixture=top/'vendor-fixture';fixture.mkdir()
        f=VF['Fixture'](fixture,core)
        unrelated={'vendor/unrelated/library/file':b'preserve'}
        for p,b in unrelated.items(): VF['put'](f.site,p,b)
        snap=snapshot(f);old={};source=None;ident=VF['IDENT']
        for build,version in ((20261210001,'1.0.0'),(20261210002,'1.1.0')):
            target=VF['package'](version)
            stage=f.stage(target,[(source,old)],version,build=build)
            before=VF['files'](f.site)
            with runner(f,'vendor') as adapter:
                work,proof=Q['rehearsal'](f.root,stage.name,f.site,f.role,f.core,'sqlite',
                    {} if source is None else {('vendor',ident):source},F['rows']({**unrelated,**old}),
                    snap,f.der,f.openssl,adapter,expected_offer_sha256=M['sha']((stage/'offer.json').read_bytes()),
                    limits=limits)
            ck(proof['compatibility']['state']=='VENDOR_NATIVE_REVIEW_MATCHED' and
               not proof['activation_requested'],'Native vendor review differs')
            ck(VF['files'](f.site)==before and M['sha']((f.root/snap['path']).read_bytes())==snap['sha256']
               and not list(handoff.iterdir()),'Vendor review changed source or left workspace')
            source=proof['target'];old=target
            for p,b in old.items(): VF['put'](f.site,p,b)
        print('NATIVE_SYSTEMD_VENDOR_REVIEW=PASS',flush=True)
        CF=runpy.run_path(str(ROOT/'tests/update-agent-package-composition.py'))
        Q=runpy.run_path(str(ROOT/'system/cli/update-agent-package-composition-rehearsal.py'))
        fixture=top/'composition-fixture';fixture.mkdir()
        f=CF['Fixture'](fixture,core,independent);snap=snapshot(f)
        theme,block=CF['THEME'],CF['BLOCK']
        for family,ident,root in (('template','base-minimal',theme),('block','geometry',block)):
            old={p:b for p,b in independent.items() if p.startswith(root) and
                 not (family=='template' and p.startswith(root+'modules/'))}
            if family=='template':
                manifest=C['decode'](old[root+'template.json']);previous=manifest['version']
                manifest['version']='9.0.0';version=manifest['version']
                target=dict(old,**{root+'template.json':M['canonical'](manifest)})
            else:
                version=previous=C['decode'](core['system/core/service-blocks.json'])['blocks'][ident]['version']
                target=old
            source=F['receipt'](previous,20261209023,old)
            stage=f.stage(family,ident,target,[(source,old)],version)
            before=CF['files'](f.site)
            with runner(f,family) as adapter:
                work,proof=Q['rehearsal'](f.root,stage.name,f.site,f.role,f.core,'sqlite',
                    {(family,ident):source},F['rows'](independent),snap,f.der,f.openssl,adapter,
                    expected_offer_sha256=M['sha']((stage/'offer.json').read_bytes()),limits=limits)
            ck(proof['compatibility']['state']=='COMPOSITION_NATIVE_REVIEW_MATCHED' and
               proof['module_fragments_preserved'] and not proof['setup_applied'] and
               not proof['activation_requested'],'Native composition review differs')
            ck(CF['files'](f.site)==before and M['sha']((f.root/snap['path']).read_bytes())==snap['sha256']
               and not list(handoff.iterdir()),'Composition review changed source or left workspace')
            print('NATIVE_SYSTEMD_'+family.upper()+'_REVIEW=PASS',flush=True)
        ck(I['verify_runtime'](runtime,rows,limits)==runtime,'Enrolled runtime changed')
        print(f'NATIVE_READ_ONLY_COMPONENTS=PASS checks={n}',flush=True)


def probe_fixture(core):
    """Reject the signed migration only AFTER the actual DB/code switch."""
    path='system/update-agent-probe.php'
    marker=b"    require_once __DIR__.'/core/db-update.php';"
    injected=b"""    $fixture=$site.'/modules/update-fixture/module.json';
    $editor=$site.'/vendor/jodit/vendor.json';
    if ((is_file($fixture) && (json_decode(file_get_contents($fixture),true)['version']??'')==='1.1.0') ||
        (is_file($editor) && (json_decode(file_get_contents($editor),true)['version']??'')==='4.21.1')) {
        http_response_code(503);echo '{"ready":false}';exit;
    }
"""
    ck(core[path].count(marker)==1,'Fixture probe anchor differs')
    core[path]=core[path].replace(marker,injected+marker)


def selected_components(core,independent):
    theme='templates/base-minimal/';block='system/core/service-blocks/geometry/'
    payloads={
        ('template','base-minimal'):{p:b for p,b in independent.items()
            if p.startswith(theme) and not p.startswith(theme+'modules/')},
        ('block','geometry'):{p:b for p,b in independent.items() if p.startswith(block)}}
    versions={
        ('template','base-minimal'):C['decode'](payloads[('template','base-minimal')][theme+'template.json'])['version'],
        ('block','geometry'):C['decode'](core['system/core/service-blocks.json'])['blocks']['geometry']['version']}
    receipts={key:F['receipt'](versions[key],20261209023,payload) for key,payload in payloads.items()}
    return [{'family':family,'component':ident,'receipt':receipts[(family,ident)]}
            for family,ident in sorted(receipts)],payloads,receipts


def prepare_transactions(core,independent,release):
    """Real signed transitions. Retain the independent baseline for assertions."""
    _,payloads,receipts=selected_components(core,independent)
    VF=runpy.run_path(str(ROOT/'tests/update-agent-package-vendor.py'))
    MF=runpy.run_path(str(ROOT/'tests/update-agent-package-module.py'))
    specs=[]
    def add(name,family,ident,pair,target,result='accepted'):
        raw,archive=pair;generation=len(specs)+1
        pin=release(name,generation,raw,archive)
        offer=P['parse_offer'](raw)
        ck(offer['family']==family and offer['id']==ident,'Fixture offer differs')
        specs.append({'name':name,'family':family,'component':ident,'pin':pin,'offer':offer,
                      'payload':target,'result':result,'sequence':str(2*generation-1)})
        return offer['target']
    key=('vendor',VF['IDENT']);v1=VF['package']()
    old=add('vendor-install',*key,F['pack'](*key,v1,[(None,{})],'1.0.0',20261210001),v1)
    v2=VF['package']('1.1.0')
    add('vendor-update',*key,F['pack'](*key,v2,[(old,v1)],'1.1.0',20261210002),v2)
    key=('template','base-minimal');old=payloads[key];path='templates/base-minimal/template.json'
    meta=C['decode'](old[path]);meta['version']='9.0.0';target=dict(old,**{path:M['canonical'](meta)})
    add('template-update',*key,F['pack'](*key,target,[(receipts[key],old)],'9.0.0',20261210003),target)
    key=('block','geometry');old=payloads[key];version=receipts[key]['version']
    # Same native API version, new independently signed build. Preserve
    # every registry declaration and change a harmless trailing newline.
    member=next(p for p in sorted(old) if p.endswith('.php'))
    target=dict(old,**{member:old[member]+b'\n'})
    add('block-update',*key,F['pack'](*key,target,[(receipts[key],old)],version,20261210004),target)
    key=('module',MF['IDENT']);old=MF['module_files']()
    receipt=add('module-install',*key,MF['make_offer'](old,[(None,{})],'1.0.0',1,
                build=20261210005),old)
    rejected=MF['module_files']('1.1.0',2)
    add('module-rejected',*key,MF['make_offer'](rejected,[(receipt,old)],'1.1.0',2,
               steps=MF['STEPS'],build=20261210006),rejected,'rolled_back')
    updated=MF['module_files']('1.1.1',2)
    receipt=add('module-update',*key,MF['make_offer'](updated,[(receipt,old)],'1.1.1',2,
               steps=MF['STEPS'],build=20261210007),updated)
    patch=MF['module_files']('1.1.2',2)
    add('module-patch',*key,MF['make_offer'](patch,[(receipt,updated)],'1.1.2',2,
               effect='files-only',build=20261210008),patch)
    key=('vendor','jodit');old=VF['editor_package']('jodit','4.21.0')
    def editor_pair(target,source,previous,version,build):
        return F['pack'](*key,target,[(source,previous)],version,build,None,'configuration','sqlite',
                         native_plan=VF['V']['EDITOR_PLAN'])
    receipt=add('editor-install',*key,editor_pair(old,None,{},'4.21.0',20261210009),old)
    rejected=VF['editor_package']('jodit','4.21.1')
    add('editor-rejected',*key,editor_pair(rejected,receipt,old,'4.21.1',20261210010),rejected,'rolled_back')
    updated=VF['editor_package']('jodit','4.21.2')
    add('editor-update',*key,editor_pair(updated,receipt,old,'4.21.2',20261210011),updated)
    return specs


def exercise_transactions(specs,operation,site,state,store,prior,initial,php):
    """Use actual socket commands, publisher, helper, FPM and recovery."""
    original=store.load();core=original['core'];expected,inventory,_=store.validate(original)
    expected=dict(expected);inventory=dict(inventory)
    dbpath=site/R['DB'];G=J['TX']['MODULE']['G']
    for spec in specs:
        name=spec['name'];key=(spec['family'],spec['component']);offer=spec['offer']
        before=state/('fixture-before-'+name+'.sqlite3')
        before.write_bytes(dbpath.read_bytes());before.chmod(0o600)
        result=spec['result']
        ck(expected.get(key) in offer['sources'],'Fixture selected source differs')
        op=operation(name,*key,spec['sequence'],result)
        record=store.load();actual,rows,privileged=store.validate(record)
        if result=='accepted':
            old={p for p in inventory if belongs(key,p)}
            for p in old: inventory.pop(p)
            inventory.update({r['path']:r for r in F['rows'](spec['payload'])})
            expected[key]=offer['target']
        ck(actual==expected and rows==inventory and record['core']==core and
           record['privileged_rows']==initial['privileged_rows'] and record['last_operation']==op,
           'Published component receipt differs')
        store.verify(record)
        ck(store.read('baseline.json')==prior,'Legacy baseline was implicitly replaced')
        receipt=J['TX']['protected_record'](state/('package-job-'+op)/'receipt.json')
        ck(receipt['state']==result and receipt['component']==key[1] and
           receipt['core']==core and receipt['source'] in offer['sources'] and
           receipt['target']==offer['target'],'Terminal component receipt differs')
        if result=='rolled_back':
            after=state/('fixture-after-'+name+'.sqlite3')
            after.write_bytes(dbpath.read_bytes());after.chmod(0o600)
            G['equivalent_snapshot'](before,after,core['schema'],120)
            after.unlink()
        elif offer['database']['effect']=='files-only':
            ck(dbpath.read_bytes()==before.read_bytes(),'Files-only component changed database bytes')
        if name.startswith('editor-'):
            import json
            with closing(sqlite3.connect(dbpath.as_uri()+'?mode=ro',uri=True)) as db:
                row=db.execute("SELECT payload FROM core_records WHERE space='core' AND record_key='editors.json'").fetchone()
            if name=='editor-install':
                ck(row is None,'Fresh editor activated or wrote configuration')
                php('-r',"""define('DR',$argv[1]);require DR.'/system/core/db.php';require DR.'/system/core/vendor-editor-lifecycle.php';
                    cms_transaction(cms_db(),static function(PDO $db) {
                        cms_store_reserve_inside($db);
                        cms_store_write_inside($db,cms_vendor_editor_address(),json_encode(['enabled'=>['suneditor','jodit'],
                            'fingerprints'=>['suneditor'=>str_repeat('b',64),'jodit'=>str_repeat('a',64)]],JSON_THROW_ON_ERROR));
                    });""",site)
            else:
                value=json.loads(row[0]);ck(value['enabled']==['suneditor','jodit'] and
                    value['fingerprints'].get('suneditor')=='b'*64 and
                    (('jodit' in value['fingerprints'])==(result=='rolled_back')),
                    'Editor configuration or rollback differs')
        before.unlink()
        if name=='module-install':
            php('-r',"""define('DR',$argv[1]);require DR.'/system/core/db.php';
                cms_db()->exec("INSERT INTO mod_update_fixture__items VALUES(1,'preserved')");""",site)
        with closing(sqlite3.connect(dbpath.as_uri()+'?mode=ro',uri=True)) as db:
            ck(db.execute('PRAGMA user_version').fetchone()==(core['schema'],),'Core schema changed')
            ck(db.execute("SELECT title FROM mod_payments__services").fetchone()==('Fixture service',) and
               db.execute("SELECT count(*) FROM core_user_sessions").fetchone()==(1,),'Unrelated data changed')
            if name.startswith('module-'):
                version=expected[key]['schema']
                ck(db.execute("SELECT version FROM core_module_schema WHERE module_id=?",(key[1],)).fetchone()==(version,),
                   'Installed module schema differs')
                ck(db.execute('SELECT id,label FROM mod_update_fixture__items ORDER BY id').fetchall()==[(1,'preserved')],
                   'Existing module records changed')
                index=db.execute("SELECT name FROM sqlite_schema WHERE name='mod_update_fixture__label'").fetchone()
                ck((index is not None)==(version==2),'Module migration index differs')
        print('NATIVE_COMPONENT_TRANSACTION_'+name.upper().replace('-','_')+'='+result.upper(),flush=True)
    print(f'NATIVE_SYSTEMD_COMPONENT_TRANSACTIONS=PASS checks={n}',flush=True)


def belongs(key,path):
    try:
        M['owned']({'family':key[0],'id':key[1]},path)
        return True
    except ValueError:
        return False
