#!/usr/bin/env python3
"""Build a minimal native runtime for the disposable CI host fixture.

Not a deployment tool: collect dependency closure as the non-root builder,
then import only the sealed files into a new root-owned test image. Never
copy host /etc, /home, credentials, PHP configuration or live site data.
"""
import argparse
import hashlib
import os
from pathlib import Path
import re
import runpy
import shutil
import stat
import subprocess

ROOT=Path(__file__).resolve().parents[1]
I=runpy.run_path(str(ROOT/'system/cli/update-agent-package-isolation.py'))
K,S,M,C,need=[I[n] for n in ('K','S','M','C','need')]
LIB='usr/lib/skybridge-runtime'
EXT='usr/lib/skybridge-extensions'


def measure(path):
    with path.open('rb') as f:
        return path.stat().st_size,hashlib.file_digest(f,'sha256').hexdigest()


def build(prefix,out,*,fpm=False):
    need(os.geteuid()!=0,'Run runtime collection as the unprivileged builder')
    prefix=prefix.resolve(strict=True)
    need(not out.exists() and not out.is_symlink() and out.is_absolute() and
         out.parent.resolve(strict=True)==out.parent,'New canonical fixture directory required')
    env={'PATH':'/usr/bin:/bin','LANG':'C','LC_ALL':'C',
         'LD_LIBRARY_PATH':str(prefix/'lib'),'PHP_INI_SCAN_DIR':''}
    php=prefix/'bin/php'
    actual=subprocess.check_output([str(php),'-c',str(prefix/'etc/php.ini'),'-r',
        'echo PHP_VERSION," ",(new PDO("sqlite::memory:"))->query("SELECT sqlite_version()")->fetchColumn()," ",SQLite3::version()["versionString"];'],
        env=env,text=True,timeout=30)
    need(actual=='8.4.28 3.54.1 3.54.1','Pinned PHP/PDO/SQLite3 fixture required')
    ext=subprocess.check_output([str(php),'-c',str(prefix/'etc/php.ini'),'-r',
                                 'echo ini_get("extension_dir");'],env=env,text=True,timeout=30)
    ext=Path(ext).resolve(strict=True)
    need(prefix in ext.parents,'Extension path outside pinned runtime')
    executables={'usr/bin/php':php,'usr/bin/env':Path('/usr/bin/env'),
                 'usr/bin/pdftotext':Path('/usr/bin/pdftotext'),
                 EXT+'/pdo_sqlite.so':ext/'pdo_sqlite.so',EXT+'/sqlite3.so':ext/'sqlite3.so'}
    if fpm:
        program=prefix/'sbin/php-fpm'
        version=subprocess.check_output([str(program),'-c',str(prefix/'etc/php.ini'),'-v'],env=env,text=True,timeout=30)
        need('PHP 8.4.28 (fpm-fcgi)' in version,'Pinned PHP-FPM fixture required')
        executables['usr/bin/php-fpm']=program
    out.mkdir(mode=0o700)
    image=out/'root';image.mkdir(mode=0o755)
    inventory={}
    def add(name,path,executable=False):
        I['runtime_member'](name)
        source=path.resolve(strict=True)
        need(source.is_file(),'Missing runtime dependency')
        size,digest=measure(source);mode=0o755 if executable else 0o644
        if name in inventory:
            need(inventory[name]=={'path':name,'bytes':size,'sha256':digest} and
                 stat.S_IMODE((image/name).stat().st_mode)==mode,'Conflicting runtime dependency')
            return
        dest=image/name;dest.parent.mkdir(parents=True,exist_ok=True)
        shutil.copyfile(source,dest);dest.chmod(mode)
        need(measure(dest)==(size,digest),'Runtime copy changed')
        inventory[name]={'path':name,'bytes':size,'sha256':digest}
    pinned_sqlite=(prefix/'lib/libsqlite3.so.0').resolve(strict=True)
    need(pinned_sqlite.is_file() and pinned_sqlite.parent==prefix/'lib','Invalid pinned SQLite library')
    for name,path in executables.items():
        add(name,path,name.startswith('usr/bin/'))
        report=subprocess.run(['/usr/bin/ldd',str(path)],env=env,text=True,
                              capture_output=True,check=True,timeout=30)
        need(not report.stderr.strip(),'Dependency collector reported an error')
        for line in report.stdout.splitlines():
            line=line.strip()
            if re.fullmatch(r'linux-vdso\.so(?:\.\d+)?\s+\(0x[0-9a-fA-F]+\)',line):
                continue
            linked=re.fullmatch(r'([A-Za-z0-9_.+\-]+)\s+=>\s+(/[^\s]+)\s+\(0x[0-9a-fA-F]+\)',line)
            if linked:
                soname,source=linked.groups()
                if re.fullmatch(r'libsqlite3\.so(?:\.\d+)*',soname):
                    need(Path(source).resolve()==pinned_sqlite,
                         'System SQLite selected instead of pinned SQLite')
                add(LIB+'/'+soname,Path(source))
                continue
            loader=re.fullmatch(r'(/(?:lib|lib64|usr/lib|usr/lib64)/[^\s]+)\s+\(0x[0-9a-fA-F]+\)',line)
            need(loader is not None and Path(loader[1]).name.startswith(('ld-linux','ld-musl')),
                 'Unsupported or missing ELF dependency')
            add(loader[1].lstrip('/'),Path(loader[1]),True)
    # SQLite's actual DT_NEEDED name can be the full versioned SONAME,
    # not the compatibility alias. Extensions may also embed the library
    # at link time. Preserve every resolved alias above and materialize
    # the pinned compatibility name independently. The non-root source
    # probe and the isolated PHP probe verify the actual loaded version.
    add(LIB+'/libsqlite3.so.0',pinned_sqlite)
    add(LIB+'/libsqlite3.so',pinned_sqlite)
    add(LIB+'/'+pinned_sqlite.name,pinned_sqlite)
    config=out/'fixture.ini'
    config.write_text('expose_php=Off\ndisplay_errors=Off\nlog_errors=On\n'
                      'session.save_handler=files\nsession.use_cookies=1\nsession.use_only_cookies=1\n'
                      'session.use_trans_sid=0\nsession.auto_start=0\nsession.save_path=/tmp\n'
                      'sys_temp_dir=/tmp\ndate.timezone=UTC\n'
                      'extension_dir=/'+EXT+'\nextension=pdo_sqlite.so\nextension=sqlite3.so\n',encoding='ascii')
    add('etc/php.ini',config)
    config.unlink()
    for name in I['MOUNTPOINTS']: (image/name).mkdir(mode=0o755)
    for p in image.rglob('*'):
        if p.is_dir(): p.chmod(0o755)
    rows=[inventory[n] for n in sorted(inventory)]
    S['write_private'](out/'inventory.json',M['canonical'](rows)+b'\n')
    print(f'NATIVE_FIXTURE_RUNTIME_PREPARED files={len(rows)} bytes={sum(r["bytes"] for r in rows)}',flush=True)


def import_image(prepared,dest,role,limits):
    """Only invoked by the disposable root CI fixture, never on a live host."""
    need(os.geteuid()==0 and role['uid']!=0,'Root fixture import requires non-root builder')
    prepared=Path(prepared)
    need(prepared.resolve(strict=True)==prepared and not dest.exists(),'Invalid fixture image paths')
    rows=C['decode'](K['metadata'](prepared,'inventory.json',role,limits['manifest_bytes']))
    inv=M['inventory'](rows,I['runtime_member'])
    need(len(inv)<=limits['members'] and sum(r['bytes'] for r in inv.values())<=limits['expanded_bytes'],
         'Fixture runtime budget exceeded')
    source=prepared/'root';dirs=set()
    found=set(K['walk'](source,[],role,False,lambda _:False,dirs))
    expected={p.as_posix() for n in inv for p in Path(n).parents if str(p)!='.'}
    need(found==set(inv) and dirs==expected|I['MOUNTPOINTS'],'Prepared runtime inventory differs')
    dest.mkdir(mode=0o700)
    for name,row in inv.items():
        with K['opened'](source,name,role) as (_,st):
            mode=stat.S_IMODE(st.st_mode)
            need(mode in (0o644,0o755),'Unexpected fixture runtime mode')
        K['transfer'](source,name,role,row,dest=dest/name,dest_root=dest)
        (dest/name).chmod(mode)
    for name in I['MOUNTPOINTS']: (dest/name).mkdir(mode=0o700)
    for p in dest.rglob('*'):
        if p.is_dir(): p.chmod(0o755)
    dest.chmod(0o755)
    I['verify_runtime'](dest,rows,limits)
    return rows


if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--prefix',type=Path,required=True)
    parser.add_argument('--output',type=Path,required=True)
    parser.add_argument('--fpm',action='store_true')
    args=parser.parse_args()
    build(args.prefix,args.output,fpm=args.fpm)
