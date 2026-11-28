"""Read public pages from a temporary loopback site and check their local links."""
import argparse
from collections import defaultdict
from html.parser import HTMLParser
from http.client import HTTPConnection
from pathlib import Path
from tempfile import TemporaryDirectory
from urllib.parse import parse_qs, quote, unquote, urljoin, urlsplit
from xml.etree.ElementTree import fromstring
import importlib.util
import json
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
        names = {'a': ('href',), 'link': ('href',), 'img': ('src',), 'script': ('src',),
                 'source': ('src',), 'video': ('src', 'poster'), 'audio': ('src',),
                 'iframe': ('src',), 'embed': ('src',), 'object': ('data',)}.get(tag, ())
        values = dict(attrs)
        for name in names:
            address = values.get(name)
            if address and not address.startswith('#'):
                self.targets.add(address)


def verify_asset(site, target, get, aliases):
    """Validate bytes, not merely a successful HTTP response."""
    parts = urlsplit(target)
    path = unquote(parts.path)
    media = path.startswith('/files/')
    relative = path[7:] if media else path.lstrip('/')
    file = (site / ('data/media/' + relative if media else relative)).resolve()
    assert file.is_relative_to(site), path
    query = parse_qs(parts.query, keep_blank_values=True)
    presets = {'thumb': 320, 'card': 720, 'large': 1440}
    variant = query.get('variant', [])
    preset = variant[0] if media and len(variant) == 1 and variant[0] in presets else None
    if media and not file.is_file() and relative in aliases:
        canonical = aliases[relative]
        file = (site / 'data/media' / canonical).resolve()
        assert file.is_relative_to(site / 'data/media') and file.is_file(), target
        _, headers = get(target, expected=302, with_headers=True)
        expected = '/files/' + quote(canonical, safe='/') + ('?variant=' + preset if preset else '')
        assert headers.get('Location') == expected, (target, headers)
        target = expected
    if not file.is_file():
        return False
    body, headers = get(target, with_headers=True)
    original = file.read_bytes()
    if body != original:
        # The media handler can return a smaller WebP derivative, or fall
        # back to the original when no valid derivative is available.
        assert preset and file.suffix.lower() in {'.jpg', '.jpeg', '.png', '.webp'}, target
        assert headers.get('Content-Type') == 'image/webp', target
        assert 12 <= len(body) < len(original) and body[:4] == b'RIFF' and body[8:12] == b'WEBP', target
        assert int.from_bytes(body[4:8], 'little') + 8 == len(body), target
    return True


def crawl(site, port, require_downloads):
    def get(path, method='GET', expected=200, content_type=None, with_headers=False):
        conn = HTTPConnection('127.0.0.1', port, timeout=15)
        try:
            conn.request(method, quote(path, safe='/%?&=:+,.;@~-'))
            response = conn.getresponse()
            assert response.status == expected, (path, method, response.status)
            if content_type:
                assert content_type in response.getheader('Content-Type', ''), (path, method)
            body = response.read()
            if method == 'HEAD':
                assert not body, path
            return (body, dict(response.getheaders())) if with_headers else body
        finally:
            conn.close()

    urls = [node.text for node in fromstring(get('/sitemap.xml')).findall('.//{*}loc')]
    assert urls and len(set(urls)) == len(urls), 'Empty sitemap or duplicate URL'
    get('/sitemap.xml', 'HEAD', content_type='application/xml')
    # Validate all public feeds as actual XML and JSON, not just HTTP 200.
    for key in ('news', 'jobs', 'scientific', 'events'):
        rss_path, json_path = f'/{key}-rss.xml', f'/{key}-feed.json'
        rss = fromstring(get(rss_path, content_type='application/rss+xml'))
        feed = json.loads(get(json_path, content_type='application/feed+json'))
        assert rss.tag == 'rss' and feed['version'] == 'https://jsonfeed.org/version/1.1', key
        channel = rss.find('channel')
        assert channel.findtext('title') == feed['title'], key
        assert channel.findtext('link') == feed['home_page_url'], key
        entries = channel.findall('item')
        assert len(entries) == len(feed['items']), key
        ids = set()
        for entry, item in zip(entries, feed['items']):
            assert entry.findtext('link') == item['url'] and entry.findtext('guid') == item['id'], key
            assert entry.findtext('title') == item['title'] and item['id'] not in ids, key
            ids.add(item['id'])
            target = urlsplit(item['url'])
            get(target.path + ('?' + target.query if target.query else ''))
        for path, kind in ((rss_path, 'application/rss+xml'), (json_path, 'application/feed+json')):
            get(path, 'HEAD', content_type=kind)
            get(path, 'POST', expected=405)
    get('/search?q=геомеханика')
    get('/search?q=геомеханика&kind=document')
    get('/search?q[]=bad', expected=400)
    get('/search?q=test&kind=unknown', expected=400)
    get('/search?q=test&p=0', expected=400)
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
    alias_file = site / 'data/modules/newstape/media-aliases.json'
    aliases = json.loads(alias_file.read_text(encoding='utf-8'))['aliases'] if alias_file.is_file() else {}
    missing = []
    assets = 0
    for target in sorted(links):
        path = unquote(urlsplit(target).path)
        if Path(path).suffix.lower() in {'.jpg','.jpeg','.png','.svg','.webp','.ico','.gif','.js','.css','.pdf','.doc','.docx','.zip','.woff','.woff2','.txt','.mp4'} and path not in {'/robots.txt', '/ads.txt', '/.well-known/security.txt'}:
            assets += 1
            if not verify_asset(site, target, get, aliases):
                if require_downloads or Path(path).suffix.lower() != '.pdf' or not path.startswith('/files/'):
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
if (preg_match('~^/(?:sitemap\.xml|(?:news|jobs|events|scientific)-(?:feed\.json|rss\.xml)|feeds/[a-z][a-z0-9]*(?:-[a-z0-9]+)*/(?:rss\.xml|feed\.json))$~D',$path))
    require 'modules/publication/serve.php';
else require 'index.php';
""")
        with panel.server(site, temp, router=router) as port:
            crawl(site, port, args.require_downloads)
