#!/usr/bin/env python3
"""The editor's snapshots and draft CAS have one internal persistence service."""
from pathlib import Path
import re
root = Path(__file__).resolve().parents[1]
stores = {'system/core/history-store.php', 'system/core/history-draft-backup.php'}
assert "require_once __DIR__.'/history-draft-backup.php';" in (root/'system/core/history-store.php').read_text()
paths = list(root.glob('*.php'))
for folder in ('system','modules','vid','templates','install'):
    paths.extend(p for p in (root/folder).rglob('*') if p.is_file() and p.suffix in ('.php','.dat'))
writers = {'cms_history_append_inside': {'system/core/document-finalization.php','system/editor-drafts.php'},
           'cms_history_draft_change_inside': {'system/editor-drafts.php'},
           'cms_history_draft_reserve_inside': {'system/editor-drafts.php'}}
found = {name: set() for name in writers}
for path in paths:
    rel = path.relative_to(root).as_posix();raw = path.read_text(encoding='utf-8')
    assert 'core_content_history' not in raw or rel in stores, ('Retired history store',rel)
    if rel not in stores:
        assert not re.search(r'\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+core_history_snapshots\b',raw,re.I),rel
        assert not re.search(r"\bINSERT\s+(?:OR\s+\w+\s+)?INTO\s+core_records\s*\([^)]*\)\s*VALUES\s*\(\s*'(?:history|drafts)'",raw,re.I),rel
        assert not re.search(r"\b(?:UPDATE\s+core_records|DELETE\s+FROM\s+core_records)\b[^;]*?\bspace\s*=\s*'(?:history|drafts)'",raw,re.I),rel
        for name, allowed in writers.items():
            if re.search(r'\b'+name+r'\s*\(',raw):
                assert rel in allowed,(name,rel)
                found[name].add(rel)
    if rel.startswith('modules/'):
        assert not re.search(r'\bcms_history_\w+\s*\(|\bcore_history_snapshots\b',raw),rel
    assert 'sps_editor_template_history_snapshot' not in raw,rel
assert found==writers,found
raw=(root/'system/core/module-store-write.php').read_text(encoding='utf-8')
assert raw.count("if (in_array($a['space'],['history','drafts'],true)) throw new LogicException('Use the history and draft writer.');")==2
print(f'PASS: shared snapshot append, draft CAS and protected record namespaces ({len(paths)} runtime files scanned).')
