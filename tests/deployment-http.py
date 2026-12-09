#!/usr/bin/env python3
"""Read-only deployment boundary checks on an initialized HTTPS test site."""
import argparse
import ssl
import urllib.error
import urllib.parse
import urllib.request

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("origin", help="Canonical HTTPS origin of a test installation")
args = parser.parse_args()
parts = urllib.parse.urlsplit(args.origin)
if (parts.scheme != "https" or not parts.hostname or parts.username or parts.password
        or parts.path not in ("", "/") or parts.query or parts.fragment):
    parser.error("Use a canonical HTTPS origin, without credentials or path.")
origin = args.origin.rstrip("/")


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


opener = urllib.request.build_opener(NoRedirect(), urllib.request.HTTPSHandler(context=ssl.create_default_context()))
failed = 0


def probe(method, path, expected, *, data=None, headers=None, location=None):
    global failed
    request = urllib.request.Request(origin + path, data=data, method=method, headers=headers or {})
    response_headers = {}
    try:
        with opener.open(request, timeout=15) as result:
            status = result.status
            response_headers = result.headers
    except urllib.error.HTTPError as error:
        status = error.code
        response_headers = error.headers
        error.close()
    except (urllib.error.URLError, OSError):
        status = "TRANSPORT_ERROR"
    ok = status in expected and (location is None or (response_headers.get('Location') == location and 'no-store' in response_headers.get('Cache-Control', '')))
    failed += not ok
    # Never print a body, a cookie, a secret or a server filesystem path.
    print(f"{'PASS' if ok else 'FAIL'} {method} {path}: {status}")


probe("GET", "/", {200})
# Browser-only fallback is not the global ErrorDocument or an API redirect.
html_navigation = {"Accept": "text/html", "Sec-Fetch-Mode": "navigate", "Sec-Fetch-Dest": "document"}
missing_page = "/cms-navigation-fallback-probe-7c3418c2"
for method in ("GET", "HEAD"):
    probe(method, missing_page, {302}, headers=html_navigation, location="/")
    probe(method, "/vid/core.php", {302}, headers=html_navigation, location="/")
    probe(method, missing_page, {404}, headers={"Accept": "application/json"})
    probe(method, "/vid/core.php", {403}, headers={"Accept": "application/json"})
    probe(method, "/vid/update.php?agent-status=1", {404}, headers=html_navigation)
    probe(method, "/system/global.dat", {403, 404}, headers=html_navigation)
    probe(method, "/files/cms-navigation-fallback-probe-7c3418c2.pdf", {403, 404}, headers=html_navigation)
for method in ("GET", "HEAD"):
    for path in ("/install", "/update", "/update/manifest.json", "/update/core/000041.sql", "/install/", "/install/index.php", "/vid/setup.php", "/.well-known/acme-challenge/missing_token", "/.well-known/acme-challenge/file.php", "/.well-known/private", "/data/layout.json", "/system/global.dat", "/docs/release-manifest.json",
                 "/tests/core-security.php", "/modules/ai-chat/module.json", "/modules/ai-chat/guest.php",
                 "/modules/ai-chat/locales/ru.txt", "/modules/ai-chat/locales/ru.txt.gz", "/modules/ai-chat/locales/ids.json.gz",
                 "/system/locales/ru.txt.gz", "/system/locales/ids.json.gz",
                 "/templates/themes.json", "/templates/base-minimal/locales/ids.json", "/templates/base-minimal/locales/ru.txt",
                 "/system/core/presentation-functions.json", "/system/core/site-editor/theme-draft-tools.php",
                 "/templates/base-minimal/components/field-control.php", "/vid/include/settings-main.php",
                 "/docs/tools/production-size.php", "/vendor/jodit/package.json", "/vendor/suneditor/LICENSE",
                 "/vendor/spatial-renderers/assets/receipt.json", "/vendor/spatial-renderers/assets/cesiumjs/Build/Cesium/probe.php",
                 "/vendor/spatial-renderers/assets/cesiumjs/Build/Cesium/Cesium.js",
                 "/vendor/spatial-renderers/assets/threejs/build/other.js", "/vendor/cesiumjs/library/Build/Cesium/Cesium.js",
                 "/modules/veda/assets/echarts/dist/echarts.min.js",
                 "/vendor/jodit/es2021/test.php", "/vendor/jodit/es2021/other.js", "/templates/admin/assets/wysiwyg/vendor/jodit/editor.js"):
        probe(method, path, {403, 404})
# HEAD tests whether the actual database route is inaccessible without reading it.
probe("HEAD", "/data/private/core/site.sqlite3", {403, 404})
probe("GET", "/block-action.php", {405})
probe("GET", "/modules/max/forum-hook.php", {405})
probe("POST", "/modules/max/forum-hook.php", {403}, data=b'{}', headers={"Content-Type": "application/json"})
# No cookie and no token: these requests must not reach a write operation.
for source in (origin, "https://invalid.example"):
    probe("POST", "/block-action.php", {403}, data=b"act=chat_send&block_id=0",
          headers={"Origin": source, "Content-Type": "application/x-www-form-urlencoded"})
raise SystemExit(1 if failed else 0)
