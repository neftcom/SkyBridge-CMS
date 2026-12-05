#!/usr/bin/env python3
"""Keep page, placement and material writes in the trusted core services."""
from pathlib import Path
import re
root = Path(__file__).resolve().parents[1]
creators = {'core_pages': 'system/core/page-write.php',
            'core_page_blocks': 'system/core/placement-write.php',
            'core_content_entries': 'system/core/content.php'}
writes = re.compile(r'\b(INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+(core_pages|core_page_blocks|core_content_entries)\b', re.I)
file_writes = re.compile(r'\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+(core_workspace_(?:nodes|versions|chunks))\b', re.I)
file_internal = re.compile(r'\bcms_file_record_\w+\s*\(')
file_tables = set()
media_writes = re.compile(r'\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+(core_media_(?:claims|references))\b', re.I)
media_internal = re.compile(r'\bcms_media_(?:owners?_replace_inside|content_purge_inside|copy_claims_inside|catalog_changed)\s*\(')
media_tables = set()
internal = re.compile(r'\b(?:cms_revision_record_\w+|cms_placement_(?:store|delete|prepare_removal)_inside)\s*\(')
paths = list(root.glob('*.php'))
for folder in ('system','modules','vid','templates','install'):
    paths.extend(p for p in (root/folder).rglob('*') if p.is_file() and p.suffix in ('.php','.dat'))
seen = set()
for path in paths:
    rel = path.relative_to(root).as_posix()
    raw = path.read_text(encoding='utf-8')
    for match in writes.finditer(raw):
        verb, table = match.groups();table = table.lower()
        assert verb.upper() == 'INSERT INTO' and rel == creators[table], (rel, match.group())
        assert table not in seen, ('Duplicated creation writer', table)
        seen.add(table)
    for match in file_writes.finditer(raw):
        assert rel == 'system/core/file-records.php', ('Parallel file writer', rel, match.group())
        file_tables.add(match[1].lower())
    for match in media_writes.finditer(raw):
        assert rel == 'system/core/media-references.php', ('Parallel media reference writer', rel, match.group())
        media_tables.add(match[1].lower())
    if rel.startswith('modules/'):
        assert not internal.search(raw), ('Internal writer bypass', rel)
        assert not file_internal.search(raw), ('Internal file store bypass', rel)
        assert not media_internal.search(raw), ('Internal media reference writer bypass', rel)
    assert 'cms_structure_check_block_dependencies' not in raw, rel
assert seen == set(creators)
assert file_tables == {'core_workspace_nodes','core_workspace_versions','core_workspace_chunks'}
assert media_tables == {'core_media_claims','core_media_references'}
for name in ('revision-records.php','placement-write.php','page-write.php'):
    assert (root/'system/core'/name).is_file()
print(f'PASS: {len(seen)} creation boundaries, one closed revision executor, one file record writer for {len(file_tables)} tables, one media reference writer for {len(media_tables)} tables, no direct runtime row updates or deletions ({len(paths)} files scanned).')
