#!/usr/bin/env python3
"""Keep page, placement and material writes in the trusted core services."""
from pathlib import Path
import re
root = Path(__file__).resolve().parents[1]
creators = {'core_pages': 'system/core/page-write.php',
            'core_page_blocks': 'system/core/placement-write.php',
            'core_content_entries': 'system/core/content.php'}
writes = re.compile(r'\b(INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+(core_pages|core_page_blocks|core_content_entries)\b', re.I)
file_writes = re.compile(r'\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+(core_workspace_(?:nodes|versions)|core_file_payloads|core_file_payload_chunks)\b', re.I)
file_internal = re.compile(r'\bcms_file_record_\w+\s*\(')
file_tables = set()
media_writes = re.compile(r'\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+(core_media_(?:claims|references))\b', re.I)
media_internal = re.compile(r'\bcms_media_(?:owners?_replace_inside|content_purge_inside|copy_claims_inside|catalog_changed)\s*\(')
media_tables = set()
# ACL relations are a closed typed writer. The writer builds SQL from its
# allowlist; no other runtime consumer may directly mutate these relations.
acl_tables = {'core_role_permissions','core_group_roles','core_account_groups','core_account_roles',
              'core_account_individual_permissions','core_project_role_permissions','core_project_member_roles',
              'core_content_account_roles','core_content_group_roles','core_placement_account_roles','core_placement_group_roles'}
role_writes = re.compile(r'\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+core_(?:roles|project_roles|content_roles|placement_roles|scoped_roles|named_roles)\b', re.I)
group_writes = re.compile(r'\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+core_(?:group_records|group_memberships|groups|account_groups|project_groups|project_members)\b', re.I)
document_writes = re.compile(r'\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+core_content_documents\b', re.I)
translation_writes = re.compile(r'\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+core_content_translations\b', re.I)
translation_internal = re.compile(r'\bcms_translation_record_\w+\s*\(')
session_deletes = re.compile(r'\bDELETE\s+FROM\s+core_user_sessions\b', re.I)
chat_writes = re.compile(r'\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+mod_ai_chat__(?:messages|guest_messages|jobs)\b', re.I)
chat_member_writes = re.compile(r'\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+mod_ai_chat__members\b', re.I)
acl_writes = re.compile(r'\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+(' + '|'.join(sorted(acl_tables | {'core_workspace_grants','core_scoped_role_assignments','core_named_role_permissions','core_named_role_assignments'})) + r')\b', re.I)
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
    assert 'cms_store_paths(' not in raw, ('Retired per-record inventory', rel)
    assert 'core_workspace_chunks' not in raw, ('Retired per-version bytes', rel)
    assert 'core_page_translations' not in raw, ('Retired translation table', rel)
    for match in document_writes.finditer(raw):
        assert rel == 'system/core/revision-records.php', ('Parallel current document writer', rel, match.group())
    for match in translation_writes.finditer(raw):
        assert rel == 'system/core/translation-records.php', ('Parallel translation writer', rel, match.group())
    for match in session_deletes.finditer(raw):
        assert rel == 'system/core/session-store.php', ('Parallel session revocation', rel, match.group())
    for match in chat_writes.finditer(raw):
        assert rel == 'modules/ai-chat/message-store.php', ('Parallel chat message/job writer', rel, match.group())
    for match in chat_member_writes.finditer(raw):
        assert rel == 'system/core/membership.php', ('Parallel retained membership writer', rel, match.group())
    for match in group_writes.finditer(raw):
        assert rel == 'system/core/membership.php', ('Parallel group or membership writer', rel, match.group())
    for match in role_writes.finditer(raw):
        assert rel == 'system/core/access-relations.php', ('Parallel role catalog writer', rel, match.group())
    for match in acl_writes.finditer(raw):
        assert rel == 'system/core/access-relations.php', ('Parallel ACL relation writer', rel, match.group())
    if rel.startswith('modules/'):
        assert not re.search(r'\bcms_access_(?:named_role_(?:save|delete)|scoped_role_save)_inside\s*\(',raw), ('Internal role writer bypass', rel)
        assert not re.search(r'\b(?:cms_inventory_\w+|cms_store_render_record|sps_usage_references_snapshot)\s*\(', raw), ('Internal inventory bypass', rel)
        assert not re.search(r'\bcms_document_write_inside\s*\(',raw), ('Internal document store bypass', rel)
        assert not translation_internal.search(raw), ('Internal translation store bypass', rel)
        assert not internal.search(raw), ('Internal writer bypass', rel)
        assert not file_internal.search(raw), ('Internal file store bypass', rel)
        assert not media_internal.search(raw), ('Internal media reference writer bypass', rel)
    if re.search(r'\bcms_file_stream_send\s*\(',raw):
        assert rel in {'system/storage/file-stream.php','system/storage/file-transport.php'}, ('Parallel HTTP byte delivery', rel)
    if rel in {'system/core/files.php','system/core/workspace-http.php','system/media-upload.php','system/media-resume.php'}:
        assert 'is_uploaded_file(' not in raw, ('Parallel upload validation', rel)
    assert 'cms_structure_check_block_dependencies' not in raw, rel
assert seen == set(creators)
assert file_tables == {'core_workspace_nodes','core_workspace_versions','core_file_payloads','core_file_payload_chunks'}
assert media_tables == {'core_media_claims','core_media_references'}
acl_spec = (root/'system/core/access-relations.php').read_text(encoding='utf-8')
assert set(re.findall(r"=>\['(core_[a-z_]+)'", acl_spec.split("function cms_access_relation_keys",1)[0].split("function cms_access_named_relation",1)[0])) == acl_tables, 'ACL relation allowlist changed' 
for name in ('revision-records.php','placement-write.php','page-write.php','translation-records.php'):
    assert (root/'system/core'/name).is_file()
print(f'PASS: {len(seen)} creation boundaries, one closed revision executor, one file record writer for {len(file_tables)} tables, one media reference writer for {len(media_tables)} tables, closed ACL writer for {len(acl_tables)} named relations and resource grants, no direct runtime row updates or deletions ({len(paths)} files scanned).')
