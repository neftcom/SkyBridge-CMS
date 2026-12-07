-- SPDX-License-Identifier: MIT
-- Core-owned derived title projection. PostgreSQL site installation remains disabled.
CREATE TABLE core_title_index_state (
 entry_id TEXT COLLATE "C" PRIMARY KEY REFERENCES core_content_entries(entry_id) ON DELETE CASCADE,
 mark TEXT COLLATE "C" NOT NULL,
 gram_count BIGINT NOT NULL CHECK(gram_count>0)
);
CREATE TABLE core_title_index_postings (
 gram TEXT COLLATE "C" NOT NULL,
 entry_id TEXT COLLATE "C" NOT NULL REFERENCES core_title_index_state(entry_id) ON DELETE CASCADE,
 PRIMARY KEY(gram,entry_id)
);
CREATE INDEX core_title_index_postings_entry ON core_title_index_postings(entry_id,gram);

CREATE FUNCTION core_title_index_entry_changed_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    -- Share the serializable writer barrier with index refresh, even for
    -- a direct source update when no state row exists yet.
    UPDATE core_write_scopes SET generation=generation+1 WHERE scope_key='legacy';
    IF NOT FOUND THEN RAISE EXCEPTION 'Title index writer scope unavailable' USING ERRCODE='55000'; END IF;
    DELETE FROM core_title_index_state WHERE entry_id=NEW.entry_id;
    RETURN NULL;
END;
$$;
CREATE TRIGGER core_title_index_entry_changed AFTER UPDATE OF title ON core_content_entries
FOR EACH ROW WHEN (OLD.title<>NEW.title) EXECUTE FUNCTION core_title_index_entry_changed_fn();

CREATE FUNCTION core_title_index_translation_changed_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
DECLARE affected TEXT;
BEGIN
    IF TG_OP='DELETE' THEN
        affected:=OLD.entry_id;
    ELSE
        affected:=NEW.entry_id;
    END IF;
    IF affected IS NOT NULL THEN
        UPDATE core_write_scopes SET generation=generation+1 WHERE scope_key='legacy';
        IF NOT FOUND THEN RAISE EXCEPTION 'Title index writer scope unavailable' USING ERRCODE='55000'; END IF;
        DELETE FROM core_title_index_state WHERE entry_id=affected;
    END IF;
    RETURN NULL;
END;
$$;
CREATE TRIGGER core_title_index_translation_insert AFTER INSERT ON core_content_translations
FOR EACH ROW EXECUTE FUNCTION core_title_index_translation_changed_fn();
CREATE TRIGGER core_title_index_translation_update AFTER UPDATE OF title ON core_content_translations
FOR EACH ROW WHEN (OLD.title<>NEW.title) EXECUTE FUNCTION core_title_index_translation_changed_fn();
CREATE TRIGGER core_title_index_translation_delete AFTER DELETE ON core_content_translations
FOR EACH ROW EXECUTE FUNCTION core_title_index_translation_changed_fn();

-- Invalidate a published projection before a changed posting can be trusted.
CREATE FUNCTION core_title_index_posting_changed_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF TG_OP='INSERT' THEN
        UPDATE core_title_index_state SET mark='' WHERE entry_id=NEW.entry_id AND mark<>'';
    ELSIF TG_OP='DELETE' THEN
        UPDATE core_title_index_state SET mark='' WHERE entry_id=OLD.entry_id AND mark<>'';
    ELSE
        UPDATE core_title_index_state SET mark='' WHERE entry_id IN (OLD.entry_id,NEW.entry_id) AND mark<>'';
    END IF;
    RETURN NULL;
END;
$$;
CREATE TRIGGER core_title_index_posting_insert AFTER INSERT ON core_title_index_postings
FOR EACH ROW EXECUTE FUNCTION core_title_index_posting_changed_fn();
CREATE TRIGGER core_title_index_posting_delete AFTER DELETE ON core_title_index_postings
FOR EACH ROW EXECUTE FUNCTION core_title_index_posting_changed_fn();
CREATE TRIGGER core_title_index_posting_update AFTER UPDATE ON core_title_index_postings
FOR EACH ROW EXECUTE FUNCTION core_title_index_posting_changed_fn();

-- TRUNCATE bypasses row triggers; never allow a ready marker to survive a
-- bulk posting removal. Restore canonical rows and rebuild with bounded writes.
CREATE FUNCTION core_title_index_forbid_truncate_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    RAISE EXCEPTION 'Title index postings require transactional deletion and rebuild' USING ERRCODE='0A000';
END;
$$;
CREATE TRIGGER core_title_index_postings_no_truncate BEFORE TRUNCATE ON core_title_index_postings
FOR EACH STATEMENT EXECUTE FUNCTION core_title_index_forbid_truncate_fn();
