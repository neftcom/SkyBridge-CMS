-- System input fields are part of the type definition, not separate forms.
ALTER TABLE core_content_types ADD COLUMN author_fields INTEGER NOT NULL DEFAULT 7 CHECK(author_fields BETWEEN 0 AND 7);
