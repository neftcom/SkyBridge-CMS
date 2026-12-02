-- SQL-OPT-06: root ordering, ordered replies and current public file candidates.
-- Keep the full media path index for private claims/usage and FK checks.
DROP INDEX core_content_entries_public;
CREATE INDEX core_content_entries_public ON core_content_entries(type_key,state,publish_at DESC,created_at DESC,entry_id) WHERE thread_id IS NULL;
CREATE INDEX core_content_reply_order ON core_content_entries(thread_id,reply_no DESC) WHERE thread_id IS NOT NULL;
CREATE INDEX core_media_public_path ON core_media_references(path,module_id,scope_key,record_key) WHERE public=1;
-- The module prefix is already covered by core_page_blocks_scope.
DROP INDEX core_page_blocks_module;
-- Moderation includes replies; keep a type/state index outside the root-only path.
CREATE INDEX core_content_entries_moderation_type ON core_content_entries(type_key,state);
