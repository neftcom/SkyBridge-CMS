#!/usr/bin/env python3
"""Independent, unsigned schema-70 clean-install test package, not an update."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import runpy
import secrets
import subprocess
import sys
import tempfile
import zipfile

sys.dont_write_bytecode = True
ROOT = Path(__file__).resolve().parents[2]
C = runpy.run_path(str(ROOT / 'docs/tools/clean-site-candidate.py'))
P = C['PACKAGE']
MANIFEST = ROOT / P['MANIFEST']
DOWNLOADS = ROOT / 'downloads'


def require(ok, label):
    if not ok:
        raise ValueError(label)


def compact(value):
    return json.dumps(value, ensure_ascii=False, separators=(',', ':')).encode('utf-8')


def identity():
    version, build = P['IDENTITY']['release_identity']((ROOT / 'VERSION').read_bytes())
    require(re.search(rb'const CMS_DB_SCHEMA=70;', (ROOT / 'system/core/db.php').read_bytes()),
            'Current source must install schema 70')
    return version, build


def names():
    version, build = identity()
    return f'SkyBridge-CMS-{version}.{build}-clean.zip', f'clean-install.{build}.json', f'SkyBridge-CMS-{build}-clean.sha256'


def package_inventory(prepared, sha, php):
    selected = C['inventory'](sha)
    receipt = C['verify'](prepared, sha, selected, php)
    require(receipt['renderers'] and receipt['provider'], 'Include reviewed Veda runtime assets and provider')
    files = C['regular_members'](prepared / 'site')
    require('install/index.php' in files and 'system/cli/init-site.php' in files and
            'system/core/paid-entitlements.sql' in files, 'Missing clean installation entry or current DDL')
    require(not any(n.startswith(('update/', 'install/update/', 'downloads/', 'tests/', 'docs/'))
                    or n.endswith(('.sqlite3', '.sqlite3-wal', '.sqlite3-shm')) for n in files),
            'Existing database, development files or migration payload included')
    return files, {name: C['digest'](path) for name, path in sorted(files.items())}


def verify_zip(archive, expected, version, build):
    with zipfile.ZipFile(archive) as z:
        members = P['archive_members'](z)
        require(set(members) == set(expected), 'Clean ZIP member inventory differs')
        for name, digest in expected.items():
            with z.open(name) as stream:
                require(hashlib.file_digest(stream, 'sha256').hexdigest() == digest,
                        'Clean ZIP digest differs: ' + name)
        require(P['IDENTITY']['release_identity'](z.read('VERSION')) == (version, build),
                'Clean ZIP identity differs')


def prepare(sha, prepared, output, php):
    version, build = identity()
    files, expected = package_inventory(prepared, sha, php)
    require(not output.exists() and not output.is_symlink() and not output.is_relative_to(ROOT),
            'New private package directory outside source required')
    output.mkdir(mode=0o700)
    filename, record, checksum = names()
    archive = output / filename
    with zipfile.ZipFile(archive, 'x', compression=zipfile.ZIP_DEFLATED) as z:
        for name, path in sorted(files.items()):
            info = zipfile.ZipInfo(name, (1980, 1, 1, 0, 0, 0))
            info.create_system = 3
            info.external_attr = 0o100644 << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            z.writestr(info, path.read_bytes())
    verify_zip(archive, expected, version, build)
    digest = C['digest'](archive)
    offer = {'format': 1, 'kind': 'clean-install', 'status': 'prepared-not-qualified',
             'version': version, 'build': build, 'source_commit': sha,
             'database_backend': 'sqlite', 'schema': 70, 'migration': False,
             'file': filename, 'bytes': archive.stat().st_size, 'sha256': digest,
             'renderers': True, 'provider': True, 'files': len(expected)}
    (output / record).write_bytes(compact(offer) + b'\n')
    (output / checksum).write_text(digest + '  ' + filename + '\n', encoding='ascii')
    print(f'CLEAN_SCHEMA70_PACKAGE=PREPARED {filename} SHA256={digest}', flush=True)


def qualify(sha, prepared, output, php):
    version, build = identity()
    _, expected = package_inventory(prepared, sha, php)
    filename, record, checksum = names()
    archive = output / filename
    offer = json.loads((output / record).read_bytes())
    require(offer == {'format': 1, 'kind': 'clean-install', 'status': 'prepared-not-qualified',
                     'version': version, 'build': build, 'source_commit': sha,
                     'database_backend': 'sqlite', 'schema': 70, 'migration': False,
                     'file': filename, 'bytes': archive.stat().st_size,
                     'sha256': C['digest'](archive), 'renderers': True, 'provider': True,
                     'files': len(expected)}, 'Prepared clean offer differs')
    require((output / checksum).read_text() == offer['sha256'] + '  ' + filename + '\n',
            'Prepared checksum differs')
    verify_zip(archive, expected, version, build)
    # Test the actual deliverable, not an adjacent checkout. Each installation
    # starts with a new empty directory and no old database or update tree.
    with tempfile.TemporaryDirectory(prefix='cms-clean70-smoke-') as name:
        for theme in ('base-minimal', 'veda'):
            site = Path(name).resolve() / theme
            site.mkdir(mode=0o700)
            with zipfile.ZipFile(archive) as z:
                for member in sorted(expected):
                    dest = site / member
                    dest.parent.mkdir(parents=True, exist_ok=True)
                    with z.open(member) as inp, dest.open('xb') as out:
                        __import__('shutil').copyfileobj(inp, out)
            args = [php, str(site/'system/cli/init-site.php'), 'Clean schema fixture',
                    'owner@example.test', 'https://clean70.example.test']
            if theme == 'veda':
                args.append('--theme=veda')
            subprocess.run(args, input=('fixture-' + secrets.token_hex(18) + '\n').encode(),
                           cwd=site, check=True, timeout=300)
            subprocess.run([php, str(ROOT/'tests/clean-schema70-database.php'), str(site), theme],
                           cwd=site, check=True, timeout=180)
            if theme == 'veda':
                subprocess.run([php, str(ROOT/'docs/tools/check-clean-site.php'), str(site)],
                               cwd=site, check=True, timeout=180)
    verify_zip(archive, expected, version, build)
    require(C['digest'](archive) == offer['sha256'], 'Archive changed during native qualification')
    offer['status'] = 'clean-install-tested'
    offer['qualification'] = ['base-minimal', 'veda']
    (output / record).write_bytes(compact(offer) + b'\n')
    print('CLEAN_SCHEMA70_NATIVE=PASS; manual and Veda; no forward migration', flush=True)


def publish(sha, prepared, output, php):
    version, build = identity()
    _, expected = package_inventory(prepared, sha, php)
    filename, record, checksum = names()
    offer = json.loads((output / record).read_bytes())
    require(offer == {'format': 1, 'kind': 'clean-install', 'status': 'clean-install-tested',
                     'version': version, 'build': build, 'source_commit': sha,
                     'database_backend': 'sqlite', 'schema': 70, 'migration': False,
                     'file': filename, 'bytes': (output/filename).stat().st_size,
                     'sha256': C['digest'](output/filename), 'renderers': True, 'provider': True,
                     'files': len(expected), 'qualification': ['base-minimal', 'veda']},
            'Native clean-install evidence differs')
    verify_zip(output/filename, expected, version, build)
    require((output/checksum).read_text() == offer['sha256'] + '  ' + filename + '\n',
            'Published checksum differs')
    def publication_state():
        return {n: (DOWNLOADS/n).read_bytes() if (DOWNLOADS/n).exists() else None
                for n in ('channel.json','channel.json.sig','SHA256SUMS','candidate.json','release.pub','agent.pub')}
    signed = publication_state()
    paths = ['downloads/' + n for n in (filename, record, checksum)]
    require(not any((ROOT/p).exists() or (ROOT/p).is_symlink() for p in paths),
            'Do not replace an existing package')
    manifest = json.loads(MANIFEST.read_bytes())
    by_path = {r['path']: r for r in manifest['files']}
    for path in paths:
        raw = (output / Path(path).name).read_bytes()
        with (ROOT/path).open('xb') as stream:
            stream.write(raw)
        by_path[path] = {'path': path, 'bytes': len(raw),
                         'git_blob_sha1': hashlib.sha1(f'blob {len(raw)}\0'.encode() + raw).hexdigest()}
    manifest['files'] = [by_path[p] for p in sorted(by_path)]
    manifest['inventory_sha256'] = hashlib.sha256(compact(manifest['files'])).hexdigest()
    manifest['local_candidate'] = (f'Unsigned clean-install-only test build {build}, schema 70, '
        f'source {sha}; manual and Veda native fresh-install smoke tests passed. '
        'No migration payload, live deployment, production admission or signed channel change.')
    MANIFEST.write_bytes(json.dumps(manifest, ensure_ascii=False, indent=2).encode() + b'\n')
    require(publication_state() == signed,
            'Existing signed channel or update candidate changed')
    P['verify_tree'](ROOT, check_install=True)
    subprocess.run(['git', '-C', str(ROOT), 'add', '--', *paths, P['MANIFEST']], check=True)
    staged = set(C['git']('diff', '--cached', '--name-only').splitlines())
    require(staged == set(paths) | {P['MANIFEST']} and not C['git']('diff', '--name-only'),
            'Unexpected staged publication paths')
    print(f'CLEAN_SCHEMA70_PUBLICATION_READY={filename} SHA256={offer["sha256"]}', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=('prepare', 'qualify', 'publish'))
    parser.add_argument('--sha', required=True)
    parser.add_argument('--prepared', required=True, type=Path)
    parser.add_argument('--output', required=True, type=Path)
    parser.add_argument('--php', default='php')
    a = parser.parse_args()
    require(re.fullmatch(r'[a-f0-9]{40}', a.sha), 'Exact source SHA required')
    globals()[a.action](a.sha, a.prepared.resolve(strict=True), a.output.absolute(), a.php)
