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
assert f'| Исходная схема новой установки | **{schema}**' in readme
assert int(base) == int(schema) == 60
assert json.loads(read('system/core/schema-contract.json')) == {'format':1,'base':int(base),'target':int(schema),'steps':{},'objects':{}}
assert not list((root/'install/update').rglob('*.sql'))
assert chat['schema_base'] == chat['schema_version'] == 5
assert (root/'install/demo/site.json').is_file()
assert not (root/'demo').exists() and not (root/'update').exists()
assert (root/'install/update/manifest.json').is_file() and (root/'system/core/schema-contract.json').is_file()
assert not (root/'modules/ai-chat/migrations').exists()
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
assert len(rows) == 177
assert all(re.match(r'Пакет (?:0[1-9]|10)\. ', desc) for _,_,desc,_ in rows)
assert {status for _,key,_,status in rows if key != 'MOD-CODE-RUNNER-01'} <= {'IMPLEMENTED / незавершенная приемка', 'PARTIAL / OPEN', 'OPEN'}
assert [(key, status) for _,key,_,status in rows if key == 'MOD-CODE-RUNNER-01'] == [('MOD-CODE-RUNNER-01', 'PROPOSED / OPEN')]
assert 'AI Chat' in plan and 'ai-core-api.md' in plan
assert all('базы 40' not in desc and 'База 40' not in desc for _,key,desc,_ in rows if key in {'CORE-DB-05','CORE-DB-07'})
assert f'ядро SQLite {schema} (база миграций {base})' in plan
assert 'development-history.md' in plan and '## История выполненных пакетов' not in plan
history = read('docs/development-history.md')
channel = json.loads(read('downloads/channel.json'))
assert f'## {channel["version"]} · {channel["build"]}' in history and channel['changes'] in history
assert 'core_scoped_roles' in read('docs/database-design-audit.md')
assert f'схема ядра **{schema}**' in read('docs/database-design-audit.md')
assert f'Действующая схема — {schema}' in read('docs/database-scaling.md')
assert len(re.findall(r'^\| D\d\d /', read('docs/unification-audit-20261204.md'), re.M)) == 16
for filename in ('database-scaling.md', 'unification-audit-20261204.md', 'development-history.md'):
    assert not re.search(r'\b\d+\s+PASS\b|\bPASS\s+\d+', read('docs/' + filename)), filename
assert 'INSTALL_LIMIT' not in read('system/cli/package-site.py')
assert 'runtime-dependencies.md' in readme and 'acceptance-stand.md' in readme
for path in docs.glob('*.md'):
    document = path.read_text(encoding='utf-8')
    assert not re.search(r'(?i)по (?:явному )?решению владельца|решение владельца от|2 097 152 байта|2 МиБ|2 MiB', document), path.name

# Current prose must not accumulate old numeric test reports. All local document
# links, including anchors, remain navigable when a historical section is retired.
for document_path in sorted(docs.glob('*.md')):
    document = document_path.read_text(encoding='utf-8')
    assert not re.search(r'\b\d+\s+PASS\b|\bPASS\s+\d+', document), document_path.name
    for link in re.findall(r'\]\(([^)]+)\)', document):
        if link.startswith(('https://', 'http://', 'mailto:')):
            continue
        target, _, fragment = link.partition('#')
        target_path = (document_path.parent / target) if target else document_path
        assert target_path.exists(), (document_path.name, link)
        if fragment and target_path.is_file() and target_path.suffix == '.md':
            headings = re.findall(r'^#{1,6}\s+(.+)$', target_path.read_text(encoding='utf-8'), re.M)
            slugs = {re.sub(r'[^\w\- ]', '', heading.lower()).replace(' ', '-') for heading in headings}
            assert fragment in slugs, (document_path.name, link)
theme = read('docs/theme-structure.md')
current_docs = [readme, settings, modules, theme, plan]
assert not any('templates/components/' in document for document in current_docs), 'retired global component path in current docs'
component_root = root / 'templates/base-minimal/components'
assert component_root.is_dir() and not (root / 'templates/components').exists()
component_files = {p.relative_to(component_root).as_posix() for p in component_root.rglob('*') if p.is_file()}
assert {p for p in component_files if p.endswith('.php')} == set(catalog['components'])
manifest_paths = {row['path'] for row in json.loads(read('docs/release-manifest.json'))['files']}
for name in component_files:
    assert f'| components/{name} |' in theme and f'templates/base-minimal/components/{name}' in manifest_paths, name
assert 'base-minimal/components/<имя>.php' in settings
assert 'base-minimal/components/<имя>' in theme
# The operator's documented profile modes must match the one catalog, not a
# stale independent default. Weight and field order come from the runtime.
modes = ['Скрытый', 'Необязательный', 'Обязательный']
for key, spec in catalog['presets'].items():
    profile = spec['author_profile']
    expected = [modes[(profile // catalog['system_input'][name]['weight']) % 3] for name in ('title','summary','body')]
    actual = re.search(r'^\| [^|]+ \| `' + re.escape(key) + r'` \| (.+) \| (.+) \| (.+) \|$', settings, re.M)
    assert actual and list(actual.groups()) == expected, (key, expected)
assert 'cd /private/new-candidate/candidate' in settings
assert 'tests/content-locations.py --native' in settings
assert 'en-US,en;q=0,de;q=0.8' in settings
assert 'из полного компактного дерева `candidate/`' in plan.lower()
print(f'PASS: current documentation versions, {len(keys)} capabilities, {len(rows)} prioritized registry entries, {len(component_files)} theme component files, {len(catalog["presets"])} profiles and local links.')
