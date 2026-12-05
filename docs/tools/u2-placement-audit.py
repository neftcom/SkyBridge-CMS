#!/usr/bin/env python3
"""Read-only U2.2 baseline inventory; run against a consistent current 0.2a copy."""
import argparse
import hashlib
import json
import re
from pathlib import Path
import sqlite3
import subprocess

ROOT = Path(__file__).resolve().parents[2]
SCHEMA = int(re.search(r'const CMS_DB_SCHEMA=(\d+);',(ROOT/'system/core/db.php').read_text())[1])
# Material, placement and ACL receipts are separate so a migration can compare
# unchanged material rows independently of the deliberately changed policies.
MATERIAL = ('core_content_types', 'core_content_fields', 'core_content_parameters',
            'core_content_entries', 'core_content_documents', 'core_content_values', 'core_content_value_translations',
            'core_content_links', 'core_content_choice_options', 'core_content_choice_values',
            'core_content_sets', 'core_content_members', 'core_history_snapshots', 'core_content_translations',
            'core_content_reply_counter', 'core_content_pages')
PLACEMENT = ('core_site_sections', 'core_page_blocks', 'core_pages', 'core_site_hosts')
ACL = ('core_content_role_templates', 'core_content_access', 'core_scoped_roles',
       'core_scoped_role_assignments', 'core_account_individual',
       'core_account_individual_scopes', 'core_group_memberships', 'core_group_records',
       'core_named_roles', 'core_named_role_permissions', 'core_named_role_assignments')


def relation(schema=SCHEMA):
    if schema != SCHEMA:
        raise ValueError('Unsupported placement inventory schema')
    return subprocess.check_output(['php', '-r',
        'require $argv[1]; echo cms_site_section_instance_relation_sql();',
        str(ROOT / 'system/core/site-section-routes.php')], text=True)


def receipt(db, table, where="1"):
    # Table names come only from the fixed lists above. Sort by primary key
    # (including compound keys), not rowid or locale-dependent display names.
    columns = db.execute(f'PRAGMA table_info({table})').fetchall()
    pk = sorted((r[5], r[1]) for r in columns if r[5])
    if not pk:
        raise ValueError('Missing primary key: ' + table)
    order = ','.join('"' + name.replace('"', '""') + '" COLLATE BINARY' for _, name in pk)
    digest = hashlib.sha256()
    count = 0
    for row in db.execute(f'SELECT * FROM {table} WHERE {where} ORDER BY {order}'):
        digest.update((json.dumps(row, ensure_ascii=True, separators=(',', ':')) + '\n').encode())
        count += 1
    return {'rows': count, 'sha256': digest.hexdigest()}


def page_sources(db):
    # U3 inventory by ownership, never by title, slug or guessed profile.
    # This is not a conversion or proof of rendering equivalence.
    sql = """SELECT count(*) AS total,
        count(*) FILTER(WHERE cp.page_uid IS NOT NULL AND s.page_uid IS NULL) AS material_bound,
        count(*) FILTER(WHERE cp.page_uid IS NULL AND s.page_uid IS NOT NULL) AS managed,
        count(*) FILTER(WHERE cp.page_uid IS NULL AND s.page_uid IS NULL AND p.module='no/module') AS ordinary_unbound,
        count(*) FILTER(WHERE cp.page_uid IS NULL AND s.page_uid IS NULL AND p.module<>'no/module') AS module_pages,
        count(*) FILTER(WHERE cp.page_uid IS NOT NULL AND s.page_uid IS NOT NULL) AS ambiguous
        FROM core_pages p LEFT JOIN core_content_pages cp ON cp.page_uid=p.uid
        LEFT JOIN core_site_sections s ON s.page_uid=p.uid"""
    cursor = db.execute(sql)
    result = dict(zip((column[0] for column in cursor.description), cursor.fetchone()))
    if result['total'] != sum(value for key, value in result.items() if key != 'total'):
        raise ValueError('Page classification inconsistent')
    return result


def audit(db, instance_sql):
    schema = db.execute('PRAGMA user_version').fetchone()[0]
    if schema != SCHEMA:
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
    pages = page_sources(db)
    blockers['ambiguous_page_ownership'] = pages['ambiguous']
    primary, secondary = db.execute(f"SELECT count(*) FILTER(WHERE block_id=primary_id), count(*) FILTER(WHERE block_id<>primary_id) FROM ({instance_sql})").fetchone()
    total = db.execute("SELECT count(*) FROM core_page_blocks WHERE module_id='@content'").fetchone()[0]
    membership = hashlib.sha256()
    for row in db.execute(f'SELECT block_id,page_uid FROM ({instance_sql}) ORDER BY block_id'):
        membership.update((json.dumps(row, separators=(',', ':')) + '\n').encode())
    if schema >= 41:
        blockers['unresolved_membership'] = db.execute(f'SELECT count(*) FROM core_site_instances i WHERE NOT EXISTS(SELECT 1 FROM ({instance_sql}) r WHERE r.block_id=i.block_id AND r.page_uid=i.page_uid)').fetchone()[0]
    local_acl = ('core_placement_access','core_scoped_roles','core_scoped_role_assignments')
    if local_acl:
        blockers['invalid_placement_policy'] = db.execute("SELECT count(*) FROM core_placement_access a WHERE NOT EXISTS(SELECT 1 FROM core_page_blocks b WHERE b.id=a.block_id AND b.module_id='@content') OR NOT EXISTS(SELECT 1 FROM core_placement_roles r WHERE r.block_id=a.block_id AND r.role_key=a.default_role)").fetchone()[0]
    return {'schema': schema, 'membership_sha256': membership.hexdigest(), 'sqlite': sqlite3.sqlite_version,
            'status': 'BLOCKED' if any(blockers.values()) else 'BASELINE_OK',
            'blockers': blockers, 'page_sources': pages, 'placements': {'primary': primary, 'secondary': secondary,
            'other_content_blocks': total-primary-secondary},
            'receipts': {group: {name: receipt(db, name, receipt_scope(group, name)) for name in tables}
                         for group, tables in [('material', MATERIAL), ('placement', PLACEMENT),
                            ('page_context', ('core_content_documents', 'core_content_translations', 'core_navigation_groups', 'core_navigation_links')),
                            ('acl', ACL), ('placement_acl', local_acl)]}}


def receipt_scope(group, table):
    # Hash physical sources only. A shared table is split by its typed owner,
    # not by a projection without a declared primary key.
    if table == 'core_history_snapshots':
        return "kind='material'"
    if table in ('core_content_documents', 'core_content_translations'):
        return 'entry_id IS NOT NULL' if group == 'material' else 'page_uid IS NOT NULL'
    if table in ('core_scoped_roles', 'core_scoped_role_assignments'):
        return "scope_kind='type'" if group == 'acl' else "scope_kind='placement'"
    return '1'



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
        result = {'status': 'BLOCKED', 'error': 'Unable to verify current 0.2a inventory'}
    print(json.dumps(result, indent=2, sort_keys=True))
    return 0 if result['status'] == 'BASELINE_OK' else 1


if __name__ == '__main__':
    raise SystemExit(main())
