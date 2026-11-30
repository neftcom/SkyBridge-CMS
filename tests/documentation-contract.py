#!/usr/bin/env python3
"""Current operator/developer docs must follow the runtime contract, not history."""
import json
from pathlib import Path
import re

root = Path(__file__).resolve().parents[1]
docs = root / 'docs'
read = lambda path: (root / path).read_text(encoding='utf-8')
version = read('VERSION').strip()
schema = re.search(r'const CMS_DB_SCHEMA=(\d+);', read('system/core/db.php'))[1]
base = re.search(r'const CMS_DB_BASE=(\d+);', read('system/core/db-migrations.php'))[1]
sqlite = re.search(r"const CMS_SQLITE_TARGET='([^']+)';", read('system/core/db.php'))[1]
chat = json.loads(read('modules/ai-chat/module.json'))
readme = read('docs/README.md')
assert f'| Версия приложения | [VERSION](../VERSION): {version} |' in readme
assert f'| Целевая схема ядра SQLite | **{schema}**' in readme
assert f'| База цепочки миграций ядра | **{base}**' in readme
assert f'| Схема ai-chat | **{chat["schema_version"]}**' in readme
assert f'SQLite {sqlite}+' in readme
settings = read('docs/settings.md')
assert f'Целевая схема ядра — **{schema}**' in settings
assert f'базовая версия цепочки миграций — **{base}**' in settings
modules = read('docs/module-structure.md')
capabilities = re.search(r'const CMS_MODULE_CAPABILITIES=\[([^]]+)\]', read('system/core/module-catalog.php'))[1]
keys = re.findall(r"'([^']+)'", capabilities)
assert f'Допустимы только {", ".join(keys)}.' in modules
for key in keys:
    assert f'| {key} |' in modules, key
catalog = json.loads(read('system/core/presentation-functions.json'))
assert 'presentation-functions.json' in readme and 'presentation-functions.json' in modules
for preset in catalog['presets']:
    assert preset in readme, preset
plan = read('docs/development-plan.md')
rows = re.findall(r'^\| (P[0-6]) \| ([A-Z0-9][A-Z0-9./_-]+) \| (.+) \| (.+) \|$', plan, re.M)
assert rows and len({key for _,key,_,_ in rows}) == len(rows)
assert [p for p,_,_,_ in rows] == sorted(p for p,_,_,_ in rows)
assert {p for p,_,_,_ in rows} == {f'P{i}' for i in range(7)}
assert f'ядро SQLite {schema} (база миграций {base})' in plan
assert 'development-history.md' in plan and '## История выполненных пакетов' not in plan
assert '## История выполненных пакетов' in read('docs/development-history.md')
assert '2 097 152 байта' in readme and '2 097 152 байта' in plan
# Only current documents; historical links and version descriptions are evidence.
for name in ('README.md','settings.md','module-structure.md','theme-structure.md','development-plan.md'):
    for link in re.findall(r'\]\(([^)]+)\)', (docs/name).read_text(encoding='utf-8')):
        if link.startswith(('https://','http://','mailto:','#')):
            continue
        target = link.split('#',1)[0]
        if target:
            assert (docs/target).is_file() or (docs/target).is_dir(), (name,target)
print(f'PASS: current documentation versions, {len(keys)} capabilities, {len(rows)} prioritized registry entries and local links.')
