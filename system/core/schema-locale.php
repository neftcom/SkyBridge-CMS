<?php
// SPDX-License-Identifier: MIT
// A single trusted schema operation expands the previous six-code CHECK.
// SQLite's documented create/copy/drop/rename procedure; never writable_schema.
const CMS_LOCALE_OLD_CHECK="locale IN ('ru','en','de','fr','it','be')";
const CMS_LOCALE_SQL_CHECK="instr(locale,char(0))=0 AND locale NOT GLOB '*[^a-z0-9-]*' AND (locale GLOB '[a-z][a-z]' OR locale GLOB '[a-z][a-z][a-z]' OR locale GLOB '[a-z][a-z]-*' OR locale GLOB '[a-z][a-z][a-z]-*') AND substr(locale,-1)<>'-' AND locale NOT GLOB '*--*' AND locale NOT GLOB '*-?-*' AND locale NOT GLOB '*-?' AND locale NOT GLOB '*-[a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9]*'";
function cms_schema_expand_locale(PDO $db,string $table): void {
    if (!$db->inTransaction()||!preg_match('/^[a-z][a-z0-9_]*$/D',$table)) throw new LogicException('Locale schema transaction required.');
    $temp='cms_locale_rebuild';$q='"'.$table.'"';$next='"'.$temp.'"';
    if ($db->query("SELECT 1 FROM sqlite_schema WHERE name='$temp' UNION ALL SELECT 1 FROM sqlite_temp_schema WHERE name IN ('$temp','$table')")->fetchColumn()!==false)
        throw new RuntimeException('Locale migration table already exists.');
    $sql=cms_query($db,"SELECT sql FROM sqlite_schema WHERE type='table' AND name=?",[$table])->fetchColumn();
    if (!is_string($sql)) throw new RuntimeException('Locale migration source table missing.');
    $sql=str_replace(CMS_LOCALE_OLD_CHECK,CMS_LOCALE_SQL_CHECK,$sql,$count);
    if ($count!==1) throw new RuntimeException('Unexpected locale source constraint.');
    $sql=preg_replace('/^CREATE TABLE (?:"'.preg_quote($table,'/').'"|'.preg_quote($table,'/').')(?=\s*\()/D','CREATE TABLE '.$next,$sql,1,$count);
    if ($count!==1||!is_string($sql)) throw new RuntimeException('Unexpected locale source DDL.');
    $rows=(int)$db->query('SELECT count(*) FROM '.$q)->fetchColumn();
    // Fresh empty tables may be rebuilt with foreign keys enabled. Populated
    // tables require the offline checkpointed transaction, never cascaded DROP.
    if ($rows>0&&(int)$db->query('PRAGMA foreign_keys')->fetchColumn()!==0)
        throw new RuntimeException('Populated locale table requires offline schema rebuild.');
    $objects=cms_query($db,"SELECT sql FROM sqlite_schema WHERE tbl_name=? AND type IN ('index','trigger') AND sql IS NOT NULL ORDER BY type,name",[$table])->fetchAll(PDO::FETCH_COLUMN);
    $autoincrement=str_contains($sql,'AUTOINCREMENT');
    $seq=$autoincrement?cms_query($db,'SELECT seq FROM sqlite_sequence WHERE name=?',[$table])->fetchColumn():false;
    $legacy=(int)$db->query('PRAGMA legacy_alter_table')->fetchColumn();
    $db->exec('PRAGMA legacy_alter_table=ON');
    try {
        $db->exec($sql);
        $db->exec('INSERT INTO '.$next.' SELECT * FROM '.$q);
        if ((int)$db->query('SELECT count(*) FROM '.$next)->fetchColumn()!==$rows||
            $db->query('SELECT * FROM '.$q.' EXCEPT SELECT * FROM '.$next)->fetch()!==false||
            $db->query('SELECT * FROM '.$next.' EXCEPT SELECT * FROM '.$q)->fetch()!==false)
            throw new RuntimeException('Locale migration copy mismatch.');
        $db->exec('DROP TABLE '.$q);
        $db->exec('ALTER TABLE '.$next.' RENAME TO '.$q);
        foreach($objects as $ddl) $db->exec($ddl);
        if ($autoincrement) {
            cms_query($db,'DELETE FROM sqlite_sequence WHERE name=?',[$table]);
            if ($seq!==false) cms_query($db,'INSERT INTO sqlite_sequence(name,seq) VALUES(?,?)',[$table,(int)$seq]);
        }
        if ($db->query('PRAGMA foreign_key_check')->fetch()!==false) throw new RuntimeException('Locale migration foreign key mismatch.');
    } finally {$db->exec('PRAGMA legacy_alter_table='.$legacy);}
}
