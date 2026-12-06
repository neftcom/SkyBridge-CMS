-- Private research checkpoints; source text remains in the core material store.
CREATE TABLE mod_text_library__studies (
 id INTEGER PRIMARY KEY,
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 block_id INTEGER NOT NULL REFERENCES core_page_blocks(id) ON DELETE CASCADE,
 block_revision INTEGER NOT NULL CHECK(block_revision>0),
 collection TEXT NOT NULL,
 work_id INTEGER NOT NULL CHECK(work_id>=0),
 origin TEXT NOT NULL,
 locale TEXT NOT NULL,
 question TEXT NOT NULL CHECK(length(question)>0 AND length(CAST(question AS BLOB))<=8192),
 start_key TEXT NOT NULL CHECK(length(start_key)=32 AND start_key NOT GLOB '*[^0-9a-f]*'),
 provider_stamp TEXT NOT NULL CHECK(length(provider_stamp)=64 AND provider_stamp NOT GLOB '*[^0-9a-f]*'),
 prompt_revision TEXT NOT NULL CHECK(length(prompt_revision)=64 AND prompt_revision NOT GLOB '*[^0-9a-f]*'),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 finished INTEGER NOT NULL DEFAULT 0 CHECK(finished IN (0,1)),
 last_read_json TEXT CHECK(last_read_json IS NULL OR (json_valid(last_read_json) AND json_type(last_read_json)='object')),
 last_read_sha256 TEXT CHECK(last_read_sha256 IS NULL OR (length(last_read_sha256)=64 AND last_read_sha256 NOT GLOB '*[^0-9a-f]*')),
 attempt_key TEXT CHECK(attempt_key IS NULL OR (length(attempt_key)=32 AND attempt_key NOT GLOB '*[^0-9a-f]*')),
 created_at INTEGER NOT NULL CHECK(created_at>0),
 updated_at INTEGER NOT NULL CHECK(updated_at>=created_at),
 CHECK((last_read_json IS NULL)=(last_read_sha256 IS NULL)),
 UNIQUE(account_id,start_key)
) STRICT;
CREATE INDEX mod_text_library__study_owner ON mod_text_library__studies(account_id,block_id,id);
CREATE INDEX mod_text_library__study_block ON mod_text_library__studies(block_id);
CREATE TABLE mod_text_library__findings (
 id INTEGER PRIMARY KEY,
 study_id INTEGER NOT NULL REFERENCES mod_text_library__studies(id) ON DELETE CASCADE,
 section_id INTEGER NOT NULL REFERENCES mod_text_library__sections(id) ON DELETE CASCADE,
 source_token TEXT NOT NULL CHECK(length(source_token)=64 AND source_token NOT GLOB '*[^0-9a-f]*'),
 text_page INTEGER NOT NULL CHECK(text_page>0),
 quote_start INTEGER NOT NULL CHECK(quote_start>=0),
 quote_end INTEGER NOT NULL CHECK(quote_end>quote_start),
 evidence TEXT NOT NULL CHECK(length(evidence)>0 AND length(evidence)<=400),
 observation TEXT NOT NULL CHECK(length(observation)>0 AND length(CAST(observation AS BLOB))<=6000),
 created_at INTEGER NOT NULL CHECK(created_at>0),
 UNIQUE(study_id,section_id,source_token,quote_start,quote_end)
) STRICT;
CREATE INDEX mod_text_library__finding_section ON mod_text_library__findings(section_id);
