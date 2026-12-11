#!/usr/bin/env python3
"""Stage a single dedicated FPM pool admission; never edit a live config."""
import argparse
from pathlib import Path
import re
import stat

KEY = 'CMS_VISUALIZER_CANDIDATE'


def render(source, build):
    if not re.fullmatch(r'[0-9]{11}', build):
        raise ValueError('Invalid candidate build')
    headers = list(re.finditer(r'(?m)^\[([^\]\r\n]+)\][ \t]*\r?\n', source))
    matches = [i for i, m in enumerate(headers) if m.group(1) == 'cms']
    if len(matches) != 1:
        raise ValueError('Exactly one dedicated cms pool required')
    i = matches[0]
    start = headers[i].end()
    end = headers[i+1].start() if i+1 < len(headers) else len(source)
    pool = re.sub(r'(?m)^[ \t]*env\['+KEY+r'\][ \t]*=[^\r\n]*(?:\r?\n|$)', '', source[start:end])
    return source[:start] + 'env['+KEY+'] = '+build+'\n' + pool + source[end:]


def stage(source, destination, build):
    if source.resolve(strict=True) != source or not source.is_file() or source.is_symlink():
        raise ValueError('Canonical protected FPM config required')
    st = source.stat()
    if st.st_uid != 0 or stat.S_IMODE(st.st_mode) & 0o022 or not stat.S_ISREG(st.st_mode):
        raise ValueError('Unprotected FPM config')
    if destination.parent.resolve(strict=True) != destination.parent or destination.exists() or destination.is_symlink():
        raise ValueError('New canonical staging file required')
    next_config = render(source.read_text(encoding='utf-8'), build)
    with destination.open('x', encoding='utf-8') as out:
        out.write(next_config)
    destination.chmod(0o600)


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('source', type=Path)
    p.add_argument('destination', type=Path)
    p.add_argument('build')
    a = p.parse_args()
    stage(a.source, a.destination, a.build)
