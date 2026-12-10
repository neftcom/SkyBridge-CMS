#!/usr/bin/env python3
"""Build/verify an isolated CLI test runtime; never install into the live site or system PHP."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tarfile

ROOT = Path(__file__).resolve().parents[2]
# Release tarballs, verified against the upstream release pages on 2026-12-02.
PHP = ('php-8.4.28.tar.xz', 'sha256', '0c8ec360e5dd8154f270b2fd50cd44ecc824e6ee39c85f911312b80d4daecd72')
SQLITE = ('sqlite-autoconf-3540100.tar.gz', 'sha3_256', 'b6ced585c750916b1052667239a12c25a7ff34e7f06e1e6e01ecb0427657d9c4')
LIBS = ('libxml-2.0', 'zlib', 'libcurl', 'libzip', 'libsodium', 'libpng', 'libjpeg', 'libwebp', 'icu-uc', 'icu-i18n')
TOOLS = ('cc', 'make', 'pkg-config', 'bison', 're2c')


def require_site_user():
    if not hasattr(os, 'geteuid') or os.geteuid() == 0:
        raise ValueError('Run under a dedicated non-root Linux test account.')


def verified_archive(directory, spec):
    name, algorithm, expected = spec
    path = directory / name
    if not path.is_file() or path.is_symlink():
        raise ValueError('Missing source archive: ' + name)
    with path.open('rb') as stream:
        actual = hashlib.file_digest(stream, algorithm).hexdigest()
    if actual != expected:
        raise ValueError('Upstream checksum mismatch: ' + name)
    return path


def extract(path, destination, name):
    # The archive has already passed the upstream digest check. Still constrain
    # extraction to the new private build directory and reject unsafe members.
    with tarfile.open(path) as archive:
        for member in archive.getmembers():
            if not member.name.split('/')[0] == name:
                raise ValueError('Unexpected archive root: ' + member.name)
        archive.extractall(destination, filter='data')
    return destination / name


def env_for(prefix=None):
    env = dict(os.environ, PYTHONDONTWRITEBYTECODE='1')
    if prefix is not None:
        env.pop('PHPRC', None)
        env.pop('PHP_INI_SCAN_DIR', None)
        env['PATH'] = str(prefix/'bin') + os.pathsep + env.get('PATH', os.defpath)
    selected = env.get('CMS_TEST_SQLITE_LIB_DIR')
    if prefix is not None and (prefix/'lib/libsqlite3.so.0').is_file():
        selected = str(prefix/'lib')
    if selected:
        directory = Path(selected).resolve(strict=True)
        if not directory.is_dir() or not (directory/'libsqlite3.so.0').is_file():
            raise ValueError('Invalid target SQLite library directory')
        env['CMS_TEST_SQLITE_LIB_DIR'] = str(directory)
        env['LD_LIBRARY_PATH'] = str(directory)
    return env


def check_runtime(prefix=None):
    env = env_for(prefix)
    php = str(prefix/'bin/php') if prefix is not None else shutil.which('php')
    if not php:
        raise ValueError('PHP CLI unavailable.')
    # Use the same release policy as the installer; no alternate version gate.
    result = subprocess.run([php, str(ROOT/'system/cli/runtime-check.php'), '--release'], env=env,
                            text=True, capture_output=True, check=False)
    if result.stderr.strip() or result.returncode not in (0, 2):
        raise RuntimeError('Runtime probe failed: ' + result.stderr)
    report = json.loads(result.stdout)
    extra = []
    # Check the library used by the same interpreter and environment as the gate.
    # The operator may select a private SQLite library without replacing system libraries.
    probe = subprocess.run([sys.executable, '-c', 'import sqlite3; print(sqlite3.sqlite_version)'],
                           env=env, text=True, capture_output=True, check=True)
    python_sqlite = probe.stdout.strip()
    parts = python_sqlite.split('.')
    if probe.stderr.strip() or len(parts)!=3 or not all(v.isdigit() for v in parts) or tuple(map(int,parts)) < (3,54,1):
        extra.append('Python SQLite >=3.54.1 (actual '+python_sqlite+')')
    # The acceptance suite uses PCNTL even though the web runtime does not.
    pcntl = subprocess.run([php, '-r', 'echo function_exists("pcntl_fork")&&function_exists("pcntl_waitpid")?"yes":"no";'],
                           env=env, text=True, capture_output=True, check=True)
    if pcntl.stderr.strip() or pcntl.stdout not in ('yes', 'no'):
        raise RuntimeError('PCNTL probe failed: ' + pcntl.stderr)
    if pcntl.stdout == 'no':
        extra.append('PHP PCNTL')
    sodium = subprocess.run([php, str(ROOT/'tests/signed-evidence.php')], env=env,
                            capture_output=True, text=True, check=False)
    if sodium.returncode or sodium.stderr.strip() or 'SIGNED_EVIDENCE=PASS' not in sodium.stdout:
        extra.append('PHP Sodium (strict Ed25519 checkpoint verification): '+(sodium.stderr.strip() or sodium.stdout.strip())[:500])
    for tool in ('node', 'pdftotext', 'openssl'):
        if shutil.which(tool, path=env['PATH']) is None:
            extra.append(tool)
    if 'node' not in extra:
        node = subprocess.run(['node', '-p', 'process.versions.node'], env=env,
                              capture_output=True, text=True, check=False)
        version = node.stdout.strip().split('.')
        if node.returncode or node.stderr.strip() or len(version) != 3 or not all(v.isdigit() for v in version) or int(version[0]) < 22:
            extra.append('Node.js >=22 (stable File API and module tests)')
    if not hasattr(os, 'geteuid') or os.geteuid() == 0:
        extra.append('non-root Linux account')
    print(json.dumps({'php_runtime': report, 'python_sqlite': python_sqlite, 'additional_missing': extra}, ensure_ascii=False, indent=2), flush=True)
    return result.returncode == 0 and report['ready'] is True and not extra


def run(command, cwd, env):
    subprocess.run(command, cwd=cwd, env=env, check=True)


def php_configure_args(prefix, postgresql=False, fpm=False):
    args = ['./configure', '--prefix='+str(prefix), '--with-config-file-path='+str(prefix/'etc'),
            '--with-config-file-scan-dir='+str(prefix/'etc/conf.d'), '--disable-cgi', '--disable-phpdbg', '--enable-cli',
            '--without-openssl', '--with-zlib', '--with-curl', '--enable-mbstring', '--disable-mbregex',
            '--enable-intl', '--with-sodium', '--enable-gd', '--with-jpeg', '--with-webp', '--with-zip',
            '--with-pdo-sqlite=shared', '--with-sqlite3=shared', '--enable-exif', '--enable-pcntl',
            '--enable-dom', '--disable-simplexml']
    if postgresql:
        args.append('--with-pdo-pgsql=shared')
    if fpm:
        args.append('--enable-fpm')
    return args


def build(archives, work, jobs, postgresql=False, fpm=False):
    require_site_user()
    if not hasattr(tarfile, 'data_filter'):
        raise ValueError('Python with tarfile.data_filter required.')
    # No system changes, no sudo, no overwriting an existing prefix.
    if work.exists() or work.is_symlink() or work == ROOT or ROOT in work.parents:
        raise ValueError('Select a new build directory outside the source tree.')
    if any(c.isspace() or c in ',:' for c in str(work)):
        raise ValueError('Build path must not contain whitespace, comma or colon.')
    missing = [tool for tool in TOOLS if shutil.which(tool) is None]
    if not missing:
        missing.extend(lib for lib in LIBS + (('libpq',) if postgresql else ())
                       if subprocess.run(['pkg-config', '--exists', lib]).returncode != 0)
    if missing:
        raise ValueError('Missing build dependencies: ' + ', '.join(missing))
    php_archive = verified_archive(archives, PHP)
    sqlite_archive = verified_archive(archives, SQLITE)
    work.mkdir(mode=0o700)
    prefix = work / 'runtime'
    sqlite = extract(sqlite_archive, work, 'sqlite-autoconf-3540100')
    php = extract(php_archive, work, 'php-8.4.28')
    # No previously selected runtime may shadow the freshly compiled library.
    env = dict(os.environ, PYTHONDONTWRITEBYTECODE='1')
    for key in ('LD_LIBRARY_PATH','CMS_TEST_SQLITE_LIB_DIR','PHPRC','PHP_INI_SCAN_DIR'):
        env.pop(key, None)
    sqlite_env = dict(env, CPPFLAGS=(env.get('CPPFLAGS','')+
        ' -DSQLITE_ENABLE_COLUMN_METADATA -DSQLITE_ENABLE_UNLOCK_NOTIFY -DSQLITE_ENABLE_DBSTAT_VTAB').strip())
    run(['./configure', '--prefix='+str(prefix)], sqlite, sqlite_env)
    run(['make', '-j'+str(jobs)], sqlite, sqlite_env)
    run(['make', 'install'], sqlite, sqlite_env)
    env['PKG_CONFIG_PATH'] = str(prefix/'lib/pkgconfig')
    env['LDFLAGS'] = '-Wl,-rpath,' + str(prefix/'lib')
    run(php_configure_args(prefix, postgresql, fpm), php, env)
    run(['make', '-j'+str(jobs)], php, env)
    run(['make', 'install'], php, env)
    (prefix/'etc/conf.d').mkdir(parents=True, exist_ok=True)
    (prefix/'etc/php.ini').write_text('expose_php=Off\ndisplay_errors=Off\nlog_errors=On\n'
                                      'session.save_handler=files\nsession.use_cookies=1\n'
                                      'session.use_only_cookies=1\nsession.use_trans_sid=0\nsession.auto_start=0\n'
                                      'extension=pdo_sqlite.so\nextension=sqlite3.so\n'+
                                      ('extension=pdo_pgsql.so\n' if postgresql else ''), encoding='ascii')
    actual = subprocess.check_output([str(prefix/'bin/php'), '-r', 'echo PHP_VERSION," ",(new PDO("sqlite::memory:"))->query("SELECT sqlite_version()")->fetchColumn();'],
                                     env=env_for(prefix), text=True).strip()
    if actual != '8.4.28 3.54.1':
        raise RuntimeError('Unexpected PHP/PDO SQLite build: ' + actual)
    drivers = json.loads(subprocess.check_output([str(prefix/'bin/php'), '-r', 'echo json_encode(PDO::getAvailableDrivers());'],
                                              env=env_for(prefix), text=True))
    if sorted(drivers) != (['pgsql','sqlite'] if postgresql else ['sqlite']):
        raise RuntimeError('Unexpected PDO drivers: '+repr(drivers))
    # Verify the reduced profile rather than assuming configure accepted it.
    probe = """if (function_exists('mb_ereg') || function_exists('mb_split') ||
        !function_exists('sodium_crypto_sign_verify_detached') ||
        !function_exists('mb_convert_case') || !class_exists('Normalizer') ||
        mb_convert_case('Straße', MB_CASE_FOLD, 'UTF-8') !== 'strasse' ||
        Normalizer::normalize("e\\u{0301}", Normalizer::FORM_C) !== 'é' ||
        preg_match('/^\\p{L}+$/u', 'Éтест') !== 1 ||
        SQLite3::version()['versionString'] !== '3.54.1') exit(2);
    echo 'REDUCED_RUNTIME_PROFILE=PASS';"""
    result = subprocess.run([str(prefix/'bin/php'), '-r', probe], env=env_for(prefix),
                            text=True, capture_output=True, check=True)
    if result.stderr.strip() or result.stdout != 'REDUCED_RUNTIME_PROFILE=PASS':
        raise RuntimeError('Reduced runtime profile probe failed: '+result.stderr)
    print(result.stdout)
    if not check_runtime(prefix):
        raise RuntimeError('Built runtime has not passed release preflight.')
    if fpm:
        program=prefix/'sbin/php-fpm'
        version=subprocess.check_output([str(program),'-v'],env=env_for(prefix),text=True)
        if 'PHP 8.4.28 (fpm-fcgi)' not in version:
            raise RuntimeError('Pinned PHP-FPM runtime unavailable: '+version[:300])
    print('PASS: isolated '+('CLI/FPM' if fpm else 'CLI')+' runtime: '+str(prefix))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    sub = parser.add_subparsers(dest='command', required=True)
    for name in ('check', 'run'):
        command = sub.add_parser(name)
        command.add_argument('--prefix', type=Path, help='Use a private runtime prefix instead of system PHP')
        if name == 'run':
            command.add_argument('--development', action='store_true')
            command.add_argument('--browser', action='store_true')
            command.add_argument('--https-origin')
            command.add_argument('--report', type=Path, required=True)
    command = sub.add_parser('build')
    command.add_argument('--archives', required=True, type=Path)
    command.add_argument('--work', required=True, type=Path)
    command.add_argument('--jobs', type=int, default=min(4, os.cpu_count() or 1))
    command.add_argument('--postgresql', action='store_true', help='Build PDO_PGSQL for isolated cross-backend qualification')
    command.add_argument('--fpm', action='store_true', help='Also build the pinned FPM executable for isolated host qualification')
    args = parser.parse_args()
    if args.command == 'build':
        if args.jobs < 1:
            parser.error('--jobs must be positive')
        build(args.archives.resolve(), args.work.resolve(), args.jobs, args.postgresql, args.fpm)
        return 0
    prefix = args.prefix.resolve() if args.prefix else None
    if not check_runtime(prefix):
        print('BLOCKED: target CLI runtime or test account unavailable.', file=sys.stderr)
        return 1
    if args.command == 'check':
        return 0
    require_site_user()
    env = env_for(prefix)
    # The inventory check rejects a live site containing extra user files.
    run([sys.executable, '-B', str(ROOT/'system/cli/package-site.py'), str(ROOT), '--tree'], ROOT, env)
    cmd = [sys.executable, '-B', str(ROOT/'tests/acceptance-generic.py'), '--report', str(args.report.resolve())]
    if args.development: cmd.append('--development')
    if args.browser: cmd.append('--browser')
    if args.https_origin: cmd.extend(['--https-origin', args.https_origin])
    return subprocess.run(cmd, cwd=ROOT, env=env).returncode


if __name__ == '__main__':
    try:
        sys.exit(main())
    except (OSError, ValueError, RuntimeError, subprocess.SubprocessError) as error:
        print('FAIL: ' + str(error), file=sys.stderr)
        sys.exit(1)
