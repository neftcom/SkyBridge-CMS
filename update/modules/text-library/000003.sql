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
