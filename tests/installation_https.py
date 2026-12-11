"""Loopback HTTPS fixture for the actual installer, public site and admin routes."""
import contextlib
import http.client
import http.server
import socket
import ssl
import subprocess
import threading
import time
import urllib.parse


def local_port():
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        return sock.getsockname()[1]


@contextlib.contextmanager
def serve(php, work, site, env, origin):
    phpport = local_port()
    router = work / 'http-router.php'
    router.write_text("""<?php
$_SERVER['HTTPS']='on';
$root=$_SERVER['DOCUMENT_ROOT'];$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if ($path==='/install/') $path='/install/index.php';
if ($path==='/vid/') $path='/vid/index.php';
if (in_array($path,['/install/index.php','/vid/index.php','/vid/in.php','/vid/core.php','/account.php'],true)) {
    $_SERVER['PHP_SELF']=$_SERVER['SCRIPT_NAME']=$path;$_SERVER['SCRIPT_FILENAME']=$root.$path;require $root.$path;return true;
}
if ($path==='/templates/admin/assets/position/gebco-2025-10m.bin'&&is_file($root.$path)) return false;
if (is_file($root.$path)&&preg_match('~\\.(css|js|png|svg|jpg|gif|webp|json|wasm|woff2?)$~D',$path)) return false;
$_SERVER['PHP_SELF']=$_SERVER['SCRIPT_NAME']='/index.php';$_SERVER['SCRIPT_FILENAME']=$root.'/index.php';require $root.'/index.php';
""")
    class Proxy(http.server.BaseHTTPRequestHandler):
        def forward(self):
            data = self.rfile.read(int(self.headers.get('Content-Length', 0)))
            conn = http.client.HTTPConnection('127.0.0.1', phpport, timeout=30)
            try:
                conn.request(self.command, self.path, data, dict(self.headers))
                res = conn.getresponse()
                self.send_response(res.status)
                for name, value in res.getheaders():
                    if name.lower() not in ('server', 'date', 'connection', 'transfer-encoding'):
                        self.send_header(name, value)
                self.end_headers()
                self.wfile.write(res.read())
            except (ConnectionResetError, BrokenPipeError):
                pass
            finally:
                conn.close()
        do_GET = do_POST = forward
        def log_message(self, fmt, *args):
            pass

    log = work / 'http.log'
    with contextlib.ExitStack() as stack:
        output = stack.enter_context(log.open('w'))
        worker = subprocess.Popen([php, '-d', 'display_errors=0', '-d', 'log_errors=1',
                                   '-S', f'127.0.0.1:{phpport}', '-t', site, router],
                                  env=env,
                                  cwd=site, stdout=output, stderr=output)
        def stop():
            worker.terminate()
            worker.wait(timeout=10)
        stack.callback(stop)
        for _ in range(100):
            try:
                with socket.create_connection(('127.0.0.1', phpport), timeout=0.1):
                    break
            except OSError:
                time.sleep(0.03)
        server = stack.enter_context(http.server.ThreadingHTTPServer(('127.0.0.1', urllib.parse.urlsplit(origin).port), Proxy))
        tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        tls.load_cert_chain(work / 'server.crt', work / 'server.key')
        server.socket = tls.wrap_socket(server.socket, server_side=True)
        thread = threading.Thread(target=server.serve_forever, daemon=True)
        thread.start()
        stack.callback(thread.join)
        stack.callback(server.shutdown)
        yield log
