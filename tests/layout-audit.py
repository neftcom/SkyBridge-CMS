"""Check directory ownership, legacy URL compatibility and safe route dispatch."""
import json
import os
import re
import shutil
import socket
import subprocess
import time
from http.client import HTTPConnection
from pathlib import Path
from tempfile import TemporaryDirectory
from urllib.parse import quote, unquote, urlsplit

ROOT = Path(__file__).resolve().parents[1]
PHP = shutil.which(os.environ.get("PHP", "php"))
assert PHP, "PHP CLI is required"
for obsolete in ("pages", "expert", "files", "bin", "favicon.svg", "sps-favicon-1.png"):
    assert not (ROOT / obsolete).exists(), obsolete
for name in ("401.html", "403.html", "404.html", "500.html", "refer.html"):
    path = ROOT / "templates" / name
    assert path.is_file() and b"<?php" not in path.read_bytes(), name
for name in ("ban.php", "ipban.php", "template_not_found.php"):
    assert (ROOT / "templates" / name).is_file(), name
for name in ("start.php", "end.php", "chrome.php", "assets/panel.css"):
    assert (ROOT / "templates/admin" / name).is_file(), name
for file in (ROOT / "vid/include").rglob("*"):
    assert not file.is_file() or file.suffix == ".php", file
assert not list((ROOT / "data").rglob("*.php")), "Executable PHP in data"
# Runtime admin CSS is maintained directly. No dead modal/cookie scripts or
# historical build toolchain in a clean deployment.
assert not (ROOT / 'templates/admin/build').exists()
for old in ('windows/windows.css','windows/windows.js','mcookie_1.0.js'):
    assert not (ROOT / 'templates/admin/assets' / old).exists(), old
    assert old not in (ROOT / 'templates/admin/start.php').read_text(), old
assert (ROOT / "data/pages/list.dat").is_file()
state = json.loads((ROOT / "data/modules/experts/legacy-routes.json").read_text())
assert state["schema"] == "sps.experts.redirects" and len(state["routes"]) == 2
# Validate the complete static alias inventory against the physical tree.
aliases = json.loads(subprocess.check_output(
    [PHP, "-r", "require $argv[1]; echo json_encode(sps_public_asset_aliases());",
     str(ROOT / "system/public-routes.php")]))
for path in aliases.values():
    assert (ROOT / path).is_file(), path
# Only the WOFF copy of each face is shipped. Both old font URL families
# resolve through the same compatibility table, preserving MIME correctness.
font_root = ROOT / 'templates/sps-expert/assets/font'
weights = ('Black', 'Bold', 'ExtraBold', 'Medium', 'Regular', 'SemiBold')
assert {p.name for p in font_root.iterdir() if p.is_file()} == {f'Gilroy-{w}.woff' for w in weights}
for weight in weights:
    target = f'templates/sps-expert/assets/font/Gilroy-{weight}.woff'
    for prefix in ('/templates/sps-expert/assets', '/modules/sps-expert'):
        for ext in ('eot', 'ttf'):
            assert aliases[f'{prefix}/font/Gilroy-{weight}.{ext}'] == target
# Every local CSS resource must be shipped (including compatible old styles).
for style in (ROOT / 'templates/sps-expert').rglob('*.css'):
    css = style.read_text(encoding='utf-8')
    assert '.eot' not in css and '.ttf' not in css, style
    for match in re.finditer(r"""url\(\s*(['"]?)([^)'"]+)\1\s*\)""", css):
        url = match.group(2).strip()
        parts = urlsplit(url)
        if parts.scheme or parts.netloc or not parts.path:
            continue
        path = unquote(parts.path)
        target = ROOT / path.lstrip('/') if path.startswith('/') else style.parent / path
        assert target.resolve().is_relative_to(ROOT) and target.is_file(), (style, url)
# The deployment catalog and independent page imagery must be present.
catalog = json.loads((ROOT / 'system/ai/publication-illustrations.json').read_text(encoding='utf-8'))
image_root = ROOT / 'templates/sps-expert/assets/images'
required = {ROOT / item['path'].lstrip('/') for item in catalog['illustrations']}
required.update(image_root / name for name in (
    'bg1.webp', 'bg11.webp', 'home/underground.webp', 'home/inspection.webp',
    'laboratory.webp', 'expertise.webp', 'sps-logo.webp', 'favicon.svg', 'sps-favicon-1.png',
))
for path in required:
    assert path.resolve().is_relative_to(image_root) and path.is_file() and not path.is_symlink() and path.stat().st_size > 0, path
# Retired decoration: current menus and RSS icons are generated in chrome.php.
for name in ('shaft-section.webp', 'rss-icon.svg', 'menu.svg'):
    assert not (image_root / name).exists(), name
for path in image_root.rglob('*'):
    if not path.is_file():
        continue
    raw = path.read_bytes()
    assert raw and not path.is_symlink(), path
    if path.suffix == '.webp':
        assert raw[:4] == b'RIFF' and raw[8:12] == b'WEBP' and int.from_bytes(raw[4:8], 'little') + 8 == len(raw), path
    if path.suffix == '.png':
        assert raw[:8] == b'\x89PNG\r\n\x1a\n', path
for path in ('modules/jobs/default.jpg','modules/scientific/default.jpg',
             'modules/jobs/youtube.png','modules/scientific/youtube.png'):
    assert not (ROOT / path).exists() and '/'+path in aliases, path
# Removed libraries have no consumer in the shipped layouts. The two legacy
# form URLs and the pure photo module still resolve to their shared code.
for path in ('modules/gratitude/owl.carousel.js', 'modules/gratitude/owl.carousel.css',
             'modules/file_manager/clipboard.min.js', 'modules/newstape/photo.js',
             'templates/sps-expert/legacy-contacts/main.js'):
    assert not (ROOT / path).exists(), path
for url in ('/modules/sps-expert.home/main.js', '/modules/sps-expert.contacts/main.js',
            '/templates/sps-expert/legacy-contacts/main.js'):
    assert aliases[url] == 'templates/sps-expert/legacy-home/main.js', url
assert aliases['/modules/newstape/photo.js'] == 'modules/site-editor/photo.js'
assert 'jquery-3.6.0.min.js' not in (ROOT / 'templates/sps-expert/page.php').read_text()
for base in ("modules", "system", "templates", "vid"):
    for file in (ROOT / base).rglob("*"):
        if not file.is_file() or file.suffix not in {".php", ".dat"}:
            continue
        data = file.read_text(encoding="utf-8")
        if file.name == "public-routes.php":
            continue
        for marker in ("/pages/404.html", "/pages/ipban.html", "/pages/ban.html",
                       "/pages/template_not_found.html", "include/start.dat", "include/end.dat",
                       "vid/include/chrome.php"):
            assert marker not in data, (file, marker)
# Use only the public router, no model, database, or full CMS initialization.
with TemporaryDirectory(prefix="sps-layout-") as temp:
    router = Path(temp) / "router.php"
    router.write_text("""<?php
$root=$_SERVER['DOCUMENT_ROOT'];
$url=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (preg_match('~^/(?:data|system|templates/admin/build)(?:/|$)~i',rawurldecode($url))) {http_response_code(403);return;}
require_once $root.'/system/public-routes.php';
if (sps_public_legacy_route($root,$url)) return;
http_response_code(404);
""")
    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        port = s.getsockname()[1]
    with (Path(temp) / "php.log").open("w") as log:
        proc = subprocess.Popen([PHP, "-S", f"127.0.0.1:{port}", "-t", str(ROOT), str(router)], stdout=log, stderr=log)
        try:
            for _ in range(100):
                try:
                    socket.create_connection(("127.0.0.1", port), .2).close()
                    break
                except OSError:
                    if proc.poll() is not None:
                        raise RuntimeError("PHP server stopped")
                    time.sleep(.04)
            def request(path, method="GET"):
                conn = HTTPConnection("127.0.0.1", port, timeout=10)
                try:
                    conn.request(method, quote(path, safe="/%.-_"))
                    r = conn.getresponse()
                    return r.status, dict(r.getheaders()), r.read()
                finally:
                    conn.close()
            for url, file in aliases.items():
                status, headers, body = request(url)
                assert status == 200 and body == (ROOT / file).read_bytes(), url
                head_status, head_headers, head_body = request(url, "HEAD")
                assert head_status == 200 and head_body == b"", url
                if file.endswith('.woff'):
                    assert headers['Content-Type'] == 'font/woff', url
                    assert head_headers['Content-Length'] == str((ROOT / file).stat().st_size), url
                if url.startswith('/modules/') and file.endswith(('.jpg','.png','.webp')):
                    assert headers['Content-Type'] == {'.jpg':'image/jpeg','.png':'image/png','.webp':'image/webp'}[Path(file).suffix], url
                if file.endswith('.js'):
                    assert headers['Content-Type'] == 'application/javascript; charset=utf-8', url
                assert request(url, "POST")[0] == 405, url
            for slug, target in state["routes"].items():
                for tail in ("", "/", "/index.php"):
                    status, headers, _ = request("/expert/" + slug + tail)
                    assert status == 301 and headers["Location"] == target, slug
            for name in ("googleb144fea6f243ba4f.html", "yandex_54633c2abb85851b.html"):
                status, headers, body = request("/" + name)
                assert status == 200 and body == (ROOT / "data/config/site-files" / name).read_bytes()
                assert "Content-Security-Policy" in headers
            assert request("/expert/not-present")[0] == 404
            assert request("/expert/%2e%2e")[0] == 404
            assert request("/pages/ban.html")[0] == 404
            assert request("/vid/include/gulpfile.js")[0] == 404
            for old in ('windows/windows.css','windows/windows.js','mcookie_1.0.js'):
                assert '/vid/include/'+old not in aliases, old
                assert request('/vid/include/'+old)[0] == 404, old
            assert request('/templates/admin/build/gulpfile.js')[0] == 403
            assert request("/favicon.svg", "POST")[0] == 405
            assert request("/data/modules/experts/legacy-routes.json")[0] == 403
        finally:
            proc.terminate()
            proc.wait()
print(f"OK: root layout, {len(aliases)} static aliases, expert redirects, verification files, protected routes.")
