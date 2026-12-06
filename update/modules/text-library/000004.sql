-- Separate source permission for external model processing; default deny.
CREATE TABLE mod_text_library__ai_grants (
 edition_id INTEGER PRIMARY KEY REFERENCES mod_text_library__editions(id) ON DELETE CASCADE,
 edition_revision INTEGER NOT NULL CHECK(edition_revision>0),
 generation TEXT NOT NULL CHECK(length(generation)=32 AND generation NOT GLOB '*[^0-9a-f]*'),
 reviewed_at INTEGER NOT NULL CHECK(reviewed_at>0)
) STRICT;
-- Private request and result. The common external journal owns execution phase.
CREATE TABLE mod_text_library__ai_requests (
 id INTEGER PRIMARY KEY,
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 block_id INTEGER NOT NULL REFERENCES core_page_blocks(id) ON DELETE CASCADE,
 section_id INTEGER NOT NULL REFERENCES mod_text_library__sections(id) ON DELETE CASCADE,
 request_key TEXT NOT NULL CHECK(length(request_key)=32 AND request_key NOT GLOB '*[^0-9a-f]*'),
 context_sha256 TEXT NOT NULL CHECK(length(context_sha256)=64 AND context_sha256 NOT GLOB '*[^0-9a-f]*'),
 selection_json TEXT NOT NULL CHECK(json_valid(selection_json) AND json_type(selection_json)='array'),
 text_page INTEGER NOT NULL CHECK(text_page>0),
 comparison_page INTEGER NOT NULL CHECK(comparison_page>0),
 question TEXT NOT NULL CHECK(length(question)>0 AND length(CAST(question AS BLOB))<=8192),
 result_json TEXT CHECK(result_json IS NULL OR (json_valid(result_json) AND json_type(result_json)='object')),
 created_at INTEGER NOT NULL CHECK(created_at>0),
 UNIQUE(account_id,request_key)
) STRICT;
CREATE INDEX mod_text_library__ai_request_block ON mod_text_library__ai_requests(block_id);
CREATE INDEX mod_text_library__ai_request_section ON mod_text_library__ai_requests(section_id);
