"""Install through the actual owner form on HTTPS with either database engine."""
import json
import secrets
import shutil
import sqlite3
import ssl
import urllib.error
import urllib.parse
import urllib.request
from installation_https import local_port, serve


def exercise_installer(php, work, root, env, receipt, passwords, owner, runtime, browser):
    engine = 'postgresql' if receipt else 'sqlite'
    site = work / ('wizard-' + engine)
    shutil.copytree(root, site, ignore=shutil.ignore_patterns('.git', '.github', 'downloads', 'tests', 'docs'))
    origin = f'https://127.0.0.1:{local_port()}'
    token, password = secrets.token_hex(24), secrets.token_hex(20)
    env = dict(env, SPS_SITE_URL=origin, SKYBRIDGE_SETUP_TOKEN=token, SKYBRIDGE_INSTALL_PHP_CLI=str(php))
    if receipt:
        ctx = json.loads(receipt.read_text())['context']
        pgpass = work / 'wizard.pgpass'
        pgpass.write_text(f"{ctx['host']}:{ctx['port']}:{ctx['database']}:{runtime}:{passwords[runtime]}\n")
        pgpass.chmod(0o600)
        env.update(SKYBRIDGE_PG_INSTALL_RECEIPT=str(receipt), PGPASSFILE=str(pgpass))
    path = '/install/?theme=veda'
    form = dict(database_engine=engine, setup_mode='theme', primary_origin=origin, setup_token=token,
                title='Wizard site', email='owner@example.test', site_language='en', password=password, confirm=password)
    if receipt:
        form['pg_owner_password'] = passwords[owner]
    client = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(
        context=ssl.create_default_context(cafile=str(work / 'ca.crt'))))

    def visit(path, data=None, expected=200):
        body = urllib.parse.urlencode(data).encode() if data is not None else None
        req = urllib.request.Request(origin + path, data=body, headers={'Origin': origin})
        try:
            response = client.open(req, timeout=60)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            html = response.read().decode()
            assert response.status == expected, (path, response.status, expected)
            return html

    with serve(php, work, site, env, origin):
        assert f'option value="{engine}"' in visit(path)
        visit(path, {**form, 'setup_token':'incorrect'}, 403)
        if receipt:
            visit('/install/', {**form, 'setup_mode':'manual','components_complete':'1','sections_complete':'1','sections[new-page][active]':'0'}, 422)
            visit(path, {**form, 'pg_owner_password':'wrong'}, 422)
            assert not (site / 'data/private/core/postgresql-site.json.pending').exists()
        if browser:
            from playwright.sync_api import sync_playwright
            from browser_runtime import launch_chromium
            with sync_playwright() as pw:
                chromium = launch_chromium(pw)
                try:
                    page = chromium.new_page(ignore_https_errors=True)
                    page.goto(origin + path)
                    for key in ('title','email','setup_token','password','confirm','pg_owner_password'):
                        if key in form:
                            page.locator(f'input[name={key}]').fill(form[key])
                    page.locator('select[name=database_engine]').select_option(engine)
                    page.locator('select[name=site_language]').select_option('en')
                    page.locator('form button[type=submit], form button:not([type])').last.click()
                    page.wait_for_url('**/account.php**', timeout=30000)
                finally:
                    chromium.close()
        else:
            assert 'name="password"' in visit(path, form)
        assert 'Wizard site' in visit('/')
        visit(path, form, 404)
        marker = site / 'data/private/core/postgresql-site.json'
        database = site / 'data/private/core/site.sqlite3'
        if receipt:
            assert marker.is_file() and not database.exists()
            # Simulate the worker stopping after the database commit and before the atomic rename.
            marker.rename(marker.with_suffix('.json.pending'))
            visit(path, {**form, 'title':'Wrong site'}, 422)
            visit(path, {**form, 'password':'wrong-password-123','confirm':'wrong-password-123'}, 422)
            assert 'name="password"' in visit(path, form)
            assert marker.is_file() and 'Wizard site' in visit('/')
        else:
            assert database.is_file() and not marker.exists()
            with sqlite3.connect(database) as db:
                assert db.execute('PRAGMA user_version').fetchone() == (70,)
                assert db.execute('SELECT count(*) FROM core_site_owner').fetchone() == (1,)
                assert db.execute('SELECT count(*) FROM core_schema_migrations').fetchone() == (0,)
                assert db.execute('SELECT count(*) FROM core_database_updates').fetchone() == (0,)
    print(f'WEB_INSTALLER=PASS engine={engine} template=veda schema=70 chromium={browser}', flush=True)
