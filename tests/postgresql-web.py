"""Loopback HTTPS client and public/owner routes against an installed PostgreSQL site."""
import contextlib
import http.client
import http.cookiejar
import http.server
import json
import re
import runpy
from pathlib import Path
import socket
import ssl
import subprocess
import threading
import time
import urllib.error
import urllib.parse
import urllib.request


def local_port():
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        return sock.getsockname()[1]


def verify(php, work, site, env, receipt, password, login_password, origin, browser=False):
    ctx = json.loads(receipt.read_text())['context']
    pgpass = work / 'runtime.pgpass'
    pgpass.write_text(f"{ctx['host']}:{ctx['port']}:{ctx['database']}:{ctx['roles']['runtime']}:{password}\n")
    pgpass.chmod(0o600)
    if browser:
        source = Path(__file__).resolve().parents[1]
        provider = Path(env['CMS_TEST_SPATIAL_SKY_ROOT']) / 'vendor/astronomy-php/library'
        installed = site / 'vendor/astronomy-php/library'
        installed.parent.mkdir(exist_ok=True)
        runpy.run_path(str(source / 'docs/tools/prepare-astro-provider.py'))['stage'](provider, installed)
        build = (site / 'VERSION').read_text().splitlines()[1]
        env = dict(env, CMS_VISUALIZER_CANDIDATE=build)
        subprocess.run([php, source / 'docs/tools/stage-browser-set.php', 'spatial-renderers',
                        source, site, build], env=env, check=True, stdout=subprocess.DEVNULL)
    phpport = local_port()
    router = work / 'http-router.php'
    router.write_text("""<?php
$_SERVER['HTTPS']='on';
$root=$_SERVER['DOCUMENT_ROOT'];$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if ($path==='/vid/') $path='/vid/index.php';
if (in_array($path,['/vid/index.php','/vid/in.php','/vid/core.php','/account.php'],true)) {
    $_SERVER['PHP_SELF']=$_SERVER['SCRIPT_NAME']=$path;$_SERVER['SCRIPT_FILENAME']=$root.$path;require $root.$path;return true;
}
if (is_file($root.$path)&&preg_match('~\\.(css|js|png|svg|jpg|gif|webp|json|wasm|woff2?)$~D',$path)) return false;
$_SERVER['PHP_SELF']=$_SERVER['SCRIPT_NAME']='/index.php';$_SERVER['SCRIPT_FILENAME']=$root.'/index.php';require $root.'/index.php';
""")
    class Proxy(http.server.BaseHTTPRequestHandler):
        def forward(self):
            data = self.rfile.read(int(self.headers.get('Content-Length', 0)))
            conn = http.client.HTTPConnection('127.0.0.1', phpport, timeout=30)
            try:
                conn.request(self.command, self.path, data, dict(self.headers))
                res = conn.getresponse()
                self.send_response(res.status)
                for name, value in res.getheaders():
                    if name.lower() not in ('server', 'date', 'connection', 'transfer-encoding'):
                        self.send_header(name, value)
                self.end_headers()
                self.wfile.write(res.read())
            except (ConnectionResetError, BrokenPipeError):
                pass
            finally:
                conn.close()
        do_GET = do_POST = forward
        def log_message(self, fmt, *args):
            pass

    log = work / 'http.log'
    with contextlib.ExitStack() as stack:
        output = stack.enter_context(log.open('w'))
        worker = subprocess.Popen([php, '-d', 'display_errors=0', '-d', 'log_errors=1',
                                   '-S', f'127.0.0.1:{phpport}', '-t', site, router],
                                  env=dict(env, SKYBRIDGE_PG_SITE_RECEIPT=str(receipt), PGPASSFILE=str(pgpass)),
                                  cwd=site, stdout=output, stderr=output)
        def stop():
            worker.terminate()
            worker.wait(timeout=10)
        stack.callback(stop)
        for _ in range(100):
            try:
                with socket.create_connection(('127.0.0.1', phpport), timeout=0.1):
                    break
            except OSError:
                time.sleep(0.03)
        server = stack.enter_context(http.server.ThreadingHTTPServer(('127.0.0.1', urllib.parse.urlsplit(origin).port), Proxy))
        tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        tls.load_cert_chain(work / 'server.crt', work / 'server.key')
        server.socket = tls.wrap_socket(server.socket, server_side=True)
        thread = threading.Thread(target=server.serve_forever, daemon=True)
        thread.start()
        stack.callback(thread.join)
        stack.callback(server.shutdown)
        def new_client():
            return urllib.request.build_opener(
                urllib.request.ProxyHandler({}),
                urllib.request.HTTPSHandler(context=ssl.create_default_context(cafile=str(work / 'ca.crt'))),
                urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        owner, guest = new_client(), new_client()

        def visit(path, form=None, client=owner):
            data = urllib.parse.urlencode(form, doseq=True).encode() if form is not None else None
            req = urllib.request.Request(origin + path, data=data, headers={'Origin': origin})
            with client.open(req, timeout=30) as res:
                return res.read().decode()

        access = '/vid/core.php?view=access'
        def guest_policy():
            html = visit(access)
            section = re.search(r'<section data-admin-pane="public-features".*?</section>', html, re.S)
            assert section, 'Guest permissions form missing'
            fields = dict(re.findall(r'type="hidden" name="([^"]+)" value="([^"]+)"', section[0]))
            selected = re.findall(r'name="permissions\[\]" value="([^"]+)" checked', section[0])
            assert {'csrf', 'revision', 'complete'} <= fields.keys()
            return dict(act='save_public_features', **fields), selected

        try:
            home = visit('/')
            assert 'Test &amp; site' in home, 'Public home page missing'
            sky = visit('/?veda_tool=astrology')
            assert 'data-observer-stage' in sky, 'Guest sky workspace missing'
            form = visit('/vid/')
            token = re.search(r'name="csrf" value="([^"]+)"', form)
            assert token, 'Owner login form missing'
            visit('/account.php', dict(act='login',login='owner',password=login_password,csrf=token[1]))
            panel = visit('/vid/')
            assert 'class="dash-grid' in panel and 'dash-structure-address' in panel, 'Owner dashboard unavailable'
            assert '<strong>PostgreSQL ' in visit('/vid/core.php?view=runtime')
            fields, enabled = guest_policy()
            assert set(enabled) == {'module.veda.view_3d', 'module.veda.calculate_sky', 'module.veda.calculate_astrology'}
            visit(access, fields)
            revoked, enabled_now = guest_policy()
            assert not enabled_now and int(revoked['revision']) > int(fields['revision']), 'Revocation was not saved'
            assert 'data-observer-stage' not in visit('/?veda_tool=astrology', client=guest)
            visit(access, {**revoked, 'permissions[]': enabled})
            assert set(guest_policy()[1]) == set(enabled)
            assert 'data-observer-stage' in visit('/?veda_tool=astrology', client=guest)

            original = receipt.read_bytes()
            try:
                wrong = json.loads(original)
                wrong['context']['database_oid'] = '0'
                receipt.write_text(json.dumps(wrong))
                try:
                    visit('/', client=guest)
                except urllib.error.HTTPError as error:
                    assert error.code == 503
                else:
                    raise AssertionError('Site served a request with an incorrect database receipt')
            finally:
                receipt.write_bytes(original)
            assert 'Test &amp; site' in visit('/', client=guest)
            if browser:
                from playwright.sync_api import sync_playwright
                from browser_runtime import executable
                sky_check = runpy.run_path(str(source / 'tests/veda-opening-sky-browser.py'))['check']
                with sync_playwright() as pw:
                    chromium = pw.chromium.launch(executable_path=executable(), headless=True,
                        args=['--no-sandbox', '--disable-dev-shm-usage', '--use-angle=swiftshader', '--enable-unsafe-swiftshader'])
                    try:
                        page = chromium.new_page(ignore_https_errors=True)
                        sky_check(page, origin + '/?veda_tool=astrology')
                        page.goto(origin + '/vid/')
                        page.locator('input[name=login]').fill('owner')
                        page.locator('input[name=password]').fill(login_password)
                        page.locator('form:has(input[name=password]) button').first.click()
                        page.goto(origin + '/vid/')
                        page.locator('.dash-grid').wait_for()
                    finally:
                        chromium.close()
        except Exception:
            # Print only application diagnostics, never request bodies, cookies or credentials.
            for line in log.read_text().splitlines():
                if any(word in line for word in ('SQLSTATE', 'Fatal error', 'Warning:', 'Uncaught', 'CMS:')):
                    print(line.split('Stack trace')[0][:400], flush=True)
            raise
        assert not list((site / 'data').rglob('*.sqlite3*'))
        print('POSTGRESQL_WEB=PASS public home, guest sky, owner dashboard, guest grant revocation/restoration, invalid receipt',
              'chromium=PASS' if browser else '', flush=True)
