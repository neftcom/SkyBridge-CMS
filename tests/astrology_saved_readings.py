"""Exercise private interpretation and comparison on the installed site's account and placement routes."""
import http.cookiejar
import re
import secrets
import ssl
import subprocess
import urllib.parse
import urllib.request


def check_saved_readings(php, site, work, env, origin, module, requests):
    def cli(code, data=''):
        subprocess.run([php, '-r', "define('DR',getcwd()); require DR.'/system/install-site.php';"+code],
                       cwd=site, env=env, input=data, text=True, check=True)

    password = secrets.token_urlsafe(27)
    cli("""$db=cms_db(); $hash=cms_account_password(trim(fgets(STDIN))); $module=getenv('CMS_TEST_METHOD');
        cms_transaction($db,static function(PDO $db)use($module,$hash){
            foreach(['reader','neighbor'] as $name) {
                $actor=cms_account_create_inside($db,$name,$name.'@example.test',$hash,true);
                cms_query($db,'INSERT INTO core_account_individual(account_id) VALUES(?)',[$actor]);
                foreach(['chart','interpret','explain'] as $grant)
                    cms_query($db,'INSERT INTO core_account_individual_permissions(account_id,permission) VALUES(?,?)',
                        [$actor,'module.'.$module.'.'.$grant]);
            }
        });
        require_once DR.'/system/ai/client.php';
        cms_ai_master_save(['master_enabled'=>'1','execution_epoch'=>cms_ai_epoch(sps_ai_saved())]);
    """, password+'\n')

    def post(client, url, fields):
        request = urllib.request.Request(url, data=urllib.parse.urlencode(fields).encode(), headers={'Origin': origin})
        return client.open(request).read().decode()

    def value(page, name):
        return re.search(fr'name="{name}" value="([^"]+)"', page)[1]

    def form(page, attribute):
        return next(f.group() for f in re.finditer(r'<form\b[^>]*>.*?</form>', page, re.S) if attribute in f.group().split('>', 1)[0])

    def login(name):
        client = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(
            context=ssl.create_default_context(cafile=str(work/'server.crt'))), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        page = client.open(origin+'/vid/').read().decode()
        post(client, origin+'/account.php', dict(act='login', login=name, password=password, csrf=value(page, 'csrf')))
        return client

    reader = login('reader')
    account = origin+'/account.php?tab=module&module='+module+'&section='
    history = account+'history'
    ids = []
    for day, place in [('2000-01-01', 'Original'), ('2004-07-07', 'Other'), ('2000-01-01', 'Same chart')]:
        chart = form(reader.open(account+'chart').read().decode(), 'data-natal-form')
        page = post(reader, account+'chart', dict(csrf=value(chart,'csrf'), natal_block=value(chart,'natal_block'),
                    natal_mode='remember', birth_date=day, birth_time='12:00:00', zone='UTC', latitude='51.4779', longitude='0', place=place))
        assert 'role="alert"' not in page
        listed = re.findall(r'data-saved-chart="([0-9a-f]{32})"', reader.open(history).read().decode())
        ids.append(next(i for i in listed if i not in ids))

    primary = history+'&natal_id='+ids[0]
    saved = form(reader.open(primary).read().decode(), 'data-saved-reading')
    def fields(saved_form, mode):
        return dict(natal_mode=mode, natal_saved=value(saved_form,'natal_saved'), csrf=value(saved_form,'csrf'),
                    natal_block=value(saved_form,'natal_block'), birth_time='invalid', latitude='invalid')

    start = len(requests)
    page = post(reader, primary, fields(saved,'rules'))
    assert 'data-reading-handbook' in page and 'data-reading-report' not in page and len(requests)==start
    saved = form(page, 'data-saved-reading')
    page = post(reader, primary, fields(saved,'ai'))
    assert 'Fixture compact reading.' in page
    page = post(reader, primary, fields(form(page,'data-saved-reading'),'extended'))
    assert 'data-reading-report' in page and 'Fixture synthesis.' in page and len(requests)==start+2
    forged = fields(form(page,'data-saved-reading'),'extended')
    forged['natal_saved'] = ids[1]
    assert 'data-reading-report' not in post(reader, primary, forged)

    for other, changed in [(ids[1],True),(ids[2],False)]:
        url = account+'analysis&natal_id='+ids[0]+'&natal_other='+other
        page = reader.open(url).read().decode()
        assert 'data-comparison-guides' not in page
        inputs = fields(form(page,'data-saved-reading'),'compare')
        inputs['natal_other'] = other
        result = post(reader, url, inputs)
        guides = re.search(r'<section data-comparison-guides>(.*?)</section>', result, re.S)[1]
        assert ('<details open>' in guides)==changed
        assert guides.count('<details ')==(2 if module=='astro-natal' else 4)
        assert 'Original' in guides and ('Other' if changed else 'Same chart') in guides
        assert '<time>2000-01-01' in guides and ('2004-07-07' in guides)==changed
    assert len(requests)==start+2

    neighbor = login('neighbor')
    assert 'data-saved-reading' not in neighbor.open(primary).read().decode()
    public = origin+'/question?natal_tab=history&natal_id='+ids[0]
    assert 'data-saved-reading' not in neighbor.open(public).read().decode()
    unrelated = form(neighbor.open(account+'chart').read().decode(), 'data-natal-form')
    denied = post(neighbor, primary, dict(forged,csrf=value(unrelated,'csrf'),natal_saved=ids[0]))
    assert 'data-reading-report' not in denied and len(requests)==start+2
    prior = form(reader.open(primary).read().decode(), 'data-saved-reading')
    cli("""$db=cms_db();$module=getenv('CMS_TEST_METHOD');
        cms_query($db,"DELETE FROM core_account_individual_permissions WHERE permission=? AND account_id=(SELECT id FROM core_accounts WHERE login=?)",
            ['module.'.$module.'.interpret','reader']);""")
    revoked = post(reader, primary, fields(prior,'extended'))
    assert 'data-saved-reading' not in revoked and 'data-reading-report' not in revoked and len(requests)==start+2
    cli("""$db=cms_db();$module=getenv('CMS_TEST_METHOD');$id=trim(fgets(STDIN));
        cms_query($db,'UPDATE '.cms_module_prefix($module).'history SET snapshot_json=? WHERE id=?',['{}',$id]);""",ids[2]+'\n')
    damaged = reader.open(history+'&natal_id='+ids[2]).read().decode()
    assert 'role="alert"' in damaged and 'data-saved-reading' not in damaged
    print(module.upper()+'_SAVED_READINGS=PASS local, compact and extended, comparison, matching charts and private ownership')
