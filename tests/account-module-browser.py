"""Install three account modules in the base theme and exercise their scoped views over HTTPS."""
import os
from pathlib import Path
import runpy
import shutil
import subprocess
import sys
import tempfile
from playwright.sync_api import sync_playwright
from account_module_panels import check_panels
from browser_runtime import launch_chromium
from installation_https import local_port, serve

source = Path(__file__).resolve().parents[1]
ephemeris = Path(sys.argv[1]).resolve(strict=True)
php = shutil.which('php')
with tempfile.TemporaryDirectory(prefix='cms-account-module-test-') as name:
    work = Path(name)
    site = work / 'site'
    shutil.copytree(source, site, ignore=shutil.ignore_patterns('.git', '.github', 'docs', 'tests', 'downloads','vendor'))
    provider = site / 'vendor/astronomy-php/library'
    provider.parent.mkdir(parents=True)
    runpy.run_path(str(source/'docs/tools/prepare-astro-provider.py'))['stage'](ephemeris, provider)
    origin = f'https://127.0.0.1:{local_port()}'
    env = dict(os.environ, SPS_SITE_URL=origin)

    def cli(code, stdin=''):
        subprocess.run([php,'-r',"define('DR',getcwd()); require DR.'/system/install-site.php';"+code],
                       cwd=site, env=env, input=stdin, text=True, check=True)

    cli("""$choice=['mode'=>'manual','blocks'=>['geometry','position','astronomy','astrology'],
        'modules'=>['ai-chat','astro-natal','payments'],'public_features'=>['module.astro-natal.chart'],
        'module_pages'=>[['slug'=>'natal','module'=>'astro-natal','title'=>'Natal','config'=>[]],
            ['slug'=>'second','module'=>'astro-natal','title'=>'Second natal','config'=>[]],
            ['slug'=>'offers','module'=>'payments','title'=>'Offers','config'=>['payment_view'=>'catalog']],
            ['slug'=>'messages','module'=>'ai-chat','title'=>'Messages','config'=>[]]]];
        sps_install_site(DR,'Tab fixture','owner@example.test',getenv('SPS_SITE_URL'),bin2hex(random_bytes(16)),null,$choice);
        """)
    subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1','-subj','/CN=127.0.0.1',
                    '-addext','subjectAltName=IP:127.0.0.1','-keyout','server.key','-out','server.crt'],
                   cwd=work, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    with serve(php,work,site,env,origin) as log, sync_playwright() as pw:
        browser = launch_chromium(pw)
        try:
            runpy.run_path(str(source/'tests/astro-natal-browser.py'))['check'](browser,origin,site,php,env)
            check_panels(browser,origin,site,php,env,['ai-chat','astro-natal','payments'])
        except Exception:
            for line in log.read_text().splitlines():
                if any(k in line for k in ('Fatal error','Warning:', 'SQLSTATE','CMS:')):
                    print(line.split('Stack trace')[0][:400])
            raise
        finally:
            browser.close()
    print('ACCOUNT_MODULE_TABS=PASS independent manifests, duplicate placements, desktop/mobile layout, scoped orders and AI analytics, grant revocation')
