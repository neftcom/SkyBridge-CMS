#!/usr/bin/env python3
"""Read-only preflight for an optional extension overlay of two Git revisions.
No code is executed, no checkout or deployment is changed. Not a release gate.
"""
import argparse
import json
from pathlib import PurePosixPath
import re
import subprocess

ID = re.compile(r'[a-z][a-z0-9-]*\Z')
CATALOG = 'templates/themes.json'
BLOCKS = 'system/core/service-blocks.json'


def git(repo, *args):
    return subprocess.check_output(['git', '-C', repo, *args])


def revision(repo, ref):
    return git(repo, 'rev-parse', '--verify', '--end-of-options', ref + '^{commit}').decode().strip()


def inventory(repo, ref):
    result = {}
    for row in git(repo, 'ls-tree', '-r', '-z', ref).split(b'\0'):
        if not row:
            continue
        meta, raw = row.split(b'\t', 1)
        mode, kind, sha = meta.decode('ascii').split()
        path = raw.decode('utf-8', 'strict')
        if any(part in ('', '.', '..') for part in path.split('/')) or '\\' in path:
            raise ValueError('Unsafe Git path: ' + path)
        result[path] = (mode, kind, sha)
    return result


def read_json(repo, ref, path):
    return json.loads(git(repo, 'show', ref + ':' + path))


def version(value):
    m = re.fullmatch(r'(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)', value or '')
    if not m:
        raise ValueError('Invalid thematic version')
    return tuple(map(int, m.groups()))


def audit(base, source, old, new, modules, themes, vendors):
    before, after = inventory(base, old), inventory(source, new)
    issues, additions = [], []
    module_ids, theme_ids, vendor_ids = set(modules), set(themes), set(vendors)
    for path in sorted(before.keys() | after.keys()):
        if before.get(path) == after.get(path):
            continue
        if path in before:
            if path != CATALOG or path not in after:
                issues.append('Existing CMS member changed or removed: ' + path)
            continue
        parts = PurePosixPath(path).parts
        allowed = (len(parts) >= 3 and (
            (parts[0] == 'modules' and parts[1] in module_ids) or
            (parts[0] == 'vendor' and parts[1] in vendor_ids) or
            (parts[0] == 'templates' and parts[1] in theme_ids) or
            (len(parts) >= 5 and parts[0] == 'templates' and parts[2] == 'modules'
             and parts[3] in module_ids)))
        if not allowed or after[path][0] not in ('100644', '100755') or after[path][1] != 'blob':
            issues.append('Unapproved additional member: ' + path)
        else:
            additions.append(path)
    old_themes = read_json(base, old, CATALOG)
    new_themes = read_json(source, new, CATALOG)
    if (any(new_themes.get(k) != v for k, v in old_themes.items()) or
            set(new_themes) - set(old_themes) != theme_ids):
        issues.append('Theme catalogue must retain existing entries and add only selected themes')
    catalogue = read_json(base, old, BLOCKS)['blocks']
    for path in before:
        match=re.fullmatch(r'system/core/service-blocks/([^/]+)/block\.json',path)
        if match:
            catalogue[match[1]]=read_json(base,old,path)
    for mid in sorted(module_ids):
        path = f'modules/{mid}/module.json'
        if path not in after or path in before:
            issues.append('Missing independent new module manifest: ' + path)
            continue
        m = read_json(source, new, path)
        if m.get('id') != mid:
            issues.append('Wrong module identity: ' + mid)
        for block, pin in m.get('core_blocks', {}).items():
            known = catalogue.get(block)
            if (not known or known['api'] != pin['api'] or
                    version(known['version']) < version(pin['min_version'])):
                issues.append(f'{mid}: unavailable thematic block {block}')
        for op, required in m.get('api_operations', {}).items():
            if op.startswith('block.'):
                _, block, name = op.split('.', 2)
                if catalogue.get(block, {}).get('operations', {}).get(name, {}).get('version') != required:
                    issues.append(f'{mid}: unavailable thematic operation {op}')
    for theme in sorted(theme_ids):
        path = f'templates/{theme}/template.json'
        if path not in after or path in before:
            issues.append('Missing independent new theme manifest: ' + path)
            continue
        for block, pin in read_json(source, new, path).get('setup', {}).get('core_blocks', {}).items():
            known = catalogue.get(block)
            if not known or known['api'] != pin['api'] or known['version'] != pin['version']:
                issues.append(f'{theme}: unavailable exact thematic block {block}')
    return {'base': old, 'candidate': new, 'added_extension_files': additions,
            'issues': issues, 'state': 'BLOCKED' if issues else 'PREFLIGHT_PASS_NOT_QUALIFIED'}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--base-repo', required=True)
    p.add_argument('--base-ref', required=True)
    p.add_argument('--candidate-repo', required=True)
    p.add_argument('--candidate-ref', required=True)
    for kind in ('module', 'theme', 'vendor'):
        p.add_argument('--' + kind, action='append', default=[])
    a = p.parse_args()
    for values in (a.module, a.theme, a.vendor):
        if len(set(values)) != len(values) or any(not ID.fullmatch(v) for v in values):
            p.error('Extension identities must be unique and valid')
    result = audit(a.base_repo, a.candidate_repo, revision(a.base_repo, a.base_ref),
                   revision(a.candidate_repo, a.candidate_ref), a.module, a.theme, a.vendor)
    print(json.dumps(result, indent=2, ensure_ascii=False))
    return 1 if result['issues'] else 0


if __name__ == '__main__':
    raise SystemExit(main())
