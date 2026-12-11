import tempfile, pathlib, subprocess, socket, time, urllib.request, urllib.error, shutil, os, gzip
# Optional isolated Apache/mod_php test (Debian, root in a disposable test environment).
p=pathlib.Path(__file__).resolve().parents[1]; n=0
with tempfile.TemporaryDirectory(prefix='cms-error-http-') as tmp:
    root=pathlib.Path(tmp); root.chmod(0o755); site=root/'site'; site.mkdir(mode=0o755)
    for name in ['error.php','.htaccess','system/core/dictionary.php']:
        (site/name).parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p/name,site/name)
    shutil.copytree(p/'system/locales',site/'system/locales')
    def catalog(name):
        plain=site/'system/locales'/name
        packed=plain.with_name(name+'.gz')
        assert plain.is_file()!=packed.is_file()
        return plain if plain.is_file() else packed
    def set_catalog(path,raw):
        path.write_bytes(gzip.compress(raw,mtime=0) if path.suffix=='.gz' else raw)
    (site/'index.php').write_text("<?php require __DIR__.'/error.php';cms_error_page(404);\n")
    rules='\n'.join('RewriteRule ^fixture-'+str(code)+'$ - [R='+str(code)+',END]' for code in (400,401,403,404,405,429,500,503))
    ht=(site/'.htaccess').read_text();(site/'.htaccess').write_text(ht.replace('RewriteEngine On','RewriteEngine On\n'+rules))
    (site/'data').mkdir();(site/'data'/'layout.json').write_text('PRIVATE-FIXTURE')
    # Exercise the real .htaccess routes against existing harmless sentinels.
    # Actual webhook entrypoints must reject non-POST and cleartext before bootstrap.
    protected=['system/core/presentation-functions.json','docs/release-manifest.json',
               'tests/core-security.php','vid/include/settings-main.php','modules/ai-chat/module.json',
               'modules/ai-chat/locales/en.txt','modules/ai-chat/locales/en.txt.gz','modules/ai-chat/locales/ids.json.gz','modules/ai-chat/block.php',
               'templates/themes.json','templates/base-minimal/locales/ids.json','templates/base-minimal/blocks/core-content.php',
               'templates/base-minimal/components/field-control.php','data/private/core/site.sqlite3']
    for name in protected:
        f=site/name;f.parent.mkdir(parents=True,exist_ok=True)
        f.write_text('<?php echo "PRIVATE-FIXTURE"; ?>' if name.endswith('.php') else 'PRIVATE-FIXTURE')
    hooks=['modules/telegram/assistant-hook.php','modules/news-digest/telegram-hook.php','modules/max/forum-hook.php']
    for name in ['system/telegram-webhook.php','system/messaging/webhook.php',*hooks]:
        f=site/name;f.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p/name,f)

    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
    mods=['mpm_prefork','authz_core','authz_host','dir','mime','rewrite','headers','php8.4']
    text=f'ServerRoot "{tmp}"\nPidFile "{tmp}/httpd.pid"\nListen 127.0.0.1:{port}\nServerName localhost\nUser www-data\nGroup www-data\nErrorLog "{tmp}/error.log"\nLogLevel warn\n'
    for mod in mods:
        if mod=='php8.4':text+='LoadModule php_module /usr/lib/apache2/modules/libphp8.4.so\n'
        else:text+=f'LoadModule {mod}_module /usr/lib/apache2/modules/mod_{mod}.so\n'
    text+=f'TypesConfig /etc/mime.types\nDocumentRoot "{site}"\n<Directory "{site}">\nAllowOverride All\nRequire all granted\n<FilesMatch "\\.php$">\nSetHandler application/x-httpd-php\n</FilesMatch>\n</Directory>\n'
    conf=root/'httpd.conf';conf.write_text(text)
    test=subprocess.run(['apache2','-f',str(conf),'-t'],capture_output=True,text=True);print(test.stderr.strip());test.check_returncode()
    log=open(root/'apache.log','w');proc=subprocess.Popen(['apache2','-f',str(conf),'-DFOREGROUND'],stdout=log,stderr=log,start_new_session=True)
    def request(path,lang='',method='GET',headers=None):
        h={'Accept-Language':lang}|(headers or {})
        q=urllib.request.Request(f'http://127.0.0.1:{port}{path}',headers=h,method=method)
        try:res=urllib.request.urlopen(q,timeout=4)
        except urllib.error.HTTPError as ex:res=ex
        with res:return res.status,dict(res.headers.items()),res.read().decode('utf-8','replace')
    def ck(ok,label):
        global n
        if not ok:raise AssertionError(label)
        n+=1
    try:
        for _ in range(50):
            try:
                request('/error.php');break
            except OSError:time.sleep(.1)
        for lang in ['ru','en','de','fr','it','be']:
            for code in [400,401,403,404,405,429,500,503]:
                status,h,body=request(f'/fixture-{code}',lang)
                ck(status==code,(status,code,lang,body[:300]));ck(h.get('Content-Language')==lang,(code,lang,h));ck(f'<html lang="{lang}">' in body and f'<title>{code} · ' in body,(code,lang,body[:300]));ck(h.get('Cache-Control')=='no-store' and 'noindex' in h.get('X-Robots-Tag',''),(code,h));ck('action="/search"' in body if code==404 else 'action="/search"' not in body,(code,body[:300]));
                status,h,body=request(f'/fixture-{code}',lang,'HEAD');ck(status==code and h.get('Content-Language')==lang and not body,(code,lang,'HEAD',status,h,body[:100]));
        # The omitted regional catalog may not revive an excluded parent.
        for method in ('GET','HEAD'):
            status,h,body=request('/fixture-404','en-US,en;q=0,de;q=0.8',method)
            ck(status==404 and h.get('Content-Language')=='de' and (not body if method=='HEAD' else '<html lang="de">' in body),'excluded parent stays excluded in HTTP '+method)
        for path,lang,status in [('/error.php?code=500&lang=de','en',404),('/missing?lang=fr','en',404),('/fixture-404?lang=it','en',404),('/data/layout.json','be',403),('/templates/404.html','en',404)]:
            st,h,body=request(path,lang);expected='de' if 'lang=de' in path else 'fr' if 'lang=fr' in path else 'it' if 'lang=it' in path else lang
            ck(st==status and h.get('Content-Language')==expected and 'PRIVATE-FIXTURE' not in body,(path,st,h,body[:200]))
        for path in ['/system/locales/ids.json','/system/locales/ru.txt','/system/locales/ids.json.gz','/system/locales/ru.txt.gz']:
            status,h,body=request(path,'en')
            ck(status==403 and h.get('Content-Language')=='en' and 'language_native' not in body,'shared locale files cannot be downloaded directly')
        for name in protected:
            for method in ('GET','HEAD'):
                status,h,body=request('/'+name,'en',method)
                ck(status==403 and 'PRIVATE-FIXTURE' not in body and (not body if method=='HEAD' else True),(name,method,status))
        for name in hooks:
            for method in ('GET','HEAD'):
                status,h,body=request('/'+name,'en',method)
                ck(status==405 and h.get('Allow')=='POST',(name,method,status))
            status,h,body=request('/'+name,'en','POST')
            ck(status==403 and 'PRIVATE-FIXTURE' not in body,(name,'insecure POST',status))
        # Apache-generated denials must retain explicit language even if the
        # internal redirect does not carry the original QUERY_STRING.
        for path,code in [('/fixture-404?lang=it',404),('/data/layout.json?lang=de',403),('/system/locales/ru.txt?lang=fr',403)]:
            expected=path.rsplit('=',1)[1]
            for method in ('GET','HEAD'):
                st,h,body=request(path,'en',method,{'Cookie':'cms_lang=be'})
                ck(st==code and h.get('Content-Language')==expected and (not body if method=='HEAD' else f'<html lang="{expected}">' in body),(path,method,st,h,body[:120]))
        status,h,body=request('/error.php','fr',headers={'Redirect-Status':'500','Cookie':'cms_lang=be'});ck(status==404 and h.get('Content-Language')=='be','no status spoof; cookie preference')
        status,h,body=request('/fixture-500','de',headers={'Cookie':'cms_lang=%3Cscript%3E'});ck(status==500 and h.get('Content-Language')=='de' and '<script>' not in body,'invalid cookie ignored')
        index_file=catalog('ids.json');saved=index_file.read_bytes()
        try:
            index_file.unlink()
            status,h,body=request('/fixture-503','de');ck(status==503 and '<title>503</title>' in body and 'Locale file' not in body,'missing index preserves status')
            set_catalog(index_file,b'{invalid')
            status,h,body=request('/fixture-500','fr');ck(status==500 and '<title>500</title>' in body and 'invalid' not in body,'malformed index preserves status')
        finally:index_file.write_bytes(saved)
        lang_file=catalog('de.txt');saved=lang_file.read_bytes()
        try:
            set_catalog(lang_file,b'Deutsch\nGerman\n')
            status,h,body=request('/fixture-503','de');ck(status==503 and h.get('Content-Language')=='ru' and '<html lang="ru">' in body and '<title>503 · ' in body,'truncated selected language uses Russian fallback while preserving status')
        finally:lang_file.write_bytes(saved)
        # If the handler itself fails, Apache should terminate internal redirect
        # processing and not publish a custom static file.
        (site/'.htaccess').write_text(ht.replace('RewriteEngine On','RewriteEngine On\nRewriteRule ^error\\.php$ - [R=500,END]\n'+rules))
        status,h,body=request('/fixture-404','en');print('Failure injection (web server error handler fails):',status,'bytes',len(body.encode()));ck(status==404 and '<title>404' in body,'Apache preserves the original error on handler failure')
        print(f'PASS: {n} Apache HTTP assertions (48 localized status combinations, 48 HEAD requests, direct application render, language/status spoof checks, protected paths, webhook method/transport refusals and failure injection; no CMS/DB present).')
    finally:
        proc.terminate();proc.wait(timeout=5);log.close()
