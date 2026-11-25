"""Isolated storage migration and media HTTP regression (PHP 8.1+)."""
import hashlib
import json
import os
import shutil
import socket
import subprocess
import tempfile
import time
from http.client import HTTPConnection
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
PHP = shutil.which('php') or 'php'
ENV = {k: v for k, v in os.environ.items() if not k.startswith('SPS_')}


def put(root, path, value):
    p = root / path
    p.parent.mkdir(parents=True, exist_ok=True)
    p.write_bytes(value if isinstance(value, bytes) else value.encode())


def checksums(root):
    return {str(p.relative_to(root)): hashlib.sha256(p.read_bytes()).hexdigest()
            for p in root.rglob('*') if p.is_file() and not p.is_symlink()}


def run(release, old, private, *args, success=True):
    result = subprocess.run([PHP, str(release/'system/cli/migrate-storage.php'), str(old),
                             '--private-dir='+str(private), *args], capture_output=True, env=ENV)
    assert (result.returncode == 0) == success, result.stderr.decode(errors='replace')
    assert not list(release.glob('.sps-migration-*')), 'staging data left behind'


def media_http(release, sample):
    router = release/'router.php'
    router.write_text('''<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (preg_match('~^/data(?:/|$)~i',rawurldecode($path))) {http_response_code(403);return;}
require __DIR__.'/system/storage/media-http.php';
sps_serve_media(__DIR__,$path);
''')
    with socket.socket() as probe:
        probe.bind(('127.0.0.1',0)); port=probe.getsockname()[1]
    p = subprocess.Popen([PHP,'-S',f'127.0.0.1:{port}','-t',str(release),str(router)],
                         stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, env=ENV)
    try:
        for _ in range(100):
            try:
                with socket.create_connection(('127.0.0.1',port),.2): break
            except OSError: time.sleep(.03)
        else: raise AssertionError('PHP server did not start')
        def request(path, method='GET', headers=None):
            conn=HTTPConnection('127.0.0.1',port,timeout=5)
            try:
                conn.request(method,path,headers=headers or {})
                res=conn.getresponse()
                return res.status, dict(res.getheaders()), res.read()
            finally: conn.close()
        url='/files/news/sample%20document.pdf'
        status, headers, body=request(url)
        assert status==200 and body==sample and headers['Content-Type']=='application/pdf'
        assert request(url,'HEAD')[2]==b'' and request(url,'HEAD')[1]['Content-Length']==str(len(sample))
        assert request(url,headers={'Range':'bytes=0-7'})[::2]==(206,sample[:8])
        assert request(url,headers={'Range':'bytes=-5'})[::2]==(206,sample[-5:])
        assert request(url,headers={'Range':'bytes=999999-'})[0]==416
        assert request(url,headers={'If-None-Match':headers['ETag']})[0]==304
        assert request(url,'POST')[0]==405
        assert request('/data/private/ai/connection.json')[0]==403
        assert request('/files/%2e%2e/private/ai/connection.json')[0]==404
        assert request('/files/unknown.php')[0]==404
        link=release/'data/media/news/linked.pdf'
        link.symlink_to(release/'data/private/ai/connection.json')
        assert request('/files/news/linked.pdf')[0]==404
    finally:
        p.terminate(); p.wait(timeout=5)


if __name__=='__main__':
    with tempfile.TemporaryDirectory(prefix='sps-storage-') as tmp:
        root=Path(tmp); release=root/'release'; old=root/'old'; private=root/'private'
        shutil.copytree(ROOT/'system',release/'system')
        shutil.copytree(ROOT/'data',release/'data')
        put(release,'data/media/deleted.pdf',b'deleted seed')
        marker='on-'+'1'*32
        sample=b'%PDF-1.7\nfixture content\n%%EOF\n'
        fixtures={
            'data/cfg/config.dat':'{"adminPassword":"fixture-hash","header":"Preserved"}',
            'data/cfg/admin-factor.dat':marker,
            'data/cfg/notifications.dat':'fixture log',
            'data/pages/list.dat':'["index","news"]',
            'data/pages/cfg_news.dat':'News<||>News<||><||><||>1<||>newstape<||>0<||>def/template<||>1',
            'data/pages/page_news.dat':'<p>News</p>',
            'data/pages/page_index.dat':'<p>Preserved page</p>',
            'data/bloks/links_gorizont.dat':'fixture menu',
            'data/storage/module.newstape/list.dat':'fixture^Title^^/files/news/sample document.pdf^^^^^^^',
            'data/storage/module.newstape/txt-fixture.dat':'<p>Preserved article</p>',
            'data/storage/module-settings/newstape.dat':'{"amt_rss":"7"}',
            'data/storage/module-settings/showcase.dat':'{"gratitude":"fixture"}',
            'data/storage/contact-pending/pending.dat':'fixture message',
            'data/storage/article-history/page/fixture/old.dat':'fixture revision',
            'data/storage/module.telegram/settings.dat':'{"channel":"fixture"}',
            'files/news/sample document.pdf':sample,
            'robots.txt':'User-agent: *\nDisallow: /private/\n',
            'modules/jobs/cfg.dat':'<?php\n$amt_jobs="9";\nthrow new RuntimeException("must not execute");\n',
        }
        for path, value in fixtures.items(): put(old,path,value)
        put(private,'login/'+marker+'.json','{"fixture":true}')
        put(private,'connection.json','{"key":"fixture-only"}')
        put(private,'backups/2026-11-24.zip',b'fixture archive')
        put(private,'partial-uploads/fixture.part',b'partial')
        original=checksums(old); seed=checksums(release/'data')
        run(release,old,private,'--dry-run')
        assert checksums(release/'data')==seed and checksums(old)==original
        bad=old/'files/news/linked.pdf';bad.symlink_to(old/'data/cfg/config.dat')
        run(release,old,private,success=False)
        bad.unlink()
        assert checksums(release/'data')==seed
        run(release,old,private)
        assert checksums(old)==original
        data=release/'data'
        assert (data/'media/news/sample document.pdf').read_bytes()==sample
        assert not (data/'media/deleted.pdf').exists() and not (release/'files').exists()
        assert (data/'config/config.dat').read_text()==fixtures['data/cfg/config.dat']
        assert (data/'logs/notifications.dat').read_text()=='fixture log'
        assert (data/'navigation/links_gorizont.dat').read_text()=='fixture menu'
        assert json.loads((data/'modules/newstape/config.json').read_text())['amt_rss']=='7'
        assert json.loads((data/'modules/jobs/config.json').read_text())['amt_jobs']=='9'
        assert (data/'private/login'/f'{marker}.json').is_file()
        assert (data/'private/ai/connection.json').stat().st_mode & 0o777==0o600
        assert (data/'backups/2026-11-24.zip').read_bytes()==b'fixture archive'
        assert (data/'temp/partial-uploads/fixture.part').read_bytes()==b'partial'
        assert (data/'modules/contact-inbox/pending.dat').read_text()=='fixture message'
        assert (data/'modules/telegram/settings.dat').is_file()
        assert (data/'history/page/fixture/old.dat').is_file()
        assert (data/'config/site-files/robots.txt').read_text()==fixtures['robots.txt']
        receipt=json.loads((data/'logs/migration.json').read_text())['files']
        assert all(hashlib.sha256((data/k).read_bytes()).hexdigest()==v for k,v in receipt.items())
        run(release,old,private,success=False)
        media_http(release,sample)
        print('OK: dry run, immutable source, failed-link rollback, data migration, literal settings, private state, SHA-256, repeat guard, media GET/HEAD/range/cache and denied paths.')
