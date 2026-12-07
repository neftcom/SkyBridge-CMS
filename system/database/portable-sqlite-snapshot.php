<?php
// SPDX-License-Identifier: MIT
// Read-only source admission for an independently pinned, sanitized SQLite
// snapshot produced by the existing CMS backup service. Not a live database
// and never a restore target. No archive can select its own composition.
require_once __DIR__.'/portable-plan.php';
require_once dirname(__DIR__).'/storage/file-stream.php';

final class CmsPortableSqliteSnapshot {
    private function __construct(
        private readonly string $path,
        private readonly array $meta,
        private readonly array $identity,
        private readonly string $planHash,
        public readonly PDO $db
    ) {}
    public function __serialize(): array {throw new LogicException('Snapshot handle is not serializable.');}
    public function __unserialize(array $data): void {throw new LogicException('Snapshot handle is not serializable.');}

    public static function open(string $path,array $meta,CmsPortableDataPlan $plan): self {
        if(PHP_SAPI!=='cli'||array_keys($meta)!==['schema','bytes','sha256']||
            $meta['schema']!==CMS_DB_SCHEMA||!is_int($meta['bytes'])||$meta['bytes']<1||
            !is_string($meta['sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$meta['sha256']))
            throw new DomainException('Independent current SQLite snapshot receipt required.');
        $stat=cms_file_regular_stat($path);$dir=dirname($path);$permissions=@fileperms($dir);
        if(!$stat||realpath($dir)!==$dir||!is_int($permissions)||($permissions&0077)!==0||($stat['mode']&0077)!==0)
            throw new DomainException('Private snapshot file required.');
        self::checkFile($path,$meta,cms_file_stat_identity($stat));
        $db=cms_database_adapter('sqlite')->connect(['path'=>$path],true);
        cms_db_require_version($db);
        $source=new self($path,$meta,cms_file_stat_identity($stat),$plan->sha256,$db);
        cms_rollback_snapshot($db,fn(PDO $db)=>$source->verifyInside($db,$plan));
        $source->confirm();
        return $source;
    }
    private static function checkFile(string $path,array $meta,array $identity): void {
        $stat=cms_file_regular_stat($path);
        if(!$stat||($stat['mode']&0077)!==0||cms_file_stat_identity($stat)!==$identity)
            throw new RuntimeException('SQLite snapshot identity changed.');
        // A sealed physical snapshot must not depend on unpinned sidecars.
        foreach(['-wal','-shm','-journal'] as $suffix)
            if(file_exists($path.$suffix)||is_link($path.$suffix))
                throw new DomainException('SQLite snapshot has unsealed sidecars.');
        if(cms_file_measure_regular($path,$meta['bytes'])!==['bytes'=>$meta['bytes'],'sha256'=>$meta['sha256']])
            throw new RuntimeException('SQLite snapshot bytes differ from independent receipt.');
    }
    public function confirm(): void {
        self::checkFile($this->path,$this->meta,$this->identity);
    }
    public function verifyInside(PDO $db,CmsPortableDataPlan $plan): void {
        if($db!==$this->db||$plan->sha256!==$this->planHash||!$db->inTransaction()||
            !(CmsDatabaseConnections::adapter($db) instanceof CmsSqliteAdapter)||
            (int)$db->query('PRAGMA query_only')->fetchColumn()!==1||
            (int)$db->query('PRAGMA foreign_keys')->fetchColumn()!==1)
            throw new DomainException('Snapshot connection or composition differs.');
        $main=false;
        foreach($db->query('PRAGMA database_list') as $entry) {
            if($entry['name']==='main'&&!$main&&$entry['file']===$this->path) {$main=true;continue;}
            if($entry['name']==='temp'&&in_array($entry['file'],['',null],true)) continue;
            throw new DomainException('Attached or substituted snapshot database refused.');
        }
        if(!$main||$db->query('SELECT 1 FROM temp.sqlite_schema LIMIT 1')->fetchColumn()!==false)
            throw new DomainException('Snapshot namespace differs.');
        $this->confirm();
        cms_core_verify_schema($db,CMS_DB_SCHEMA);
        cms_db_integrity($db,true);
        // Compare with trusted current DDL for exactly the selected packages.
        $expected=cms_sqlite_object_hashes($plan->sqliteFixture());$actual=cms_sqlite_object_hashes($db);
        if($actual!==$expected) throw new DomainException('Snapshot has unreviewed physical objects.');
        $installed=array_column($db->query('SELECT * FROM core_module_schema ORDER BY module_id')->fetchAll(),null,'module_id');
        if(array_keys($installed)!==array_keys($plan->modules))
            throw new DomainException('Snapshot installed module inventory differs.');
        $packages=cms_module_installation_packages();
        foreach($plan->modules as $id=>$p) {
            $r=$installed[$id];$package=$packages[$id];
            if((int)$r['version']!==$p['version']||cms_module_schema_base($package)!==$p['version']||
                $r['storage']!==$p['storage']||$r['table_prefix']!==$p['prefix'])
                throw new DomainException('Snapshot module baseline differs: '.$id);
            $receipts=cms_query($db,'SELECT version,sha256 FROM core_module_migrations WHERE module_id=? ORDER BY version',[$id])->fetchAll();
            if($receipts!==[['version'=>$p['version'],'sha256'=>$p['logical_sha256']]])
                throw new DomainException('Snapshot logical module receipt differs: '.$id);
            $owned=cms_module_owned_objects($db,$id);
            cms_module_check_receipts($db,$package,$r,$actual,$receipts,$owned);
            $want=array_filter($expected,static fn(array $o,string $name)=>str_starts_with($name,$p['prefix']),ARRAY_FILTER_USE_BOTH);
            if($owned!==$want) throw new DomainException('Snapshot module object ownership differs: '.$id);
        }
        // Existing backup service removes live sessions and leases from its
        // physical copy. A direct, unsanitized live database is not admitted.
        foreach($plan->tables as $name=>$spec)
            if(in_array($spec['mode'],['credentials','rebuildable'],true)&&$db->query('SELECT 1 FROM main.'.cms_pg_identifier($name).' LIMIT 1')->fetchColumn()!==false)
                throw new DomainException('Snapshot still contains ephemeral credentials or derived projections.');
    }
}
