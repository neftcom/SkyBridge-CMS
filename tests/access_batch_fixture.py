"""Disposable common ACL SQL fixture; no production database access."""
from pathlib import Path
import sqlite3


def seed(root, tmp):
    path=Path(tmp)/'acl.sqlite3'
    db=sqlite3.connect(path,isolation_level=None)
    db.row_factory=sqlite3.Row
    db.executescript('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;')
    for name in ('schema.sql','module-store.sql','access-schema.sql','content-schema.sql','content-language.sql','site-sections.sql','content-pages.sql','content-access.sql'):
        db.executescript((root/'system/core'/name).read_text())
    for actor,checked in ((1,1),(2,1),(3,0),(4,1),(5,1)):
        db.execute('INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,?,1)',(actor,str(actor),str(actor)+'@example.test','fixture',checked))
    db.execute('INSERT INTO core_site_owner(singleton,account_id) VALUES(1,4)')
    for group in ('staff','reviewers','blocked-users'):
        db.execute('INSERT INTO core_group_records(kind,group_id,title) VALUES(\'site\',?,?)',(group,group))
    db.execute("INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES('site','','visitor','Visitor')")
    db.execute("INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','visitor','page.restricted'),('site','','visitor','files.private')")
    db.execute("INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES('site','','group','staff','visitor')")
    db.execute("INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES('site',1,'staff'),('site',1,'reviewers'),('site',2,'blocked-users'),('site',4,'staff')")
    db.execute("INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES('site','','account',2,'visitor')")
    return path, db
