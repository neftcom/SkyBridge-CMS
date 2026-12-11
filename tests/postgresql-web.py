"""Loopback HTTPS client and public/owner routes against an installed PostgreSQL site."""
import http.cookiejar
import json
import re
import runpy
from pathlib import Path
import ssl
from installation_https import local_port, serve
import subprocess
import urllib.error
import urllib.parse
import urllib.request


def verify(php, work, site, env, receipt, password, login_password, origin, browser=False, *, packaged=False):
    ctx = json.loads(receipt.read_text())['context']
    pgpass = work / 'runtime.pgpass'
    pgpass.write_text(f"{ctx['host']}:{ctx['port']}:{ctx['database']}:{ctx['roles']['runtime']}:{password}\n")
    pgpass.chmod(0o600)
    if browser:
        source = Path(__file__).resolve().parents[1]
        build = (site / 'VERSION').read_text().splitlines()[1]
        env = dict(env, CMS_VISUALIZER_CANDIDATE=build)
        if not packaged:
            provider = Path(env['CMS_TEST_SPATIAL_SKY_ROOT']) / 'vendor/astronomy-php/library'
            installed = site / 'vendor/astronomy-php/library'
            installed.parent.mkdir(exist_ok=True)
            runpy.run_path(str(source / 'docs/tools/prepare-astro-provider.py'))['stage'](provider, installed)
            subprocess.run([php, source / 'docs/tools/stage-browser-set.php', 'spatial-renderers',
                            source, site, build], env=env, check=True, stdout=subprocess.DEVNULL)
    with serve(php, work, site, dict(env, SKYBRIDGE_PG_SITE_RECEIPT=str(receipt), PGPASSFILE=str(pgpass)), origin) as log:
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
            assert 'data-horary-form' in visit('/horary', client=guest)
            form = visit('/vid/')
            token = re.search(r'name="csrf" value="([^"]+)"', form)
            assert token, 'Owner login form missing'
            visit('/account.php', dict(act='login',login='owner',password=login_password,csrf=token[1]))
            panel = visit('/vid/')
            assert 'class="dash-grid' in panel and 'dash-structure-address' in panel, 'Owner dashboard unavailable'
            assert '<strong>PostgreSQL ' in visit('/vid/core.php?view=runtime')
            fields, enabled = guest_policy()
            assert set(enabled) == {'module.astro-horary.chart','module.astro-jyotish.chart','module.astro-natal.chart','module.astro-prashna.chart', 'module.veda.view_3d', 'module.veda.calculate_sky', 'module.veda.calculate_astrology'}
            visit(access, fields)
            revoked, enabled_now = guest_policy()
            assert not enabled_now and int(revoked['revision']) > int(fields['revision']), 'Revocation was not saved'
            assert 'data-observer-stage' not in visit('/?veda_tool=astrology', client=guest)
            assert 'data-horary-form' not in visit('/horary', client=guest)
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
                        runpy.run_path(str(source / 'tests/astro-natal-browser.py'))['check'](chromium, origin, site, php,
                            dict(env, SKYBRIDGE_PG_SITE_RECEIPT=str(receipt), PGPASSFILE=str(pgpass)), prashna=True)
                        subprocess.run([php, source / 'tests/astro-prashna-parity.php'], cwd=site, env=env, check=True)
                        subprocess.run([php, source / 'tests/astro-jyotish-parity.php'], cwd=site, env=env, check=True)
                        prashna_page = chromium.new_page(ignore_https_errors=True)
                        try:
                            runpy.run_path(str(source / 'tests/astro-prashna-browser.py'))['check'](prashna_page, origin, sky_check, login_password)
                        finally:
                            prashna_page.close()
                        page = chromium.new_page(ignore_https_errors=True)
                        sky_check(page, origin + '/?veda_tool=astrology')
                        menu = page.locator('[data-astrology-methods]')
                        menu.locator('summary').click()
                        expected_utc = page.locator('[data-sky-clock]').get_attribute('title')[:19]
                        with page.expect_navigation() as opened:
                            menu.locator('form[action*="/horary"] button').click()
                        req = opened.value.request
                        transferred = urllib.parse.parse_qs(req.post_data or '')
                        assert transferred.get('latitude') == ['48.86'], (req.method, transferred.get('latitude'))
                        assert req.headers.get('origin') == origin, (req.headers.get('origin'), origin)
                        form = page.locator('[data-horary-form]')
                        assert form.locator('[name=latitude]').input_value().startswith('48.86')
                        assert form.locator('[name=local_time]').evaluate('e=>Date.parse(e.value+"Z")') == page.evaluate('s=>Date.parse(s+"Z")', expected_utc)
                        assert not form.locator('[name=horary_topic], [name=horary_days]').count()
                        form.locator('[name=local_time]').fill('2000-01-01T12:00:01')
                        form.locator('button[value=chart]').click()
                        page.locator('[data-horary-chart] svg').wait_for()
                        assert not page.locator('[data-horary-rules], [data-horary-roles], [data-wheel-preferred-link]').count()
                        wheel_tests = runpy.run_path(str(source / 'tests/astro-wheel-browser.py'))
                        wheel_check = wheel_tests['check']
                        wheel_check(page)
                        form.evaluate('f=>{f.querySelector("button").value="rules";f.requestSubmit(f.querySelector("button"))}')
                        page.locator('[role=status]').first.wait_for()
                        assert not page.locator('[data-horary-rules], [data-horary-roles], [data-wheel-preferred-link]').count()
                        page.goto(origin + '/vid/')
                        page.locator('input[name=login]').fill('owner')
                        page.locator('input[name=password]').fill(login_password)
                        page.locator('form:has(input[name=password]) button').first.click()
                        page.goto(origin + '/horary')
                        form = page.locator('[data-horary-form]')
                        form.locator('[name=latitude]').fill('51.4779')
                        form.locator('[name=longitude]').fill('0')
                        form.locator('[name=local_time]').fill('2000-01-01T12:00:01')
                        form.locator('[name=horary_topic]').select_option('partnership')
                        form.locator('[name=horary_days]').select_option('30')
                        form.locator('button[value=rules]').click()
                        page.locator('[data-horary-rules]').wait_for()
                        assert page.locator('[data-horary-chart] svg').count() == 1
                        page.locator('[data-horary-timing]').wait_for()
                        lunar = page.locator('[data-horary-lunar]')
                        lunar.locator('svg').wait_for()
                        rows = lunar.locator('tbody tr')
                        assert rows.count() > 0
                        assert lunar.locator('svg [data-object-id^="contact-"]').count() == rows.count()
                        assert lunar.locator('svg [data-object-id^="lane-"]').count() == 6
                        page.set_viewport_size({'width': 360, 'height': 780})
                        wheel_check(page, has_preferred=True)
                        wheel_tests['check_horary_roles'](page, 'aspect')
                        for graphic in ('[data-horary-chart] svg', '[data-horary-lunar] svg'):
                            bounds = page.locator(graphic).bounding_box()
                            assert 0 < bounds['width'] and bounds['x'] + bounds['width'] <= 361, bounds
                        page.set_viewport_size({'width': 1280, 'height': 720})
                        assert form.locator('[name=horary_days]').input_value() == '30'
                        assert form.locator('button[value=ai]').count() == 0
                        form.locator('[name=local_time]').fill('2000-01-01T00:00:01')
                        form.locator('[name=horary_days]').select_option('1')
                        for topic, phase in [('career', 'none'), ('journey', 'shared')]:
                            form.locator('[name=horary_topic]').select_option(topic)
                            with page.expect_navigation(wait_until='domcontentloaded') as submitted:
                                form.locator('button[value=rules]').click()
                            assert submitted.value.status == 200, (topic, submitted.value.status)
                            page.locator('[data-horary-roles]').wait_for()
                            wheel_tests['check_horary_roles'](page, phase)
                        print('HORARY_ROLE_LINKS=PASS chart aspect, no aspect and two houses sharing one ruler', flush=True)
                        print('HORARY_WEB=PASS observer transfer, guest chart, denied guest rules, owner local reading, six-lane lunar timeline at 360px', flush=True)
                        page.goto(origin + '/natal')
                        form = page.locator('[data-natal-form]')
                        for name, value in {'birth_date':'2000-01-01','birth_time':'12:00','zone':'UTC',
                                            'latitude':'51.4779','longitude':'0'}.items():
                            form.locator(f'[name="{name}"]').fill(value)
                        form.locator('button[value=rules]').click()
                        page.locator('[data-natal-rules]').wait_for()
                        natal_checks = runpy.run_path(str(source / 'tests/astro-natal-browser.py'))
                        natal_checks['check_house_selection'](page, owner=True)
                        natal_checks['check_pattern_selection'](page, owner=True)
                        print('NATAL_HOUSE_READING=PASS rules link to occupied houses and member planets', flush=True)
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
