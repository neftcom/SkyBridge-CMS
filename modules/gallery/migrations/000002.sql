ALTER TABLE mod_gallery__albums ADD COLUMN title_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(title_i18n) AND json_type(title_i18n)='object');
ALTER TABLE mod_gallery__items ADD COLUMN caption_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(caption_i18n) AND json_type(caption_i18n)='object');
