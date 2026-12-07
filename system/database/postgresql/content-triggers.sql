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

CREATE FUNCTION core_content_page_attach_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_content_pages WHERE page_uid=NEW.page_uid OR entry_id=NEW.entry_id) OR NOT EXISTS(
 SELECT 1 FROM core_pages p LEFT JOIN core_content_documents doc ON doc.subject=p.uid
 WHERE p.uid=NEW.page_uid AND p.module='no/module'
 AND p.name='' AND p.title='' AND p.description=''
 AND ((p.document_subject IS NULL AND doc.subject IS NULL) OR (p.document_subject=p.uid
 AND cms_site.core_json_text(doc.body,'source_html')='' AND cms_site.core_json_text(doc.body,'page_view')='simple'
 AND cms_site.core_json_array_size(doc.body,'layout')=0 AND cms_site.core_json_array_size(doc.body,'page_blocks')=0
 AND cms_site.core_json_text(doc.body,'summary')=''
 -- A simple view can retain inactive authored tabs. Never silently hide them.
 AND (cms_site.core_json_type(doc.body,'page_tabs') IS NULL OR
      (cms_site.core_json_type(doc.body,'page_tabs')='array' AND cms_site.core_json_array_size(doc.body,'page_tabs')=0))
 AND cms_site.core_json_empty_values(doc.body,'seo')
 AND cms_site.core_json_type(doc.body,'history_id') IS NULL
 AND cms_site.core_json_type(doc.body,'history_version') IS NULL))
 AND NOT EXISTS(SELECT 1 FROM core_history_snapshots h WHERE h.kind='page' AND h.subject=p.uid)
 AND NOT EXISTS(SELECT 1 FROM core_history_snapshots h WHERE h.kind='translation' AND h.translation_page_uid=p.uid)
 AND NOT EXISTS(SELECT 1 FROM core_site_sections s WHERE s.page_uid=p.uid)
 AND NOT EXISTS(SELECT 1 FROM core_content_translations tr WHERE tr.subject=p.uid)
) THEN
        RAISE EXCEPTION 'Typed pages cannot own a second content record' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_page_attach BEFORE INSERT ON core_content_pages
FOR EACH ROW EXECUTE FUNCTION core_content_page_attach_fn();

CREATE FUNCTION core_content_page_section_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_content_pages WHERE page_uid=NEW.page_uid) THEN
        RAISE EXCEPTION 'A section landing page and a typed page have different identities' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_page_section BEFORE INSERT ON core_site_sections
FOR EACH ROW EXECUTE FUNCTION core_content_page_section_fn();

CREATE FUNCTION core_content_reply_no_page_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL) THEN
        RAISE EXCEPTION 'Reply cannot own a page' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_reply_no_page BEFORE INSERT ON core_content_pages
FOR EACH ROW EXECUTE FUNCTION core_content_reply_no_page_fn();

CREATE FUNCTION core_content_page_document_link_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF (NEW.document_subject IS NULL) <> EXISTS(SELECT 1 FROM core_content_pages WHERE page_uid=OLD.uid) THEN
        RAISE EXCEPTION 'Page document ownership must follow binding' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_page_document_link BEFORE UPDATE OF document_subject ON core_pages
FOR EACH ROW EXECUTE FUNCTION core_content_page_document_link_fn();

CREATE FUNCTION core_content_page_document_attach_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    UPDATE core_pages SET document_subject=NULL WHERE uid=NEW.page_uid AND document_subject IS NOT NULL;
 DELETE FROM core_content_documents WHERE subject=NEW.page_uid;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_page_document_attach AFTER INSERT ON core_content_pages
FOR EACH ROW EXECUTE FUNCTION core_content_page_document_attach_fn();

CREATE FUNCTION core_content_page_document_detach_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    UPDATE core_pages SET document_subject=uid WHERE uid=OLD.page_uid;
 INSERT INTO core_content_documents(subject,body) VALUES(OLD.page_uid,'{"schema":"sps.article","version":1,"source_html":"","layout":[],"summary":"","seo":{"phrase":"","title":"","description":""},"composition_version":1,"page_view":"simple","page_blocks":[]}');
    RETURN OLD;
END;
$$;
CREATE TRIGGER core_content_page_document_detach AFTER DELETE ON core_content_pages
FOR EACH ROW EXECUTE FUNCTION core_content_page_document_detach_fn();

CREATE FUNCTION core_site_section_insert_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NOT EXISTS(SELECT 1 FROM core_page_blocks WHERE id=NEW.block_id AND page_uid=NEW.page_uid AND module_id='@content' AND (config_json IS JSON) AND cms_site.core_json_text(config_json,'type')=NEW.type_key AND cms_site.core_json_text(config_json,'set')=NEW.set_key)
 OR (NEW.host_origin IS NOT NULL AND NEW.route_path='/' AND NOT EXISTS(SELECT 1 FROM core_site_hosts WHERE origin=NEW.host_origin AND home_uid=NEW.page_uid))
 OR (NEW.host_origin IS NULL AND EXISTS(SELECT 1 FROM core_pages p WHERE p.uid<>NEW.page_uid AND translate('/'||p.slug,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz') COLLATE "C"=translate(NEW.route_path,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz') COLLATE "C" AND NOT EXISTS(SELECT 1 FROM core_site_sections WHERE page_uid=p.uid))) THEN
        RAISE EXCEPTION 'Invalid site section placement' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_site_section_insert BEFORE INSERT ON core_site_sections
FOR EACH ROW EXECUTE FUNCTION core_site_section_insert_fn();

CREATE FUNCTION core_site_section_identity_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.page_uid<>NEW.page_uid OR OLD.block_id<>NEW.block_id OR OLD.preset<>NEW.preset
 OR NOT EXISTS(SELECT 1 FROM core_page_blocks b WHERE b.id=NEW.block_id AND b.page_uid=NEW.page_uid
     AND b.module_id='@content' AND cms_site.core_json_text(b.config_json,'type')=NEW.type_key AND cms_site.core_json_text(b.config_json,'set')=NEW.set_key) THEN
        RAISE EXCEPTION 'Invalid section identity or source projection' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_site_section_identity BEFORE UPDATE OF page_uid,block_id,preset,type_key,set_key ON core_site_sections
FOR EACH ROW EXECUTE FUNCTION core_site_section_identity_fn();

CREATE FUNCTION core_site_section_host_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF (NEW.host_origin IS NOT NULL AND NEW.route_path='/' AND NOT EXISTS(SELECT 1 FROM core_site_hosts WHERE origin=NEW.host_origin AND home_uid=NEW.page_uid))
 OR (NEW.host_origin IS NULL AND EXISTS(SELECT 1 FROM core_pages p WHERE p.uid<>NEW.page_uid AND translate('/'||p.slug,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz') COLLATE "C"=translate(NEW.route_path,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz') COLLATE "C" AND NOT EXISTS(SELECT 1 FROM core_site_sections WHERE page_uid=p.uid))) THEN
        RAISE EXCEPTION 'Invalid section address' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_site_section_host BEFORE UPDATE OF host_origin,route_path ON core_site_sections
FOR EACH ROW EXECUTE FUNCTION core_site_section_host_fn();

CREATE FUNCTION core_site_section_host_home_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_site_sections WHERE host_origin=OLD.origin AND route_path='/' AND page_uid IS DISTINCT FROM NEW.home_uid) THEN
        RAISE EXCEPTION 'Use site builder for managed root' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_site_section_host_home BEFORE UPDATE OF home_uid ON core_site_hosts
FOR EACH ROW EXECUTE FUNCTION core_site_section_host_home_fn();

CREATE FUNCTION core_site_instance_insert_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NOT EXISTS(SELECT 1 FROM core_page_blocks b JOIN core_site_sections s ON s.page_uid=b.page_uid
    JOIN core_content_types t ON t.type_key=cms_site.core_json_text(b.config_json,'type')
    JOIN core_content_sets g ON g.set_key=cms_site.core_json_text(b.config_json,'set')
    WHERE b.id=NEW.block_id AND b.page_uid=NEW.page_uid AND b.module_id='@content') THEN
        RAISE EXCEPTION 'Invalid managed placement' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_site_instance_insert BEFORE INSERT ON core_site_instances
FOR EACH ROW EXECUTE FUNCTION core_site_instance_insert_fn();

CREATE FUNCTION core_site_instance_identity_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.block_id<>NEW.block_id OR OLD.page_uid<>NEW.page_uid THEN
        RAISE EXCEPTION 'Managed placement identity is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_site_instance_identity BEFORE UPDATE ON core_site_instances
FOR EACH ROW EXECUTE FUNCTION core_site_instance_identity_fn();

CREATE FUNCTION core_site_instance_primary_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    INSERT INTO core_site_instances(block_id,page_uid) VALUES(NEW.block_id,NEW.page_uid)
    ON CONFLICT(block_id) DO NOTHING;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_site_instance_primary AFTER INSERT ON core_site_sections
FOR EACH ROW EXECUTE FUNCTION core_site_instance_primary_fn();

CREATE FUNCTION core_site_instance_primary_delete_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_site_sections WHERE block_id=OLD.block_id) THEN
        RAISE EXCEPTION 'Primary placement must remain registered' USING ERRCODE='23514';
    END IF;
    RETURN OLD;
END;
$$;
CREATE TRIGGER core_site_instance_primary_delete BEFORE DELETE ON core_site_instances
FOR EACH ROW EXECUTE FUNCTION core_site_instance_primary_delete_fn();

CREATE FUNCTION core_site_instance_block_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_site_instances i WHERE i.block_id=OLD.id AND
    (NEW.page_uid<>i.page_uid OR NEW.module_id<>'@content' OR NOT (NEW.config_json IS JSON)
     OR ((cms_site.core_json_text(NEW.config_json,'type') IS DISTINCT FROM cms_site.core_json_text(OLD.config_json,'type')
       OR cms_site.core_json_text(NEW.config_json,'set') IS DISTINCT FROM cms_site.core_json_text(OLD.config_json,'set'))
      AND (NEW.revision<>OLD.revision+1 OR NEW.scope_key=OLD.scope_key
       OR length(NEW.scope_key)<>64 OR NEW.scope_key ~ '[^0-9a-f]'
       OR NEW.position<>OLD.position OR NEW.enabled<>OLD.enabled
       OR coalesce(cms_site.core_json_text(NEW.config_json,'entry'),'')<>''
       OR coalesce(cms_site.core_json_text(NEW.config_json,'view'),'') IN ('','component','form')
       OR NOT EXISTS(SELECT 1 FROM core_content_types WHERE type_key=cms_site.core_json_text(NEW.config_json,'type') AND enabled=1)
       OR NOT EXISTS(SELECT 1 FROM core_content_sets WHERE set_key=cms_site.core_json_text(NEW.config_json,'set') AND kind='catalog'))))) THEN
        RAISE EXCEPTION 'Invalid managed placement update' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_site_instance_block BEFORE UPDATE OF page_uid,module_id,config_json ON core_page_blocks
FOR EACH ROW EXECUTE FUNCTION core_site_instance_block_fn();

CREATE FUNCTION core_site_instance_source_sync_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_site_sections WHERE block_id=NEW.id)
 AND (cms_site.core_json_text(NEW.config_json,'type') IS DISTINCT FROM cms_site.core_json_text(OLD.config_json,'type')
 OR cms_site.core_json_text(NEW.config_json,'set') IS DISTINCT FROM cms_site.core_json_text(OLD.config_json,'set')) THEN
        UPDATE core_site_sections SET type_key=cms_site.core_json_text(NEW.config_json,'type'),set_key=cms_site.core_json_text(NEW.config_json,'set') WHERE block_id=NEW.id;
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_site_instance_source_sync AFTER UPDATE OF config_json ON core_page_blocks
FOR EACH ROW EXECUTE FUNCTION core_site_instance_source_sync_fn();

CREATE FUNCTION core_site_instance_type_delete_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_site_instances i JOIN core_page_blocks b ON b.id=i.block_id WHERE cms_site.core_json_text(b.config_json,'type')=OLD.type_key) THEN
        RAISE EXCEPTION 'Material type is used by a managed placement' USING ERRCODE='23514';
    END IF;
    RETURN OLD;
END;
$$;
CREATE TRIGGER core_site_instance_type_delete BEFORE DELETE ON core_content_types
FOR EACH ROW EXECUTE FUNCTION core_site_instance_type_delete_fn();

CREATE FUNCTION core_site_instance_type_key_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.type_key<>NEW.type_key AND EXISTS(SELECT 1 FROM core_site_instances i JOIN core_page_blocks b ON b.id=i.block_id WHERE cms_site.core_json_text(b.config_json,'type')=OLD.type_key) THEN
        RAISE EXCEPTION 'Material type is used by a managed placement' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_site_instance_type_key BEFORE UPDATE OF type_key ON core_content_types
FOR EACH ROW EXECUTE FUNCTION core_site_instance_type_key_fn();

CREATE FUNCTION core_site_instance_set_delete_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_site_instances i JOIN core_page_blocks b ON b.id=i.block_id WHERE cms_site.core_json_text(b.config_json,'set')=OLD.set_key) THEN
        RAISE EXCEPTION 'Catalog is used by a managed placement' USING ERRCODE='23514';
    END IF;
    RETURN OLD;
END;
$$;
CREATE TRIGGER core_site_instance_set_delete BEFORE DELETE ON core_content_sets
FOR EACH ROW EXECUTE FUNCTION core_site_instance_set_delete_fn();

CREATE FUNCTION core_site_instance_set_key_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.set_key<>NEW.set_key AND EXISTS(SELECT 1 FROM core_site_instances i JOIN core_page_blocks b ON b.id=i.block_id WHERE cms_site.core_json_text(b.config_json,'set')=OLD.set_key) THEN
        RAISE EXCEPTION 'Catalog is used by a managed placement' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_site_instance_set_key BEFORE UPDATE OF set_key ON core_content_sets
FOR EACH ROW EXECUTE FUNCTION core_site_instance_set_key_fn();

CREATE FUNCTION core_content_access_seed_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    INSERT INTO core_content_access(type_key) VALUES(NEW.type_key);
 INSERT INTO core_scoped_roles(scope_kind,scope_key,role_key,title,permissions)
 SELECT 'type',NEW.type_key,role_key,title,permissions FROM core_content_role_templates;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_access_seed AFTER INSERT ON core_content_types
FOR EACH ROW EXECUTE FUNCTION core_content_access_seed_fn();

CREATE FUNCTION core_content_template_protect_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.role_key IN ('reader','member','blocked') THEN
        RAISE EXCEPTION 'Default role templates cannot be deleted' USING ERRCODE='23514';
    END IF;
    RETURN OLD;
END;
$$;
CREATE TRIGGER core_content_template_protect BEFORE DELETE ON core_content_role_templates
FOR EACH ROW EXECUTE FUNCTION core_content_template_protect_fn();

CREATE FUNCTION core_placement_access_target_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NOT EXISTS(SELECT 1 FROM core_page_blocks WHERE id=NEW.block_id AND module_id='@content') THEN
        RAISE EXCEPTION 'Invalid placement policy target' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_placement_access_target BEFORE INSERT ON core_placement_access
FOR EACH ROW EXECUTE FUNCTION core_placement_access_target_fn();

CREATE FUNCTION core_placement_access_identity_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.block_id<>NEW.block_id THEN
        RAISE EXCEPTION 'Placement policy identity is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_placement_access_identity BEFORE UPDATE OF block_id ON core_placement_access
FOR EACH ROW EXECUTE FUNCTION core_placement_access_identity_fn();

CREATE FUNCTION core_placement_access_block_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.module_id<>'@content' AND EXISTS(SELECT 1 FROM core_placement_access WHERE block_id=OLD.id) THEN
        RAISE EXCEPTION 'Remove placement policy before changing provider' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_placement_access_block BEFORE UPDATE OF module_id ON core_page_blocks
FOR EACH ROW EXECUTE FUNCTION core_placement_access_block_fn();

CREATE FUNCTION core_placement_access_seed_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    INSERT INTO core_scoped_roles(scope_kind,scope_key,role_key,title,permissions)
 SELECT 'placement',CAST(NEW.block_id AS TEXT),role_key,title,permissions FROM core_content_role_templates;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_placement_access_seed AFTER INSERT ON core_placement_access
FOR EACH ROW EXECUTE FUNCTION core_placement_access_seed_fn();

CREATE FUNCTION core_scoped_role_catalog_identity_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.scope_kind<>NEW.scope_kind OR OLD.scope_key<>NEW.scope_key OR OLD.role_key<>NEW.role_key THEN
        RAISE EXCEPTION 'Role identity is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_scoped_role_catalog_identity BEFORE UPDATE OF scope_kind,scope_key,role_key ON core_scoped_roles
FOR EACH ROW EXECUTE FUNCTION core_scoped_role_catalog_identity_fn();

CREATE FUNCTION core_scoped_role_catalog_protect_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF (OLD.scope_kind='type' AND EXISTS(SELECT 1 FROM core_scoped_role_assignments a WHERE a.scope_kind=OLD.scope_kind AND a.scope_key=OLD.scope_key AND a.role_key=OLD.role_key))
 OR ((EXISTS(SELECT 1 FROM core_content_access WHERE type_key=OLD.type_key) OR EXISTS(SELECT 1 FROM core_placement_access WHERE block_id=OLD.block_id))
     AND (OLD.role_key IN ('reader','member','blocked') OR EXISTS(SELECT 1 FROM core_scoped_role_assignments a WHERE a.scope_kind=OLD.scope_kind AND a.scope_key=OLD.scope_key AND a.role_key=OLD.role_key))) THEN
        RAISE EXCEPTION 'Required or assigned scoped role' USING ERRCODE='23514';
    END IF;
    RETURN OLD;
END;
$$;
CREATE TRIGGER core_scoped_role_catalog_protect BEFORE DELETE ON core_scoped_roles
FOR EACH ROW EXECUTE FUNCTION core_scoped_role_catalog_protect_fn();

CREATE FUNCTION core_scoped_role_no_owner_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.principal_kind='account' AND EXISTS(SELECT 1 FROM core_site_owner WHERE account_id=CAST(NEW.principal_key AS BIGINT)) THEN
        RAISE EXCEPTION 'The owner uses a separate session' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_scoped_role_no_owner BEFORE INSERT ON core_scoped_role_assignments
FOR EACH ROW EXECUTE FUNCTION core_scoped_role_no_owner_fn();

CREATE FUNCTION core_scoped_role_identity_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.scope_kind<>NEW.scope_kind OR OLD.scope_key<>NEW.scope_key OR OLD.principal_kind<>NEW.principal_kind OR OLD.principal_key<>NEW.principal_key THEN
        RAISE EXCEPTION 'Scoped role assignment identity is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_scoped_role_identity BEFORE UPDATE OF scope_kind,scope_key,principal_kind,principal_key ON core_scoped_role_assignments
FOR EACH ROW EXECUTE FUNCTION core_scoped_role_identity_fn();

CREATE FUNCTION core_content_publication_insert_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.thread_id IS NULL AND NEW.state='published' THEN
        INSERT INTO core_content_publications(entry_id,opened_at) VALUES(NEW.entry_id,floor(extract(epoch from statement_timestamp()))::bigint);
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_publication_insert AFTER INSERT ON core_content_entries
FOR EACH ROW EXECUTE FUNCTION core_content_publication_insert_fn();

CREATE FUNCTION core_content_publication_update_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.thread_id IS NULL AND (OLD.state<>NEW.state OR OLD.publish_at<>NEW.publish_at) THEN
        DELETE FROM core_content_publications WHERE entry_id=NEW.entry_id;
 INSERT INTO core_content_publications(entry_id,opened_at) SELECT NEW.entry_id,floor(extract(epoch from statement_timestamp()))::bigint WHERE NEW.state='published';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_publication_update AFTER UPDATE OF state,publish_at ON core_content_entries
FOR EACH ROW EXECUTE FUNCTION core_content_publication_update_fn();

CREATE FUNCTION core_content_reply_no_publication_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL) THEN
        RAISE EXCEPTION 'Reply is not an independent publication' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_reply_no_publication BEFORE INSERT ON core_content_publications
FOR EACH ROW EXECUTE FUNCTION core_content_reply_no_publication_fn();

CREATE FUNCTION core_content_reply_no_publication_update_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL) THEN
        RAISE EXCEPTION 'Reply is not an independent publication' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_reply_no_publication_update BEFORE UPDATE OF entry_id ON core_content_publications
FOR EACH ROW EXECUTE FUNCTION core_content_reply_no_publication_update_fn();

CREATE FUNCTION core_content_reply_no_import_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL) THEN
        RAISE EXCEPTION 'Reply is not an imported root object' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_reply_no_import BEFORE INSERT ON core_content_import_receipts
FOR EACH ROW EXECUTE FUNCTION core_content_reply_no_import_fn();

CREATE FUNCTION core_content_reply_no_import_update_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL) THEN
        RAISE EXCEPTION 'Reply is not an imported root object' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_content_reply_no_import_update BEFORE UPDATE OF entry_id ON core_content_import_receipts
FOR EACH ROW EXECUTE FUNCTION core_content_reply_no_import_update_fn();

