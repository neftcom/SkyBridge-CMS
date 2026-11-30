-- Convert each former enabled author field to its previous required/optional mode.
ALTER TABLE core_content_types ADD COLUMN author_profile INTEGER NOT NULL DEFAULT 23 CHECK(typeof(author_profile)='integer' AND author_profile BETWEEN 0 AND 26);
UPDATE core_content_types SET author_profile=2*(author_fields&1)+3*((author_fields>>1)&1)+18*((author_fields>>2)&1),revision=revision+1;
ALTER TABLE core_content_types DROP COLUMN author_fields;
