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
$guard="CREATE TRIGGER mod_fixture__immutable BEFORE UPDATE OF title ON mod_fixture__t
WHEN NEW.title IS NOT OLD.title AND (OLD.title='a;--b''c' OR OLD.title IS NULL)
BEGIN SELECT RAISE(ABORT,'Immutable; title'); END";
$steps=cms_module_migration_plan("CREATE TABLE mod_fixture__t(id INTEGER PRIMARY KEY,title TEXT); ".$guard."; CREATE INDEX mod_fixture__idx ON mod_fixture__t(title);",$p);
plan_ok(array_column($steps,'op')===['create-table','create-trigger','create-index']);
plan_ok($steps[1]['columns']===['title']&&$steps[1]['table']==='mod_fixture__t');
plan_deny($guard,true);
foreach([
    str_replace('mod_fixture__t','core_accounts',$guard),
    str_replace('BEFORE UPDATE','AFTER UPDATE',$guard),
    str_replace('RAISE(ABORT','RAISE(FAIL',$guard),
    str_replace('NEW.title IS NOT OLD.title','(SELECT title FROM core_accounts)=OLD.title',$guard),
    str_replace('NEW.title IS NOT OLD.title','lower(NEW.title)=OLD.title',$guard),
    str_replace('; END','; UPDATE core_accounts SET id=1; END',$guard),
    str_replace('mod_fixture__immutable','mod_other__immutable',$guard),
    $guard.'; DROP TABLE core_accounts'
] as $bad) plan_deny($bad,false);
$payments=dirname(__DIR__).'/modules/payments/schema.sql';
if(is_file($payments)) {
    $ops=cms_module_migration_plan(file_get_contents($payments),'mod_payments__');
    plan_ok(count(array_filter($ops,static fn($op)=>$op['op']==='create-trigger'))===3);
}
echo "PASS: $pass migration parser cases\n";
