-- Project-specific permission policy and ownership offers.
-- Group identities and membership are stored in the shared core catalog.
-- This projection is a local capability ceiling, not a resource grant. The
-- domain service must still check site/module policy, resource ACL and session.
-- The supplied current time is used by the caller, not persisted in a cache.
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

-- Project lifecycle additions. Audit records outlive the account and cannot
-- be removed by deleting a group. No credentials or file contents are logged.
-- Keep domain referential integrity without a separate event repository.
CREATE TRIGGER core_project_groups_event_subject BEFORE INSERT ON core_operation_events
WHEN NEW.domain='project' AND NOT EXISTS(SELECT 1 FROM core_project_groups WHERE group_id=NEW.subject AND revision=NEW.revision)
BEGIN SELECT RAISE(ABORT,'Invalid operation event resource or revision'); END;
CREATE TRIGGER core_project_groups_event_delete BEFORE DELETE ON core_group_records
WHEN OLD.kind='project' AND EXISTS(SELECT 1 FROM core_operation_events WHERE domain='project' AND subject=OLD.group_id)
BEGIN SELECT RAISE(ABORT,'Resource has operation history'); END;


CREATE TABLE core_project_owner_offers (
 group_id TEXT PRIMARY KEY REFERENCES core_group_records(project_group_id) ON DELETE CASCADE,
 source_account_id INTEGER NOT NULL,
 target_account_id INTEGER NOT NULL,
 group_revision INTEGER NOT NULL CHECK(group_revision>0),
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 CHECK(source_account_id<>target_account_id),
 FOREIGN KEY(group_id,source_account_id) REFERENCES core_group_memberships(project_group_id,account_id) ON DELETE CASCADE,
 FOREIGN KEY(group_id,target_account_id) REFERENCES core_group_memberships(project_group_id,account_id) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
