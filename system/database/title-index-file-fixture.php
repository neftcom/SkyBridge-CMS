<?php
// SPDX-License-Identifier: MIT
// Private file qualification only; no existing site path is accepted.
trait CmsTitleIndexFileFixture {
    // Verify the exact current core schema in the owned file fixture.
    private static function fileSchemaInside(PDO $db): void {
        if(!$db->inTransaction()) throw new LogicException('Index schema transaction required.');
        $reference=cms_database_adapter('sqlite')->reference();
        foreach(cms_core_base_sql() as $sql) $reference->exec($sql);
        if(cms_sqlite_schema_version($db)!==CMS_DB_SCHEMA||
            cms_sqlite_object_hashes($db)!==cms_sqlite_object_hashes($reference)||
            (int)$db->query('PRAGMA foreign_keys')->fetchColumn()!==1||
            $db->query('SELECT 1 FROM temp.sqlite_schema LIMIT 1')->fetchColumn()!==false)
            throw new DomainException('Exact private core and index schema required.');
        cms_core_check_receipts($db,CMS_DB_SCHEMA);
        cms_db_integrity($db,true);
    }
    // A caller cannot supply a path or an existing connection. The only
    // file-backed admission is a newly created, private, disposable database
    // with an independently verified core+index schema on both connections.
    // The ordinary openFixtureInside() continues to refuse any file.
    public static function withSqliteFileFixture(string $journal,Closure $run): mixed {
        if(PHP_SAPI!=='cli'||!in_array($journal,['delete','wal'],true))
            throw new DomainException('Private SQLite qualification only.');
        $tmp=realpath(sys_get_temp_dir());
        if($tmp===false) throw new RuntimeException('Private temporary root unavailable.');
        $dir=$tmp.'/cms-db-crash-'.bin2hex(random_bytes(12));
        if(!mkdir($dir,0700)) throw new RuntimeException('Private index fixture directory unavailable.');
        $file=$dir.'/site.sqlite3';
        $db=null;$other=null;$index=null;$second=null;
        try {
            if(realpath($dir)!==$dir||(fileperms($dir)&0077)!==0) throw new RuntimeException('Invalid fixture directory.');
            $fp=fopen($file,'xb');
            if(!$fp) throw new RuntimeException('Private index fixture file unavailable.');
            fclose($fp);
            if(!chmod($file,0600)||realpath($file)!==$file) throw new RuntimeException('Invalid fixture file.');
            $adapter=cms_database_adapter('sqlite');
            $db=$adapter->connect(['path'=>$file,'busy_timeout'=>150]);cms_db_require_version($db);
            if(strtolower((string)$db->query('PRAGMA journal_mode='.$journal)->fetchColumn())!==$journal)
                throw new RuntimeException('Requested fixture journal unavailable.');
            $db->exec('PRAGMA synchronous=FULL');
            cms_transaction($db,static function(PDO $db): void {
                cms_core_install_inside($db);
                self::fileSchemaInside($db);
            });
            $other=$adapter->connect(['path'=>$file,'busy_timeout'=>150]);
            $other->exec('PRAGMA synchronous=FULL');
            cms_rollback_snapshot($other,static fn(PDO $db)=>self::fileSchemaInside($db));
            $index=new self($db);$second=new self($other);
            $result=$run($db,$index,$other,$second,$file);
            if($db->inTransaction()||$other->inTransaction())
                throw new LogicException('Fixture callback left an active transaction.');
            cms_rollback_snapshot($db,static fn(PDO $db)=>self::fileSchemaInside($db));
            return $result;
        } finally {
            if($other?->inTransaction()) $other->rollBack();
            if($db?->inTransaction()) $db->rollBack();
            unset($index,$second,$other,$db);
            foreach(['','-journal','-wal','-shm'] as $suffix)
                if(is_file($file.$suffix)||is_link($file.$suffix)) unlink($file.$suffix);
            rmdir($dir);
        }
    }
}
