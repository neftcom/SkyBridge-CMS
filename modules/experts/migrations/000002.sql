ALTER TABLE mod_experts__profiles ADD COLUMN title_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(title_i18n) AND json_type(title_i18n)='object');
ALTER TABLE mod_experts__profiles ADD COLUMN description_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(description_i18n) AND json_type(description_i18n)='object');
ALTER TABLE mod_experts__values ADD COLUMN text_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(text_i18n) AND json_type(text_i18n)='object');
