#!/usr/bin/env python3
"""Current manuals and shared specifications must match the runtime catalogues."""
import json
from pathlib import Path
import re
import subprocess

root = Path(__file__).resolve().parents[1]
docs = root / 'docs'
read = lambda path: (root / path).read_text(encoding='utf-8')
version, build = read('VERSION').splitlines()
assert not (root/'system/build-id.txt').exists() and not (root/'system/build-id.txt').is_symlink()
schema = int(re.search(r'const CMS_DB_SCHEMA=(\d+);', read('system/core/db.php'))[1])
base = int(re.search(r'const CMS_DB_BASE=(\d+);', read('system/core/db-migrations.php'))[1])
sqlite = re.search(r"const CMS_SQLITE_TARGET='([^']+)';", read('system/core/db.php'))[1]
chat = json.loads(read('modules/ai-chat/module.json'))
readme = read('docs/README.md')
assert '[VERSION](../VERSION)' in readme
assert re.fullmatch(r'\d{10,11}', build)
for title, number in [('Core schema',schema),('Core migration base',base),('New installation schema',schema),('AI Chat schema',chat['schema_version'])]:
    assert f'| {title} | **{number}** |' in readme
assert (base,schema)==(69,70)
contract=json.loads(read('system/core/schema-contract.json'))
assert (contract['format'],contract['base'],contract['target'])==(1,base,schema)
assert set(contract['steps'])=={'70'} and set(contract['objects'])=={'69'}
assert list((root/'install/update').rglob('*.sql'))==[root/'install/update/core/000070.sql']
assert chat['schema_base'] == chat['schema_version'] == 6
assert (root/'templates/base-minimal/template.json').is_file() and not (root/'install/demo/site.json').exists()
assert not (root/'demo').exists() and not (root/'update').exists()
assert (root/'install/update/manifest.json').is_file()
assert not (root/'modules/ai-chat/migrations').exists()
assert f'SQLite | {sqlite}+' in readme
assert 'INSTALL_LIMIT' not in read('system/cli/package-site.py')
assert 'runtime-dependencies.md' in readme and 'acceptance-stand.md' in readme
assert 'cd /private/new-candidate/candidate' in read('docs/acceptance-stand.md')
assert 'core_scoped_roles' in read('docs/architecture.md')
assert len(re.findall(r'^\| D\d\d /',read('docs/architecture.md'),re.M)) == 16
requirements = read('docs/development-plan.md')
assert requirements.startswith('# Platform requirements')
assert 'module-package-layout.md' in requirements and 'vendor-localization.md' in requirements
assert not re.search(r'\b(?:IMPLEMENTED / ACCEPTANCE OPEN|PARTIAL / OPEN|PROPOSED / OPEN)\b', requirements)
retired={'blocks-and-widgets.md','database-design-audit.md','development-history.md','module-boundaries.md','module-structure.md','non-ai-development.md','settings.md','theme-structure.md','unification-audit-20261204.md','unified-development-roadmap.md','update-agent-B.md','update-agent-C.md','update-agent-D.md','standalone-transfer.md'}
assert not any((docs/p).exists() for p in retired)
for path in docs.glob('*.md'):
    assert not re.search(r'[\u0400-\u04ff]',path.read_text()), ('Common prose must be English',path)
# Check all actual local links in the current language guides and shared documents.
paths=sorted(docs.rglob('*.md'))+[root/'NOTICE.md',root/'downloads/README.md',root/'install/update/README.md']
for path in paths:
    if path == docs/'veda/third-party/CesiumJS-LICENSE.md':
        continue # unmodified upstream license text, not the CMS manual
    document=path.read_text(encoding='utf-8')
    assert not re.search(r'\b\d+\s+PASS\b|\bPASS\s+\d+|\b(?:PASS|FAIL|BLOCKED)=\d+',document), path
    assert not any(re.search(r'(?<![\w.-])'+re.escape(name)+r'(?![\w.-])',document) for name in retired), path
    assert 'templates/components/' not in document and 'modules/base-minimal/' not in document, path
    # Request and result budgets are legitimate; do not confuse them with a retired installer-size cap.
    if path.name in ('versioning.md','module-package-layout.md'):
        assert not re.search(r'2 097 152 байта|2 МиБ|2 MiB',document),path
    # Markdown inline links outside code examples.
    prose=re.sub(r'```.*?```','',document,flags=re.S)
    for link in re.findall(r'\]\(([^)]+)\)',prose):
        if link.startswith(('https://','http://','mailto:')): continue
        target,_,fragment=link.partition('#')
        target_path=path.parent/target if target else path
        assert target_path.exists(),(str(path),link)
        if fragment and target_path.is_file() and target_path.suffix=='.md':
            headings=re.findall(r'^#{1,6}\s+(.+)$',target_path.read_text(),re.M)
            slugs={re.sub(r'[^\w\- ]','',h.lower()).replace(' ','-') for h in headings}
            assert fragment in slugs,(str(path),link)

catalog=json.loads(read('system/core/presentation-functions.json'))
capabilities=re.findall(r"'([^']+)'",re.search(r'const CMS_MODULE_CAPABILITIES=\[([^]]+)\]',read('system/core/module-catalog.php'))[1])
modules={p.parent.name:json.loads(p.read_text()) for p in (root/'modules').glob('*/module.json')}
assert not (root/'modules/base-minimal').exists()
component_root=root/'templates/base-minimal/components'
assert component_root.is_dir() and not (root/'templates/components').exists()
component_files={p.relative_to(component_root).as_posix() for p in component_root.rglob('*') if p.is_file()}
assert {p for p in component_files if p.endswith('.php')}==set(catalog['components'])
manifest_paths={row['path'] for row in json.loads(read('docs/release-manifest.json'))['files']}
for name in component_files: assert 'templates/base-minimal/components/'+name in manifest_paths,name
modes={'en':['Hidden','Optional','Required'],'ru':['Скрытый','Необязательный','Обязательный'],'de':['Ausgeblendet','Optional','Pflicht'],'fr':['Masqué','Facultatif','Obligatoire'],'it':['Nascosto','Facoltativo','Obbligatorio'],'be':['Схаваны','Неабавязковы','Абавязковы']}
assert set(modes)|{"sa"}=={p.name.split('.')[0] for p in (root/'system/locales').glob('*.txt*')}
commands=None
for lang,labels in modes.items():
    folder=docs/lang
    assert {p.name for p in folder.glob('*.md')}=={'README.md','core.md','modules.md','templates.md','commands.md'}
    assert all(f'({lang}/{name}.md)' in readme for name in ('core','modules','templates','commands'))
    guide=read(f'docs/{lang}/modules.md');theme=read(f'docs/{lang}/templates.md');core=read(f'docs/{lang}/core.md')
    documented=re.findall(r'^\| `([^`]+)` \| `([^`]+)` \| `([^`]+)` \| (\d+) \| `([^`]+)` \| .+ \|$',guide,re.M)
    expected=[(k,m['version'],m['storage'],str(m['schema_version']),m['group']) for k,m in sorted(modules.items())]
    assert documented==expected,(lang,documented,expected)
    for key in capabilities: assert key in guide,(lang,key)
    assert set(re.findall(r'^\| components/([^|]+) \|$',theme,re.M))==component_files,lang
    actual=dict(re.findall(r'^\| `([^`]+)` \| `([^`]+)` \|$',theme,re.M))
    assert actual=={k:spec[1] for k,spec in catalog['collections'].items()},lang
    for key,spec in catalog['presets'].items():
        profile=spec['author_profile']
        expected=[labels[(profile//catalog['system_input'][name]['weight'])%3] for name in ('title','summary','body')]
        actual=re.search(r'^\| `'+key+r'` \| (.+) \| (.+) \| (.+) \|$',core,re.M)
        assert actual and list(actual.groups())==expected,(lang,key,expected)
    listed=re.findall(r'^\| `([^`]+)` \| .+ \|$',read(f'docs/{lang}/commands.md'),re.M)
    assert len(listed)==len(set(listed)) and len(listed)>=50,lang
    assert 'python3 -B tests/content-locations.py --native' in listed
    if commands is None: commands=listed
    else: assert commands==listed,('Command syntax differs between locales',lang)
    for command in listed:
        match=re.match(r'(?:php|python3 -B) ([^ ]+)',command)
        assert match and (root/match[1]).is_file(),command
assert 'en-US,en;q=0,de;q=0.8' in read('docs/en/core.md')
module_reference = read('docs/modules-reference.md')
export_rows = re.findall(r'^\| `(module\.[a-z0-9.-]+\.[a-z0-9_]+)` \| (\d+) \| (public|account|owner) \|', module_reference, re.M)
expected_exports = [(f'module.{mid}.{op}',str(spec['version']),spec['access']) for mid,m in sorted(modules.items()) for op,spec in m.get('provides_operations',{}).items()]
assert export_rows == expected_exports, 'Module API reference is stale'
for mid,m in sorted(modules.items()):
    assert f'| [`{mid}`](../modules/{mid}/module.json) | {m["version"]} | {m["storage"]} | {m["schema_version"]} | {m["group"]} |' in module_reference
presentation = read('docs/presentation-reference.md')
for name in catalog['collections']: assert f'| `{name}` |' in presentation
for name in catalog['output']: assert f'| `{name}` |' in presentation
blocks=json.loads(subprocess.check_output(['php','-r',
    'require $argv[1]; echo json_encode(cms_core_service_blocks(),JSON_THROW_ON_ERROR);',str(root/'system/core/service-blocks.php')]))
astrology=blocks['astrology']
veda = read('docs/veda-integration.md')
for name,spec in astrology['operations'].items(): assert f'| `{name}` | {spec["version"]} |' in veda

# Compare the documented built-in API directly with the callable catalogue,
# including compact candidates (PHP source is not executed from module ZIPs).
api=json.loads(subprocess.check_output(['php','-r','require $argv[1]; echo json_encode(cms_core_builtin_api_definitions(), JSON_THROW_ON_ERROR);',str(root/'system/core/services.php')]))
api_rows=re.findall(r'^\| `([^`]+)` \| (\d+) \| `([^`]+)` \| `([^`]+)`(?: / `([^`]+)`)? \|',read('docs/en/core.md'),re.M)
expected_api=[(k,str(v['version']),v['access'],v['effect'],v.get('transport','')) for k,v in api.items()]
assert api_rows==expected_api, {
    'undocumented': [x for x in expected_api if x not in api_rows],
    'obsolete_or_changed': [x for x in api_rows if x not in expected_api],
    'first_order_mismatch': next(((a,b) for a,b in zip(api_rows,expected_api) if a!=b),None)
}
# The unified reference has one independently checkable index over the same
# catalogue. Keep full nested types in the canonical definitions, not another
# runtime schema. Compare both ordinary and block operations without relying
# on manually maintained counts.
reference=read('docs/core-api-reference.md')
assert '[VERSION](../VERSION)' in reference
common_rows=re.findall(r'^\| `([^`]+)` \| (\d+) \| (read|write) / (public|viewer|account|owner) \| `([^`]+)` \|',reference,re.M)
common_expected=[(k,str(v['version']),v['effect'],v['access'],v.get('transport','internal'))
                 for k,v in api.items() if not k.startswith('block.')]
assert common_rows==common_expected,'Unified common API reference is stale'
def documented_fields(cell):
    return re.findall(r'`([^`]+)`',cell)
for block_id, block in blocks.items():
    header=f'### {block_id} — `block.{block_id}.*`'
    assert reference.count(header)==1,block_id
    section=reference.split(header,1)[1].split('\n### ',1)[0]
    documented=re.findall(r'^\| `([^`]+)` \| (\d+) \| (.*?) \| (.*?) \| (.*?) \| (Yes|—) \| ',section,re.M)
    actual=[(name,int(ver),documented_fields(req),documented_fields(opt),documented_fields(result),calc=='Yes')
            for name,ver,req,opt,result,calc in documented]
    expected=[(name,spec['version'],spec['required'],
               [k for k in spec['fields'] if k not in spec['required']],list(spec['result']),'calculation' in spec)
              for name,spec in block['operations'].items()]
    assert actual==expected,('Unified thematic API reference is stale',block_id)
    assert f'| `{block_id}` | {block["version"]} | {block["api"]} |' in reference
print(f'PASS: current documentation, {len(modes)} languages, {len(modules)} modules, {len(commands)} commands, {len(api)} API operations, 16 unification checks, {len(component_files)} components, {len(catalog["presets"])} profiles and local links.')
