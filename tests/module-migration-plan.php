<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/module-migration-plan.php';
$p='mod_fixture__';$pass=0;
function plan_ok(bool $yes): void {global $pass;if (!$yes) throw new RuntimeException('check failed');++$pass;}
function plan_deny(string $sql,bool $upgrade=true): void {try {cms_module_migration_plan($sql,'mod_fixture__',$upgrade);}catch(InvalidArgumentException|DomainException $e){plan_ok(true);return;}throw new RuntimeException('unexpected acceptance: '.$sql);}
$sql="CREATE TABLE mod_fixture__t (id INTEGER PRIMARY KEY, body TEXT DEFAULT 'x;y', owner INTEGER REFERENCES core_accounts(id) ON DELETE CASCADE ON UPDATE CASCADE) STRICT; CREATE INDEX mod_fixture__idx ON mod_fixture__t(body);";
plan_ok(array_column(cms_module_migration_plan($sql,$p),'op')===['create-table','create-index']);
$sql="ALTER TABLE mod_fixture__t ADD COLUMN title TEXT; UPDATE mod_fixture__t SET title=trim(body) WHERE title IS NULL; DROP INDEX mod_fixture__idx; ALTER TABLE mod_fixture__t RENAME COLUMN title TO caption; ALTER TABLE mod_fixture__t DROP COLUMN body; CREATE INDEX mod_fixture__idx ON mod_fixture__t(caption);";
plan_ok(array_column(cms_module_migration_plan($sql,$p,true),'op')===['alter-table','update','drop-index','alter-table','drop-column','create-index']);
foreach(['UPDATE mod_fixture__t SET title=1','DROP INDEX mod_fixture__idx','ALTER TABLE mod_fixture__t RENAME COLUMN a TO b','ALTER TABLE mod_fixture__t DROP COLUMN a'] as $s) plan_deny($s,false);
foreach(['UPDATE core_accounts SET login=1','UPDATE mod_other__t SET title=1','UPDATE mod_fixture__t SET title=(SELECT login FROM core_accounts)','UPDATE mod_fixture__t SET title=login FROM core_accounts','UPDATE OR REPLACE mod_fixture__t SET title=1','DROP INDEX core_pages_order','DROP TABLE mod_fixture__t','DELETE FROM mod_fixture__t','ALTER TABLE mod_fixture__t RENAME TO core_pages','CREATE TABLE mod_fixture__t AS SELECT * FROM core_accounts','CREATE INDEX mod_fixture__idx ON core_accounts(login)','CREATE TABLE mod_fixture__t (id INTEGER REFERENCES core_records)','ALTER TABLE mod_fixture__t DROP COLUMN a; ATTACH DATABASE \'x\' AS test','CREATE TRIGGER mod_fixture__t AFTER INSERT ON core_accounts BEGIN SELECT 1; END','UPDATE "mod_fixture__t" SET title=1'] as $s) plan_deny($s);
plan_ok(count(cms_module_migration_plan("UPDATE mod_fixture__t SET caption='a;DROP INDEX core_pages_order' --comment;\n;",$p,true))===1);
plan_ok(array_column(cms_module_migration_plan('ALTER TABLE mod_fixture__t EXPAND LOCALE;',$p,true),'op')===['expand-locale']);
plan_deny('ALTER TABLE mod_fixture__t EXPAND LOCALE',false);
plan_deny('ALTER TABLE core_accounts EXPAND LOCALE');
plan_deny('ALTER TABLE mod_other__t EXPAND LOCALE');
echo "PASS: $pass migration parser cases\n";
