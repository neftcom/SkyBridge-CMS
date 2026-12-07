-- SPDX-License-Identifier: MIT
-- PostgreSQL physical candidate for the shared group/role/individual access
-- catalog of logical schema 67. Material and placement scopes follow their
-- actual content and page DDL. No partial schema is installable as a site.

CREATE TABLE core_group_records (
 kind TEXT COLLATE "C" NOT NULL CHECK(kind IN ('site','project','chat')),
 group_id TEXT COLLATE "C" NOT NULL,
 title TEXT COLLATE "C" NOT NULL,
 revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0),
 quota_bytes BIGINT NOT NULL DEFAULT 0 CHECK(quota_bytes>=0),
 owner_account_id BIGINT REFERENCES core_accounts(id) ON DELETE RESTRICT,
 chat_account_id BIGINT REFERENCES core_accounts(id) ON DELETE CASCADE,
 owner_member_state TEXT COLLATE "C" NOT NULL DEFAULT 'active' CHECK(owner_member_state='active'),
 state TEXT COLLATE "C" NOT NULL DEFAULT 'active' CHECK(state IN ('active','archived')),
 visibility TEXT COLLATE "C" NOT NULL DEFAULT 'private' CHECK(visibility IN ('private','public')),
 created_at BIGINT NOT NULL DEFAULT 0 CHECK(created_at>=0),
 site_group_id TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN kind='site' THEN group_id END) STORED UNIQUE,
 project_group_id TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN kind='project' THEN group_id END) STORED UNIQUE,
 chat_group_id TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN kind='chat' THEN group_id END) STORED UNIQUE,
 chat_private BIGINT GENERATED ALWAYS AS (CASE WHEN kind='chat' THEN CASE WHEN chat_account_id IS NOT NULL THEN 1 ELSE 0 END END) STORED,
 PRIMARY KEY(kind,group_id),
 UNIQUE(chat_group_id,chat_private),
 CHECK(kind='chat' OR chat_account_id IS NULL),
 CHECK((kind='site' AND owner_account_id IS NULL AND state='active' AND visibility='private' AND created_at=0)
 OR (kind='project' AND length(group_id)=32 AND group_id !~ '[^0-9a-f]' AND length(trim(title))>0
 AND quota_bytes=0 AND (state='archived' OR owner_account_id IS NOT NULL))
 OR (kind='chat' AND length(group_id)=32 AND group_id !~ '[^0-9a-f]' AND title='' AND revision=1
 AND quota_bytes=0 AND owner_account_id IS NULL AND state='active' AND visibility='private' AND created_at=0))
);

CREATE TABLE core_group_memberships (
 kind TEXT COLLATE "C" NOT NULL CHECK(kind IN ('site','project','chat')),
 group_id TEXT COLLATE "C" NOT NULL,
 account_id BIGINT NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 state TEXT COLLATE "C" NOT NULL DEFAULT 'active' CHECK(state IN ('invited','active','left')),
 role TEXT COLLATE "C" NOT NULL DEFAULT 'member' CHECK(role IN ('owner','member')),
 visible_after BIGINT NOT NULL DEFAULT 0 CHECK(visible_after>=0),
 read_through BIGINT NOT NULL DEFAULT 0 CHECK(read_through>=visible_after),
 invited_by BIGINT REFERENCES core_accounts(id) ON DELETE SET NULL,
 joined_at BIGINT CHECK(joined_at>=0),
 revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0),
 project_group_id TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN kind='project' THEN group_id END) STORED,
 CHECK((kind='site' AND state='active' AND invited_by IS NULL AND joined_at IS NULL AND revision=1)
 OR (kind='project' AND state IN ('invited','active') AND ((state='active')=(joined_at IS NOT NULL)))
 OR (kind='chat' AND joined_at IS NULL AND (state='active' OR role='member'))),
 CHECK(kind='chat' OR (role='member' AND visible_after=0 AND read_through=0)),
 PRIMARY KEY(kind,group_id,account_id),
 UNIQUE(kind,group_id,account_id,state),
 UNIQUE(project_group_id,account_id),
 FOREIGN KEY(kind,group_id) REFERENCES core_group_records(kind,group_id) ON DELETE CASCADE
);

-- Resolve the circular dependency without weakening the deferred owner FK.
ALTER TABLE core_group_records ADD CONSTRAINT core_group_owner_membership
 FOREIGN KEY(kind,group_id,owner_account_id,owner_member_state)
 REFERENCES core_group_memberships(kind,group_id,account_id,state)
 DEFERRABLE INITIALLY DEFERRED;

CREATE TABLE core_project_permissions (
 permission TEXT COLLATE "C" PRIMARY KEY
);
INSERT INTO core_project_permissions(permission) VALUES
 ('project.members.invite'),('project.members.manage'),('project.roles.manage'),
 ('project.files.read'),('project.files.download'),('project.files.create'),
 ('project.files.edit'),('project.files.rename'),('project.files.delete'),('project.files.share'),
 ('project.content.read'),('project.content.create'),('project.content.edit'),
 ('project.content.publish'),('project.content.delete');

CREATE TABLE core_named_roles (
 scope_kind TEXT COLLATE "C" NOT NULL CHECK(scope_kind IN ('site','project')),
 scope_key TEXT COLLATE "C" NOT NULL,
 role_id TEXT COLLATE "C" NOT NULL,
 title TEXT COLLATE "C" NOT NULL,
 revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0),
 project_group_id TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN scope_kind='project' THEN scope_key END) STORED REFERENCES core_group_records(project_group_id) ON DELETE CASCADE,
 CHECK((scope_kind='site' AND scope_key='') OR (scope_kind='project' AND scope_key<>'' AND length(role_id)>0 AND role_id !~ '[^a-z0-9_-]' AND length(trim(title))>0)),
 PRIMARY KEY(scope_kind,scope_key,role_id),
 UNIQUE(project_group_id,role_id)
);

CREATE TABLE core_named_role_permissions (
 scope_kind TEXT COLLATE "C" NOT NULL,
 scope_key TEXT COLLATE "C" NOT NULL,
 role_id TEXT COLLATE "C" NOT NULL,
 permission TEXT COLLATE "C" NOT NULL,
 project_permission TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN scope_kind='project' THEN permission END) STORED REFERENCES core_project_permissions(permission) ON DELETE RESTRICT,
 PRIMARY KEY(scope_kind,scope_key,role_id,permission),
 FOREIGN KEY(scope_kind,scope_key,role_id) REFERENCES core_named_roles(scope_kind,scope_key,role_id) ON DELETE CASCADE
);

CREATE TABLE core_named_role_assignments (
 scope_kind TEXT COLLATE "C" NOT NULL CHECK(scope_kind IN ('site','project')),
 scope_key TEXT COLLATE "C" NOT NULL,
 principal_kind TEXT COLLATE "C" NOT NULL CHECK(principal_kind IN ('account','group')),
 principal_key TEXT COLLATE "C" NOT NULL,
 role_id TEXT COLLATE "C" NOT NULL,
 account_id BIGINT GENERATED ALWAYS AS (CASE WHEN principal_kind='account' THEN CAST(principal_key AS BIGINT) END) STORED REFERENCES core_accounts(id) ON DELETE CASCADE,
 site_group_id TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN scope_kind='site' AND principal_kind='group' THEN principal_key END) STORED REFERENCES core_group_records(site_group_id) ON DELETE CASCADE,
 project_group_id TEXT COLLATE "C" GENERATED ALWAYS AS (CASE WHEN scope_kind='project' THEN scope_key END) STORED,
 CHECK((scope_kind='site' AND scope_key='') OR (scope_kind='project' AND scope_key<>'' AND principal_kind='account')),
 CHECK(principal_kind<>'account' OR (account_id>0 AND CAST(account_id AS TEXT)=principal_key)),
 PRIMARY KEY(scope_kind,scope_key,principal_kind,principal_key,role_id),
 FOREIGN KEY(scope_kind,scope_key,role_id) REFERENCES core_named_roles(scope_kind,scope_key,role_id) ON DELETE CASCADE,
 FOREIGN KEY(project_group_id,account_id) REFERENCES core_group_memberships(project_group_id,account_id) ON DELETE CASCADE
);

CREATE TABLE core_project_owner_offers (
 group_id TEXT COLLATE "C" PRIMARY KEY REFERENCES core_group_records(project_group_id) ON DELETE CASCADE,
 source_account_id BIGINT NOT NULL,
 target_account_id BIGINT NOT NULL,
 group_revision BIGINT NOT NULL CHECK(group_revision>0),
 created_at BIGINT NOT NULL CHECK(created_at>=0),
 CHECK(source_account_id<>target_account_id),
 FOREIGN KEY(group_id,source_account_id) REFERENCES core_group_memberships(project_group_id,account_id) ON DELETE CASCADE,
 FOREIGN KEY(group_id,target_account_id) REFERENCES core_group_memberships(project_group_id,account_id) ON DELETE CASCADE
);

CREATE TABLE core_account_individual (
 account_id BIGINT PRIMARY KEY REFERENCES core_accounts(id) ON DELETE CASCADE
);

CREATE TABLE core_account_individual_permissions (
 account_id BIGINT NOT NULL REFERENCES core_account_individual(account_id) ON DELETE CASCADE,
 permission TEXT COLLATE "C" NOT NULL CHECK(permission<>''),
 PRIMARY KEY(account_id,permission)
);

CREATE INDEX core_project_groups_owner ON core_group_records(owner_account_id) WHERE kind='project';
CREATE INDEX core_chat_account_owner ON core_group_records(chat_account_id) WHERE kind='chat' AND chat_account_id IS NOT NULL;
CREATE INDEX core_group_memberships_account ON core_group_memberships(account_id,kind,group_id);
CREATE UNIQUE INDEX core_chat_active_owner ON core_group_memberships(group_id) WHERE kind='chat' AND state='active' AND role='owner';
CREATE INDEX core_named_assignment_account ON core_named_role_assignments(account_id,scope_kind,scope_key);
CREATE INDEX core_named_assignment_project_member ON core_named_role_assignments(project_group_id,account_id) WHERE project_group_id IS NOT NULL;
CREATE INDEX core_named_assignment_role ON core_named_role_assignments(scope_kind,scope_key,role_id);
CREATE INDEX core_named_assignment_site_group ON core_named_role_assignments(site_group_id) WHERE site_group_id IS NOT NULL;

-- PostgreSQL simple views are otherwise writable. OFFSET 0 retains the
-- exact projection but disallows implicit INSERT/UPDATE/DELETE through it.
CREATE VIEW core_groups AS SELECT group_id,title,revision,quota_bytes FROM core_group_records WHERE kind='site' OFFSET 0;
CREATE VIEW core_project_groups AS SELECT group_id,title,owner_account_id,owner_member_state,state,visibility,revision,created_at FROM core_group_records WHERE kind='project' OFFSET 0;
CREATE VIEW core_account_groups AS SELECT account_id,group_id FROM core_group_memberships WHERE kind='site' OFFSET 0;
CREATE VIEW core_project_members AS SELECT group_id,account_id,state,invited_by,joined_at,revision FROM core_group_memberships WHERE kind='project' OFFSET 0;
CREATE VIEW core_chat_members AS SELECT m.group_id AS chat_id,m.account_id,m.invited_by,m.role,m.state,m.visible_after,m.read_through,m.revision,g.chat_account_id AS private_account
 FROM core_group_memberships m JOIN core_group_records g ON g.kind=m.kind AND g.group_id=m.group_id WHERE m.kind='chat' OFFSET 0;
CREATE VIEW core_roles AS SELECT role_id,title,revision FROM core_named_roles WHERE scope_kind='site' AND scope_key='' OFFSET 0;
CREATE VIEW core_project_roles AS SELECT scope_key AS group_id,role_id,title,revision FROM core_named_roles WHERE scope_kind='project' OFFSET 0;
CREATE VIEW core_role_permissions AS SELECT role_id,permission FROM core_named_role_permissions WHERE scope_kind='site' AND scope_key='' OFFSET 0;
CREATE VIEW core_project_role_permissions AS SELECT scope_key AS group_id,role_id,permission FROM core_named_role_permissions WHERE scope_kind='project' OFFSET 0;
CREATE VIEW core_account_roles AS SELECT account_id,role_id FROM core_named_role_assignments WHERE scope_kind='site' AND scope_key='' AND principal_kind='account' OFFSET 0;
CREATE VIEW core_group_roles AS SELECT site_group_id AS group_id,role_id FROM core_named_role_assignments WHERE scope_kind='site' AND scope_key='' AND principal_kind='group' OFFSET 0;
CREATE VIEW core_project_member_roles AS SELECT scope_key AS group_id,account_id,role_id FROM core_named_role_assignments WHERE scope_kind='project' AND principal_kind='account' OFFSET 0;

CREATE VIEW core_project_grant_candidates AS
 SELECT DISTINCT g.group_id,m.account_id,p.permission,a.banned_until
 FROM core_project_groups g JOIN core_project_members m USING(group_id)
 JOIN core_accounts a ON a.id=m.account_id
 JOIN core_project_member_roles r ON r.group_id=m.group_id AND r.account_id=m.account_id
 JOIN core_project_role_permissions p ON p.group_id=r.group_id AND p.role_id=r.role_id
 WHERE g.state='active' AND m.state='active' AND a.email_checked=1
 AND NOT EXISTS(SELECT 1 FROM core_site_owner o WHERE o.account_id=a.id)
 UNION
 SELECT g.group_id,m.account_id,p.permission,a.banned_until
 FROM core_project_groups g JOIN core_project_members m ON m.group_id=g.group_id AND m.account_id=g.owner_account_id
 JOIN core_accounts a ON a.id=m.account_id CROSS JOIN core_project_permissions p
 WHERE g.state='active' AND m.state='active' AND a.email_checked=1
 AND NOT EXISTS(SELECT 1 FROM core_site_owner o WHERE o.account_id=a.id);

CREATE FUNCTION core_group_identity_immutable_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.kind IS DISTINCT FROM NEW.kind OR OLD.group_id IS DISTINCT FROM NEW.group_id OR OLD.chat_account_id IS DISTINCT FROM NEW.chat_account_id THEN
        RAISE EXCEPTION 'Group identity is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_group_identity_immutable BEFORE UPDATE OF kind,group_id,chat_account_id ON core_group_records
FOR EACH ROW EXECUTE FUNCTION core_group_identity_immutable_fn();
CREATE FUNCTION core_private_chat_scope_insert_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.kind='chat' AND NEW.chat_account_id IS NOT NULL AND EXISTS(
        SELECT 1 FROM cms_site.core_group_memberships m WHERE m.kind='chat' AND m.group_id=NEW.group_id
        AND (m.account_id<>NEW.chat_account_id OR m.role<>'owner' OR m.state<>'active')) THEN
        RAISE EXCEPTION 'Private chat membership is restricted to its owner' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_private_chat_scope_insert BEFORE INSERT ON core_group_records
FOR EACH ROW EXECUTE FUNCTION core_private_chat_scope_insert_fn();
-- Shared trigger body for insert and update; the group identity is immutable.
CREATE FUNCTION core_private_chat_member_guard_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.kind='chat' AND EXISTS(
        SELECT 1 FROM cms_site.core_group_records g WHERE g.kind='chat' AND g.group_id=NEW.group_id
        AND g.chat_account_id IS NOT NULL
        AND (NEW.account_id<>g.chat_account_id OR NEW.role<>'owner' OR NEW.state<>'active')) THEN
        RAISE EXCEPTION 'Private chat membership is restricted to its owner' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_private_chat_member_insert BEFORE INSERT ON core_group_memberships
FOR EACH ROW EXECUTE FUNCTION core_private_chat_member_guard_fn();
CREATE TRIGGER core_private_chat_member_update BEFORE UPDATE OF state,role ON core_group_memberships
FOR EACH ROW EXECUTE FUNCTION core_private_chat_member_guard_fn();

CREATE FUNCTION core_membership_identity_immutable_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.kind IS DISTINCT FROM NEW.kind OR OLD.group_id IS DISTINCT FROM NEW.group_id OR OLD.account_id IS DISTINCT FROM NEW.account_id THEN
        RAISE EXCEPTION 'Membership identity is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_membership_identity_immutable BEFORE UPDATE OF kind,group_id,account_id ON core_group_memberships
FOR EACH ROW EXECUTE FUNCTION core_membership_identity_immutable_fn();
CREATE FUNCTION core_named_role_identity_immutable_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.scope_kind IS DISTINCT FROM NEW.scope_kind OR OLD.scope_key IS DISTINCT FROM NEW.scope_key OR OLD.role_id IS DISTINCT FROM NEW.role_id THEN
        RAISE EXCEPTION 'Role identity is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_named_role_identity_immutable BEFORE UPDATE OF scope_kind,scope_key,role_id ON core_named_roles
FOR EACH ROW EXECUTE FUNCTION core_named_role_identity_immutable_fn();
CREATE FUNCTION core_account_individual_no_owner_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF EXISTS(SELECT 1 FROM cms_site.core_site_owner WHERE account_id=NEW.account_id) THEN
        RAISE EXCEPTION 'Owner uses a separate session' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_account_individual_no_owner BEFORE INSERT ON core_account_individual
FOR EACH ROW EXECUTE FUNCTION core_account_individual_no_owner_fn();
CREATE FUNCTION core_account_individual_identity_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.account_id IS DISTINCT FROM NEW.account_id THEN
        RAISE EXCEPTION 'Individual permission identity is immutable' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_account_individual_identity BEFORE UPDATE OF account_id ON core_account_individual
FOR EACH ROW EXECUTE FUNCTION core_account_individual_identity_fn();
-- The generated event domain is not visible in BEFORE triggers. Use the
-- exact equivalent kind prefix and lock the existing resource revision.
CREATE FUNCTION core_project_groups_event_subject_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.kind LIKE 'project.%' THEN
        PERFORM 1 FROM cms_site.core_group_records
         WHERE kind='project' AND group_id=NEW.subject AND revision=NEW.revision FOR SHARE;
        IF NOT FOUND THEN
            RAISE EXCEPTION 'Invalid operation event resource or revision' USING ERRCODE='23514';
        END IF;
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_project_groups_event_subject BEFORE INSERT ON core_operation_events
FOR EACH ROW EXECUTE FUNCTION core_project_groups_event_subject_fn();
CREATE FUNCTION core_project_groups_event_delete_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.kind='project' AND EXISTS(SELECT 1 FROM cms_site.core_operation_events WHERE domain='project' AND subject=OLD.group_id) THEN
        RAISE EXCEPTION 'Resource has operation history' USING ERRCODE='23514';
    END IF;
    RETURN OLD;
END;
$$;
CREATE TRIGGER core_project_groups_event_delete BEFORE DELETE ON core_group_records
FOR EACH ROW EXECUTE FUNCTION core_project_groups_event_delete_fn();
