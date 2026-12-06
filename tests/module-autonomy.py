#!/usr/bin/env python3
"""Architectural regression gate for trusted deployment code, not a PHP sandbox."""
import json
import re
from pathlib import Path

root = Path(__file__).resolve().parents[1]
packages = {p.parent.name: json.loads(p.read_text(encoding='utf-8'))
            for p in (root / 'modules').glob('*/module.json')}
assert packages, 'module manifests missing'
files = {}
for owner in packages:
    paths = list((root / 'modules' / owner).rglob('*'))
    paths += [p for d in (root / 'templates').glob('*/modules/' + owner) for p in d.rglob('*')]
    for p in paths:
        if p.is_file() and p.suffix.lower() in ('.php', '.sql', '.js'):
            files[p] = (owner, p.read_text(encoding='utf-8'))
functions = {}
for p, (owner, body) in files.items():
    if p.suffix == '.php':
        for fn in re.findall(r'\bfunction\s+&?\s*([a-zA-Z_]\w*)\s*\(', body, re.I):
            functions.setdefault(fn.lower(), set()).add(owner)

internal = re.compile(r'\b(?:cms_core_api_dispatch|cms_core_api_calculation_\w+|cms_mobile_calculation_write|cms_compute_\w+|cms_calculation_(?:execution_scope|budget_\w+|payload_\w+|purged|continue_\w+|execute\w*|provenance|model|owned_row|prepare_claim|commit_claim|run_claim|authorize_run|submit_inside|control_inside|export_inside|run|status|results|catalogue|available_definitions)|cms_scheduler_snapshot_calculations_inside|cms_scheduler_reserve_inside|cms_core_block_api_batch|cms_core_block_read_scope|cms_component_(?:settings_(?:read|write_inside|install_inside|plan)|block_(?:records|address|values)|module_settings_provider)|cms_module_api_batch|cms_module_api_provider|cms_module_optional_read|cms_intake_provider|cms_intake_private_targets|cms_intake_routes|cms_intake_enqueue_inside|cms_intake_dispatch|cms_module_admin_download|cms_diag_crawl_step)\s*\(', re.I)
call = re.compile(r'(?<![\w>:$])([a-zA-Z_]\w*)\s*\(')
module_argument = re.compile(r"\b(?:Module\s*::\s*\w+|cms_mt|sps_module_data|cms_module_package|cms_module_prefix|cms_package_directory|cms_module_requested_state|cms_ai_model|cms_ai_web)\s*\(\s*(['\"])([a-z][a-z0-9._-]*)\1", re.I)

def violations(owner, body, php=True):
    errors = []
    for peer in packages:
        if peer == owner:
            continue
        key = re.escape(peer)
        table = re.escape('mod_' + peer.replace('.', '_').replace('-', '_') + '__')
        if re.search(r'(?i)(?:\bmodule\.' + key + r'\.|\bmodule:' + key + r'(?![\w.-])|\b' + table + r'|(?:^|/)modules/' + key + r'/)', body):
            errors.append('foreign namespace: ' + peer)
        # Includes of sibling folders may omit the modules prefix. Detect
        # literal peer paths, not protocol names (e.g. "telegram" channel).
        if php and re.search(r"(?i)\b(?:include|require)(?:_once)?\b[^;\n]*['\"][^'\"]*/" + key + r"/[^'\"]+['\"]", body):
            errors.append('foreign include: ' + peer)
    if php:
        for m in module_argument.finditer(body):
            target = m.group(2).lower()
            if target in packages and target != owner:
                errors.append('foreign module argument: ' + target)
        for m in call.finditer(body):
            fn = m.group(1).lower()
            if fn in functions and owner not in functions[fn]:
                errors.append('foreign function: ' + fn)
        if internal.search(body):
            errors.append('internal provider dispatcher')
    return sorted(set(errors))

for owner, manifest in packages.items():
    assert manifest.get('requires', []) == [], (owner, 'peer dependency')
    assert 'optional_api_operations' not in manifest, (owner, 'optional peer dependency')
    for operation in manifest.get('api_operations', {}):
        assert not operation.startswith('module.') or operation.startswith('module.' + owner + '.'), (owner, operation)
    for phase in manifest.get('data_requests', {}).values():
        for operation in phase:
            assert not operation.startswith('module.') or operation == 'module.placement.render' or operation.startswith('module.' + owner + '.'), (owner, operation)
for p, (owner, body) in files.items():
    errs = violations(owner, body, p.suffix == '.php')
    assert not errs, (str(p.relative_to(root)), errs)

# Mutations prove that the guard rejects different architectural violations.
# Use real shipped IDs to exercise both namespaces and a known function.
peer, other = 'telegram', 'contact-inbox'
for bad in ("require dirname(__DIR__).'/contact-inbox/delivery.php';",
            "cms_mt('contact-inbox','title');", "Module::enabled('contact-inbox');",
            "cms_core_api_call('module.contact-inbox.read',[]);",
            "SELECT * FROM mod_contact_inbox__records", "sps_contact_process($id,'');",
            "cms_module_api_provider($id);", "cms_module_admin_download($id,[]);", "cms_diag_crawl_step($p,false);", "cms_intake_private_targets('telegram');",
            "'/modules/contact-inbox/admin.php'", "'module:contact-inbox'"):
    assert violations(peer, bad), bad
for good in ("cms_intake_submit($id,$body);", "cms_mt('telegram','title');",
             "cms_messaging_send('max',$to,$text);", "cms_core_api_call('search.evidence',[]);"):
    assert not violations(peer, good), good
print(f'PASS: {len(packages)} independent manifests, {len(files)} module-owned source files and 16 mutation checks.')
