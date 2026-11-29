#!/usr/bin/env python3
"""One deployment dictionary format, no repeated literal translations in the distribution."""
import json
from pathlib import Path
import re
root = Path(__file__).resolve().parents[1]

def unique(pairs):
    out = {}
    for key, value in pairs:
        assert key not in out, ('duplicate JSON key', key)
        out[key] = value
    return out

def read(path):
    data = json.loads(path.read_text(encoding='utf-8'), object_pairs_hook=unique)
    assert isinstance(data, dict), path
    return data

core_path = root / 'system/core/locales.json'
core = read(core_path)
packages = sorted([*root.glob('modules/*/locales.json'), *root.glob('system/core/*/locales.json')])
for base in [*root.glob('modules/*/module.json'), *root.glob('system/core/*/module.json')]:
    assert (base.parent / 'locales.json').is_file(), base
seen = {}
refs = keys = 0
for path in [core_path, *packages]:
    data = read(path)
    if path != core_path:
        assert 'title' in data and 'description' in data, path
    for key, value in data.items():
        assert re.fullmatch(r'[a-z][a-z0-9_.-]*', key), (path, key)
        keys += 1
        if isinstance(value, str):
            target = core.get(value)
            assert target is not None, ('unknown shared key', path, key, value)
            assert isinstance(target, list) or path != core_path and isinstance(core.get(target), list), ('invalid alias chain', path, key)
            refs += 1
            continue
        assert isinstance(value, list) and len(value) in (1, 6), (path, key)
        assert all(isinstance(text, str) and text for text in value), (path, key)
        assert len(value) == 1 or len(set(value)) > 1, ('invariant must be written once', path, key)
        row = tuple(value * 6 if len(value) == 1 else value)
        assert row not in seen, ('duplicated literal translation row', path, key, seen.get(row))
        seen[row] = (path.relative_to(root).as_posix(), key)
assert not (root / 'system/core/locale-catalog.php').exists()
assert not (root / 'templates/refer.html').exists()
# These are source-owned PHP/HTML templates, not actual user content. Literal
# Cyrillic text should use the dictionary; JS/controllers have a separate audit.
templates = [p for p in (root / 'templates').rglob('*') if p.suffix in ('.php', '.html')]
for path in templates:
    assert not re.search(r'[\u0400-\u04ff]', path.read_text(encoding='utf-8')), ('unlocalized PHP/HTML template candidate', path)
print(f'PASS: {len(packages)+1} dictionaries, {keys} keys, {refs} shared references, {len(seen)} unique literal rows; {len(templates)} PHP/HTML templates checked.')
