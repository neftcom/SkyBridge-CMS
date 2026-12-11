<?php
// SPDX-License-Identifier: MIT
// Closed logical inventory of the current core and selected module schemas.
// This is qualification evidence, not an installed-site backup permission.
require_once __DIR__.'/postgresql/plan.php';

final class CmsPortableDataPlan {
    private const CORE=[
        'credentials'=>['core_account_challenges','core_user_sessions','core_native_device_requests','core_native_grants','core_native_refresh_spent'],
        'physical'=>['core_write_scopes'],
        'rebuildable'=>['core_title_index_state','core_title_index_postings'],
        'schema-receipt'=>['core_module_schema','core_module_migrations','core_module_objects','core_schema_migrations'],
        'history'=>['core_database_updates','core_operation_events','core_history_snapshots'],
        'quiesce'=>['core_scheduled_operations','core_calculation_items'],
        'reconcile'=>['core_content_types','core_content_fields','core_content_entries','core_content_reply_counter',
            'core_content_role_templates','core_content_access','core_scoped_roles','core_placement_access',
            'core_site_sections','core_site_instances','core_content_publications','core_service_trials','core_paid_entitlements','core_paid_uses'],
        'ordered'=>['core_group_records','core_group_memberships','core_content_sets','core_pages',
            'core_content_documents','core_content_pages','core_workspace_nodes','core_workspace_versions'],
        'rows'=>['core_accounts','core_rate_events','core_media_claims','core_media_references','core_site_owner',
            'core_records','core_record_rows','core_project_permissions','core_named_roles','core_named_role_permissions',
            'core_named_role_assignments','core_project_owner_offers','core_account_individual','core_account_individual_permissions',
            'core_content_parameters','core_content_values','core_content_links','core_content_choice_options','core_content_choice_values',
            'core_content_members','core_navigation_groups','core_navigation_links','core_page_blocks','core_site_hosts',
            'core_content_translations','core_content_value_translations','core_account_individual_scopes','core_scoped_role_assignments',
            'core_site_branding','core_content_delivery_receipts','core_content_import_receipts','core_content_import_aliases',
            'core_workspaces','core_file_payloads','core_file_payload_chunks','core_workspace_policies','core_workspace_grants']
    ];
    // SQL modules own these reviewed relations; record modules use the one
    // generated record/row contract; no-table modules still enter the plan.
    // Unknown table names fail closed, including new core or module versions.
    private const MODULE=[
        'ai-chat'=>['conversations'=>'quiesce','guest_sessions'=>'credentials','messages'=>'ordered','jobs'=>'quiesce','blocks'=>'rows'],
        'astro-calculations'=>['charts'=>'rows'],
        'astro-interpretation'=>['rule_sets'=>'rows'],
        'payments'=>['services'=>'rows','orders'=>'quiesce'],
        'sitemap'=>['connections'=>'rows','attempts'=>'quiesce','indexnow_catalog'=>'rows'],
        'text-library'=>['works'=>'rows','editions'=>'ordered','sections'=>'ordered','alignments'=>'rows',
            'search_postings'=>'projection','search_ready'=>'projection','notes'=>'rows','ai_grants'=>'rows',
            'ai_requests'=>'quiesce','studies'=>'quiesce','findings'=>'rows']
    ];
    // Every generated logical identity retains its high-water mark in both
    // engines. Current SQLite DDL uses AUTOINCREMENT for exactly these
    // relations; a plain rowid identity is not a portable sequence.
    private const IDENTITIES=[
        'core_accounts'=>['id','counter'],'core_navigation_links'=>['id','counter'],
        'core_page_blocks'=>['id','counter'],'core_content_publications'=>['seq','counter'],
        'core_operation_events'=>['event_id','counter'],'core_workspace_grants'=>['grant_id','counter'],
        'mod_ai_chat__messages'=>['id','counter'],'mod_sitemap__attempts'=>['sequence','counter'],
        'mod_text_library__works'=>['id','counter'],'mod_text_library__editions'=>['id','counter'],
        'mod_text_library__sections'=>['id','counter'],'mod_text_library__notes'=>['id','counter'],
        'mod_text_library__ai_requests'=>['id','counter'],'mod_text_library__studies'=>['id','counter'],
        'mod_text_library__findings'=>['id','counter']
    ];
    private static ?WeakMap $fixtures=null;
    public readonly CmsPostgresqlSchemaPlan $physical;
    public readonly array $tables;
    public readonly array $modules;
    public readonly string $sha256;
    private readonly array $sqliteObjects;

    public function __construct(array $ids) {
        if(PHP_SAPI!=='cli') throw new DomainException('CLI qualification only.');
        $this->physical=CmsPostgresqlSchemaPlan::create($ids);
        $this->modules=$this->physical->modules;
        $reference=$this->buildSqlite();
        $this->sqliteObjects=cms_sqlite_object_hashes($reference);
        $actual=array_column($reference->query("SELECT name,sql FROM main.sqlite_schema
            WHERE type='table' AND substr(name,1,7)<>'sqlite_' ORDER BY name")->fetchAll(),'sql','name');
        $expected=$this->physical->tables;unset($expected['core_write_scopes']);
        if(array_keys($actual)!==array_keys($expected)) throw new RuntimeException('Logical table inventory differs from physical ownership plan.');
        $core=[];
        foreach(self::CORE as $mode=>$names) foreach($names as $name) {
            if(isset($core[$name])) throw new LogicException('Duplicate core portable disposition.');
            $core[$name]=$mode;
        }
        $coreNames=array_keys(array_filter($this->physical->tables,static fn(string $owner)=>$owner==='@core'));
        $known=array_keys($core);sort($known,SORT_STRING);
        if($coreNames!==$known) throw new LogicException('Unclassified or obsolete core portable relation.');
        $dispositions=self::MODULE;
        $identities=self::IDENTITIES;
        foreach($this->modules as $id=>$m) {
            if($m['storage']!=='sql') continue;
            $declared=array_keys(array_filter($this->physical->tables,static fn(string $owner)=>$owner===$id));
            $package=cms_module_package($id);
            if (in_array('portable.json',$package['package_files']??[],true)) {
                $path=cms_package_directory($id).'/portable.json';
                if (realpath($path)!==$path || !is_file($path)) throw new RuntimeException('Invalid portable module policy: '.$id);
                $spec=json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
                if (!is_array($spec) || count($spec)!==2 || ($spec['format']??null)!==1 || !is_array($spec['tables']??null))
                    throw new LogicException('Invalid portable dispositions: '.$id);
                $dispositions[$id]=[];
                foreach ($spec['tables'] as $suffix=>$row) {
                    if (!is_string($suffix) || !preg_match('/^[a-z][a-z0-9_]*$/D',$suffix) || !is_array($row) ||
                        array_diff(array_keys($row),['mode','counter']) ||
                        !in_array($row['mode']??null,['rows','ordered','credentials','quiesce','projection'],true))
                        throw new LogicException('Invalid portable module table: '.$id);
                    $dispositions[$id][$suffix]=$row['mode'];
                    $name=$m['prefix'].$suffix;
                    unset($identities[$name]);
                    if (array_key_exists('counter',$row)) {
                        if (!is_string($row['counter']) || !preg_match('/^[a-z][a-z0-9_]*$/D',$row['counter']))
                            throw new LogicException('Invalid portable counter: '.$id);
                        $identities[$name]=[$row['counter'],'counter'];
                    }
                }
            }
            $policy=array_map(static fn(string $suffix)=>$m['prefix'].$suffix,array_keys($dispositions[$id]??[]));
            sort($policy,SORT_STRING);
            if($declared!==$policy) throw new LogicException('Unclassified or obsolete module portable relation: '.$id);
        }
        $tables=[];
        foreach($this->physical->tables as $name=>$owner) {
            if($owner==='@core') $mode=$core[$name];
            else {
                $m=$this->modules[$owner];$suffix=substr($name,strlen($m['prefix']));
                $mode=match($m['storage']) {
                    'records'=>in_array($suffix,['records','record_rows'],true)?'rows':throw new LogicException('Unexpected record relation.'),
                    'sql'=>$dispositions[$owner][$suffix]??throw new LogicException('Unknown module relation.'),
                    default=>throw new LogicException('Unexpected storage relation.')
                };
            }
            if($mode==='physical') {
                $tables[$name]=['owner'=>$owner,'mode'=>$mode,'columns'=>[],'generated'=>[],'primary'=>[],'identity'=>null,'foreign_keys'=>[],'triggers'=>[]];
                continue;
            }
            $columns=[];$generated=[];$primary=[];
            foreach($reference->query('PRAGMA main.table_xinfo('.cms_pg_identifier($name).')') as $c) {
                $column=$c['name'];cms_pg_identifier($column);
                $type=strtoupper($c['type']);$hidden=(int)$c['hidden'];
                if(in_array($hidden,[2,3],true)) {$generated[$column]=$type;continue;}
                if($hidden!==0) throw new LogicException('Unsupported hidden portable column.');
                $columns[$column]=match($type) {
                    'INTEGER'=>'integer','TEXT'=>'text','BLOB'=>'bytes',
                    'ANY'=>$name==='core_history_snapshots'&&$column==='version'?'history-version':throw new LogicException('Unreviewed dynamic column.'),
                    default=>throw new LogicException('Unsupported portable column type: '.$name.'.'.$column)
                };
                if((int)$c['pk']>0) $primary[(int)$c['pk']]=$column;
            }
            ksort($primary,SORT_NUMERIC);$primary=array_values($primary);
            if(!$columns||!$primary) throw new LogicException('Portable relation requires explicit primary identity.');
            $identity=$identities[$name]??null;
            $auto=preg_match('/\bAUTOINCREMENT\b/i',$actual[$name])===1;
            if($identity!==null) {
                [$column,$kind]=$identity;
                if($primary!==[$column]||($columns[$column]??null)!=='integer'||$kind!=='counter'||!$auto)
                    throw new LogicException('Portable identity contract changed: '.$name);
            } elseif($auto) throw new LogicException('Unclassified SQLite sequence: '.$name);
            $foreign=[];
            foreach($reference->query('PRAGMA main.foreign_key_list('.cms_pg_identifier($name).')') as $f) {
                if(!isset($expected[$f['table']])) throw new LogicException('Unowned logical foreign key.');
                $key=(int)$f['id'];$foreign[$key]['table']=$f['table'];
                $foreign[$key]['update']=$f['on_update'];$foreign[$key]['delete']=$f['on_delete'];
                $foreign[$key]['columns'][(int)$f['seq']]=[$f['from'],$f['to']];
            }
            $foreign=array_values($foreign);
            foreach($foreign as &$f) {ksort($f['columns'],SORT_NUMERIC);$f['columns']=array_values($f['columns']);}
            unset($f);usort($foreign,static fn(array $a,array $b)=>strcmp(cms_pg_schema_digest($a),cms_pg_schema_digest($b)));
            $triggers=cms_query($reference,"SELECT name FROM main.sqlite_schema WHERE type='trigger' AND tbl_name=? ORDER BY name",[$name])->fetchAll(PDO::FETCH_COLUMN);
            $tables[$name]=['owner'=>$owner,'mode'=>$mode,'columns'=>$columns,'generated'=>$generated,'primary'=>$primary,
                'identity'=>$identity,'foreign_keys'=>$foreign,'triggers'=>$triggers];
        }
        $this->tables=$tables;
        $this->sha256=cms_pg_schema_digest(['schema'=>$this->physical->version,'physical_plan'=>$this->physical->sha256,
            'modules'=>$this->modules,'tables'=>$tables]);
    }
    private function buildSqlite(): PDO {
        $db=cms_database_adapter('sqlite')->reference();cms_db_require_version($db);
        $packages=cms_module_installation_packages();
        cms_transaction($db,function(PDO $db) use($packages): void {
            foreach(cms_core_base_sql() as $sql) $db->exec($sql);
            foreach($this->modules as $id=>$m) {
                if($m['storage']==='none') continue;
                $db->exec(cms_module_current_sql($packages[$id]));
            }
        });
        return $db;
    }
    public function sqliteFixture(): PDO {
        $db=$this->buildSqlite();
        self::$fixtures??=new WeakMap();
        self::$fixtures[$db]=$this->sha256;
        return $db;
    }
    public function verifySqliteInside(PDO $db): void {
        if(!$db->inTransaction()||!(CmsDatabaseConnections::adapter($db) instanceof CmsSqliteAdapter)||
            (self::$fixtures[$db]??null)!==$this->sha256)
            throw new DomainException('An explicitly created private SQLite fixture is required.');
        // SQLite may expose an implicit empty temp schema and PDO may
        // represent the in-memory filename as NULL. Neither can authorize
        // an attached DB, a file-backed source or a shadowing temp object.
        $main=false;
        foreach($db->query('PRAGMA database_list') as $entry) {
            if($entry['name']==='main'&&!$main&&in_array($entry['file'],['',null],true)) {$main=true;continue;}
            if($entry['name']==='temp'&&in_array($entry['file'],['',null],true)) continue;
            throw new DomainException('Attached or file-backed SQLite database refused.');
        }
        if(!$main||(int)$db->query('PRAGMA foreign_keys')->fetchColumn()!==1)
            throw new DomainException('Isolated SQLite foreign-key contract required.');
        if($db->query('SELECT 1 FROM temp.sqlite_schema LIMIT 1')->fetchColumn()!==false)
            throw new DomainException('Temporary schema objects cannot shadow a transfer.');
        if(cms_sqlite_object_hashes($db)!==$this->sqliteObjects)
            throw new DomainException('Exact isolated SQLite reference schema required.');
        cms_db_integrity($db,true);
    }
    public function verifyPostgresqlInside(PDO $db,array $reference): array {
        $snapshot=$this->physical->verifyInside($db,$reference);
        $actual=[];
        foreach($db->query("SELECT c.relname AS relation,a.attname AS name,
            pg_catalog.format_type(a.atttypid,a.atttypmod) AS type,a.attgenerated,a.attidentity
            FROM pg_catalog.pg_attribute a JOIN pg_catalog.pg_class c ON c.oid=a.attrelid
            JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace
            WHERE n.nspname='cms_site' AND c.relkind='r' AND a.attnum>0 AND NOT a.attisdropped
            ORDER BY c.relname COLLATE \"C\",a.attnum") as $c) {
            if($c['attgenerated']!=='') continue;
            $actual[$c['relation']][$c['name']]=[$c['type'],$c['attidentity']];
        }
        foreach($this->tables as $name=>$spec) {
            if($spec['mode']==='physical') continue;
            $want=[];
            foreach($spec['columns'] as $column=>$kind) $want[$column]=[
                match($kind){'integer'=>'bigint','text','history-version'=>'text','bytes'=>'bytea'},
                ($spec['identity'][0]??null)===$column?'d':''
            ];
            $got=$actual[$name]??[];ksort($want,SORT_STRING);ksort($got,SORT_STRING);
            if($got!==$want) throw new RuntimeException('Native portable column/identity contract differs: '.$name);
        }
        return $snapshot;
    }
    public function exportedTables(): array {
        return array_filter($this->tables,static fn(array $s)=>!in_array($s['mode'],['physical','schema-receipt','credentials','rebuildable'],true));
    }
    public function summary(): array {
        $counts=[];foreach($this->tables as $s) $counts[$s['mode']]=($counts[$s['mode']]??0)+1;
        ksort($counts,SORT_STRING);
        return ['schema'=>$this->physical->version,'modules'=>count($this->modules),'tables'=>count($this->tables),
            'exported_tables'=>count($this->exportedTables()),'dispositions'=>$counts,'sha256'=>$this->sha256];
    }
}
