<?php
// SPDX-License-Identifier: MIT
// Candidate recovery of owned identity sequences after explicit-ID restore.
// No setval (nontransactional). Only the disposable offline fixture can
// change counters; live site restore still requires a verified checkpoint.
require_once __DIR__.'/plan.php';
function cms_pg_fixture_exclusive_inside(PDO $db): void {
        cms_pg_fixture_owner_inside($db);
        // Close admission before draining sessions, not merely an observation
        // that nobody else happens to be connected at a particular instant.
        if((int)$db->query("SELECT datconnlimit FROM pg_catalog.pg_database WHERE datname=current_database()")->fetchColumn()!==0)
            throw new DomainException('Offline sequence recovery requires closed database admission.');
        $db->query('SELECT pg_catalog.pg_stat_clear_snapshot()')->closeCursor();
        if($db->query("SELECT 1 FROM pg_catalog.pg_stat_activity WHERE datname=current_database() AND pid<>pg_backend_pid() LIMIT 1")->fetchColumn()!==false)
            throw new DomainException('Offline sequence recovery requires exclusive database use.');
}
function cms_pg_fixture_reseed_inside(PDO $db,CmsPostgresqlSchemaPlan $plan,array $reference,array $minimumNext=[]): array {
    cms_pg_fixture_owner_inside($db);$plan->verifyInside($db,$reference);
    cms_pg_fixture_exclusive_inside($db);
    $sequences=cms_pg_schema_catalogue($db,static fn(PDO $db)=>cms_pg_schema_sequences($db));
    $known=array_column($sequences,null,'name');
    foreach($minimumNext as $name=>$next) {
        if(!is_string($name)||!isset($known[$name])||!is_int($next)||$next<1)
            throw new InvalidArgumentException('Unknown or invalid source identity floor.');
    }
    $tables=[];
    foreach($sequences as $s) {
        if(!isset($plan->tables[$s['relation']])||$s['deptype']!=='i'||$s['type']!=='bigint'||
            (int)$s['seqincrement']!==1||(int)$s['seqcache']!==1||$s['seqcycle']||
            (int)$s['seqmin']!==1||(int)$s['seqstart']!==1||(int)$s['seqmax']!==PHP_INT_MAX)
            throw new DomainException('Unsupported identity sequence recovery contract.');
        $tables[$s['relation']]=true;
    }
    ksort($tables,SORT_STRING);
    foreach($tables as $table=>$_)
        $db->exec('LOCK TABLE cms_site.'.cms_pg_identifier($table).' IN ACCESS EXCLUSIVE MODE');
    cms_pg_fixture_exclusive_inside($db);
    $restart=[];
    foreach($sequences as $s) {
        $seq=cms_pg_identifier($s['name']);$table=cms_pg_identifier($s['relation']);$column=cms_pg_identifier($s['column']);
        $state=$db->query("SELECT last_value,is_called FROM cms_site.$seq")->fetch();
        $max=$db->query("SELECT coalesce(max($column),0) FROM cms_site.$table")->fetchColumn();
        if(!$state||!is_int($state['last_value'])||!is_bool($state['is_called'])||!is_int($max)||
            $state['last_value']<1||$max===PHP_INT_MAX||($state['is_called']&&$state['last_value']===PHP_INT_MAX))
            throw new DomainException('Identity sequence exhausted or invalid.');
        $current=$state['last_value']+($state['is_called']?1:0);
        $next=max($current,$max+1,$minimumNext[$s['name']]??1);
        // Keep the existing high-water mark, including deleted rows. The
        // old sequence state and every change participate in the transaction.
        if($next>$current) $restart[$s['name']]=$next;
    }
    foreach($restart as $name=>$next)
        if($db->exec('ALTER SEQUENCE cms_site.'.cms_pg_identifier($name).' RESTART WITH '.$next)===false)
            throw new RuntimeException('Identity recovery failed.');
    $plan->verifyInside($db,$reference);
    return $restart;
}


// Shared native row reconstruction boundary for the portable and full-state
// recovery paths. The caller must own a freshly built disposable target;
// this never disables system triggers, FK checks or live enforcement.
function cms_pg_fixture_restore_rows_inside(PDO $db,CmsPostgresqlSchemaPlan $plan,array $reference,callable $load): void {
    cms_pg_fixture_exclusive_inside($db);$plan->verifyInside($db,$reference);
    $db->exec('SET LOCAL search_path TO cms_site,pg_catalog,pg_temp');
    $foreign=[];$triggerTables=[];
    foreach($db->query("SELECT t.relname AS relation,c.conname,c.condeferrable,c.condeferred
        FROM pg_catalog.pg_constraint c JOIN pg_catalog.pg_class t ON t.oid=c.conrelid
        JOIN pg_catalog.pg_namespace n ON n.oid=t.relnamespace
        WHERE n.nspname='cms_site' AND c.contype='f'
        ORDER BY t.relname COLLATE \"C\",c.conname COLLATE \"C\"") as $c) {
        if(!isset($plan->tables[$c['relation']])||!is_bool($c['condeferrable'])||!is_bool($c['condeferred']))
            throw new DomainException('Unexpected fixture foreign key.');
        if(!$c['condeferrable']) $foreign[]=[$c['relation'],$c['conname']];
    }
    foreach($db->query("SELECT c.relname AS relation,t.tgname,t.tgenabled
        FROM pg_catalog.pg_trigger t JOIN pg_catalog.pg_class c ON c.oid=t.tgrelid
        JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace
        WHERE n.nspname='cms_site' AND NOT t.tgisinternal
        ORDER BY c.relname COLLATE \"C\",t.tgname COLLATE \"C\"") as $t) {
        if(!isset($plan->tables[$t['relation']])||$t['tgenabled']!=='O')
            throw new DomainException('Unexpected fixture trigger state.');
        $triggerTables[$t['relation']]=true;
    }
    foreach(array_keys($triggerTables) as $table)
        $db->exec('ALTER TABLE cms_site.'.cms_pg_identifier($table).' DISABLE TRIGGER USER');
    foreach($foreign as [$table,$name])
        $db->exec('ALTER TABLE cms_site.'.cms_pg_identifier($table).' ALTER CONSTRAINT '.cms_pg_identifier($name).' DEFERRABLE INITIALLY DEFERRED');
    $db->exec('SET CONSTRAINTS ALL DEFERRED');
    $load();
    $db->exec('SET CONSTRAINTS ALL IMMEDIATE');
    foreach($foreign as [$table,$name])
        $db->exec('ALTER TABLE cms_site.'.cms_pg_identifier($table).' ALTER CONSTRAINT '.cms_pg_identifier($name).' NOT DEFERRABLE INITIALLY IMMEDIATE');
    foreach(array_keys($triggerTables) as $table)
        $db->exec('ALTER TABLE cms_site.'.cms_pg_identifier($table).' ENABLE TRIGGER USER');
    cms_pg_fixture_exclusive_inside($db);$plan->verifyInside($db,$reference);
}
