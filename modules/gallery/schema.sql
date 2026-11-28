CREATE TABLE mod_gallery__albums (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 title TEXT NOT NULL,
 revision INTEGER NOT NULL DEFAULT 1
) STRICT;
CREATE TABLE mod_gallery__items (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 album_id INTEGER NOT NULL REFERENCES mod_gallery__albums(id) ON DELETE CASCADE,
 image_url TEXT NOT NULL,
 caption TEXT NOT NULL DEFAULT '',
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 position INTEGER NOT NULL DEFAULT 0 CHECK(position>=0),
 public INTEGER NOT NULL DEFAULT 0 CHECK(public IN (0,1)),
 revision INTEGER NOT NULL DEFAULT 1
) STRICT;
CREATE INDEX mod_gallery__gallery_items_order ON mod_gallery__items(album_id,public,position,id);
