#!/usr/bin/env python3
"""Keep page, placement and material writes in the trusted core services."""
from pathlib import Path
import re
root = Path(__file__).resolve().parents[1]
creators = {'core_pages': 'system/core/page-write.php',
            'core_page_blocks': 'system/core/placement-write.php',
            'core_content_entries': 'system/core/content.php'}
writes = re.compile(r'\b(INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+(core_pages|core_page_blocks|core_content_entries)\b', re.I)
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
    if rel.startswith('modules/'):
        assert not internal.search(raw), ('Internal writer bypass', rel)
    assert 'cms_structure_check_block_dependencies' not in raw, rel
assert seen == set(creators)
for name in ('revision-records.php','placement-write.php','page-write.php'):
    assert (root/'system/core'/name).is_file()
print(f'PASS: {len(seen)} creation boundaries, one closed revision executor, no direct runtime row updates or deletions ({len(paths)} files scanned).')
