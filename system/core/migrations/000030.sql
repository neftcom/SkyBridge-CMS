-- Individual permissions replace inherited roles only while the mode exists.
CREATE TABLE core_account_individual (
 account_id INTEGER PRIMARY KEY REFERENCES core_accounts(id) ON DELETE CASCADE
) STRICT;
CREATE TABLE core_account_individual_permissions (
 account_id INTEGER NOT NULL REFERENCES core_account_individual(account_id) ON DELETE CASCADE,
 permission TEXT NOT NULL CHECK(permission<>''),
 PRIMARY KEY(account_id,permission)
) STRICT, WITHOUT ROWID;
CREATE TABLE core_account_individual_scopes (
 account_id INTEGER NOT NULL REFERENCES core_account_individual(account_id) ON DELETE CASCADE,
 type_key TEXT NOT NULL REFERENCES core_content_access(type_key) ON DELETE CASCADE,
 permissions INTEGER NOT NULL CHECK(permissions BETWEEN 0 AND 63 AND (permissions=0 OR (permissions&32)<>0)),
 PRIMARY KEY(account_id,type_key)
) STRICT, WITHOUT ROWID;
CREATE TRIGGER core_account_individual_no_owner BEFORE INSERT ON core_account_individual
WHEN EXISTS(SELECT 1 FROM core_site_owner WHERE account_id=NEW.account_id)
BEGIN SELECT RAISE(ABORT,'Owner uses a separate session'); END;
CREATE TRIGGER core_account_individual_identity BEFORE UPDATE OF account_id ON core_account_individual
WHEN OLD.account_id<>NEW.account_id
BEGIN SELECT RAISE(ABORT,'Individual permission identity is immutable'); END;
