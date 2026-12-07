#!/usr/bin/env python3
"""Inventory actual source locations requiring a database dialect review.

A lexical inventory is not a proof of SQL compatibility. Count occurrences
and paths, not users' SQL, secrets, or production data. No database is opened.
"""
import argparse
import json
import re
from pathlib import Path

PATTERNS = {
    'pdo-construction': r'\bnew\s+PDO\s*\(',
    'adapter-selection': r'\bcms_database_(?:adapter|site_adapter)\s*\(|\bCmsDatabaseConnections\s*::\s*(?:adapter|remember)\s*\(',
    'sqlite3-construction': r'\bnew\s+SQLite3\s*\(|\bsqlite3\.connect\s*\(',
    'connection-and-file': r'PDO::SQLITE_|sqlite:|site\.sqlite3|\.sqlite3\b',
    'pragma': r'\bPRAGMA\b',
    'catalogue': r'\bsqlite_(?:schema|master|temp_schema|sequence)\b',
    'schema-types': r'\b(?:STRICT|AUTOINCREMENT|WITHOUT\s+ROWID)\b',
    'triggers': r'\b(?:CREATE\s+TRIGGER|RAISE\s*\()',
    'json-functions': r'\bjson_(?:valid|type|extract|each|tree|set|remove|group_array|group_object|object|array|patch)\s*\(',
    'glob-and-collation': r'\bGLOB\b|\bCOLLATE\s+NOCASE\b',
    'date-and-text-functions': r'\b(?:unixepoch|strftime|julianday|group_concat|instr|printf|typeof|ifnull)\s*\(',
    'sqlite-conflicts': r'\b(?:INSERT|UPDATE)\s+OR\s+(?:IGNORE|REPLACE|ABORT|FAIL|ROLLBACK)\b',
    'identity': r'\b(?:rowid|last_insert_rowid|lastInsertId)\b',
    'locking-and-reservation': r'\bBEGIN\s+(?:IMMEDIATE|EXCLUSIVE)\b|\b(?:busy_timeout|cms_store_reserve_inside|cms_database_reserve_writer|reserveWriter|reserveScope)\b',
    'direct-zero-row-reservation': r'\bUPDATE\s+(?:core_records|core_pages|core_page_blocks|core_content_entries|core_scheduled_operations|\$table)\s+SET\s+revision\s*=\s*revision\s+WHERE\s+0\b',
    'backup-and-attach': r'\b(?:VACUUM|ATTACH\s+DATABASE|DETACH\s+DATABASE|wal_checkpoint)\b',
    'temporary-objects': r'\b(?:CREATE\s+TEMP(?:ORARY)?|DROP\s+TABLE\s+IF\s+EXISTS\s+temp\.)\b',
    'transaction-boundary': r'\b(?:beginTransaction|commit|rollBack|cms_transaction)\s*\(',
    'statement-boundary': r'\b(?:cms_query|prepare|query|exec)\s*\(',
    'write-statement': r'\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE\s+(?:OR\s+\w+\s+)?[\w.$]+\s+SET|DELETE\s+FROM)\b',
    'core-writer-call': r'\b(?:cms_insert_id|cms_insert_batches|cms_store_(?:write(?:_inside)?|mutate_module|reserve_inside)|cms_core_event_append|cms_core_public_catalog_changed|cms_database_reserve_writer|cms_private_connection_write_inside|cms_external_receipt_inside|cms_content_import_draft|cms_scheduler_reserve_inside)\s*\(',
}
CONSTRUCTORS = {'system/database/sqlite.php','system/database/postgresql.php','install/folder.php'}
ROOTS = ('system', 'modules', 'templates', 'vid', 'install')
SUFFIXES = {'.php', '.dat', '.sql', '.py'}

def inventory(root):
    paths = list(root.glob('*.php'))
    for folder in ROOTS:
        paths.extend(p for p in (root/folder).rglob('*') if p.is_file() and p.suffix in SUFFIXES)
    result = {key: {} for key in PATTERNS}
    for path in sorted(set(paths)):
        rel = path.relative_to(root).as_posix()
        try:
            raw = path.read_text(encoding='utf-8')
        except UnicodeDecodeError:
            continue
        for key, pattern in PATTERNS.items():
            n = len(re.findall(pattern, raw, flags=re.I))
            if n:
                result[key][rel] = n
    return {'scanned_files': len(set(paths)), 'categories': {
        key: {'occurrences': sum(items.values()), 'files': len(items), 'paths': items}
        for key, items in result.items()
    }}

def owner(path):
    parts = path.split('/')
    if len(parts) >= 3 and parts[0] == 'modules':
        return parts[1]
    if len(parts) >= 5 and parts[0] == 'templates' and parts[2] == 'modules':
        return parts[3]
    return None

def module_inventory(root, categories, summary=False):
    """Include every declared module, even with no owned SQL schema.

    Calls to shared core writers and lexical SQL are clues, not a proof of
    runtime writes or readiness. Core-dependent modules need qualification too.
    """
    modules = {}
    for path in sorted((root/'modules').glob('*/module.json')):
        manifest = json.loads(path.read_text(encoding='utf-8'))
        key = path.parent.name
        storage = manifest.get('storage')
        if storage not in ('none', 'records', 'sql'):
            raise ValueError('Unknown module storage: '+key)
        if storage == 'sql' and not (path.parent/'schema.sql').is_file():
            raise ValueError('Missing module base schema: '+key)
        modules[key] = {
            'storage': storage,
            'schema_version': manifest.get('schema_version'),
            'qualification': 'not-established-by-lexical-audit',
            'required_review': (
                'owned SQL schema, reads, writes and shared services' if storage == 'sql'
                else 'generated record schema, shared writers and queries' if storage == 'records'
                else 'shared core service reads/writes and activation'),
            'categories': {},
        }
    for category, data in categories.items():
        by_owner = {}
        for path, count in data['paths'].items():
            key = owner(path)
            if key in modules:
                by_owner.setdefault(key, {})[path] = count
        for key, paths in by_owner.items():
            value = {'occurrences': sum(paths.values()), 'files': len(paths)}
            if not summary:
                value['paths'] = paths
            modules[key]['categories'][category] = value
    return modules

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('root', nargs='?', default=str(Path(__file__).resolve().parents[2]))
    parser.add_argument('--check', action='store_true', help='refuse unreviewed PDO construction and direct writer reservation sites')
    parser.add_argument('--summary', action='store_true', help='omit path-level details')
    args = parser.parse_args()
    root = Path(args.root).resolve()
    report = inventory(root)
    report['modules'] = module_inventory(root, report['categories'], args.summary)
    found = set(report['categories']['pdo-construction']['paths'])
    report['unreviewed_pdo_constructors'] = sorted(found - CONSTRUCTORS)
    report['application_adapter_selection'] = sorted(p for p in report['categories']['adapter-selection']['paths'] if p.startswith(('modules/','templates/','vid/')))
    report['unreviewed_writer_reservations'] = sorted(set(report['categories']['direct-zero-row-reservation']['paths']) - {'system/database/sqlite.php'})
    if args.summary:
        for category in report['categories'].values():
            category.pop('paths')
    print(json.dumps(report, indent=2, ensure_ascii=False))
    if args.check and (report['unreviewed_pdo_constructors'] or report['application_adapter_selection'] or report['unreviewed_writer_reservations']):
        raise SystemExit(1)

if __name__ == '__main__':
    main()
