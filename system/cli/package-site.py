#!/usr/bin/env python3
"""Verify a pinned SPS-Expertise GitHub ZIP and optionally create a flat ZIP."""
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


def safe(name):
    p = PurePosixPath(name)
    return (bool(name) and not name.startswith('/') and not any(c in name for c in ('\\', ':', '\0'))
            and all(part not in ('', '.', '..') for part in name.split('/'))
            and not p.is_absolute())


def verify(source, target=None):
    with zipfile.ZipFile(source) as src:
        members = {}
        for info in src.infolist():
            name = info.filename.rstrip('/') if info.is_dir() else info.filename
            if not safe(name) or info.flag_bits & 1:
                raise ValueError('Unsafe ZIP member: ' + info.filename)
            mode = stat.S_IFMT(info.external_attr >> 16)
            if mode not in (0, stat.S_IFDIR if info.is_dir() else stat.S_IFREG):
                raise ValueError('Non-regular ZIP member: ' + info.filename)
            if info.is_dir():
                continue
            if name in members:
                raise ValueError('Duplicate ZIP member: ' + name)
            members[name] = info
        paths = [p for p in members if p == MANIFEST or p.endswith('/' + MANIFEST)]
        if len(paths) != 1:
            raise ValueError('Exactly one release manifest is required')
        manifest_path = paths[0]
        prefix = manifest_path[:-len(MANIFEST)]
        if prefix.count('/') > 1 or members[manifest_path].file_size > 4 * 1024**2:
            raise ValueError('Unexpected archive root or manifest size')
        data = json.loads(src.read(members[manifest_path]))
        if data.get('schema') != 'sps.release.manifest' or data.get('version') != 1:
            raise ValueError('Unsupported manifest')
        expected = {}
        for record in data['files']:
            path, size, sha = record['path'], record['bytes'], record['git_blob_sha1']
            if (not safe(path) or path == MANIFEST or path in expected or type(size) is not int
                    or size < 0 or not isinstance(sha, str) or len(sha) != 40
                    or any(c not in '0123456789abcdef' for c in sha)):
                raise ValueError('Invalid manifest record: ' + str(path))
            expected[path] = (size, sha)
        if not REQUIRED <= expected.keys() or len(expected) > 20000 or sum(v[0] for v in expected.values()) > LIMIT:
            raise ValueError('Incomplete or excessive manifest')
        if set(members) != {prefix+p for p in expected} | {manifest_path}:
            raise ValueError('Archive contains missing or unexpected files')
        for path, (size, sha) in sorted(expected.items()):
            info = members[prefix+path]
            if info.file_size != size:
                raise ValueError('Size mismatch: ' + path)
            digest = hashlib.sha1(f'blob {size}\0'.encode('ascii'))
            count = 0
            with src.open(info) as reader:
                if target is not None:
                    dest = zipfile.ZipInfo(path, info.date_time)
                    dest.compress_type = zipfile.ZIP_DEFLATED
                    dest.create_system = 3
                    dest.external_attr = 0o100644 << 16
                    writer = target.open(dest, 'w')
                else:
                    writer = None
                try:
                    for chunk in iter(lambda: reader.read(1024*1024), b''):
                        count += len(chunk)
                        digest.update(chunk)
                        if writer is not None:
                            writer.write(chunk)
                finally:
                    if writer is not None:
                        writer.close()
            if count != size or digest.hexdigest() != sha:
                raise ValueError('Git blob SHA-1 mismatch: ' + path)
        if target is not None:
            target.writestr(MANIFEST, src.read(members[manifest_path]))
        return len(expected)+1, sum(v[0] for v in expected.values()) + members[manifest_path].file_size


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('archive', type=Path)
    parser.add_argument('--output', type=Path, help='Create a verified ZIP with site files at archive root')
    args = parser.parse_args()
    if args.output is None:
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
