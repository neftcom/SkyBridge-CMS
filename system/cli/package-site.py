#!/usr/bin/env python3
"""Verify a pinned SPS-Expertise GitHub ZIP or clean tree; optionally create a flat ZIP."""
import argparse
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import stat
import tempfile
import zipfile

MANIFEST = 'docs/release-manifest.json'
REQUIRED = {'.htaccess', 'index.php', 'data/layout.json', 'data/config/config.dat',
            'data/pages/list.dat', 'system/cli/admin-password.php', 'vid/index.php'}
LIMIT = 2 * 1024**3
MANIFEST_LIMIT = 4 * 1024**2


def safe(name):
    p = PurePosixPath(name)
    return (bool(name) and not name.startswith('/') and not any(c in name for c in ('\\', ':', '\0'))
            and all(part not in ('', '.', '..') for part in name.split('/'))
            and not any(ord(c) < 32 or ord(c) == 127 for c in name)
            and not p.is_absolute())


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
    if not REQUIRED <= expected.keys() or sum(v[0] for v in expected.values()) > LIMIT:
        raise ValueError('Incomplete or excessive manifest')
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


def verify_tree(root):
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
    return len(expected)+1, sum(v[0] for v in expected.values()) + len(raw)


def verify(source, target=None):
    with zipfile.ZipFile(source) as src:
        members = {}
        dirs = set()
        for info in src.infolist():
            name = info.filename.rstrip('/') if info.is_dir() else info.filename
            if not safe(name) or info.flag_bits & 1:
                raise ValueError('Unsafe ZIP member: ' + info.filename)
            mode = stat.S_IFMT(info.external_attr >> 16)
            if mode not in (0, stat.S_IFDIR if info.is_dir() else stat.S_IFREG):
                raise ValueError('Non-regular ZIP member: ' + info.filename)
            if name in members or name in dirs:
                raise ValueError('Duplicate ZIP member: ' + name)
            if info.is_dir():
                dirs.add(name)
                continue
            members[name] = info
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
        # Only directory entries that can belong to this tree are accepted.
        ancestors = {str(parent) for name in members for parent in PurePosixPath(name).parents if str(parent) != '.'}
        if not dirs <= ancestors or set(members) & ancestors:
            raise ValueError('Conflicting or unexpected ZIP directories')
        for path, (size, sha) in sorted(expected.items()):
            info = members[prefix+path]
            if info.file_size != size:
                raise ValueError('Size mismatch: ' + path)
            with src.open(info) as reader:
                if target is not None:
                    dest = zipfile.ZipInfo(path, info.date_time)
                    dest.compress_type = zipfile.ZIP_DEFLATED
                    dest.create_system = 3
                    dest.external_attr = 0o100644 << 16
                    with target.open(dest, 'w') as writer:
                        check_bytes(reader, size, sha, path, writer)
                else:
                    check_bytes(reader, size, sha, path)
        if target is not None:
            target.writestr(MANIFEST, raw)
        return len(expected)+1, sum(v[0] for v in expected.values()) + len(raw)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('archive', type=Path, help='ZIP, or a clean directory with --tree')
    parser.add_argument('--tree', action='store_true', help='Verify a clean unpacked tree, read only')
    parser.add_argument('--output', type=Path, help='Create a verified ZIP with site files at archive root')
    args = parser.parse_args()
    if args.tree:
        if args.output is not None:
            parser.error('--tree and --output cannot be combined')
        count, size = verify_tree(args.archive)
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
                count, size = verify(args.archive, target)
            if verify(tmp) != (count, size):
                raise ValueError('Output verification failed')
            os.link(tmp, out)  # publish only a completely verified archive; never overwrite
        finally:
            os.unlink(tmp)
    print(f'PASS: {count} files, {size} bytes; all manifest Git blob SHA-1 checks passed')


if __name__ == '__main__':
    main()
