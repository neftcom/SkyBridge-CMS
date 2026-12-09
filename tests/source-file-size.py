#!/usr/bin/env python3
"""Exact committed file sizes; the ledger is a shrinking migration queue."""
import argparse
import json
import re
from pathlib import Path, PurePosixPath
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
LIMIT = 30000
PREVIOUS_LIMIT = 15000
LEDGER = 'docs/source-size-debt.json'
EXECUTABLE_SUFFIXES = {'.php', '.php5', '.php7', '.php8', '.phtml', '.inc', '.py', '.pyw',
                       '.js', '.mjs', '.cjs', '.ts', '.sh', '.bash', '.sql', '.rb', '.pl', '.lua', '.ps1'}
PHP_SUFFIXES = {'.php', '.php5', '.php7', '.php8', '.phtml', '.inc'}


def git(*args):
    return subprocess.check_output(['git', '-C', str(ROOT), *args])


def executable_source(name, mode):
    """View templates are exempt; their standalone executable scripts are not."""
    suffix = PurePosixPath(name).suffix.lower()
    if name.startswith('templates/') and suffix in PHP_SUFFIXES:
        return False
    if name.startswith('system/') and suffix == '.dat':
        # The project's PHP class/bootstrap files use this extension.
        return name.startswith('system/classes/') or name in ('system/function.dat', 'system/global.dat')
    return suffix in EXECUTABLE_SUFFIXES or mode == b'100755'


def committed_sizes(ref):
    sizes = {}
    # NUL-delimited tree entries are safe even with spaces/non-ASCII paths.
    raw = git('ls-tree', '-r', '-l', '-z', '--full-tree', ref)
    for record in raw.split(b'\0'):
        if not record:
            continue
        header, path = record.split(b'\t', 1)
        mode, kind, sha, count = header.split()
        if kind != b'blob':
            continue
        name = path.decode('utf-8', 'strict')
        if not executable_source(name, mode):
            continue
        if name in sizes:
            raise ValueError('Duplicate tracked path: ' + name)
        sizes[name] = int(count)
    return sizes


def exact_vendor_exemptions(ref, sizes):
    """Allow only original complete vendor trees pinned by the source lock."""
    lock_path = 'docs/veda/vendor-git-lock.json'
    if not git('ls-tree', '--name-only', ref, lock_path).strip():
        return set()
    doc = json.loads(git('show', ref + ':' + lock_path))
    if doc.get('format') != 1 or set(doc.get('vendors', {})) != {'cesiumjs','threejs','echarts'}:
        raise ValueError('Invalid vendor source lock')
    actual = {}
    for entry in git('ls-tree','-r','-l','-z','--full-tree',ref,'vendor').split(b'\0'):
        if not entry:
            continue
        header, path = entry.split(b'\t',1)
        mode, kind, sha, count = header.split()
        name = path.decode('utf-8','strict')
        actual[name] = (mode.decode(), kind.decode(), sha.decode(), count.decode())
    exempt = set()
    for vendor, spec in doc['vendors'].items():
        prefix = 'vendor/' + vendor + '/'
        expected = {}
        for row in spec['files']:
            path = row['path']
            if (not isinstance(path,str) or not path or '\\' in path or
                    any(p in ('','.','..') for p in path.split('/')) or
                    row['mode'] != '100644' or type(row['bytes']) is not int or row['bytes'] < 0 or
                    not re.fullmatch('[a-f0-9]{40}',row['git_blob_sha1']) or prefix+path in expected):
                raise ValueError('Invalid vendor source member')
            expected[prefix+path] = (row['mode'],'blob',row['git_blob_sha1'],str(row['bytes']))
        present = {p:v for p,v in actual.items() if p.startswith(prefix)}
        if not present:
            raise ValueError('Missing original vendor source tree: ' + vendor)
        if present != expected:
            raise ValueError('Vendor source tree differs from exact lock: '+vendor)
        if prefix+'receipt.json' not in expected or not any(prefix+'library/'+n in expected for n in ('LICENSE','LICENSE.md','LICENSE.txt')):
            raise ValueError('Missing vendor license/receipt')
        exempt.update(p for p in present if p in sizes and sizes[p] > LIMIT and p.startswith(prefix+'library/'))
    return exempt


def ledger_at(ref, historical=False):
    doc = json.loads(git('show', ref + ':' + LEDGER))
    # The only authorized threshold transition is 15,000 -> 30,000.
    # An old ledger is accepted solely as the explicit previous revision.
    limit = PREVIOUS_LIMIT if historical and isinstance(doc, dict) and doc.get('max_bytes') == PREVIOUS_LIMIT else LIMIT
    return parse_ledger(doc, limit)


def parse_ledger(doc, limit=LIMIT):
    if (not isinstance(doc, dict) or set(doc) != {'format', 'max_bytes', 'outstanding'}
            or doc['format'] != 1 or doc['max_bytes'] != limit
            or not isinstance(doc['outstanding'], dict)):
        raise ValueError('Invalid source-size ledger')
    debt = doc['outstanding']
    for path, ceiling in debt.items():
        if (not isinstance(path, str) or not path or path.startswith('/')
                or any(part in ('', '.', '..') for part in path.split('/'))
                or type(ceiling) is not int or ceiling <= limit):
            raise ValueError('Invalid oversized-file entry: ' + str(path))
    return debt


def violations(sizes, debt, previous=None, strict=False):
    large = {p: n for p, n in sizes.items() if n > LIMIT}
    errors = []
    for path, n in sorted(large.items()):
        if strict:
            errors.append(f'{path}: {n} bytes exceeds {LIMIT}')
        elif path not in debt:
            errors.append(f'{path}: new oversized file ({n})')
        elif n > debt[path]:
            errors.append(f'{path}: grew beyond {debt[path]} bytes ({n})')
    for path in sorted(debt.keys() - large.keys()):
        errors.append(f'{path}: remove resolved or deleted ledger entry')
    if previous is not None:
        for path, ceiling in sorted(debt.items()):
            if path not in previous or ceiling > previous[path]:
                errors.append(f'{path}: debt ceiling increased or newly introduced')
    return large, errors


def self_test():
    for path in ('system/core/api.php', 'modules/x/service.php', 'docs/tools/a.py',
                 'tests/t.php', 'templates/admin/assets/editor.js', 'system/database/schema.sql',
                 'system/classes/System.dat', 'system/global.dat'):
        assert executable_source(path, b'100644'), path
    for path in ('docs/architecture.md', 'templates/admin/view.php', 'templates/site/style.css',
                 'templates/site/template.json', 'system/locales/ru.txt', 'docs/release-manifest.json',
                 'downloads/release.zip', 'data/logs/notifications.dat'):
        assert not executable_source(path, b'100644'), path
    assert executable_source('tools/run', b'100755')

    assert not violations({'a': LIMIT + 1, 'b': LIMIT}, {'a': LIMIT + 1})[1]
    assert violations({'a': LIMIT + 1}, {})[1]
    assert violations({'a': LIMIT + 2}, {'a': LIMIT + 1})[1]
    assert violations({'a': LIMIT - 1}, {'a': LIMIT + 1})[1]
    assert violations({'a': LIMIT + 1}, {'a': LIMIT + 1}, {}, False)[1]
    assert violations({'a': LIMIT + 1}, {'a': LIMIT + 1}, strict=True)[1]
    assert not violations({'a': LIMIT + 1}, {'a': LIMIT + 1}, {'a': LIMIT + 1000})[1]
    old = {'format': 1, 'max_bytes': PREVIOUS_LIMIT, 'outstanding': {'a': LIMIT + 1, 'b': LIMIT}}
    previous = parse_ledger(old, PREVIOUS_LIMIT)
    assert not violations({'a': LIMIT + 1, 'b': LIMIT}, {'a': LIMIT + 1}, previous)[1]
    assert violations({'a': LIMIT + 2}, {'a': LIMIT + 2}, previous)[1]
    try:
        parse_ledger(old)
    except ValueError:
        pass
    else:
        raise AssertionError('Previous policy accepted as current')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--ref', default='HEAD', help='Exact source commit to inspect')
    parser.add_argument('--previous', help='Previous source revision to prevent increasing ledger ceilings')
    parser.add_argument('--strict', action='store_true', help='Reject every oversized executable source file')
    args = parser.parse_args()
    self_test()
    ref = git('rev-parse', '--verify', '--end-of-options', args.ref+'^{commit}').decode().strip()
    debt = ledger_at(ref)
    prior = None
    if args.previous:
        prev = git('rev-parse', '--verify', '--end-of-options', args.previous+'^{commit}').decode().strip()
        # The first policy introduction has no previous ledger. This is
        # only accepted if the previous tree did not contain the gate.
        try:
            prior = ledger_at(prev, historical=True)
        except subprocess.CalledProcessError:
            if LEDGER in committed_sizes(prev):
                raise
            if 'tests/source-file-size.py' in committed_sizes(prev):
                raise ValueError('Previous source-size ledger missing')
            # Initial adoption records exact sizes of the new source tree.
            # Later revisions cannot introduce or enlarge a debt entry.
            prior = None
    sizes = committed_sizes(ref)
    exempt = exact_vendor_exemptions(ref, sizes)
    large, errors = violations({p:n for p,n in sizes.items() if p not in exempt}, debt, prior, args.strict)
    print(f'SOURCE_FILE_SIZE: scope=executable, limit={LIMIT}, outstanding={len(large)}, vendor_exempt={len(exempt)}, '
          f'oversized_bytes={sum(large.values())}, mode={"strict" if args.strict else "transition"}')
    if errors:
        print('\n'.join(errors), file=sys.stderr)
        return 1
    return 0


if __name__ == '__main__':
    try:
        sys.exit(main())
    except (ValueError, KeyError, OSError, subprocess.CalledProcessError) as exc:
        sys.exit('Source-file size check failed: ' + str(exc))
