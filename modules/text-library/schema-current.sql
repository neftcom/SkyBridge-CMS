-- Bibliographic relations only. Text and file bytes belong to the core.
CREATE TABLE mod_text_library__works (
 id INTEGER PRIMARY KEY,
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
 id INTEGER PRIMARY KEY,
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
 id INTEGER PRIMARY KEY,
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
 id INTEGER PRIMARY KEY,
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
