"""Install a single astrology method on the base theme and exercise its public chart and protected rules."""
import argparse
import hashlib
import json
from astrology_report_provider import report_provider, ENABLE_TASK, DISABLE_AI
import http.cookiejar
import os
from pathlib import Path
import re
import runpy
import secrets
import shutil
import ssl
import subprocess
import tempfile
import urllib.parse
import urllib.request
from installation_https import local_port, serve

source = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('input', type=Path, help='Pinned ephemeris directory, or clean ZIP when --sha256 is supplied')
parser.add_argument('method', nargs='?', choices=['horary','natal','prashna','jyotish'], default='horary')
parser.add_argument('--sha256', help='Expected clean ZIP digest')
args = parser.parse_args()
input_path = args.input.resolve(strict=True)
method = args.method
module = 'astro-' + method
php = shutil.which('php')
with tempfile.TemporaryDirectory(prefix='cms-horary-standalone-') as name:
    work = Path(name)
    site = work / 'site'
    fixture_root = source
    if args.sha256:
        from clean_package_fixture import unpack
        fixture_root = work / 'clean-archive'
        unpack(input_path, args.sha256, fixture_root)
    shutil.copytree(fixture_root, site, ignore=shutil.ignore_patterns('.git', '.github', 'docs', 'tests', 'downloads',
                                                                     'modules', 'veda', 'vendor'))
    for member in ('modules/' + module, 'templates/base-minimal/modules/' + module):
        shutil.copytree(fixture_root / member, site / member)
    installed = site / 'vendor/astronomy-php/library'
    installed.parent.mkdir(parents=True)
    if args.sha256:
        shutil.copytree(fixture_root / 'vendor/astronomy-php/library', installed)
    else:
        runpy.run_path(str(source / 'docs/tools/prepare-astro-provider.py'))['stage'](input_path, installed)
    def core_files(site_root):
        root = site_root / 'system'
        return {p.relative_to(root): hashlib.sha256(p.read_bytes()).digest() for p in root.rglob('*') if p.is_file()}

    before = core_files(fixture_root)
    assert before == core_files(site), 'Standalone composition omitted or changed a core file'
    assert [p.name for p in (site / 'modules').iterdir()] == [module]
    password = secrets.token_urlsafe(27)
    origin = f'https://127.0.0.1:{local_port()}'
    env = dict(os.environ, SPS_SITE_URL=origin, CMS_TEST_METHOD=module)
    setup = """define('DR',getcwd()); require DR.'/system/install-site.php';
        $module=getenv('CMS_TEST_METHOD');
        $choice=['mode'=>'manual','blocks'=>['geometry','position','astronomy','astrology'],
                 'modules'=>[$module],'public_features'=>['module.'.$module.'.chart'],
                 'module_pages'=>[['slug'=>'question','module'=>$module,'title'=>'Question chart','config'=>[]]]];
        sps_install_site(DR,'Horary','owner@example.test',getenv('SPS_SITE_URL'),trim(fgets(STDIN)),null,$choice);
        if(cms_site_config(cms_db())['template']!=='base-minimal') exit(2);"""
    subprocess.run([php, '-r', setup], cwd=site, env=env, input=password+'\n', text=True, check=True)
    if method == 'horary':
        subprocess.run([php, source / 'tests/astro-horary-contacts.php'], cwd=site, env=env, check=True)
    subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1','-subj','/CN=127.0.0.1',
                    '-addext','subjectAltName=IP:127.0.0.1','-keyout','server.key','-out','server.crt'],
                   cwd=work, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    client = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(
        context=ssl.create_default_context(cafile=str(work / 'server.crt'))), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    def revoke_ai():
        subprocess.run([php, '-r', DISABLE_AI], cwd=site, env=env, check=True)
    with report_provider(env, revoke_ai) as requests, serve(php, work, site, env, origin):
        url = origin + '/question?lang=sa'
        form = client.open(url).read().decode()
        def field(name, html):
            return re.search(fr'name="{name}" value="([^"]+)"', html)[1]
        def chart_form(page):
            return next(f for f in re.findall(r'<form\b.*?</form>', page, re.S) if f'name="{prefix}_block"' in f)

        def post(url, values):
            data = urllib.parse.urlencode(values).encode()
            return client.open(urllib.request.Request(url, data=data, headers={'Origin':origin})).read().decode()
        assert 'संस्कृतम्' in form and re.search(r'lang="sa"', form), 'Sanskrit must be selectable and active'
        prefix = 'natal' if method == 'jyotish' else method
        form = chart_form(form)
        values = {prefix+'_block':field(prefix+'_block', form), prefix+'_mode':'chart', 'csrf':field('csrf', form),
                  'zone':'UTC', 'offset':'', 'latitude':'51.4779', 'longitude':'0'}
        if method in ('natal','jyotish'):
            values.update(birth_date='2000-01-01', birth_time='12:00:00')
            if method == 'jyotish':
                values.update(jy_varga='60', jy_layout='south')
        else:
            values['local_time'] = '2000-01-01T12:00:00'
        response = post(url, values)
        if method == 'horary':
            assert 'data-horary-chart' in response and '<svg' in response and '280.3689209233' in response
            assert 'data-horary-rules' not in response
            # The HTTP client never executes JavaScript. The same aspect data stays readable in the table.
            assert 'data-wheel-key="aspect-0"' in response and 'data-layer-id="wheel-orbs" display="none"' in response
            for asset in ('wheel-selection.css', 'wheel-selection.js'):
                path = '/templates/admin/assets/astrology/' + asset
                assert client.open(origin + path).read() == (fixture_root / path.lstrip('/')).read_bytes()
        elif method == 'prashna':
            assert 'data-prashna-division="D1"' in response and 'data-prashna-division="D9"' in response
            assert 'data-prashna-panchang' in response and 'data-object-id="boundary-0"' in response
            assert 'data-prashna-rules' not in response
        elif method == 'natal':
            assert 'data-natal-chart' in response and 'data-natal-matrix' in response
            assert '280.3689209233' in response and 'data-natal-rules' not in response
        else:
            assert 'data-jyotish-map="60" data-layout="south"' in response, response[-600:]
            assert 'data-jyotish-periods="vimshottari"' in response and 'data-jyotish-periods="yogini"' in response
            assert 'data-jyotish-ashtakavarga' in response and '<td>337</td>' in response
            assert 'data-jyotish-sarva-reading' not in response
            assert 'data-jyotish-strength' in response and 'data-jyotish-reading' not in response
        marker = 'data-jyotish-reading' if method == 'jyotish' else f'data-{method}-rules'
        values[prefix+'_mode'] = 'rules'
        if method == 'horary':
            values.update(horary_topic='partnership', horary_days='1')
        values['csrf'] = field('csrf', chart_form(client.open(url).read().decode()))
        denied = post(url, values)
        assert marker not in denied and 'data-reading-handbook' not in denied
        values.update({prefix+'_mode': 'extended', 'csrf': field('csrf', chart_form(client.open(url).read().decode()))})
        assert 'data-reading-report' not in post(url, values) and not requests
        values[prefix+'_mode'] = 'rules'
        login = client.open(origin+'/vid/').read().decode()
        post(origin+'/account.php', dict(act='login', login='owner', password=password, csrf=field('csrf', login)))
        owner_form = chart_form(client.open(url).read().decode())
        assert 'value="rules"' in owner_form
        values['csrf'] = field('csrf', owner_form)
        result = post(url, values)
        assert marker in result and '<svg' in result, f'Missing {method} chart or local interpretation'
        if method=='jyotish': assert 'data-jyotish-sarva-reading' in result
        expected = {
            'horary': ['house-lord', 'horary-contact'], 'natal': ['elements-modes', 'house-groups', 'natal-hemispheres'],
            'prashna': ['house-lord', 'lunar-divisions'],
            'jyotish': ['house-lord', 'birth-dasha', 'positional-strength', 'raw-sarva']
        }[method]
        assert 'data-reading-handbook' in result and all('SkyBridge 1 · '+key in result for key in expected)
        guides = json.loads((site / 'system/core/service-blocks/astrology/guide-sa.json').read_text())
        if method == 'natal':
            catalog = site / 'modules/astro-natal/locales'
            slot = json.loads((catalog / 'ids.json').read_text())['hemisphere_distribution']
            guides['natal-hemispheres'] = [(catalog / 'sa.txt').read_text().splitlines()[slot - 1]]
            assert result.count('data-natal-hemisphere-rule') == 2
        assert all(guides[key][0] in result for key in expected), 'Native handbook headings in actual results'
        assert 'value="ai"' not in owner_form and 'value="extended"' not in owner_form
        subprocess.run([php, '-r', ENABLE_TASK], cwd=site, env=env, check=True)
        guest = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(
            context=ssl.create_default_context(cafile=str(work / 'server.crt'))), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        guest_form = chart_form(guest.open(url).read().decode())
        assert 'value="extended"' not in guest_form
        forged = dict(values, csrf=field('csrf', guest_form))
        forged[prefix+'_mode'] = 'extended'
        guest_reply = guest.open(urllib.request.Request(url, data=urllib.parse.urlencode(forged).encode(), headers={'Origin': origin})).read().decode()
        assert 'data-reading-report' not in guest_reply and 'data-reading-handbook' not in guest_reply and not requests
        def request_mode(mode):
            form = chart_form(client.open(url).read().decode())
            assert 'value="extended"' in form
            values.update({prefix+'_mode': mode, 'csrf': field('csrf', form)})
            return post(url, values)
        assert 'Fixture compact reading.' in request_mode('ai')
        report = request_mode('extended')
        assert 'data-reading-report' in report and 'Fixture synthesis.' in report and 'Fixture limits.' in report
        assert [s['reference']['id'] for s in requests[-1]['sections']] == expected
        assert all('Test reading '+key in report for key in expected)
        assert list(sorted(expected, key=lambda key: report.index('Test reading '+key))) == expected
        assert requests[-1]['language'] == 'sa'
        packet = json.dumps(requests[-1])
        assert all(key not in packet for key in ('birth_date','latitude','longitude','email','actor_id','2000-01-01','51.4779'))
        invalid = request_mode('extended')
        assert 'data-reading-report' not in invalid and 'data-reading-handbook' in invalid and len(requests)==3
        revoked = request_mode('extended')
        assert 'Fixture synthesis.' not in revoked and 'data-reading-report' not in revoked and len(requests)==4
        assert 'value="extended"' not in chart_form(client.open(url).read().decode())
        if method in ('natal','jyotish'):
            from astrology_saved_readings import check_saved_readings
            check_saved_readings(php, site, work, env, origin, module, requests)
    assert before == core_files(site), 'Installing or using the method changed system files'
    print(method.upper() + '_STANDALONE=PASS base-minimal, one method, unchanged core, guest chart, owner rules, handbook, compact and extended AI')
