"""Read public pages from a temporary loopback site and check their local links."""
import argparse
from collections import defaultdict
from html.parser import HTMLParser
from http.client import HTTPConnection
from pathlib import Path
from tempfile import TemporaryDirectory
from urllib.parse import quote, unquote, urljoin, urlsplit
from xml.etree.ElementTree import fromstring
import importlib.util
import shutil
import sys

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('panel', ROOT / 'tests/panel-workflows.py')
panel = importlib.util.module_from_spec(spec)
sys.dont_write_bytecode = True
spec.loader.exec_module(panel)


class Links(HTMLParser):
    def __init__(self):
        super().__init__()
        self.targets = set()

    def handle_starttag(self, tag, attrs):
        attr = {'a': 'href', 'link': 'href', 'img': 'src', 'script': 'src', 'source': 'src'}.get(tag)
        address = dict(attrs).get(attr)
        if address and not address.startswith('#'):
            self.targets.add(address)


def crawl(site, port, require_downloads):
    def get(path):
        conn = HTTPConnection('127.0.0.1', port, timeout=15)
        try:
            conn.request('GET', quote(path, safe='/%?&=:+,.;@~-'))
            response = conn.getresponse()
            assert response.status == 200, (path, response.status)
            return response.read()
        finally:
            conn.close()

    urls = [node.text for node in fromstring(get('/sitemap.xml')).findall('.//{*}loc')]
    assert urls and len(set(urls)) == len(urls), 'Empty sitemap or duplicate URL'
    hosts = {urlsplit(u).hostname for u in urls}
    assert len(hosts) == 1
    bare = next(iter(hosts)).removeprefix('www.')
    hosts = {bare, 'www.' + bare}
    links = defaultdict(set)
    visited = set()
    for url in urls:
        parts = urlsplit(url)
        page = parts.path + ('?' + parts.query if parts.query else '')
        body = get(page).decode()
        assert '<html' in body.lower() and 'Fatal error' not in body, page
        parsed = Links()
        parsed.feed(body)
        assert not any(any(legacy in urlsplit(address).path.lower() for legacy in
                           ('jquery-3.6.0.min.js', 'jquery.fancybox', 'jquery.maskedinput',
                            'owl.carousel', 'clipboard.min.js')) for address in parsed.targets), page
        visited.add(page)
        for address in parsed.targets:
            target = urlsplit(urljoin(url, address))
            if target.scheme in ('http','https') and target.hostname in hosts:
                links[target.path + ('?' + target.query if target.query else '')].add(page)
    missing = []
    assets = 0
    for target in sorted(links):
        path = unquote(urlsplit(target).path)
        if Path(path).suffix.lower() in {'.jpg','.jpeg','.png','.svg','.webp','.ico','.gif','.js','.css','.pdf','.doc','.docx','.zip','.woff','.woff2'}:
            assets += 1
            file = (site / ('data/media/' + path[7:] if path.startswith('/files/') else path.lstrip('/'))).resolve()
            assert file.is_relative_to(site), path
            if file.is_file():
                assert get(target) == file.read_bytes(), target
            if not file.is_file():
                if require_downloads or file.suffix.lower() != '.pdf' or not path.startswith('/files/'):
                    raise AssertionError((target, sorted(links[target])))
                missing.append(target)
        elif target not in visited and not path.startswith(('/vid/','/modules/')):
            get(target)
    print(f'{len(urls)} pages, {len(links)} internal targets, {assets} assets and downloads, {len(missing)} missing archive PDFs')
    for path in missing:
        print('  '+unquote(path))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('php', nargs='?', default='php')
    parser.add_argument('--require-downloads', action='store_true')
    args = parser.parse_args()
    panel.PHP = shutil.which(args.php) or str(Path(args.php).resolve())
    with TemporaryDirectory() as tmp:
        temp = Path(tmp)
        site = temp / 'site'
        shutil.copytree(ROOT, site, ignore=shutil.ignore_patterns('.git', '__pycache__'))
        router = temp / 'public-router.php'
        router.write_text(r"""<?php
$root=$_SERVER['DOCUMENT_ROOT'];
chdir($root);
$_SERVER['HTTPS']='on';
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$decoded=rawurldecode($path);
if (preg_match('~^/(?:data|system|tests|docs)(?:/|$)~i',$decoded)) {http_response_code(403);return;}
if (!str_starts_with($decoded,'/files/') && preg_match('~\.(?:jpg|jpeg|png|svg|webp|ico|gif|js|css|woff|woff2|ttf|eot)$~iD',$decoded)
    && is_file($root.$decoded) && str_starts_with(realpath($root.$decoded),$root.'/')) return false;
if (preg_match('~^/(?:sitemap\.xml|(?:news|jobs|events|scientific)-(?:feed\.json|rss\.xml))$~D',$path))
    require 'modules/publication/serve.php';
else require 'index.php';
""")
        with panel.server(site, temp, router=router) as port:
            crawl(site, port, args.require_downloads)
