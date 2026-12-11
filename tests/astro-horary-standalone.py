"""Install and use a question chart with only its module, the base theme and a pinned ephemeris."""
import http.cookiejar
import os
from pathlib import Path
import re
import runpy
import shutil
import ssl
import subprocess
import sys
import tempfile
import urllib.parse
import urllib.request
from installation_https import local_port, serve

source = Path(__file__).resolve().parents[1]
ephemeris = Path(sys.argv[1]).resolve(strict=True)
method = sys.argv[2] if len(sys.argv) > 2 else 'horary'
if method not in ('horary', 'prashna'):
    raise SystemExit('Expected horary or prashna')
module = 'astro-' + method
php = shutil.which('php')
with tempfile.TemporaryDirectory(prefix='cms-horary-standalone-') as name:
    work = Path(name)
    site = work / 'site'
    shutil.copytree(source, site, ignore=shutil.ignore_patterns('.git', '.github', 'docs', 'tests', 'downloads',
                                                               'modules', 'veda', 'vendor'))
    # Theme partials are packaged separately under their own namespace.
    for member in ('modules/' + module, 'templates/base-minimal/modules/' + module):
        shutil.copytree(source / member, site / member)
    installed = site / 'vendor/astronomy-php/library'
    installed.parent.mkdir(parents=True)
    runpy.run_path(str(source / 'docs/tools/prepare-astro-provider.py'))['stage'](ephemeris, installed)
    origin = f'https://127.0.0.1:{local_port()}'
    env = dict(os.environ, SPS_SITE_URL=origin, CMS_TEST_METHOD=module)
    setup = """define('DR',getcwd()); require DR.'/system/install-site.php';
        $module=getenv('CMS_TEST_METHOD');
        $choice=['mode'=>'manual','blocks'=>['geometry','position','astronomy','astrology'],
                 'modules'=>[$module],'public_features'=>['module.'.$module.'.chart'],
                 'module_pages'=>[['slug'=>'question','module'=>$module,'title'=>'Question chart','config'=>[]]]];
        sps_install_site(DR,'Horary','owner@example.test',getenv('SPS_SITE_URL'),bin2hex(random_bytes(16)),null,$choice);
        if(cms_site_config(cms_db())['template']!=='base-minimal') exit(2);"""
    subprocess.run([php, '-r', setup], cwd=site, env=env, check=True)
    if method == 'horary':
        subprocess.run([php, source / 'tests/astro-horary-contacts.php'], cwd=site, env=env, check=True)
    subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1','-subj','/CN=127.0.0.1',
                    '-addext','subjectAltName=IP:127.0.0.1','-keyout','server.key','-out','server.crt'],
                   cwd=work, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    client = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(
        context=ssl.create_default_context(cafile=str(work / 'server.crt'))), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    with serve(php, work, site, env, origin):
        url = origin + '/question'
        form = client.open(url).read().decode()
        def field(name):
            return re.search(fr'name="{name}" value="([^"]+)"',form)[1]
        data = urllib.parse.urlencode(dict(csrf=field('csrf'), **{method+'_block':field(method+'_block'), method+'_mode':'chart'},
            local_time='2000-01-01T12:00:00',zone='UTC',offset='',latitude='51.4779',longitude='0')).encode()
        response=client.open(urllib.request.Request(url,data=data,headers={'Origin':origin})).read().decode()
        if method == 'horary':
            assert 'data-horary-chart' in response and '<svg' in response and '280.3689209233' in response
            assert 'data-horary-rules' not in response
            # The HTTP client never executes JavaScript. The same aspect data stays readable in the table.
            assert 'data-wheel-key="aspect-0"' in response and 'data-layer-id="wheel-orbs" display="none"' in response
            for asset in ('wheel-selection.css', 'wheel-selection.js'):
                path = '/templates/admin/assets/astrology/' + asset
                assert client.open(origin + path).read() == (source / path.lstrip('/')).read_bytes()
        else:
            assert 'data-prashna-division="D1"' in response and 'data-prashna-division="D9"' in response
            assert 'data-prashna-panchang' in response and 'data-object-id="boundary-0"' in response
            assert 'data-prashna-rules' not in response
    print(method.upper() + '_STANDALONE=PASS base-minimal, one installed method, public chart, J2000 ephemeris')
