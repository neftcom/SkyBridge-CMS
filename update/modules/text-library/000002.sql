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
