#!/usr/bin/env python3
"""Isolated real HTTP response check; no database, production site or session."""
import http.client
import json
import pathlib
import shutil
import socket
import subprocess
import tempfile
import time

root = pathlib.Path(__file__).resolve().parents[1]
php = shutil.which("php") or "php"
with tempfile.TemporaryDirectory(prefix="cms-navigation-http-") as directory:
    fixture = pathlib.Path(directory) / "router.php"
    fixture.write_text("""<?php
require """ + json.dumps(str(root / "system/request-core.php")) + """;
$t=sps_request_target($_SERVER['REQUEST_URI']);
if (!$t) {http_response_code(400);return;}
$path=$t['path'];
if ($path==='/' ) {echo 'home';return;}
if (cms_request_public_page_path($path)&&cms_request_redirect_home($path,$_SERVER)) return;
http_response_code(404);
""", encoding="utf-8")
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    process = subprocess.Popen([php, "-S", f"127.0.0.1:{port}", str(fixture)],
                               cwd=directory, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        for _ in range(100):
            if process.poll() is not None:
                raise RuntimeError("PHP fixture exited")
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=0.1):
                    break
            except OSError:
                time.sleep(0.05)
        else:
            raise RuntimeError("PHP fixture not ready")
        cases = [
            ("GET", "/closed?next=https://evil.test", {"Accept": "text/html"}, 302),
            ("HEAD", "/closed", {"Accept": "text/html"}, 302),
            ("GET", "/closed", {"Accept": "application/json"}, 404),
            ("POST", "/closed", {"Accept": "text/html"}, 404),
            ("GET", "/files/private.pdf", {"Accept": "text/html"}, 404),
            ("GET", "/closed", {"Accept": "text/html", "Sec-Fetch-Mode": "cors"}, 404),
            ("GET", "/", {"Accept": "text/html"}, 200),
        ]
        for method, path, headers, expected in cases:
            conn = http.client.HTTPConnection("127.0.0.1", port, timeout=3)
            try:
                conn.request(method, path, headers=headers)
                response = conn.getresponse()
                body = response.read()
                assert response.status == expected, (method, path, response.status)
                if expected == 302:
                    assert response.getheader("Location") == "/"
                    assert "no-store" in response.getheader("Cache-Control", "")
                    assert response.getheader("Referrer-Policy") == "no-referrer"
                else:
                    assert response.getheader("Location") is None
                if method == "HEAD":
                    assert not body
            finally:
                conn.close()
        print(f"PASS: {len(cases)} isolated PHP HTTP header and status checks")
    finally:
        process.terminate()
        try:
            process.wait(timeout=5)
        except subprocess.TimeoutExpired:
            process.kill()
            process.wait()
