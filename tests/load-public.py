"""Local smoke load, using an isolated copy and routine public reads. Linux/PHP 8+."""
import argparse
from collections import Counter
from concurrent.futures import ThreadPoolExecutor
from contextlib import contextmanager
from http.client import HTTPConnection
from pathlib import Path
from tempfile import TemporaryDirectory
import math
import os
import shutil
import signal
import socket
import subprocess
import time

ROUTES = {
    '/': ('text/html', '<main'),
    '/company?tab=specialists': ('text/html', 'Специалисты'),
    '/experts/pleshko-mihail-stepanovich/documents': ('text/html', 'МС-Э-22-23-13903'),
    '/laboratory?tab=methods': ('text/html', 'Методы контроля'),
    '/publications?tab=jobs': ('text/html', 'Наши работы'),
    '/contacts': ('text/html', 'Контакты'),
    '/sitemap.xml': ('application/xml', '<urlset'),
    '/search?q=%D0%B3%D0%B5%D0%BE%D0%BC%D0%B5%D1%85%D0%B0%D0%BD%D0%B8%D0%BA%D0%B0': ('text/html', 'Найдено материалов'),
    '/search?q=PDF&kind=document': ('text/html', 'Найдено материалов'),
    **{f'/{key}-feed.json': ('application/feed+json', 'jsonfeed.org')
       for key in ('news', 'jobs', 'scientific', 'events')},
    **{f'/{key}-rss.xml': ('application/rss+xml', '<rss')
       for key in ('news', 'jobs', 'scientific', 'events')},
}
ROUTER = """<?php
chdir($_SERVER['DOCUMENT_ROOT']);
$_SERVER['HTTPS']='on';
$path=parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('~^/(?:sitemap[.]xml|(?:news|jobs|events|scientific)-(?:feed[.]json|rss[.]xml))$~D',$path)) require 'modules/publication/serve.php';
else require 'index.php';
"""


@contextmanager
def local_site(source, php):
    with TemporaryDirectory(prefix='sps-load-') as dirname:
        tmp = Path(dirname)
        site = tmp/'site'
        shutil.copytree(source, site, ignore=shutil.ignore_patterns('.git','__pycache__'))
        router = tmp/'router.php'
        router.write_text(ROUTER)
        with socket.socket() as probe:
            probe.bind(('127.0.0.1', 0))
            port = probe.getsockname()[1]
        env = {k: v for k, v in os.environ.items() if not k.startswith('SPS_')}
        env.update(PHP_CLI_SERVER_WORKERS='4')
        with (tmp/'php.log').open('w+') as log:
            process = subprocess.Popen([php, '-d', 'sendmail_path=/bin/false', '-d', 'allow_url_fopen=0',
                                        '-d', 'session.save_path='+str(tmp), '-S', f'127.0.0.1:{port}',
                                        '-t', str(site), str(router)], env=env, stdout=log, stderr=log, start_new_session=True)
            try:
                for _ in range(100):
                    try:
                        with socket.create_connection(('127.0.0.1',port), .2):
                            break
                    except OSError:
                        if process.poll() is not None:
                            raise RuntimeError('PHP server failed to start')
                        time.sleep(.04)
                else:
                    raise RuntimeError('PHP server timed out')
                yield port
            finally:
                try:
                    os.killpg(process.pid, signal.SIGTERM)
                except ProcessLookupError:
                    pass
                process.wait(timeout=5)
            log.seek(0)
            problems = [line.strip() for line in log if any(msg in line for msg in ('PHP Fatal error', 'PHP Warning', 'Uncaught '))]
            if problems:
                raise RuntimeError('PHP logged errors: '+'; '.join(problems[:3]))


def request(port, path):
    start = time.monotonic()
    conn = HTTPConnection('127.0.0.1',port,timeout=10)
    kind, marker = ROUTES[path]
    try:
        conn.request('GET', path)
        response = conn.getresponse()
        body = response.read()
        status = response.status
        if status != 200:
            error = str(status)
        elif kind not in response.getheader('Content-Type', '') or marker.encode() not in body:
            error = 'unexpected content'
        else:
            error = None
    except (OSError, ValueError) as exc:
        error = type(exc).__name__
    finally:
        conn.close()
    return (time.monotonic()-start)*1000, error


def run(port, concurrency, count):
    paths = list(ROUTES)
    tasks = [paths[i%len(paths)] for i in range(count)]
    start = time.monotonic()
    with ThreadPoolExecutor(max_workers=concurrency) as pool:
        results = list(pool.map(lambda path: request(port, path), tasks))
    elapsed = time.monotonic()-start
    errors = Counter((path,error) for path, (_,error) in zip(tasks, results) if error)
    times = sorted(t for t,error in results if error is None)
    pctl = lambda p: f'{times[math.ceil(len(times)*p)-1]:.1f}' if times else 'n/a'
    print(f'clients={concurrency} total={count} ok={len(times)} errors={sum(errors.values())} '
          f'requests/s={count/elapsed:.1f} median_ms={pctl(.5)} p95_ms={pctl(.95)}')
    if errors:
        raise RuntimeError(dict(errors))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('site', type=Path)
    parser.add_argument('php')
    parser.add_argument('--requests',type=int,default=240)
    args = parser.parse_args()
    if args.requests < len(ROUTES):
        parser.error(f'At least {len(ROUTES)} requests required.')
    php = shutil.which(args.php) or str(Path(args.php).resolve())
    with local_site(args.site.resolve(), php) as port:
        for route in ROUTES:
            _, error = request(port,route)
            if error:
                raise SystemExit(f'{route}: {error}')
        for clients in [1,8]:
            run(port,clients,args.requests)
