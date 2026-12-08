-- SPDX-License-Identifier: MIT
-- Native PostgreSQL counterparts of the reviewed content/page/scoped ACL triggers.
-- Generated columns are not available in BEFORE triggers; use source identity.

CREATE FUNCTION core_site_section_page_slug_insert_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_site_sections WHERE host_origin IS NULL AND translate(route_path,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz') COLLATE "C"=translate('/'||NEW.slug,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz') COLLATE "C") THEN
        RAISE EXCEPTION 'Public address already assigned to a section' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_site_section_page_slug_insert BEFORE INSERT ON core_pages
FOR EACH ROW EXECUTE FUNCTION core_site_section_page_slug_insert_fn();

CREATE FUNCTION core_site_section_page_slug_update_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.slug<>NEW.slug AND EXISTS(SELECT 1 FROM core_site_sections WHERE host_origin IS NULL AND page_uid<>NEW.uid AND translate(route_path,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz') COLLATE "C"=translate('/'||NEW.slug,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz') COLLATE "C") THEN
        RAISE EXCEPTION 'Public address already assigned to a section' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_site_section_page_slug_update BEFORE UPDATE OF slug ON core_pages
FOR EACH ROW EXECUTE FUNCTION core_site_section_page_slug_update_fn();

CREATE FUNCTION core_history_snapshot_immutable_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    RAISE EXCEPTION 'History snapshot is immutable' USING ERRCODE='23514';
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_history_snapshot_immutable BEFORE UPDATE ON core_history_snapshots
FOR EACH ROW EXECUTE FUNCTION core_history_snapshot_immutable_fn();

CREATE FUNCTION core_content_document_identity_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.subject<>OLD.subject THEN
        RAISE EXCEPTION 'Document identity is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_document_identity BEFORE UPDATE OF subject ON core_content_documents
FOR EACH ROW EXECUTE FUNCTION core_content_document_identity_fn();

CREATE FUNCTION core_content_document_insert_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_pages WHERE uid=NEW.subject AND document_subject IS NULL)
 OR (length(NEW.body)=0 AND EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.subject AND thread_id IS NOT NULL)) THEN
        RAISE EXCEPTION 'Document ownership or reply body invalid' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_document_insert BEFORE INSERT ON core_content_documents
FOR EACH ROW EXECUTE FUNCTION core_content_document_insert_fn();

CREATE FUNCTION core_content_document_update_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_pages WHERE uid=NEW.subject AND document_subject IS NULL)
 OR (length(NEW.body)=0 AND EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.subject AND thread_id IS NOT NULL)) THEN
        RAISE EXCEPTION 'Document ownership or reply body invalid' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_document_update BEFORE UPDATE OF body ON core_content_documents
FOR EACH ROW EXECUTE FUNCTION core_content_document_update_fn();

CREATE FUNCTION core_content_document_reply_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.thread_id IS NOT NULL AND EXISTS(SELECT 1 FROM core_content_documents WHERE subject=NEW.entry_id AND length(body)=0) THEN
        RAISE EXCEPTION 'Reply body required' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_document_reply BEFORE INSERT ON core_content_entries
FOR EACH ROW EXECUTE FUNCTION core_content_document_reply_fn();

CREATE FUNCTION core_content_document_page_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.document_subject IS NULL AND EXISTS(SELECT 1 FROM core_content_documents WHERE subject=NEW.uid) THEN
        RAISE EXCEPTION 'Bound page cannot own a document' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_document_page BEFORE INSERT ON core_pages
FOR EACH ROW EXECUTE FUNCTION core_content_document_page_fn();

CREATE FUNCTION core_content_value_insert_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NOT EXISTS (
 SELECT 1 FROM core_content_fields f WHERE f.type_key=NEW.type_key AND f.field_key=NEW.field_key
 AND (f.field_type IN ('number','date'))=(NEW.order_key IS NOT NULL)
 AND f.field_type NOT IN ('reference','references','choice','choices')
) THEN
        RAISE EXCEPTION 'Invalid typed content value' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_value_insert BEFORE INSERT ON core_content_values
FOR EACH ROW EXECUTE FUNCTION core_content_value_insert_fn();

CREATE FUNCTION core_content_value_update_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NOT EXISTS (
 SELECT 1 FROM core_content_fields f WHERE f.type_key=NEW.type_key AND f.field_key=NEW.field_key
 AND (f.field_type IN ('number','date'))=(NEW.order_key IS NOT NULL)
 AND f.field_type NOT IN ('reference','references','choice','choices')
) THEN
        RAISE EXCEPTION 'Invalid typed content value' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_value_update BEFORE UPDATE ON core_content_values
FOR EACH ROW EXECUTE FUNCTION core_content_value_update_fn();

CREATE FUNCTION core_content_link_insert_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NOT EXISTS (
 SELECT 1 FROM core_content_fields f JOIN core_content_entries e ON e.entry_id=NEW.target_id
 WHERE f.type_key=NEW.type_key AND f.field_key=NEW.field_key AND f.field_type IN ('reference','references')
 AND (f.field_type='references' OR NEW.position=0)
 AND (f.target_type IS NULL OR f.target_type=e.type_key)
) THEN
        RAISE EXCEPTION 'Invalid content link' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_link_insert BEFORE INSERT ON core_content_links
FOR EACH ROW EXECUTE FUNCTION core_content_link_insert_fn();

CREATE FUNCTION core_content_link_update_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    RAISE EXCEPTION 'Replace content links transactionally' USING ERRCODE='23514';
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_link_update BEFORE UPDATE ON core_content_links
FOR EACH ROW EXECUTE FUNCTION core_content_link_update_fn();

CREATE FUNCTION core_content_field_target_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.target_type IS NOT NULL AND EXISTS (
 SELECT 1 FROM core_content_links v JOIN core_content_entries e ON e.entry_id=v.target_id
 WHERE v.type_key=NEW.type_key AND v.field_key=NEW.field_key AND e.type_key<>NEW.target_type
) THEN
        RAISE EXCEPTION 'Existing reference has another type' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_field_target BEFORE UPDATE OF target_type ON core_content_fields
FOR EACH ROW EXECUTE FUNCTION core_content_field_target_fn();

CREATE FUNCTION core_content_field_kind_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.field_type<>NEW.field_type THEN
        RAISE EXCEPTION 'Field type is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_field_kind BEFORE UPDATE OF field_type ON core_content_fields
FOR EACH ROW EXECUTE FUNCTION core_content_field_kind_fn();

CREATE FUNCTION core_content_choice_option_insert_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NOT EXISTS(SELECT 1 FROM core_content_fields f WHERE f.type_key=NEW.type_key AND f.field_key=NEW.field_key AND f.field_type IN ('choice','choices')) THEN
        RAISE EXCEPTION 'Options require a choice field' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_choice_option_insert BEFORE INSERT ON core_content_choice_options
FOR EACH ROW EXECUTE FUNCTION core_content_choice_option_insert_fn();

CREATE FUNCTION core_content_choice_option_identity_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.type_key<>NEW.type_key OR OLD.field_key<>NEW.field_key OR OLD.option_key<>NEW.option_key THEN
        RAISE EXCEPTION 'Choice option identity is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_choice_option_identity BEFORE UPDATE OF type_key,field_key,option_key ON core_content_choice_options
FOR EACH ROW EXECUTE FUNCTION core_content_choice_option_identity_fn();

CREATE FUNCTION core_content_choice_value_insert_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NOT EXISTS(SELECT 1 FROM core_content_fields f WHERE f.type_key=NEW.type_key AND f.field_key=NEW.field_key
 AND (f.field_type='choices' OR (f.field_type='choice' AND NEW.position=0))) THEN
        RAISE EXCEPTION 'Invalid choice cardinality' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_choice_value_insert BEFORE INSERT ON core_content_choice_values
FOR EACH ROW EXECUTE FUNCTION core_content_choice_value_insert_fn();

CREATE FUNCTION core_content_choice_value_update_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    RAISE EXCEPTION 'Replace choice values transactionally' USING ERRCODE='23514';
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_choice_value_update BEFORE UPDATE ON core_content_choice_values
FOR EACH ROW EXECUTE FUNCTION core_content_choice_value_update_fn();

CREATE FUNCTION core_content_link_target_type_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.type_key<>NEW.type_key AND EXISTS (
 SELECT 1 FROM core_content_links l JOIN core_content_fields f USING(type_key,field_key)
 WHERE l.target_id=OLD.entry_id AND f.target_type IS NOT NULL AND f.target_type<>NEW.type_key
) THEN
        RAISE EXCEPTION 'Target type conflicts with content link' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_link_target_type BEFORE UPDATE OF type_key ON core_content_entries
FOR EACH ROW EXECUTE FUNCTION core_content_link_target_type_fn();

CREATE FUNCTION core_content_parameter_register_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
DECLARE new_parameter text;
BEGIN
    IF NEW.parameter_key IS NULL THEN
        INSERT INTO cms_site.core_content_parameters(parameter_key,suggested_key,title,title_i18n,field_type)
        VALUES('p-'||replace(gen_random_uuid()::text,'-',''),NEW.field_key,NEW.title,NEW.title_i18n,NEW.field_type)
        RETURNING parameter_key INTO new_parameter;
        UPDATE cms_site.core_content_fields SET parameter_key=new_parameter
         WHERE type_key=NEW.type_key AND field_key=NEW.field_key;
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_parameter_register AFTER INSERT ON core_content_fields
FOR EACH ROW EXECUTE FUNCTION core_content_parameter_register_fn();

CREATE FUNCTION core_content_parameter_bind_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.parameter_key IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core_content_parameters p WHERE p.parameter_key=NEW.parameter_key AND p.field_type=NEW.field_type) THEN
        RAISE EXCEPTION 'Invalid parameter binding' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_parameter_bind BEFORE INSERT ON core_content_fields
FOR EACH ROW EXECUTE FUNCTION core_content_parameter_bind_fn();

CREATE FUNCTION core_content_parameter_binding_identity_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.parameter_key IS NULL OR (OLD.parameter_key IS NOT NULL AND OLD.parameter_key IS DISTINCT FROM NEW.parameter_key)
 OR NOT EXISTS(SELECT 1 FROM core_content_parameters p WHERE p.parameter_key=NEW.parameter_key AND p.field_type=NEW.field_type) THEN
        RAISE EXCEPTION 'Parameter identity and kind are immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_parameter_binding_identity BEFORE UPDATE OF parameter_key,field_type ON core_content_fields
FOR EACH ROW EXECUTE FUNCTION core_content_parameter_binding_identity_fn();

CREATE FUNCTION core_content_parameter_identity_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.parameter_key<>NEW.parameter_key OR OLD.field_type<>NEW.field_type THEN
        RAISE EXCEPTION 'Parameter identity and kind are immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_parameter_identity BEFORE UPDATE OF parameter_key,field_type ON core_content_parameters
FOR EACH ROW EXECUTE FUNCTION core_content_parameter_identity_fn();

CREATE FUNCTION core_content_reply_scope_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.thread_id IS NOT NULL AND (
 NOT EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.thread_id AND thread_id IS NULL AND type_key=NEW.type_key)
 OR (NEW.parent_reply IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core_content_entries
 WHERE reply_no=NEW.parent_reply AND thread_id=NEW.thread_id))) THEN
        RAISE EXCEPTION 'Invalid reply relationship' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_reply_scope BEFORE INSERT ON core_content_entries
FOR EACH ROW EXECUTE FUNCTION core_content_reply_scope_fn();

CREATE FUNCTION core_content_reply_identity_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.entry_id IS DISTINCT FROM NEW.entry_id OR OLD.thread_id IS DISTINCT FROM NEW.thread_id OR OLD.reply_no IS DISTINCT FROM NEW.reply_no
 OR OLD.parent_reply IS DISTINCT FROM NEW.parent_reply OR (OLD.type_key IS DISTINCT FROM NEW.type_key AND
 (OLD.thread_id IS NOT NULL OR EXISTS(SELECT 1 FROM core_content_entries WHERE thread_id=OLD.entry_id))) THEN
        RAISE EXCEPTION 'Material identity or reply relationship is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_reply_identity BEFORE UPDATE OF entry_id,type_key,thread_id,reply_no,parent_reply ON core_content_entries
FOR EACH ROW EXECUTE FUNCTION core_content_reply_identity_fn();

CREATE FUNCTION core_content_reply_counter_insert_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.thread_id IS NOT NULL THEN
        UPDATE core_content_reply_counter SET last_no=greatest(last_no,NEW.reply_no) WHERE singleton=1;
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_reply_counter_insert AFTER INSERT ON core_content_entries
FOR EACH ROW EXECUTE FUNCTION core_content_reply_counter_insert_fn();

CREATE FUNCTION core_content_reply_no_member_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL) THEN
        RAISE EXCEPTION 'Reply cannot be an independent collection item' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_reply_no_member BEFORE INSERT ON core_content_members
FOR EACH ROW EXECUTE FUNCTION core_content_reply_no_member_fn();

CREATE FUNCTION core_content_reply_no_member_update_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL) THEN
        RAISE EXCEPTION 'Reply cannot be an independent collection item' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_reply_no_member_update BEFORE UPDATE OF entry_id ON core_content_members
FOR EACH ROW EXECUTE FUNCTION core_content_reply_no_member_update_fn();

CREATE FUNCTION core_content_reply_no_link_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.target_id AND thread_id IS NOT NULL) THEN
        RAISE EXCEPTION 'Use thread relationships for reply targets' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_reply_no_link BEFORE INSERT ON core_content_links
FOR EACH ROW EXECUTE FUNCTION core_content_reply_no_link_fn();

CREATE FUNCTION core_content_value_translation_insert_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NOT EXISTS(SELECT 1 FROM core_content_fields WHERE type_key=NEW.type_key AND field_key=NEW.field_key AND field_type IN ('text','textarea')) THEN
        RAISE EXCEPTION 'Field is not translatable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_value_translation_insert BEFORE INSERT ON core_content_value_translations
FOR EACH ROW EXECUTE FUNCTION core_content_value_translation_insert_fn();

CREATE FUNCTION core_content_value_translation_key_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.type_key<>NEW.type_key OR OLD.entry_id<>NEW.entry_id OR OLD.field_key<>NEW.field_key OR OLD.locale<>NEW.locale THEN
        RAISE EXCEPTION 'Translation identity is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_value_translation_key BEFORE UPDATE OF type_key,entry_id,field_key,locale ON core_content_value_translations
FOR EACH ROW EXECUTE FUNCTION core_content_value_translation_key_fn();

CREATE FUNCTION core_content_source_language_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.locale<>NEW.locale AND EXISTS(SELECT 1 FROM core_content_translations WHERE entry_id=NEW.entry_id AND locale=NEW.locale) THEN
        RAISE EXCEPTION 'Translation already exists for new source language' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_source_language BEFORE UPDATE OF locale ON core_content_entries
FOR EACH ROW EXECUTE FUNCTION core_content_source_language_fn();

CREATE FUNCTION core_content_translation_insert_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=(CASE WHEN length(NEW.subject)=34 THEN NEW.subject END) AND locale=NEW.locale) THEN
        RAISE EXCEPTION 'Cannot translate into source language' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_translation_insert BEFORE INSERT ON core_content_translations
FOR EACH ROW EXECUTE FUNCTION core_content_translation_insert_fn();

CREATE FUNCTION core_content_translation_key_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.subject<>NEW.subject OR OLD.locale<>NEW.locale THEN
        RAISE EXCEPTION 'Translation identity is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_translation_key BEFORE UPDATE OF subject,locale ON core_content_translations
FOR EACH ROW EXECUTE FUNCTION core_content_translation_key_fn();

CREATE FUNCTION core_content_reply_no_translation_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=(CASE WHEN length(NEW.subject)=34 THEN NEW.subject END) AND thread_id IS NOT NULL) THEN
        RAISE EXCEPTION 'Reply translation is not a root translation' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_reply_no_translation BEFORE INSERT ON core_content_translations
FOR EACH ROW EXECUTE FUNCTION core_content_reply_no_translation_fn();

CREATE FUNCTION core_content_page_identity_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.page_uid<>OLD.page_uid OR NEW.entry_id<>OLD.entry_id THEN
        RAISE EXCEPTION 'Typed page identity is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_page_identity BEFORE UPDATE OF page_uid,entry_id ON core_content_pages
FOR EACH ROW EXECUTE FUNCTION core_content_page_identity_fn();

CREATE FUNCTION core_content_page_metadata_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_content_pages WHERE page_uid=OLD.uid)
 AND (NEW.name<>OLD.name OR NEW.title<>OLD.title OR NEW.description<>OLD.description OR NEW.module<>OLD.module) THEN
        RAISE EXCEPTION 'Edit the linked content object' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_page_metadata BEFORE UPDATE OF name,title,description,module ON core_pages
FOR EACH ROW EXECUTE FUNCTION core_content_page_metadata_fn();

CREATE FUNCTION core_content_page_detach_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_content_entries e WHERE e.entry_id=OLD.entry_id AND e.state='published') THEN
        RAISE EXCEPTION 'Archive the object before removing its page' USING ERRCODE='23514';
    END IF;
    RETURN OLD;
END;
$$;
CREATE TRIGGER core_content_page_detach BEFORE DELETE ON core_content_pages
FOR EACH ROW EXECUTE FUNCTION core_content_page_detach_fn();

CREATE FUNCTION core_content_page_translation_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF (CASE WHEN length(NEW.subject)=32 THEN NEW.subject END) IS NOT NULL AND EXISTS(SELECT 1 FROM core_content_pages WHERE page_uid=(CASE WHEN length(NEW.subject)=32 THEN NEW.subject END)) THEN
        RAISE EXCEPTION 'Use content translations' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_page_translation BEFORE INSERT ON core_content_translations
FOR EACH ROW EXECUTE FUNCTION core_content_page_translation_fn();

