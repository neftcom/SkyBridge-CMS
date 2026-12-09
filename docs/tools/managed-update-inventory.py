"""Read-only inventory and digest checks for reviewed local code updates."""
import hashlib
import re
import stat


def digest(path):
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def verify(path, expected):
    if not re.fullmatch('[a-f0-9]{64}', expected) or digest(path) != expected:
        raise ValueError(f'SHA-256 differs: {path.name}')


# Operator-reviewed worker bytes only. Keep the historical pin for older
# qualified packages; the current worker adds build identity to flat offers.
REVIEWED_WORKER_SHA256 = frozenset({
    '27d776ce6aec135f9c509550ecf81b4faf72d5e8b452778fb96eabd79f9f99ee',
    'ee422a56e3afe2cabf81def51e90b01429ef7d6e4233fd8400b4d6da26c3a0bf',
})


def verify_worker(path):
    if digest(path) not in REVIEWED_WORKER_SHA256:
        raise ValueError(f'SHA-256 differs: {path.name}')


def members(archive):
    result = {}
    for info in archive.infolist():
        name = info.filename
        if (any(p in ('', '.', '..') for p in name.split('/')) or '\\' in name or name in result
                or stat.S_ISLNK(info.external_attr >> 16)):
            raise ValueError(f'Invalid archive member: {name}')
        with archive.open(info) as stream:
            result[name] = hashlib.file_digest(stream, 'sha256').hexdigest()
    return result


def runtime_inventory(table):
    # Folder packages carry temporary migration files at update/ in the
    # inner ZIP. They are never permanent installed runtime members.
    return {k: v for k, v in table.items() if not k.startswith('update/')}


def code_inventories(old, target):
    def prefix(table, name):
        return {k: v for k, v in table.items() if k.startswith(name)}
    if prefix(old, 'data/') != prefix(target, 'data/'):
        raise ValueError('This transition changes the storage layout or shipped data files')
    if prefix(old, 'update/') != prefix(target, 'update/'):
        raise ValueError('Migration inventory changed; use the verified folder migration path')
    def code(table):
        return {k: v for k, v in runtime_inventory(table).items()
                if not k.startswith(('data/', 'install/'))}
    return code(old), code(target)


CODE_DIRECTORIES = frozenset({'system', 'modules', 'templates', 'vendor', 'vid'})
CODE_ROOT_FILES = frozenset({'VERSION', '.htaccess', 'LICENSE-MIT.txt', 'NOTICE.md', 'README.md'})


def code_roots(old, target):
    """Classify a complete reviewed code inventory without requiring core changes."""
    for name in old.keys() | target.keys():
        root, separator, tail = name.partition('/')
        if separator:
            allowed = root in CODE_DIRECTORIES and bool(tail)
        else:
            allowed = root in CODE_ROOT_FILES or re.fullmatch(r'[a-z][a-z0-9-]*\.php', root) is not None
        if not allowed:
            raise ValueError('Unexpected code update member: ' + name)
    changed = {name for name in old.keys() | target.keys() if old.get(name) != target.get(name)}
    return changed, sorted({name.split('/')[0] for name in changed})
