#!/usr/bin/env python3
"""Independent tests of the offline runtime builder's input and execution boundaries."""
import hashlib
import io
import os
from pathlib import Path
import runpy
import tarfile
import tempfile
from unittest.mock import patch

root = Path(__file__).resolve().parents[1]
api = runpy.run_path(str(root/'docs/tools/acceptance-runtime.py'))
n = 0


def check(value):
    global n
    assert value
    n += 1


def denied(fn):
    global n
    try: fn()
    except (ValueError, tarfile.TarError): n += 1
    else: raise AssertionError('unsafe runtime input accepted')


with tempfile.TemporaryDirectory() as tmp:
    directory = Path(tmp)
    archive = directory/'fixture.tar.gz'
    with tarfile.open(archive, 'w:gz') as stream:
        entry = tarfile.TarInfo('fixture/file'); entry.size = 3
        stream.addfile(entry, io.BytesIO(b'abc'))
    spec = (archive.name, 'sha256', hashlib.sha256(archive.read_bytes()).hexdigest())
    check(api['verified_archive'](directory, spec) == archive)
    denied(lambda: api['verified_archive'](directory, (archive.name, 'sha256', '0'*64)))
    denied(lambda: api['verified_archive'](directory, ('missing', 'sha256', '0'*64)))
    if hasattr(os, 'symlink'):
        (directory/'link').symlink_to(archive)
        denied(lambda: api['verified_archive'](directory, ('link', *spec[1:])))
    check((api['extract'](archive, directory, 'fixture')/'file').read_bytes() == b'abc')
    with tarfile.open(directory/'bad.tar.gz', 'w:gz') as stream:
        entry = tarfile.TarInfo('fixture/../../escape'); entry.size = 3
        stream.addfile(entry, io.BytesIO(b'abc'))
    denied(lambda: api['extract'](directory/'bad.tar.gz', directory, 'fixture'))
    check(not (directory.parent/'escape').exists())
    denied(lambda: api['extract'](archive, directory, 'wrong-root'))
    with patch.dict(os.environ, {'PHPRC':'other.ini','PHP_INI_SCAN_DIR':'other','PATH':'/usr/bin'}):
        env = api['env_for'](directory)
        check(env['PATH']==str(directory/'bin')+os.pathsep+'/usr/bin')
        check('PHPRC' not in env and 'PHP_INI_SCAN_DIR' not in env)
        check(env['PYTHONDONTWRITEBYTECODE']=='1' and os.environ['PHPRC']=='other.ini')
    library=directory/'sqlite-lib';library.mkdir();(library/'libsqlite3.so.0').write_bytes(b'fixture')
    with patch.dict(os.environ, {'CMS_TEST_SQLITE_LIB_DIR':str(library),'LD_LIBRARY_PATH':'original'}):
        check(api['env_for']()['LD_LIBRARY_PATH']==str(library))
        check(os.environ['LD_LIBRARY_PATH']=='original')
    with patch.dict(os.environ, {'CMS_TEST_SQLITE_LIB_DIR':str(directory)}):
        denied(api['env_for'])
    with patch.object(os, 'geteuid', return_value=0, create=True):
        denied(api['require_site_user'])
    with patch.object(os, 'geteuid', return_value=1000, create=True):
        api['require_site_user']()
        denied(lambda: api['build'](directory, directory, 1))
        denied(lambda: api['build'](directory, root/'private-build', 1))
    check(not (root/'private-build').exists())
    # A private build must not accidentally pick up a previously exported SQLite.
    own=directory/'lib';own.mkdir();(own/'libsqlite3.so.0').write_bytes(b'own fixture')
    with patch.dict(os.environ, {'CMS_TEST_SQLITE_LIB_DIR':str(library),'LD_LIBRARY_PATH':'old'}):
        selected=api['env_for'](directory)
        check(selected['LD_LIBRARY_PATH']==str(own))
        check(selected['CMS_TEST_SQLITE_LIB_DIR']==str(own))
        check(os.environ['CMS_TEST_SQLITE_LIB_DIR']==str(library))
    base=api['php_configure_args'](directory)
    pg=api['php_configure_args'](directory,True)
    check(pg==base+['--with-pdo-pgsql=shared'])
    check('--with-pdo-pgsql=shared' not in base)
    check('--enable-fpm' not in base and api['php_configure_args'](directory,False,True)==base+['--enable-fpm'])
    check(api['php_configure_args'](directory,True,True)==pg+['--enable-fpm'])
    check(all(v in base for v in ('--disable-mbregex','--enable-mbstring','--enable-intl','--with-sodium',
        '--without-openssl','--with-pdo-sqlite=shared','--with-sqlite3=shared','--disable-simplexml')))
print(f'PASS: {n} runtime input, hash, archive, environment and account boundary checks (not a compiler run).')
