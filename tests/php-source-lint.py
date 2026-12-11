#!/usr/bin/env python3
"""Lint all tracked PHP program sources with the selected actual CLI."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import shutil
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
php = shutil.which('php')
if not php:
    raise SystemExit('BLOCKED: PHP CLI unavailable')
raw = subprocess.check_output(['git', '-C', str(ROOT), 'ls-files', '-z'])
paths = sorted(p.decode('utf-8') for p in raw.split(b'\0') if p)
paths = [p for p in paths if Path(p).suffix.lower() in ('.php','.phtml','.inc','.php5','.php7','.php8')
         or (p.startswith('system/') and p.endswith('.dat'))]
if not paths:
    raise SystemExit('Missing PHP source inventory')


def lint(name):
    path = ROOT/name
    if not path.is_file() or path.is_symlink():
        return name, 'Not a canonical regular file'
    p = subprocess.run([php,'-d','error_reporting=-1','-d','display_errors=stderr','-l',str(path)],
                       stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True, timeout=30)
    return name, (p.stderr or p.stdout) if p.returncode or p.stderr.strip() else ''


failed = []
with ThreadPoolExecutor(max_workers=4) as pool:
    for name, error in pool.map(lint, paths):
        if error:
            failed.append(name)
            print(name+': '+error, file=sys.stderr)
print(f'PHP_SOURCE_LINT files={len(paths)} failed={len(failed)}', flush=True)
raise SystemExit(1 if failed else 0)
