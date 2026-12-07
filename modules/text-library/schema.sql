-- Bibliographic relations only. Text and file bytes belong to the core.
CREATE TABLE mod_text_library__works (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 entry_id TEXT UNIQUE REFERENCES core_content_entries(entry_id) ON DELETE SET NULL,
 entry_revision INTEGER NOT NULL CHECK(entry_revision>0),
 kind TEXT NOT NULL CHECK(kind IN ('book','manuscript','article','multivolume','periodical','audio','dictionary','document')),
 collection TEXT NOT NULL DEFAULT '',
 author TEXT NOT NULL DEFAULT '',
 identifiers TEXT NOT NULL DEFAULT '',
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0)
) STRICT;
CREATE INDEX mod_text_library__work_order ON mod_text_library__works(collection,kind,id);
CREATE TABLE mod_text_library__editions (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 work_id INTEGER NOT NULL REFERENCES mod_text_library__works(id) ON DELETE RESTRICT,
 supersedes INTEGER,
 title TEXT NOT NULL CHECK(length(title)>0),
 language TEXT NOT NULL,
 kind TEXT NOT NULL CHECK(kind IN ('original','witness','facsimile','transcription','transliteration','translation','commentary','edition')),
 contributor TEXT NOT NULL DEFAULT '',
 bibliography TEXT NOT NULL,
 date_note TEXT NOT NULL DEFAULT '',
 source_url TEXT NOT NULL DEFAULT '',
 license TEXT NOT NULL DEFAULT '',
 attribution TEXT NOT NULL DEFAULT '',
 evidence TEXT NOT NULL DEFAULT '',
 state TEXT NOT NULL DEFAULT 'draft' CHECK(state IN ('draft','published','withdrawn')),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 reviewed_at INTEGER,
 UNIQUE(work_id,id),
 FOREIGN KEY(work_id,supersedes) REFERENCES mod_text_library__editions(work_id,id) ON DELETE RESTRICT,
 CHECK(supersedes IS NULL OR supersedes<>id),
 CHECK((state='draft' AND reviewed_at IS NULL) OR (state<>'draft' AND reviewed_at IS NOT NULL AND license<>'' AND attribution<>'' AND evidence<>''))
) STRICT;
CREATE INDEX mod_text_library__edition_work ON mod_text_library__editions(work_id,state,id);
CREATE TABLE mod_text_library__sections (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 edition_id INTEGER NOT NULL REFERENCES mod_text_library__editions(id) ON DELETE RESTRICT,
 parent_id INTEGER,
 position INTEGER NOT NULL CHECK(position>0),
 reference TEXT NOT NULL CHECK(length(reference)>0),
 label TEXT NOT NULL CHECK(length(label)>0),
 entry_id TEXT REFERENCES core_content_entries(entry_id) ON DELETE SET NULL,
 entry_revision INTEGER,
 files_json TEXT NOT NULL DEFAULT '[]' CHECK(json_valid(files_json) AND json_type(files_json)='array'),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 UNIQUE(edition_id,id), UNIQUE(edition_id,reference),
 FOREIGN KEY(edition_id,parent_id) REFERENCES mod_text_library__sections(edition_id,id) ON DELETE RESTRICT,
 CHECK(parent_id IS NULL OR parent_id<>id),
 CHECK(entry_revision IS NULL OR entry_revision>0),
 CHECK(entry_id IS NULL OR entry_revision IS NOT NULL)
) STRICT;
CREATE UNIQUE INDEX mod_text_library__section_order ON mod_text_library__sections(edition_id,coalesce(parent_id,0),position);
CREATE INDEX mod_text_library__section_source ON mod_text_library__sections(entry_id);
CREATE TABLE mod_text_library__alignments (
 left_id INTEGER NOT NULL REFERENCES mod_text_library__sections(id) ON DELETE RESTRICT,
 right_id INTEGER NOT NULL REFERENCES mod_text_library__sections(id) ON DELETE RESTRICT,
 relation TEXT NOT NULL CHECK(relation IN ('exact','partial','uncertain')),
 left_revision INTEGER NOT NULL CHECK(left_revision>0),
 right_revision INTEGER NOT NULL CHECK(right_revision>0),
 PRIMARY KEY(left_id,right_id), CHECK(left_id<right_id)
) STRICT, WITHOUT ROWID;
CREATE INDEX mod_text_library__alignment_right ON mod_text_library__alignments(right_id,left_id);
-- Rebuildable search projection; no authoritative material bodies.
CREATE TABLE mod_text_library__search_postings (
 gram TEXT NOT NULL,
 section_id INTEGER NOT NULL REFERENCES mod_text_library__sections(id) ON DELETE CASCADE,
 PRIMARY KEY(gram,section_id)
) STRICT, WITHOUT ROWID;
CREATE INDEX mod_text_library__search_section ON mod_text_library__search_postings(section_id);
CREATE TABLE mod_text_library__search_ready (
 edition_id INTEGER PRIMARY KEY REFERENCES mod_text_library__editions(id) ON DELETE CASCADE
) STRICT;
-- A private note is bound to the exact section and edition revisions.
CREATE TABLE mod_text_library__notes (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 section_id INTEGER NOT NULL REFERENCES mod_text_library__sections(id) ON DELETE CASCADE,
 section_revision INTEGER NOT NULL CHECK(section_revision>0),
 edition_revision INTEGER NOT NULL CHECK(edition_revision>0),
 entry_revision INTEGER NOT NULL CHECK(entry_revision>=0),
 body TEXT NOT NULL CHECK(length(body)>0 AND length(CAST(body AS BLOB))<=16384),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 created_at INTEGER NOT NULL CHECK(created_at>0),
 updated_at INTEGER NOT NULL CHECK(updated_at>=created_at),
 UNIQUE(account_id,section_id,section_revision,edition_revision,entry_revision)
) STRICT;
CREATE INDEX mod_text_library__note_section ON mod_text_library__notes(section_id);
-- Separate source permission for external model processing; default deny.
CREATE TABLE mod_text_library__ai_grants (
 edition_id INTEGER PRIMARY KEY REFERENCES mod_text_library__editions(id) ON DELETE CASCADE,
 edition_revision INTEGER NOT NULL CHECK(edition_revision>0),
 generation TEXT NOT NULL CHECK(length(generation)=32 AND generation NOT GLOB '*[^0-9a-f]*'),
 reviewed_at INTEGER NOT NULL CHECK(reviewed_at>0)
) STRICT;
-- Private request and result. The common external journal owns execution phase.
CREATE TABLE mod_text_library__ai_requests (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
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
-- Private research checkpoints; source text remains in the core material store.
CREATE TABLE mod_text_library__studies (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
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
 id INTEGER PRIMARY KEY AUTOINCREMENT,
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
