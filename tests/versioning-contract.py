#!/usr/bin/env python3
"""Versioning policy: exact source package boundaries and same-version fixes."""
import os
import pathlib
from datetime import date
import runpy
import subprocess
import tempfile

ROOT=pathlib.Path(__file__).resolve().parents[1]
v=runpy.run_path(str(ROOT/'docs/tools/check-source-version.py'))
compare=v['compare']; check=v['check']; count=0

def ck(ok):
    global count
    assert ok
    count+=1


def reject(fn):
    try: fn()
    except ValueError: ck(True)
    else: raise AssertionError('Invalid version transition accepted')

ck(compare('0.2a.3-dev','2026120403','0.2a.3-dev','2026120601',True)['build']==2026120601)
ck(compare('0.2a.3-dev','2026120601','0.2a.4-dev','2026120602',True)['runtime_changed'])
ck(not compare('0.2a.3-dev','2026120601','0.2a.3-dev','2026120601',False)['runtime_changed'])
reject(lambda:compare('0.2a.3-dev','2026120601','0.2a.3-dev','2026120601',True))
reject(lambda:compare('0.2a.3-dev','2026120601','0.2a.3-dev','2026120602',False))
reject(lambda:compare('0.2a.3-dev','2026120601','0.2a.4-dev','2026120601',False))
reject(lambda:compare('0.2a.3-dev','2026120601','0.2a.2-dev','2026120602',True))
reject(lambda:compare('0.2a.3-dev','2026120601','0.2a.4-dev','2026120509',True))
for bad in ('2026130101','2026023001','2026120600','20261206000','202612061000','20261206','20261206ab'):
    reject(lambda b=bad:v['validate_build'](b))
ck(v['validate_build']('2028022901')==2028022901)
ck(v['version_key']('0.2a.3-dev')<v['version_key']('0.2a.3')<v['version_key']('0.2b.1-dev'))

# The publication checker allows a same-version higher build, but not a
# changed version/build pair in the signed offer or a backwards version.
publish=runpy.run_path(str(ROOT/'docs/tools/check-main-release.py'))['validate_publication']
old={'version':'0.2a.3-dev','build':2026120601}
offer={'version':'0.2a.3-dev','build':2026120602}
ck(publish(old,offer['version'],'2026120602',offer)==2026120602)
reject(lambda:publish(old,old['version'],'2026120601',old))
reject(lambda:publish(old,'0.2a.2-dev','2026120602',offer|{'version':'0.2a.2-dev'}))
reject(lambda:publish(old,old['version'],'2026120602',old))

with tempfile.TemporaryDirectory(prefix='cms-version-fixture-') as name:
    root=pathlib.Path(name)
    def git(*args):
        return subprocess.check_output(['git','-C',name,*args],stderr=subprocess.PIPE).decode().strip()
    def put(path,data):
        p=root/path;p.parent.mkdir(parents=True,exist_ok=True);p.write_text(data)
    def save(message,stamp='2026-12-06T12:00:00Z'):
        git('add','-A')
        subprocess.check_call(['git','-C',name,'-c','user.name=CMS fixture','-c','user.email=fixture@example.test','commit','-qm',message],
                              env=dict(os.environ,GIT_AUTHOR_DATE=stamp,GIT_COMMITTER_DATE=stamp))
        return git('rev-parse','HEAD')
    git('init','-q')
    put('VERSION','0.2a.3-dev\n');put('system/build-id.txt','2026120601\n');put('index.php','<?php echo 0;');legacy=save('old source snapshot')
    put('VERSION','0.2a.3-dev\n2026120602\n');(root/'system/build-id.txt').unlink();put('index.php','<?php echo 1;');put('docs/README.md','Current guide');put('tests/probe.php','<?php');base=save('base')
    ck(check(legacy,base,root)['changed_runtime_paths']==['index.php'])
    reject(lambda:check(legacy,legacy,root))
    put('docs/en/core.md','Guide');put('tests/probe.php','<?php // test');docs=save('docs and tests')
    ck(check(base,docs,root)['changed_runtime_paths']==[])
    put('index.php','<?php echo 2;');unversioned=save('runtime')
    reject(lambda:check(docs,unversioned,root))
    put('VERSION','0.2a.3-dev\n2026120603\n');fixed=save('complete runtime package')
    ck(check(docs,fixed,root)['changed_runtime_paths']==['index.php'])
    put('modules/fixture/admin.php','<?php');put('VERSION','0.2a.3-dev\n2026120604\n');module=save('bundled module package')
    ck(check(fixed,module,root)['changed_runtime_paths']==['modules/fixture/admin.php'])
    reject(lambda:check(module,fixed,root))
    put('system/build-id.txt','2026120604\n');duplicate=save('duplicate metadata')
    reject(lambda:check(module,duplicate,root))
    (root/'system/build-id.txt').unlink()
    put('index.php','<?php echo 3;');put('VERSION','0.2a.3-dev\n20261207001\n');future=save('wrong UTC day')
    reject(lambda:check(module,future,root))
    put('VERSION','0.2a.3-dev\n20261206005\n');corrected=save('correct UTC day')
    ck(check(module,corrected,root)['build']==20261206005)
    put('docs/README.md','Manifest refresh on later day');later=save('later docs','2026-12-07T12:00:00Z')
    ck(check(module,later,root)['build']==20261206005)
key=v['build_key'];allocate=runpy.run_path(str(ROOT/'docs/tools/allocate-build.py'))['next_build']
ck(key(2026120799)<key(20261207100)<key(20261208001))
ck(key(20261208001)==key(2026120801))
ck(key(2026120801)>key(20261207105))
ck(allocate(2026120799,date(2026,12,7))==20261207100)
ck(allocate(2026120799,date(2026,12,7),104)==20261207105)
ck(allocate(20261207105,date(2026,12,8))==20261208001)
reject(lambda:allocate(2026120804,date(2026,12,7)))
reject(lambda:allocate(20261207999,date(2026,12,7)))
ck(compare('0.2a.3-dev','2026120799','0.2a.3-dev','20261207105',True)['build']==20261207105)
reject(lambda:compare('0.2a.3-dev','2026120801','0.2a.3-dev','20261207105',True))
reject(lambda:compare('0.2a.3-dev','2026120701','0.2a.3-dev','20261207001',True))
print(f'PASS: {count} source version/build, calendar, ordering and exact Git-tree checks.')
