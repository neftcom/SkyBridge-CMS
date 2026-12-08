#!/usr/bin/env python3
"""Exercise offline code-only rollback and the pre-HTTPS request path on a disposable site."""
import fcntl
import hashlib
import http.client
import json
import os
from pathlib import Path
import re
import socket
import sqlite3
import subprocess
import sys
import tempfile
import time
from urllib.parse import urlencode
import zipfile
from native_runtime import require_native_sqlite

source = Path(__file__).resolve().parents[1]
env = os.environ.copy()
env.pop('SKYBRIDGE_MAINTENANCE_DIR', None)
env['SPS_SITE_URL'] = 'https://cms.example.test'
env['SKYBRIDGE_TLS_PANEL_URL'] = 'https://hosting.example.test/certificates'
sys.dont_write_bytecode = True
if not hasattr(os, "geteuid") or os.geteuid() == 0:
    print("BLOCKED: maintenance fixture requires a dedicated non-root site account.")
    raise SystemExit(1)
require_native_sqlite(source)


def run(cmd, **kwargs):
    return subprocess.run(cmd, check=True, env=env, stdout=subprocess.PIPE, **kwargs)


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


with tempfile.TemporaryDirectory() as work:
    private = Path(work)
    site, state = private/'site', private/'.skybridge-site'
    site.mkdir()
    manifest = json.loads((source/'docs/release-manifest.json').read_bytes())
    # The current source is verified by the independent inventory gate.
    names = {r['path'] for r in manifest['files'] if r['path'].split('/')[0] not in {'.gitignore', 'package.json', 'docs', 'tests', 'downloads', 'update', 'demo'} and not r['path'].startswith(('install/demo/', 'install/update/'))}
    # The fixture contains current executable code, so both identities must
    # be numbered. Legacy archive admission is covered by flat-update-identity.py.
    packages = []
    for baseline in (True, False):
        pkg = private/('baseline.zip' if baseline else 'candidate.zip')
        with zipfile.ZipFile(pkg,'w',zipfile.ZIP_DEFLATED) as z:
            for name in sorted(names):
                data = (source/name).read_bytes()
                if name=='system/core/db.php':
                    target_schema=int(re.search(rb'const CMS_DB_SCHEMA=(\d+);',data)[1])
                    assert target_schema>=40
                if baseline and name=='VERSION':
                    data = b'0.1b.7-dev\n20261101001\n'
                z.writestr(name,data)
        packages.append(pkg)
    with zipfile.ZipFile(packages[0]) as z:
        z.extractall(site)
    # -n may leave a statically compiled PDO_SQLITE available. Exercise the
    # actual missing-driver case when possible; otherwise force a real
    # unsupported session configuration in this isolated child only.
    before_db = site/'data/private/core/site.sqlite3'
    pdo_without_ini = run(['php','-n','-r','echo extension_loaded("pdo_sqlite")?"yes":"no";']).stdout.strip()
    assert pdo_without_ini in (b'yes', b'no')
    missing = pdo_without_ini == b'no'
    options = ['-n'] if missing else ['-n','-d','session.use_only_cookies=0']
    preflight = run(['php',*options,'-r',
        '$_SERVER["HTTPS"]="on";register_shutdown_function(function(){echo http_response_code();});require $argv[1];',
        str(site/'install/index.php')]).stdout
    assert (b'pdo_sqlite' in preflight.lower() if missing else b'session.use_only_cookies=1' in preflight), preflight[:1200]
    assert preflight.rstrip().endswith(b'503') and not before_db.exists(), preflight[-1200:]

    worker = [sys.executable,str(source/'system/cli/site-maintenance.py'),'--site',str(site),'--state',str(state)]

    def command(*args):
        return run(worker+list(map(str,args)))

    def row(name):
        return json.loads((state/(name+'.json')).read_bytes())

    def request(name, action):
        (state/(name+'-request.json')).write_text(json.dumps({'ticket':row(name)['ticket'],'action':action}))

    def schema():
        con=sqlite3.connect(site/'data/private/core/site.sqlite3')
        try:
            return con.execute('PRAGMA user_version').fetchone()[0]
        finally:
            con.close()

    command('register',packages[0],sha(packages[0]))
    def offer():
        command('offer',packages[1],sha(packages[1]))
    inbox = state/'incoming'
    inbox.mkdir()
    (inbox/'release.sha256').write_text(sha(packages[1]))
    command('run')
    assert (inbox/'release.sha256').is_file() and not (state/'update.json').exists()
    (inbox/'release.zip').write_bytes(b'incomplete transfer')
    assert subprocess.run(worker+['run'],stdout=subprocess.PIPE,stderr=subprocess.PIPE,env=env).returncode
    assert row('intake')['reason']=='intake' and not (state/'update.json').exists()
    command('run')  # an unchanged rejected upload is not hashed on every tick
    (inbox/'release.zip').write_bytes(packages[1].read_bytes())
    command('run')
    assert row('update')['phase']=='ready' and not (inbox/'release.sha256').exists()
    review=row('offer-review')
    assert review['sha']==sha(packages[1]) and review['changes']['change']==['VERSION']
    assert not review['changes']['add'] and not review['changes']['remove'] and not review['changes']['conflict']
    original=(site/'VERSION').read_bytes()
    (site/'VERSION').write_text('local edit')
    offer()
    assert row('offer-review')['changes']['conflict']==['VERSION']
    (site/'VERSION').write_bytes(original)
    offer()
    # The flat path only accepts an already current database. Schema changes use the folder bundle.
    run(['php','-r',"define('DR',$argv[1]);require DR.'/system/core/db.php';cms_db();",str(site)])
    assert schema()==target_schema
    media=site/'data/media/local.txt'
    media.write_text('local attachment')
    original=site.stat().st_ino
    request('update','apply')
    command('run')
    assert schema()==target_schema and row('update')['phase']=='trial' and row('update')['checkpoint'] is None
    assert media.read_text()=='local attachment' and site.stat().st_ino != original
    update=row('update')
    update['deadline']=0
    (state/'update.json').write_text(json.dumps(update))
    command('run')
    assert row('update')['reason']=='expired' and row('update')['phase']=='rolled_back' and schema()==target_schema and site.stat().st_ino==original
    offer()
    local=site/'VERSION'
    version=local.read_bytes()
    # Even invalid local identity must be reported as a file conflict before
    # the existing site's PHP database preflight is executed.
    for local_identity in ('0.1b.77-dev\n', '0.1b.77-dev\n20261101002\n'):
        local.write_text(local_identity)
        request('update','apply')
        assert subprocess.run(worker+['run'],stdout=subprocess.PIPE,stderr=subprocess.PIPE,env=env).returncode
        failed=row('update')
        assert failed['phase']=='failed' and schema()==target_schema and site.stat().st_ino==original
        assert failed['reason']=='conflict' and failed['conflict']=='VERSION', failed
        assert local.read_text()==local_identity and media.read_text()=='local attachment'
        local.write_bytes(version)
        offer()
    request('update','apply')
    command('run')
    # The owner confirms on time, but the scheduler starts after the deadline.
    queue_php="require $argv[1].'/system/site-maintenance.php';echo (int)sps_maintenance_request($argv[2],'update','accept',$argv[3]);"
    args=['php','-r',queue_php,str(site),str(state),row('update')['ticket']]
    u=row('update')
    u['deadline']=int(time.time())-1
    (state/'update.json').write_text(json.dumps(u))
    assert run(args).stdout==b'0' and not (state/'update-request.json').exists()
    u['deadline']=int(time.time())+60
    (state/'update.json').write_text(json.dumps(u))
    assert run(args).stdout==b'1'
    queued=row('update-request')
    assert queued['action']=='accept' and type(queued['submitted_at']) is int
    # Compress the clock gap of a delayed cron tick into this isolation fixture.
    queued['submitted_at']-=3
    u['deadline']=queued['submitted_at']+1
    (state/'update-request.json').write_text(json.dumps(queued))
    (state/'update.json').write_text(json.dumps(u))
    command('run')
    assert row('baseline')['sha']==sha(packages[1]) and row('update')['phase']=='accepted' and schema()==target_schema

    assert row('update')['cleanup']=='complete' and not (site/'install').exists() and not (site/'update').exists()
    assert not any(name.startswith('install/') for name in row('baseline')['files'])
    command('run')
    # Separate TLS fixture: temporarily place the exact candidate installer
    # to exercise first-HTTP authorization independently of accepted cleanup.
    with zipfile.ZipFile(packages[1]) as z:
        for name in z.namelist():
            if name.startswith('install/'):
                z.extract(name,site)
    env.pop('SPS_SITE_URL')
    panel_url=env.pop('SKYBRIDGE_TLS_PANEL_URL')
    (site/'data/config/installer.json').write_text(json.dumps({'origin':'https://cms.example.test','tls_panel_url':panel_url}))
    proof=site/'data/config/installer.json'
    public_config=json.loads(proof.read_bytes())
    proof.write_text(json.dumps({**public_config,'token_sha256':hashlib.sha256(b'isolated-proof').hexdigest()}))
    value=run(['php','-r',"define('DR',$argv[1]);require DR.'/system/site-origin.php';echo sps_setup_key_hash();",str(site)]).stdout.decode()
    assert value==hashlib.sha256(b'isolated-proof').hexdigest()
    proof.write_text(json.dumps(public_config))
    fake=private/'certbot'
    fake.write_text("""#!/usr/bin/env python3
import os,sys,json,time
from pathlib import Path
trace=Path(os.environ['CERTBOT_TRACE'])
trace.write_text(json.dumps(sys.argv[1:]))
for attempt in range(160):
    if trace.with_suffix('.complete').is_file(): break
    time.sleep(.05)
else: sys.exit(1)
""")
    fake.chmod(0o700)
    env['PATH']=str(private)+os.pathsep+env['PATH']
    env['CERTBOT_TRACE']=str(private/'trace')
    command('enable-tls','cms.example.test','--first-http')
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0))
        port=sock.getsockname()[1]
    server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(site)],env=env,
                            stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    def web(method='GET',host='cms.example.test',origin='http://cms.example.test',fields=None):
        conn=http.client.HTTPConnection('127.0.0.1',port,timeout=3)
        try:
            conn.request(method,'/install/?https=1',urlencode(fields or {}),{'Host':host,'Origin':origin,'Content-Type':'application/x-www-form-urlencoded'})
            response=conn.getresponse()
            return response.status,response.read().decode()
        finally:
            conn.close()
    try:
        for i in range(60):
            try:
                status,body=web()
                break
            except ConnectionRefusedError:
                time.sleep(.05)
        else:
            raise RuntimeError('Test HTTP server unavailable')
        assert status==200 and 'name="password"' not in body and 'name="setup_token"' not in body and panel_url in body
        assert web(host='alternative.example.test')[0]==404
        ticket=re.search(r'name="ticket" value="([a-f0-9]+)"',body)[1]
        fields={'action':'certificate','ticket':ticket,'domain':'ignored.example.test'}
        assert web('POST',origin='http://alternative.example.test',fields=fields)[0]==403
        assert web('POST',fields=fields)[0]==303 and web('POST',fields=fields)[0]==409
        issuing=subprocess.Popen(worker+['run'],env=env)
        try:
            for i in range(120):
                if (private/'trace').exists(): break
                time.sleep(.04)
            assert (private/'trace').exists() and row('tls')['phase']=='issuing'
            assert 'http-equiv="refresh"' in web()[1]
            with (state/'control.lock').open('rb') as free:
                fcntl.flock(free,fcntl.LOCK_EX|fcntl.LOCK_NB)
                run(worker+['run'],timeout=3)  # duplicate tick returns before taking the queue lock
            assert row('worker')['started_at']>0
        finally:
            (private/'trace.complete').touch()
            assert issuing.wait(timeout=5)==0
        trace=json.loads((private/'trace').read_bytes())
        assert trace[-2:]==['-d','cms.example.test'] and trace[trace.index('--webroot-path')+1]==str(site)
        assert row('tls')['phase']=='issued' and 'Certbot' in web()[1] and web('POST',fields=fields)[0]==403
        command('enable-tls','cms.example.test')
        assert 'name="ticket"' not in web()[1]
    finally:
        server.terminate()
        server.wait(timeout=5)
print(f'PASS: fixture code-only schema {target_schema}, accepted installer cleanup, timeout rollback, preservation of local edits and media, acceptance, HTTP certificate request and fixed Certbot arguments.')
