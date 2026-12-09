#!/usr/bin/env python3
"""Verify a SkyBridge CMS GitHub ZIP or clean tree; optionally create a flat ZIP."""
import argparse
import hashlib
import json
import os
import re
import runpy
from pathlib import Path, PurePosixPath
import stat
import tempfile
import zipfile

IDENTITY = runpy.run_path(str(Path(__file__).resolve().with_name('update-agent-contract.py')))
MANIFEST = 'docs/release-manifest.json'
REQUIRED = {'vendor/.htaccess', 'vendor/spatial-renderers/.htaccess', '.htaccess', 'index.php', 'error.php', 'workspace-file.php', 'system/core/dictionary.php', 'system/core/presentation-functions.php', 'system/core/presentation-functions.json', 'system/locales/ids.json','system/locales/ru.txt','system/locales/en.txt','system/locales/de.txt','system/locales/fr.txt','system/locales/it.txt','system/locales/be.txt', 'data/layout.json', 'system/core/module-defaults.json',
            'system/core/page-seed.json', 'system/cli/admin-password.php', 'vid/index.php', 'install/index.php', 'LICENSE-MIT.txt', 'NOTICE.md', 'VERSION', 'system/core/release-identity.php', 'system/cli/update-agent-contract.py'}
SOURCE_LIMIT = 2 * 1024**3
MANIFEST_LIMIT = 4 * 1024**2
# Clean distribution only; not a restriction on uploaded user media.
RASTER_SUFFIXES = {'.png', '.apng', '.jpg', '.jpeg', '.jpe', '.jfif', '.gif', '.webp',
                   '.ico', '.cur', '.bmp', '.avif', '.tif', '.tiff', '.heic', '.heif', '.jxl'}


def safe(name):
    p = PurePosixPath(name)
    return (bool(name) and not name.startswith('/') and not any(c in name for c in ('\\', ':', '\0'))
            and all(part not in ('', '.', '..') for part in name.split('/'))
            and not any(ord(c) < 32 or ord(c) == 127 for c in name)
            and not p.is_absolute())


# Only read-only positional catalogs have a different physical encoding in
# a compact deployment. The logical file identity is invariant.
LOCALE_CATALOG = re.compile(r'(?:system/locales|(?:system/core|modules)/[a-z0-9]+(?:[._-][a-z0-9]+)*/locales)/(?:ids\.json|[a-z]{2,3}(?:-[a-z0-9]{2,8})*\.txt)\Z')


def locale_packable(path):
    return LOCALE_CATALOG.fullmatch(path) is not None


def logical_inventory(paths):
    logical = {}
    for path in paths:
        name = path[:-3] if path.endswith('.gz') and locale_packable(path[:-3]) else path
        if name in logical:
            raise ValueError('Ambiguous catalog encoding: ' + name)
        logical[name] = path
    return logical


def manifest_records(raw):
    if len(raw) > MANIFEST_LIMIT:
        raise ValueError('Manifest too large')
    data = json.loads(raw)
    if not isinstance(data, dict) or data.get('schema') != 'sps.release.manifest' or data.get('version') != 1:
        raise ValueError('Unsupported manifest')
    if not isinstance(data.get('files'), list) or len(data['files']) > 20000:
        raise ValueError('Invalid manifest file list')
    expected = {}
    for record in data['files']:
        if not isinstance(record, dict):
            raise ValueError('Invalid manifest record')
        path, size, sha = (record.get(k) for k in ('path', 'bytes', 'git_blob_sha1'))
        if (not isinstance(path, str) or not safe(path) or path == MANIFEST or path in expected
                or type(size) is not int or size < 0 or not isinstance(sha, str) or len(sha) != 40
                or any(c not in '0123456789abcdef' for c in sha)):
            raise ValueError('Invalid manifest record: ' + str(path))
        expected[path] = (size, sha)
    if not REQUIRED <= logical_inventory(expected).keys() or sum(v[0] for v in expected.values()) > SOURCE_LIMIT:
        raise ValueError('Incomplete or excessive manifest')
    if 'system/build-id.txt' in expected:
        raise ValueError('Obsolete split build metadata')
    install_records(expected)
    # A path cannot be both a file and an ancestor of a file.
    names = set(expected) | {MANIFEST}
    for name in names:
        if any(str(parent) in names for parent in PurePosixPath(name).parents if str(parent) != '.'):
            raise ValueError('Conflicting manifest paths: ' + name)
    return expected


def check_bytes(reader, size, sha, path, writer=None):
    digest = hashlib.sha1(f'blob {size}\0'.encode('ascii'))
    count = 0
    for chunk in iter(lambda: reader.read(1024*1024), b''):
        count += len(chunk)
        if count > size:
            raise ValueError('Size mismatch: ' + path)
        digest.update(chunk)
        if writer is not None:
            writer.write(chunk)
    if count != size or digest.hexdigest() != sha:
        raise ValueError('Git blob SHA-1 mismatch: ' + path)


def verify_tree(root, *, check_install=False):
    # This is deliberately for a clean unpacked release or checkout, not live data.
    root = Path(root)
    if root.is_symlink() or not root.is_dir():
        raise ValueError('Expected a clean directory')
    actual = set()
    for directory, dirs, files in os.walk(root, followlinks=False):
        parent = Path(directory)
        for name in list(dirs):
            entry = parent / name
            if parent == root and name == '.git':
                dirs.remove(name)
                continue
            if entry.is_symlink() or not entry.is_dir():
                raise ValueError('Unsafe directory: ' + str(entry))
        for name in files:
            entry = parent / name
            if parent == root and name == '.git' and entry.is_file() and not entry.is_symlink():
                continue  # Git worktree pointer, never a release member
            relative = entry.relative_to(root).as_posix()
            if not safe(relative) or entry.is_symlink() or not stat.S_ISREG(entry.lstat().st_mode):
                raise ValueError('Unsafe tree member: ' + relative)
            actual.add(relative)
    if MANIFEST not in actual or (root / MANIFEST).stat().st_size > MANIFEST_LIMIT:
        raise ValueError('Missing or excessive manifest')
    raw = (root / MANIFEST).read_bytes()
    expected = manifest_records(raw)
    if check_install:
        install_records(expected)
    missing = set(expected) - actual
    extra = actual - (set(expected) | {MANIFEST})
    if missing or extra:
        raise ValueError('Tree differs from manifest; missing: ' + ', '.join(sorted(missing)[:8])
                         + '; unexpected: ' + ', '.join(sorted(extra)[:8]))
    for path, (size, sha) in sorted(expected.items()):
        file = root / path
        if file.stat().st_size != size:
            raise ValueError('Size mismatch: ' + path)
        with file.open('rb') as reader:
            check_bytes(reader, size, sha, path)
    if expected['VERSION'][0] > 256:
        raise ValueError('Excessive application identity')
    IDENTITY['release_identity']((root/'VERSION').read_bytes())
    return len(expected)+1, sum(v[0] for v in expected.values()) + len(raw)


def archive_members(src):
    members = {}
    dirs = set()
    for info in src.infolist():
        name = info.filename[:-1] if info.is_dir() else info.filename
        if info.orig_filename != info.filename or not safe(name) or info.flag_bits & 1:
            raise ValueError('Unsafe ZIP member: ' + info.orig_filename)
        mode = stat.S_IFMT(info.external_attr >> 16)
        if mode not in (0, stat.S_IFDIR if info.is_dir() else stat.S_IFREG):
            raise ValueError('Non-regular ZIP member: ' + name)
        if name in members or name in dirs:
            raise ValueError('Duplicate ZIP member: ' + name)
        if info.is_dir():
            dirs.add(name)
        else:
            members[name] = info
    ancestors = {str(parent) for name in members for parent in PurePosixPath(name).parents if str(parent) != '.'}
    if not dirs <= ancestors or set(members) & ancestors:
        raise ValueError('Conflicting or unexpected ZIP directories')
    return members


# Original visualization distributions are reviewed source, not installed
# program files. The Veda module stages its separately verified browser subset.
REVIEW_RENDERERS = ('cesiumjs', 'threejs', 'echarts')


def review_renderer_source(path):
    return any(path.startswith('vendor/' + vendor + '/') for vendor in REVIEW_RENDERERS)


def install_records(expected):
    # Exclude development-only files. Preserve data placeholders, .htaccess,
    # the CLI tools and every other file from the verified source inventory.
    selected = {path: record for path, record in expected.items()
                if path not in ('.gitignore', 'package.json') and path.split('/', 1)[0] not in ('docs', 'tests', 'downloads', 'update', 'demo', '.github')
                and not path.startswith(('install/demo/', 'install/update/'))
                and not review_renderer_source(path)}
    if any(path.startswith(('modules/veda/assets/','vendor/spatial-renderers/assets/')) for path in selected):
        raise ValueError('Staged Veda browser assets are not clean source members')
    if any(path.startswith('system/core/locales/') for path in selected):
        raise ValueError('Obsolete shared locale directory is not permitted')
    logical_inventory(selected)
    raster = sorted(path for path in selected if PurePosixPath(path).suffix.lower() in RASTER_SUFFIXES)
    if raster:
        raise ValueError('Raster assets are not permitted in the clean installation: ' + ', '.join(raster[:8]))
    return selected


def verified_zip(source, target=None, *, install=False):
    with zipfile.ZipFile(source) as src:
        members = archive_members(src)
        paths = [p for p in members if p == MANIFEST or p.endswith('/' + MANIFEST)]
        if len(paths) != 1:
            raise ValueError('Exactly one release manifest is required')
        manifest_path = paths[0]
        prefix = manifest_path[:-len(MANIFEST)]
        if prefix.count('/') > 1 or members[manifest_path].file_size > MANIFEST_LIMIT:
            raise ValueError('Unexpected archive root or manifest size')
        raw = src.read(members[manifest_path])
        expected = manifest_records(raw)
        if set(members) != {prefix+p for p in expected} | {manifest_path}:
            raise ValueError('Archive contains missing or unexpected files')
        if expected['VERSION'][0] > 256 or members[prefix+'VERSION'].file_size != expected['VERSION'][0]:
            raise ValueError('Invalid application identity size')
        IDENTITY['release_identity'](src.read(members[prefix+'VERSION']))
        selected = install_records(expected) if install else expected
        for path, (size, sha) in sorted(expected.items()):
            info = members[prefix+path]
            if info.file_size != size:
                raise ValueError('Size mismatch: ' + path)
            with src.open(info) as reader:
                if target is not None and path in selected:
                    dest = zipfile.ZipInfo(path, info.date_time)
                    dest.compress_type = zipfile.ZIP_DEFLATED
                    dest.create_system = 3
                    dest.external_attr = 0o100644 << 16
                    with target.open(dest, 'w') as writer:
                        check_bytes(reader, size, sha, path, writer)
                else:
                    # Even excluded tests/docs must match the original manifest.
                    check_bytes(reader, size, sha, path)
        if target is not None and not install:
            target.writestr(MANIFEST, raw)
        return expected, raw


def verify(source, target=None):
    expected, raw = verified_zip(source, target)
    return len(expected)+1, sum(v[0] for v in expected.values()) + len(raw)


def verify_install(source, expected):
    selected = install_records(expected)
    with zipfile.ZipFile(source) as src:
        members = archive_members(src)
        if set(members) != selected.keys():
            raise ValueError('Installation archive differs from source inventory')
        for path, (size, sha) in sorted(selected.items()):
            info = members[path]
            if info.file_size != size:
                raise ValueError('Size mismatch: ' + path)
            with src.open(info) as reader:
                check_bytes(reader, size, sha, path)
        if 'system/build-id.txt' in selected or 'VERSION' not in selected or selected['VERSION'][0]>256:
            raise ValueError('Invalid installation identity')
        IDENTITY['release_identity'](src.read('VERSION'))
    return len(selected), sum(v[0] for v in selected.values())


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('archive', type=Path, help='ZIP, or a clean directory with --tree')
    parser.add_argument('--tree', action='store_true', help='Verify a clean unpacked tree, read only')
    parser.add_argument('--check-install', action='store_true', help='Also validate the installation inventory with --tree')
    parser.add_argument('--output', type=Path, help='Create a verified ZIP with site files at archive root')
    parser.add_argument('--install', action='store_true', help='Build an installation ZIP, excluding development files')
    parser.add_argument('--development', action='store_true', help='With --install: label output as a development candidate, not a release')
    args = parser.parse_args()
    if args.development and not args.install:
        parser.error('--development requires --install and --output')
    if args.check_install and not args.tree:
        parser.error('--check-install requires --tree')
    if args.install and (args.tree or args.output is None):
        parser.error('--install requires a source ZIP and --output')
    if args.tree:
        if args.output is not None:
            parser.error('--tree and --output cannot be combined')
        count, size = verify_tree(args.archive, check_install=args.check_install)
    elif args.output is None:
        count, size = verify(args.archive)
    else:
        out = args.output.absolute()
        if out.exists() or out.resolve() == args.archive.resolve():
            raise SystemExit('Output must be a new file')
        fd, tmp = tempfile.mkstemp(prefix='.sps-', suffix='.zip', dir=out.parent)
        os.close(fd)
        try:
            with zipfile.ZipFile(tmp, 'w', compression=zipfile.ZIP_DEFLATED) as target:
                if args.install:
                    expected, _ = verified_zip(args.archive, target, install=True)
                else:
                    count, size = verify(args.archive, target)
            if args.install:
                count, size = verify_install(tmp, expected)
            elif verify(tmp) != (count, size):
                raise ValueError('Output verification failed')
            os.link(tmp, out)  # publish only a completely verified archive; never overwrite
        finally:
            os.unlink(tmp)
    label = 'PASS DEVELOPMENT INSTALL (NOT A RELEASE)' if args.development else 'PASS'
    print(f'{label}: {count} files, {size} bytes; all manifest Git blob SHA-1 checks passed')
    if args.install:
        print(f'Installation ZIP: {out.stat().st_size} bytes')


if __name__ == '__main__':
    main()
