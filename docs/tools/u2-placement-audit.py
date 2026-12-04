#!/usr/bin/env python3
"""Read-only U2.2 baseline inventory; run against a consistent schema-40/41/42 copy."""
import argparse
import hashlib
import json
from pathlib import Path
import sqlite3
import subprocess

ROOT = Path(__file__).resolve().parents[2]
# Material, placement and ACL receipts are separate so a migration can compare
# unchanged material rows independently of the deliberately changed policies.
MATERIAL = ('core_content_types', 'core_content_fields', 'core_content_parameters',
            'core_content_entries', 'core_content_values', 'core_content_value_translations',
            'core_content_links', 'core_content_choice_options', 'core_content_choice_values',
            'core_content_sets', 'core_content_members', 'core_content_history',
            'core_content_reply_counter', 'core_content_pages')
PLACEMENT = ('core_site_sections', 'core_page_blocks', 'core_pages', 'core_site_hosts')
ACL = ('core_content_role_templates', 'core_content_access', 'core_content_roles',
       'core_content_account_roles', 'core_content_group_roles', 'core_account_individual',
       'core_account_individual_scopes', 'core_account_groups')


def relation(schema=40):
    if schema == 40:
        # Read the pinned source relation from the actual forward migration.
        migration = (ROOT / 'install/update/core/000041.sql').read_text()
        return migration.split('-- BEGIN SCHEMA 40 MEMBERSHIP\n', 1)[1].split('\n-- END SCHEMA 40 MEMBERSHIP', 1)[0]
    if schema == 41:
        return """SELECT s.page_uid,s.preset,s.block_id AS primary_id,b.id AS block_id,b.revision,
            b.config_json,b.position,b.enabled,t.type_key,t.enabled AS type_enabled,a.visibility,
            json_extract(b.config_json,'$.set') AS set_key FROM core_site_instances i
            JOIN core_site_sections s USING(page_uid) JOIN core_page_blocks b ON b.id=i.block_id
            JOIN core_content_types t ON t.type_key=json_extract(b.config_json,'$.type')
            JOIN core_content_access a ON a.type_key=t.type_key WHERE b.page_uid=i.page_uid AND b.module_id='@content'"""
    if schema in (42,43):
        return subprocess.check_output(['php', '-r',
            'require $argv[1]; echo cms_site_section_instance_relation_sql();',
            str(ROOT / 'system/core/site-section-routes.php')], text=True)
    raise ValueError('Unsupported placement inventory schema')


def receipt(db, table):
    # Table names come only from the fixed lists above. Sort by primary key
    # (including compound keys), not rowid or locale-dependent display names.
    columns = db.execute(f'PRAGMA table_info({table})').fetchall()
    pk = sorted((r[5], r[1]) for r in columns if r[5])
    if not pk:
        raise ValueError('Missing primary key: ' + table)
    order = ','.join('"' + name.replace('"', '""') + '" COLLATE BINARY' for _, name in pk)
    digest = hashlib.sha256()
    count = 0
    for row in db.execute(f'SELECT * FROM {table} ORDER BY {order}'):
        digest.update((json.dumps(row, ensure_ascii=True, separators=(',', ':')) + '\n').encode())
        count += 1
    return {'rows': count, 'sha256': digest.hexdigest()}


def audit(db, instance_sql):
    schema = db.execute('PRAGMA user_version').fetchone()[0]
    if schema not in (40, 41, 42, 43):
        raise ValueError('Unsupported placement inventory schema')
    if db.execute('PRAGMA quick_check').fetchall() != [('ok',)] or db.execute('PRAGMA foreign_key_check').fetchone():
        raise ValueError('SQLite integrity or foreign key check failed')
    problems = {
        'missing_type_policy': "SELECT count(*) FROM core_content_types t LEFT JOIN core_content_access a USING(type_key) WHERE a.type_key IS NULL",
        'missing_default_role': "SELECT count(*) FROM core_content_access a LEFT JOIN core_content_roles r ON r.type_key=a.type_key AND r.role_key=a.default_role WHERE r.role_key IS NULL",
        'unresolved_block_type': "SELECT count(*) FROM core_page_blocks b WHERE b.module_id='@content' AND coalesce(json_extract(b.config_json,'$.type'),'')<>'' AND NOT EXISTS(SELECT 1 FROM core_content_types t WHERE t.type_key=json_extract(b.config_json,'$.type'))",
        'unresolved_block_set': "SELECT count(*) FROM core_page_blocks b WHERE b.module_id='@content' AND coalesce(json_extract(b.config_json,'$.set'),'')<>'' AND NOT EXISTS(SELECT 1 FROM core_content_sets g WHERE g.set_key=json_extract(b.config_json,'$.set'))",
        'unclassified_primary': f"SELECT count(*) FROM core_site_sections s WHERE NOT EXISTS(SELECT 1 FROM ({instance_sql}) i WHERE i.page_uid=s.page_uid AND i.block_id=s.block_id AND i.type_key=s.type_key AND i.set_key=s.set_key)",
        'duplicate_instance_identity': f"SELECT count(*) FROM (SELECT block_id FROM ({instance_sql}) GROUP BY block_id HAVING count(*)<>1)",
    }
    blockers = {key: db.execute(sql).fetchone()[0] for key, sql in problems.items()}
    primary, secondary = db.execute(f"SELECT count(*) FILTER(WHERE block_id=primary_id), count(*) FILTER(WHERE block_id<>primary_id) FROM ({instance_sql})").fetchone()
    total = db.execute("SELECT count(*) FROM core_page_blocks WHERE module_id='@content'").fetchone()[0]
    membership = hashlib.sha256()
    for row in db.execute(f'SELECT block_id,page_uid FROM ({instance_sql}) ORDER BY block_id'):
        membership.update((json.dumps(row, separators=(',', ':')) + '\n').encode())
    if schema >= 41:
        blockers['unresolved_membership'] = db.execute(f'SELECT count(*) FROM core_site_instances i WHERE NOT EXISTS(SELECT 1 FROM ({instance_sql}) r WHERE r.block_id=i.block_id AND r.page_uid=i.page_uid)').fetchone()[0]
    local_acl = ('core_placement_access','core_placement_roles','core_placement_account_roles','core_placement_group_roles') if schema >= 42 else ()
    if local_acl:
        blockers['invalid_placement_policy'] = db.execute("SELECT count(*) FROM core_placement_access a WHERE NOT EXISTS(SELECT 1 FROM core_page_blocks b WHERE b.id=a.block_id AND b.module_id='@content') OR NOT EXISTS(SELECT 1 FROM core_placement_roles r WHERE r.block_id=a.block_id AND r.role_key=a.default_role)").fetchone()[0]
    return {'schema': schema, 'membership_sha256': membership.hexdigest(), 'sqlite': sqlite3.sqlite_version,
            'status': 'BLOCKED' if any(blockers.values()) else 'BASELINE_OK',
            'blockers': blockers, 'placements': {'primary': primary, 'secondary': secondary,
            'other_content_blocks': total-primary-secondary},
            'receipts': {group: {name: receipt(db, name) for name in tables}
                         for group, tables in [('material', MATERIAL), ('placement', PLACEMENT), ('acl', ACL)]+([('placement_acl', local_acl)] if local_acl else [])}}


def read_copy(path):
    # Do not open a nonexistent DB in create mode or write a migration receipt.
    path = path.resolve(strict=True)
    if not path.is_file():
        raise ValueError('Expected a database file')
    db = sqlite3.connect(path.as_uri() + '?mode=ro', uri=True)
    try:
        db.executescript('PRAGMA query_only=ON; PRAGMA trusted_schema=OFF; BEGIN;')
        return audit(db, relation(db.execute('PRAGMA user_version').fetchone()[0]))
    finally:
        db.close()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('database', type=Path, help='Private consistent SQLite backup, not live site')
    args = parser.parse_args()
    try:
        result = read_copy(args.database)
    except (OSError, sqlite3.Error, ValueError, subprocess.SubprocessError):
        # Never disclose raw database values or private paths on failure.
        result = {'status': 'BLOCKED', 'error': 'Unable to verify schema-40/41/42 inventory'}
    print(json.dumps(result, indent=2, sort_keys=True))
    return 0 if result['status'] == 'BASELINE_OK' else 1


if __name__ == '__main__':
    raise SystemExit(main())
