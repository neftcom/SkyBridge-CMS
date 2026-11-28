-- Neutral site-wide identity, not a content or theme-specific catalog.
CREATE TABLE core_site_branding (
 singleton INTEGER PRIMARY KEY CHECK(singleton=1),
 logo_path TEXT NOT NULL DEFAULT '',
 icon_path TEXT NOT NULL DEFAULT '',
 rss_block_id INTEGER REFERENCES core_page_blocks(id) ON DELETE SET NULL,
 json_block_id INTEGER REFERENCES core_page_blocks(id) ON DELETE SET NULL,
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0)
) STRICT;
INSERT INTO core_site_branding(singleton) VALUES(1);
