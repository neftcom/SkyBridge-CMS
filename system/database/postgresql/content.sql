-- SPDX-License-Identifier: MIT
-- PostgreSQL physical candidate: page, material, history, translations,
-- scoped ACL, discovery, import and publication relations of logical schema 67.
-- Not a site installer. All DDL is deployed explicitly; no runtime SQL rewriting.

CREATE TABLE core_content_types (
 type_key TEXT COLLATE "C" PRIMARY KEY,
 title TEXT COLLATE "C" NOT NULL,
 title_i18n TEXT COLLATE "C" NOT NULL DEFAULT '{}' CHECK(title_i18n IS JSON OBJECT),
 enabled BIGINT NOT NULL DEFAULT 1 CHECK(enabled IN (0,1)),
 comments BIGINT NOT NULL DEFAULT 0 CHECK(comments IN (0,1)),
 moderated BIGINT NOT NULL DEFAULT 1 CHECK(moderated IN (0,1)),
 allow_create BIGINT NOT NULL DEFAULT 0 CHECK(allow_create IN (0,1)),
 submit_moderated BIGINT NOT NULL DEFAULT 1 CHECK(submit_moderated IN (0,1)),
 revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0)
, catalog_required BIGINT NOT NULL DEFAULT 0 CHECK(catalog_required IN (0,1)), author_profile BIGINT NOT NULL DEFAULT 23 CHECK(author_profile BETWEEN 0 AND 26));

CREATE TABLE core_content_parameters (
 parameter_key TEXT COLLATE "C" PRIMARY KEY NOT NULL CHECK(length(parameter_key)=34 AND substr(parameter_key,1,2)='p-' AND substr(parameter_key,3) !~ '[^0-9a-f]'),
 suggested_key TEXT COLLATE "C" NOT NULL CHECK(length(suggested_key) BETWEEN 1 AND 63 AND substr(suggested_key,1,1) ~ '^[a-z]$' AND suggested_key !~ '[^a-z0-9_-]'),
 title TEXT COLLATE "C" NOT NULL,
 title_i18n TEXT COLLATE "C" NOT NULL DEFAULT '{}' CHECK(title_i18n IS JSON OBJECT),
 field_type TEXT COLLATE "C" NOT NULL CHECK(field_type IN ('text','textarea','number','date','boolean','url','email','file','image','reference','references','choice','choices'))
);

CREATE TABLE core_content_sets (
 set_key TEXT COLLATE "C" PRIMARY KEY,
 parent_key TEXT COLLATE "C" REFERENCES core_content_sets(set_key) ON DELETE RESTRICT,
 title TEXT COLLATE "C" NOT NULL,
 title_i18n TEXT COLLATE "C" NOT NULL DEFAULT '{}' CHECK(title_i18n IS JSON OBJECT),
 kind TEXT COLLATE "C" NOT NULL CHECK(kind IN ('catalog','category')),
 revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0), public BIGINT NOT NULL DEFAULT 1 CHECK(public IN (0,1)),
 CHECK(parent_key IS NULL OR parent_key<>set_key)
);

CREATE TABLE "core_content_entries" (
 entry_id TEXT COLLATE "C" PRIMARY KEY CHECK(length(entry_id)=34 AND substr(entry_id,1,2)='c-' AND substr(entry_id,3) !~ '[^0-9a-f]'),
 type_key TEXT COLLATE "C" NOT NULL REFERENCES core_content_types(type_key) ON DELETE RESTRICT,
 title TEXT COLLATE "C" NOT NULL,
 summary TEXT COLLATE "C" NOT NULL DEFAULT '',
 component_json TEXT COLLATE "C" NOT NULL DEFAULT '{}' CHECK(component_json IS JSON OBJECT),
 locale TEXT COLLATE "C" NOT NULL CHECK(locale ~ '^[a-z]{2,3}(-[a-z0-9]{2,8})*$'),
 author_id BIGINT REFERENCES core_accounts(id) ON DELETE SET NULL,
 state TEXT COLLATE "C" NOT NULL CHECK(state IN ('draft','pending','published','archived')),
 publish_at BIGINT NOT NULL CHECK(publish_at>=0),
 position BIGINT NOT NULL DEFAULT 0 CHECK(position>=0),
 discussion_closed BIGINT NOT NULL DEFAULT 0 CHECK(discussion_closed IN (0,1)),
 created_at BIGINT NOT NULL,
 updated_at BIGINT NOT NULL,
 revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0), thread_id TEXT COLLATE "C" REFERENCES core_content_entries(entry_id) ON DELETE CASCADE, reply_no BIGINT, parent_reply BIGINT
 CHECK((thread_id IS NULL AND reply_no IS NULL AND parent_reply IS NULL)
 OR (thread_id IS NOT NULL AND reply_no IS NOT NULL AND reply_no>0
 AND (parent_reply IS NULL OR parent_reply<reply_no)
 AND state IN ('pending','published','archived')
 AND title='' AND summary='' AND component_json='{}' AND discussion_closed=0)),
 UNIQUE(type_key,entry_id)
);

CREATE UNIQUE INDEX core_content_reply_number ON core_content_entries(reply_no);
ALTER TABLE core_content_entries ADD CONSTRAINT core_content_reply_parent_fk FOREIGN KEY(parent_reply) REFERENCES core_content_entries(reply_no) ON DELETE CASCADE;

CREATE TABLE core_content_fields (
 type_key TEXT COLLATE "C" NOT NULL REFERENCES core_content_types(type_key) ON DELETE RESTRICT,
 field_key TEXT COLLATE "C" NOT NULL,
 title TEXT COLLATE "C" NOT NULL,
 title_i18n TEXT COLLATE "C" NOT NULL DEFAULT '{}' CHECK(title_i18n IS JSON OBJECT),
 field_type TEXT COLLATE "C" NOT NULL CHECK(field_type IN ('text','textarea','number','date','boolean','url','email','file','image','reference','references','choice','choices')),
 required BIGINT NOT NULL DEFAULT 0 CHECK(required IN (0,1)),
 public BIGINT NOT NULL DEFAULT 0 CHECK(public IN (0,1)),
 searchable BIGINT NOT NULL DEFAULT 0 CHECK(searchable IN (0,1) AND searchable<=public AND (searchable=0 OR field_type NOT IN ('file','image','reference','references'))),
 archived BIGINT NOT NULL DEFAULT 0 CHECK(archived IN (0,1)),
 position BIGINT NOT NULL DEFAULT 0 CHECK(position>=0),
 target_type TEXT COLLATE "C" REFERENCES core_content_types(type_key) ON DELETE RESTRICT, parameter_key TEXT COLLATE "C" REFERENCES core_content_parameters(parameter_key) ON DELETE RESTRICT, author_input BIGINT NOT NULL DEFAULT 0 CHECK(author_input IN (0,1) AND author_input<=public), reply_input BIGINT NOT NULL DEFAULT 0 CHECK(reply_input IN (0,1,2) AND (reply_input=0 OR public=1)),
 CHECK(target_type IS NULL OR field_type IN ('reference','references')),
 PRIMARY KEY(type_key,field_key)
);

CREATE TABLE core_content_values (
 type_key TEXT COLLATE "C" NOT NULL,
 entry_id TEXT COLLATE "C" NOT NULL,
 field_key TEXT COLLATE "C" NOT NULL,
 value TEXT COLLATE "C" NOT NULL CHECK(value<>''),
 order_key TEXT COLLATE "C",
 PRIMARY KEY(type_key,entry_id,field_key),
 FOREIGN KEY(type_key,entry_id) REFERENCES core_content_entries(type_key,entry_id) ON DELETE CASCADE,
 FOREIGN KEY(type_key,field_key) REFERENCES core_content_fields(type_key,field_key) ON DELETE RESTRICT
);

CREATE TABLE core_content_links (
 type_key TEXT COLLATE "C" NOT NULL,
 entry_id TEXT COLLATE "C" NOT NULL,
 field_key TEXT COLLATE "C" NOT NULL,
 target_id TEXT COLLATE "C" NOT NULL REFERENCES core_content_entries(entry_id) ON DELETE RESTRICT,
 position BIGINT NOT NULL CHECK(position>=0),
 CHECK(entry_id<>target_id),
 PRIMARY KEY(type_key,entry_id,field_key,target_id),
 UNIQUE(type_key,entry_id,field_key,position),
 FOREIGN KEY(type_key,entry_id) REFERENCES core_content_entries(type_key,entry_id) ON DELETE CASCADE,
 FOREIGN KEY(type_key,field_key) REFERENCES core_content_fields(type_key,field_key) ON DELETE RESTRICT
);

CREATE TABLE core_content_choice_options (
 type_key TEXT COLLATE "C" NOT NULL,
 field_key TEXT COLLATE "C" NOT NULL,
 option_key TEXT COLLATE "C" NOT NULL CHECK(length(option_key) BETWEEN 1 AND 63 AND substr(option_key,1,1) ~ '^[a-z]$' AND option_key !~ '[^a-z0-9_-]'),
 title TEXT COLLATE "C" NOT NULL CHECK(length(title)>0),
 title_i18n TEXT COLLATE "C" NOT NULL DEFAULT '{}' CHECK(title_i18n IS JSON OBJECT),
 position BIGINT NOT NULL CHECK(position>=0),
 PRIMARY KEY(type_key,field_key,option_key),
 FOREIGN KEY(type_key,field_key) REFERENCES core_content_fields(type_key,field_key) ON DELETE CASCADE
);

CREATE TABLE core_content_choice_values (
 type_key TEXT COLLATE "C" NOT NULL,
 entry_id TEXT COLLATE "C" NOT NULL,
 field_key TEXT COLLATE "C" NOT NULL,
 option_key TEXT COLLATE "C" NOT NULL,
 position BIGINT NOT NULL CHECK(position>=0),
 PRIMARY KEY(type_key,entry_id,field_key,option_key),
 UNIQUE(type_key,entry_id,field_key,position),
 FOREIGN KEY(type_key,entry_id) REFERENCES core_content_entries(type_key,entry_id) ON DELETE CASCADE,
 FOREIGN KEY(type_key,field_key,option_key) REFERENCES core_content_choice_options(type_key,field_key,option_key) ON DELETE RESTRICT
);

CREATE TABLE core_content_members (
 set_key TEXT COLLATE "C" NOT NULL REFERENCES core_content_sets(set_key) ON DELETE RESTRICT,
 entry_id TEXT COLLATE "C" NOT NULL REFERENCES core_content_entries(entry_id) ON DELETE CASCADE,
 PRIMARY KEY(set_key,entry_id)
);

CREATE TABLE core_content_reply_counter (
 singleton BIGINT PRIMARY KEY CHECK(singleton=1),
 last_no BIGINT NOT NULL CHECK(last_no>=0)
);

CREATE TABLE core_pages (
 uid TEXT COLLATE "C" PRIMARY KEY CHECK(length(uid)=32 AND uid !~ '[^0-9a-f]'),
 slug TEXT COLLATE "C" NOT NULL UNIQUE,
 name TEXT COLLATE "C" NOT NULL,
 title TEXT COLLATE "C" NOT NULL,
 keywords TEXT COLLATE "C" NOT NULL DEFAULT '',
 description TEXT COLLATE "C" NOT NULL DEFAULT '',
 access BIGINT NOT NULL CHECK(access IN (0,1,2)),
 published BIGINT NOT NULL CHECK(published IN (0,1)),
 module TEXT COLLATE "C" NOT NULL DEFAULT 'no/module',
 layout TEXT COLLATE "C" NOT NULL DEFAULT 'def/template',
 sitemap BIGINT NOT NULL CHECK(sitemap IN (0,1)),
 position BIGINT NOT NULL CHECK(position>=0),
 modified BIGINT NOT NULL CHECK(modified>=0),
 -- Ordinary pages own a document; bound pages resolve the material's document.
 document_subject TEXT COLLATE "C" UNIQUE,
 binding_uid TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN document_subject IS NULL THEN uid END) STORED,
 revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0),
 CHECK((document_subject IS NOT NULL AND document_subject=uid) OR
       (document_subject IS NULL AND name='' AND title='' AND description='' AND module='no/module'))
);

CREATE TABLE core_navigation_groups (
 group_id TEXT COLLATE "C" PRIMARY KEY,
 kind TEXT COLLATE "C" NOT NULL CHECK(kind IN ('links','html','module')),
 side TEXT COLLATE "C" NOT NULL CHECK(side IN ('top','left','right')),
 title TEXT COLLATE "C" NOT NULL DEFAULT '',
 position BIGINT NOT NULL CHECK(position>=0),
 content TEXT COLLATE "C" NOT NULL DEFAULT '',
 revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0)
);

CREATE TABLE core_navigation_links (
 id BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
 group_id TEXT COLLATE "C" NOT NULL REFERENCES core_navigation_groups(group_id) ON DELETE CASCADE,
 page_uid TEXT COLLATE "C" REFERENCES core_pages(uid) ON DELETE CASCADE,
 url TEXT COLLATE "C",
 label TEXT COLLATE "C" NOT NULL,
 position BIGINT NOT NULL CHECK(position>=0),
 CHECK((page_uid IS NULL)<>(url IS NULL)),
 UNIQUE(group_id,position)
);

CREATE TABLE core_page_blocks (
 id BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
 page_uid TEXT COLLATE "C" NOT NULL REFERENCES core_pages(uid) ON DELETE CASCADE,
 module_id TEXT COLLATE "C" NOT NULL,
 scope_key TEXT COLLATE "C" NOT NULL DEFAULT '',
 position BIGINT NOT NULL CHECK(position>=0),
 config_json TEXT COLLATE "C" NOT NULL DEFAULT '{}',
 enabled BIGINT NOT NULL DEFAULT 1 CHECK(enabled IN (0,1)),
 revision BIGINT NOT NULL DEFAULT 1,
 UNIQUE(page_uid,position)
);

CREATE TABLE "core_site_hosts" (
 origin TEXT COLLATE "C" PRIMARY KEY,
 locale TEXT COLLATE "C" NOT NULL CHECK(locale ~ '^[a-z]{2,3}(-[a-z0-9]{2,8})*$'),
 home_uid TEXT COLLATE "C" REFERENCES core_pages(uid) ON DELETE RESTRICT,
 revision BIGINT NOT NULL DEFAULT 1
);

CREATE TABLE core_content_documents (
 subject TEXT COLLATE "C" PRIMARY KEY,
 body TEXT COLLATE "C" NOT NULL,
 page_uid TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN length(subject)=32 THEN subject END) STORED
  REFERENCES core_pages(uid) ON DELETE CASCADE DEFERRABLE INITIALLY DEFERRED,
 entry_id TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN length(subject)=34 THEN subject END) STORED
  REFERENCES core_content_entries(entry_id) ON DELETE CASCADE DEFERRABLE INITIALLY DEFERRED,
 CHECK((length(subject)=32 AND subject !~ '[^0-9a-f]' AND (body IS JSON)) OR
       (length(subject)=34 AND substr(subject,1,2)='c-' AND substr(subject,3) !~ '[^0-9a-f]'))
);

CREATE TABLE core_content_pages (
 page_uid TEXT COLLATE "C" PRIMARY KEY REFERENCES core_pages(uid) ON DELETE RESTRICT,
 entry_id TEXT COLLATE "C" NOT NULL UNIQUE REFERENCES core_content_entries(entry_id) ON DELETE RESTRICT,
 presentation TEXT COLLATE "C" NOT NULL DEFAULT 'standard' CHECK(presentation IN ('standard','card'))
);

-- The same mutually deferred current-document and page-binding constraints.
ALTER TABLE core_content_entries ADD CONSTRAINT core_entry_document_fk FOREIGN KEY(entry_id) REFERENCES core_content_documents(subject) DEFERRABLE INITIALLY DEFERRED;
ALTER TABLE core_pages ADD CONSTRAINT core_page_document_fk FOREIGN KEY(document_subject) REFERENCES core_content_documents(subject) DEFERRABLE INITIALLY DEFERRED;
ALTER TABLE core_pages ADD CONSTRAINT core_page_binding_fk FOREIGN KEY(binding_uid) REFERENCES core_content_pages(page_uid) DEFERRABLE INITIALLY DEFERRED;

-- SQLite stores an integer or token in ANY. Preserve one logical identity
-- with canonical text storage plus an indexed, typed numeric projection.
CREATE TABLE core_history_snapshots (
 kind TEXT COLLATE "C" NOT NULL CHECK(kind IN ('material','page','template','translation')),
 subject TEXT COLLATE "C" NOT NULL,
 version TEXT COLLATE "C" NOT NULL,
 snapshot TEXT COLLATE "C" NOT NULL CHECK(snapshot IS JSON OBJECT),
 created_at BIGINT NOT NULL CHECK(created_at>=0),
 version_number BIGINT GENERATED ALWAYS AS (CASE WHEN kind IN ('material','translation') THEN CAST(version AS BIGINT) END) STORED,
 material_id TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN kind='material' THEN subject END) STORED REFERENCES core_content_entries(entry_id) ON DELETE CASCADE,
 captured_at BIGINT GENERATED ALWAYS AS (CASE WHEN kind='template' THEN cms_site.core_json_integer(snapshot,'updated') ELSE created_at END) STORED,
 base_token TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN kind='template' THEN cms_site.core_json_text(snapshot,'context','base') END) STORED,
 translation_page_uid TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN kind='translation' THEN cms_site.core_json_text(snapshot,'uid') END) STORED,
 CHECK((kind='material' AND subject ~ '^c-[0-9a-f]{32}$' AND version ~ '^[1-9][0-9]*$' AND version_number>0) OR
       (kind='page' AND subject ~ '^[0-9a-f]{32}$' AND version ~ '^[0-9]{8}-[0-9]{6}-[0-9]{6}-[0-9a-f]{8}$') OR
       (kind='template' AND subject ~ '^[0-9a-f]{64}$' AND version ~ '^[0-9a-f]{64}$') OR
       (kind='translation' AND subject ~ '^[0-9a-f]{64}$' AND version ~ '^[1-9][0-9]*$' AND version_number>0
        AND translation_page_uid IS NOT NULL AND translation_page_uid ~ '^[0-9a-f]{32}$'
        AND cms_site.core_json_text(snapshot,'locale') IS NOT NULL
        AND cms_site.core_json_integer(snapshot,'revision') IS NOT DISTINCT FROM version_number
        AND cms_site.core_json_integer(snapshot,'saved') IS NOT DISTINCT FROM created_at
        AND (cms_site.core_json_type(snapshot,'fields') IS NOT DISTINCT FROM 'null' OR
          (cms_site.core_json_type(snapshot,'fields') IS NOT DISTINCT FROM 'object'
           AND cms_site.core_json_text(snapshot,'fields','title') IS NOT NULL
           AND cms_site.core_json_text(snapshot,'fields','summary') IS NOT NULL
           AND cms_site.core_json_text(snapshot,'fields','body') IS NOT NULL)))),
 PRIMARY KEY(kind,subject,version)
);
CREATE INDEX core_history_numeric_order ON core_history_snapshots(kind,subject,version_number DESC) WHERE version_number IS NOT NULL;

CREATE TABLE core_content_translations (
 subject TEXT COLLATE "C" NOT NULL,
 locale TEXT COLLATE "C" NOT NULL CHECK(locale ~ '^[a-z]{2,3}(-[a-z0-9]{2,8})*$'),
 title TEXT COLLATE "C" NOT NULL DEFAULT '',
 summary TEXT COLLATE "C" NOT NULL DEFAULT '',
 body TEXT COLLATE "C" NOT NULL DEFAULT '',
 revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0),
 entry_id TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN length(subject)=34 THEN subject END) STORED REFERENCES core_content_entries(entry_id) ON DELETE CASCADE,
 page_uid TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN length(subject)=32 THEN subject END) STORED REFERENCES core_pages(uid) ON DELETE CASCADE,
 CHECK((length(subject)=34 AND substr(subject,1,2)='c-' AND substr(subject,3) !~ '[^0-9a-f]') OR
       (length(subject)=32 AND subject !~ '[^0-9a-f]')),
 CHECK(entry_id IS NULL OR revision=1),
 PRIMARY KEY(subject,locale),
 UNIQUE(entry_id,locale)
);

CREATE TABLE core_content_value_translations (
 type_key TEXT COLLATE "C" NOT NULL,
 entry_id TEXT COLLATE "C" NOT NULL,
 field_key TEXT COLLATE "C" NOT NULL,
 locale TEXT COLLATE "C" NOT NULL,
 value TEXT COLLATE "C" NOT NULL CHECK(value<>''),
 PRIMARY KEY(type_key,entry_id,field_key,locale),
 FOREIGN KEY(type_key,entry_id,field_key) REFERENCES core_content_values(type_key,entry_id,field_key) ON DELETE CASCADE,
 FOREIGN KEY(entry_id,locale) REFERENCES core_content_translations(entry_id,locale) ON DELETE CASCADE
);

CREATE TABLE core_site_sections (
 page_uid TEXT COLLATE "C" PRIMARY KEY REFERENCES core_pages(uid) ON DELETE RESTRICT,
 block_id BIGINT NOT NULL UNIQUE REFERENCES core_page_blocks(id) ON DELETE RESTRICT,
 preset TEXT COLLATE "C" NOT NULL,
 type_key TEXT COLLATE "C" NOT NULL REFERENCES core_content_types(type_key) ON DELETE RESTRICT,
 set_key TEXT COLLATE "C" NOT NULL REFERENCES core_content_sets(set_key) ON DELETE RESTRICT,
 host_origin TEXT COLLATE "C" REFERENCES core_site_hosts(origin) ON DELETE RESTRICT,
 route_path TEXT COLLATE "C" NOT NULL CHECK(substr(route_path,1,1)='/' AND strpos(route_path,'//')=0 AND (route_path='/' OR right(route_path,1)<>'/')),
 CHECK(host_origin IS NOT NULL OR route_path<>'/')
);

CREATE TABLE core_site_instances (
 block_id BIGINT PRIMARY KEY REFERENCES core_page_blocks(id) ON DELETE CASCADE,
 page_uid TEXT COLLATE "C" NOT NULL REFERENCES core_site_sections(page_uid) DEFERRABLE INITIALLY DEFERRED
);

CREATE TABLE core_content_role_templates (
 role_key TEXT COLLATE "C" PRIMARY KEY,
 title TEXT COLLATE "C" NOT NULL,
 permissions BIGINT NOT NULL CHECK(permissions BETWEEN 0 AND 63),
 CHECK(role_key<>'blocked' OR permissions=0),
 CHECK(role_key NOT IN ('member','reader') OR (permissions&28)=0)
);

CREATE TABLE core_content_access (
 type_key TEXT COLLATE "C" PRIMARY KEY REFERENCES core_content_types(type_key) ON DELETE CASCADE,
 visibility TEXT COLLATE "C" NOT NULL DEFAULT 'public' CHECK(visibility IN ('public','registered','assigned')),
 default_role TEXT COLLATE "C" NOT NULL DEFAULT 'member' CHECK(default_role IN ('reader','member','blocked')),
 revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0)
);

CREATE TABLE core_account_individual_scopes (
 account_id BIGINT NOT NULL REFERENCES core_account_individual(account_id) ON DELETE CASCADE,
 type_key TEXT COLLATE "C" NOT NULL REFERENCES core_content_access(type_key) ON DELETE CASCADE,
 permissions BIGINT NOT NULL CHECK(permissions BETWEEN 0 AND 63 AND (permissions=0 OR (permissions&32)<>0)),
 PRIMARY KEY(account_id,type_key)
);

CREATE TABLE core_placement_access (
 block_id BIGINT PRIMARY KEY REFERENCES core_page_blocks(id) ON DELETE CASCADE,
 mode TEXT COLLATE "C" NOT NULL DEFAULT 'local' CHECK(mode IN ('inherit','local')),
 visibility TEXT COLLATE "C" NOT NULL DEFAULT 'assigned' CHECK(visibility IN ('public','registered','assigned')),
 default_role TEXT COLLATE "C" NOT NULL DEFAULT 'blocked' CHECK(default_role IN ('reader','member','blocked')),
 revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0)
);

CREATE TABLE core_scoped_roles (
 scope_kind TEXT COLLATE "C" NOT NULL CHECK(scope_kind IN ('type','placement')),
 scope_key TEXT COLLATE "C" NOT NULL CHECK(scope_key<>''),
 role_key TEXT COLLATE "C" NOT NULL,
 title TEXT COLLATE "C" NOT NULL,
 permissions BIGINT NOT NULL CHECK(permissions BETWEEN 0 AND 63),
 type_key TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN scope_kind='type' THEN scope_key END) STORED REFERENCES core_content_access(type_key) ON DELETE CASCADE,
 block_id BIGINT GENERATED ALWAYS AS (CASE WHEN scope_kind='placement' THEN CAST(scope_key AS BIGINT) END) STORED REFERENCES core_placement_access(block_id) ON DELETE CASCADE,
 CHECK(scope_kind<>'placement' OR (block_id>0 AND CAST(block_id AS TEXT)=scope_key)),
 CHECK(role_key<>'blocked' OR permissions=0),
 CHECK(role_key NOT IN ('member','reader') OR (permissions&28)=0),
 PRIMARY KEY(scope_kind,scope_key,role_key)
);

CREATE TABLE core_scoped_role_assignments (
 scope_kind TEXT COLLATE "C" NOT NULL CHECK(scope_kind IN ('type','placement')),
 scope_key TEXT COLLATE "C" NOT NULL CHECK(scope_key<>''),
 principal_kind TEXT COLLATE "C" NOT NULL CHECK(principal_kind IN ('account','group')),
 principal_key TEXT COLLATE "C" NOT NULL CHECK(principal_key<>''),
 role_key TEXT COLLATE "C" NOT NULL,
 type_key TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN scope_kind='type' THEN scope_key END) STORED,
 block_id BIGINT GENERATED ALWAYS AS (CASE WHEN scope_kind='placement' THEN CAST(scope_key AS BIGINT) END) STORED,
 account_id BIGINT GENERATED ALWAYS AS (CASE WHEN principal_kind='account' THEN CAST(principal_key AS BIGINT) END) STORED REFERENCES core_accounts(id) ON DELETE CASCADE,
 group_id TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN principal_kind='group' THEN principal_key END) STORED REFERENCES core_group_records(site_group_id) ON DELETE CASCADE,
 CHECK(scope_kind<>'placement' OR (block_id>0 AND CAST(block_id AS TEXT)=scope_key)),
 CHECK(principal_kind<>'account' OR (account_id>0 AND CAST(account_id AS TEXT)=principal_key)),
 PRIMARY KEY(scope_kind,scope_key,principal_kind,principal_key),
 FOREIGN KEY(scope_kind,scope_key,role_key) REFERENCES core_scoped_roles(scope_kind,scope_key,role_key) ON DELETE CASCADE
);

CREATE TABLE core_site_branding (
 singleton BIGINT PRIMARY KEY CHECK(singleton=1),
 logo_path TEXT COLLATE "C" NOT NULL DEFAULT '',
 icon_path TEXT COLLATE "C" NOT NULL DEFAULT '',
 rss_block_id BIGINT REFERENCES core_page_blocks(id) ON DELETE SET NULL,
 json_block_id BIGINT REFERENCES core_page_blocks(id) ON DELETE SET NULL,
 revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0)
);

CREATE TABLE core_content_publications (
 seq BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
 entry_id TEXT COLLATE "C" NOT NULL UNIQUE REFERENCES core_content_entries(entry_id) ON DELETE CASCADE,
 opened_at BIGINT NOT NULL CHECK(opened_at>=0)
);

CREATE TABLE "core_content_delivery_receipts" (
 service TEXT COLLATE "C" NOT NULL CHECK(service ~ '^[a-z]([a-z0-9]|[._-][a-z0-9])*$'),
 channel TEXT COLLATE "C" NOT NULL CHECK(length(channel)>0),
 entry_id TEXT COLLATE "C" NOT NULL CHECK(length(entry_id)=34 AND substr(entry_id,1,2)='c-' AND substr(entry_id,3) !~ '[^0-9a-f]'),
 source TEXT COLLATE "C" NOT NULL,
 locale TEXT COLLATE "C" NOT NULL CHECK(locale ~ '^[a-z]{2,3}(-[a-z0-9]{2,8})*$'),
 entry_revision BIGINT NOT NULL CHECK(entry_revision>0),
 proof TEXT COLLATE "C" NOT NULL CHECK(length(proof)=64 AND proof !~ '[^0-9a-f]'),
 status TEXT COLLATE "C" NOT NULL CHECK(status IN ('pending','sent','rejected')),
 attempt TEXT COLLATE "C" NOT NULL CHECK(length(attempt)=32 AND attempt !~ '[^0-9a-f]'),
 message_id TEXT COLLATE "C",
 updated_at BIGINT NOT NULL,
 PRIMARY KEY(service,channel,entry_id)
);

CREATE TABLE core_content_import_receipts (
 source_key TEXT COLLATE "C" NOT NULL CHECK(length(source_key) BETWEEN 1 AND 63 AND substr(source_key,1,1) ~ '^[a-z]$' AND source_key !~ '[^a-z0-9_-]'),
 source_identity TEXT COLLATE "C" NOT NULL CHECK(length(source_identity)=64 AND source_identity !~ '[^a-f0-9]'),
 evidence_sha256 TEXT COLLATE "C" NOT NULL CHECK(length(evidence_sha256)=64 AND evidence_sha256 !~ '[^a-f0-9]'),
 source_url TEXT COLLATE "C" NOT NULL DEFAULT '',
 entry_id TEXT COLLATE "C" UNIQUE REFERENCES core_content_entries(entry_id) ON DELETE SET NULL,
 created_at BIGINT NOT NULL CHECK(created_at>=0),
 PRIMARY KEY(source_key,source_identity)
);

CREATE TABLE core_content_import_aliases (
 source_key TEXT COLLATE "C" NOT NULL,
 alias_hash TEXT COLLATE "C" NOT NULL CHECK(length(alias_hash)=64 AND alias_hash !~ '[^a-f0-9]'),
 source_identity TEXT COLLATE "C" NOT NULL,
 PRIMARY KEY(source_key,alias_hash),
 FOREIGN KEY(source_key,source_identity) REFERENCES core_content_import_receipts(source_key,source_identity) ON DELETE CASCADE
);

CREATE INDEX core_history_material ON core_history_snapshots(material_id) WHERE material_id IS NOT NULL;
CREATE INDEX core_history_translation_page ON core_history_snapshots(translation_page_uid,subject,version_number DESC) WHERE kind='translation';
CREATE INDEX core_history_template_order ON core_history_snapshots(kind,subject,captured_at DESC,version DESC,base_token) WHERE kind='template';
CREATE INDEX core_content_documents_page ON core_content_documents(page_uid) WHERE page_uid IS NOT NULL;
CREATE INDEX core_content_documents_entry ON core_content_documents(entry_id) WHERE entry_id IS NOT NULL;
-- Do not put an unbounded text value into a btree key. Retain the field/entry range; exact value predicates still check the canonical row.
CREATE INDEX core_content_values_field ON core_content_values(type_key,field_key,entry_id);
CREATE INDEX core_content_values_order ON core_content_values(type_key,field_key,order_key,entry_id) WHERE order_key IS NOT NULL;
CREATE INDEX core_content_links_target ON core_content_links(target_id,type_key,field_key,entry_id);
CREATE INDEX core_content_choice_values_option ON core_content_choice_values(type_key,field_key,option_key,entry_id);
CREATE INDEX core_content_sets_parent ON core_content_sets(parent_key,set_key);
CREATE INDEX core_content_members_entry ON core_content_members(entry_id,set_key);
CREATE INDEX core_content_entries_moderation ON core_content_entries(state,created_at,entry_id);
CREATE INDEX core_content_entries_position ON core_content_entries(type_key,position,entry_id);
CREATE INDEX core_content_entries_public ON core_content_entries(type_key,state,publish_at DESC,created_at DESC,entry_id) WHERE thread_id IS NULL;
CREATE INDEX core_content_reply_order ON core_content_entries(thread_id,reply_no DESC) WHERE thread_id IS NOT NULL;
CREATE INDEX core_media_public_path ON core_media_references(path,module_id,scope_key,record_key) WHERE public=1;
CREATE INDEX core_content_entries_moderation_type ON core_content_entries(type_key,state);
CREATE UNIQUE INDEX core_content_field_parameter ON core_content_fields(type_key,parameter_key);
CREATE INDEX core_content_parameter_uses ON core_content_fields(parameter_key,type_key);
CREATE INDEX core_content_reply_tree ON core_content_entries(thread_id,parent_reply,state,reply_no) WHERE thread_id IS NOT NULL;
CREATE INDEX core_translation_page_parent ON core_content_translations(page_uid) WHERE page_uid IS NOT NULL;
CREATE INDEX core_content_value_translations_locale ON core_content_value_translations(entry_id,locale,field_key);
CREATE INDEX core_pages_binding ON core_pages(binding_uid) WHERE binding_uid IS NOT NULL;
CREATE UNIQUE INDEX core_site_section_address ON core_site_sections((coalesce(host_origin,'')),route_path);
CREATE INDEX core_site_section_type ON core_site_sections(type_key);
CREATE INDEX core_site_section_set ON core_site_sections(set_key);
CREATE INDEX core_page_blocks_content_type ON core_page_blocks(cms_site.core_json_text(config_json,'type')) WHERE module_id='@content';
CREATE INDEX core_site_instances_page ON core_site_instances(page_uid,block_id);
CREATE INDEX core_scoped_roles_type ON core_scoped_roles(type_key,role_key);
CREATE INDEX core_scoped_roles_block ON core_scoped_roles(block_id,role_key);
CREATE INDEX core_scoped_role_actor ON core_scoped_role_assignments(account_id,scope_kind,scope_key);
CREATE INDEX core_scoped_role_group ON core_scoped_role_assignments(group_id,scope_kind,scope_key);
CREATE INDEX core_scoped_role_catalog ON core_scoped_role_assignments(scope_kind,scope_key,role_key);
CREATE INDEX core_scoped_role_type ON core_scoped_role_assignments(type_key,role_key,principal_kind);
CREATE INDEX core_scoped_role_block ON core_scoped_role_assignments(block_id,role_key,principal_kind);
CREATE INDEX core_delivery_status ON core_content_delivery_receipts(service,channel,status,updated_at);
CREATE INDEX core_content_import_alias_owner ON core_content_import_aliases(source_key,source_identity);
CREATE INDEX core_pages_order ON core_pages(position,uid);
CREATE INDEX core_navigation_links_page ON core_navigation_links(page_uid);
CREATE INDEX core_page_blocks_module ON core_page_blocks(module_id);
CREATE INDEX core_page_blocks_scope ON core_page_blocks(module_id,scope_key,enabled);

CREATE VIEW core_material_document_rows AS
 SELECT e.*,d.body FROM core_content_entries e JOIN core_content_documents d ON d.subject=e.entry_id OFFSET 0;
CREATE VIEW core_page_document_rows AS
 SELECT p.*,d.body AS body_json FROM core_pages p LEFT JOIN core_content_documents d ON d.subject=p.uid OFFSET 0;
CREATE VIEW core_content_roles AS SELECT type_key,role_key,title,permissions FROM core_scoped_roles WHERE scope_kind='type' OFFSET 0;
CREATE VIEW core_placement_roles AS SELECT block_id,role_key,title,permissions FROM core_scoped_roles WHERE scope_kind='placement' OFFSET 0;
CREATE VIEW core_content_account_roles AS SELECT type_key,account_id,role_key FROM core_scoped_role_assignments WHERE scope_kind='type' AND principal_kind='account' OFFSET 0;
CREATE VIEW core_content_group_roles AS SELECT type_key,group_id,role_key FROM core_scoped_role_assignments WHERE scope_kind='type' AND principal_kind='group' OFFSET 0;
CREATE VIEW core_placement_account_roles AS SELECT block_id,account_id,role_key FROM core_scoped_role_assignments WHERE scope_kind='placement' AND principal_kind='account' OFFSET 0;
CREATE VIEW core_placement_group_roles AS SELECT block_id,group_id,role_key FROM core_scoped_role_assignments WHERE scope_kind='placement' AND principal_kind='group' OFFSET 0;
INSERT INTO core_content_reply_counter(singleton,last_no) VALUES(1,0);
INSERT INTO core_content_role_templates(role_key,title,permissions) VALUES('administrator','scope_administrator',63);
INSERT INTO core_content_role_templates(role_key,title,permissions) VALUES('blocked','scope_blocked',0);
INSERT INTO core_content_role_templates(role_key,title,permissions) VALUES('editor','scope_editor',39);
INSERT INTO core_content_role_templates(role_key,title,permissions) VALUES('member','scope_member',35);
INSERT INTO core_content_role_templates(role_key,title,permissions) VALUES('moderator','scope_moderator',43);
INSERT INTO core_content_role_templates(role_key,title,permissions) VALUES('reader','scope_reader',32);
INSERT INTO core_site_branding(singleton) VALUES(1);
