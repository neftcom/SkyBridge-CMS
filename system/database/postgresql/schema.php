<?php
// SPDX-License-Identifier: MIT
// Native metadata, never a dump of user rows or a source of executable SQL.
// The approved reference and observed catalogue are distinct. No installed
// receipt can certify itself. This is a candidate, not an installer grant.
require_once dirname(__DIR__).'/adapter.php';

function cms_pg_schema_transaction(PDO $db): void {
    if (!(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter)||
        !$db->inTransaction()||$db->query('SHOW transaction_isolation')->fetchColumn()!=='serializable')
        throw new LogicException('PostgreSQL serializable schema snapshot required.');
}
function cms_pg_schema_digest(array $value): string {
    return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}
// Catalogue definition deparsers are search_path sensitive. Fix their
// environment locally and restore the caller's settings, including on a
// semantic rejection. If SQL aborted the transaction, its owner rolls back.
function cms_pg_schema_catalogue(PDO $db,callable $read): mixed {
    cms_pg_schema_transaction($db);
    $prior=$db->query("SELECT current_setting('search_path') AS path,
        current_setting('quote_all_identifiers') AS quoting,
        current_setting('standard_conforming_strings') AS strings")->fetch();
    $db->exec("SET LOCAL search_path TO pg_catalog, pg_temp;
        SET LOCAL quote_all_identifiers TO off; SET LOCAL standard_conforming_strings TO on");
    $failed=false;
    try {return $read($db);}
    catch(Throwable $e) {$failed=true;throw $e;}
    finally {
        try {
            cms_query($db,"SELECT set_config('search_path',?,true),set_config('quote_all_identifiers',?,true),
                set_config('standard_conforming_strings',?,true)",[$prior['path'],$prior['quoting'],$prior['strings']])->closeCursor();
        } catch(Throwable $e) {if(!$failed) throw $e;}
    }
}
function cms_pg_schema_objects_inside(PDO $db): array {
    return cms_pg_schema_catalogue($db,static function(PDO $db): array {
        $objects=[];
        // Object keys and dependencies use names, not ephemeral cluster OIDs.
        // Keep only hashes, object kind and owning relation in the result.
        $add=static function(string $kind,string $name,string $relation,array $definition) use(&$objects): void {
            $key=$kind.':'.$name;
            if(isset($objects[$key])) throw new RuntimeException('Duplicate physical schema object.');
            $objects[$key]=['type'=>$kind,'name'=>$name,'relation'=>$relation,'sha256'=>cms_pg_schema_digest($definition)];
        };
        $ns=$db->query("SELECT n.nspname AS name,pg_get_userbyid(n.nspowner) AS owner,n.nspacl::text AS acl
            FROM pg_namespace n WHERE n.nspname='cms_site'")->fetch();
        if(!$ns) throw new RuntimeException('Physical site schema unavailable.');
        $add('schema','cms_site','',$ns);
        // Reject new physical object families instead of ignoring them. The
        // current candidate is restricted to regular tables/views, indexes,
        // owned identity sequences, ordinary functions and their row types.
        $unsupported=$db->query("SELECT 1 FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace
            WHERE n.nspname='cms_site' AND c.relkind NOT IN ('r','v','S','i')
            UNION ALL SELECT 1 FROM pg_type t JOIN pg_namespace n ON n.oid=t.typnamespace
            LEFT JOIN pg_type e ON e.oid=t.typelem
            LEFT JOIN pg_class c ON c.oid=CASE WHEN t.typrelid<>0 THEN t.typrelid ELSE e.typrelid END
            WHERE n.nspname='cms_site' AND (c.oid IS NULL OR c.relnamespace<>n.oid OR c.relkind NOT IN ('r','v','S'))
            UNION ALL SELECT 1 FROM pg_policy p JOIN pg_class c ON c.oid=p.polrelid JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='cms_site'
            UNION ALL SELECT 1 FROM pg_rewrite r JOIN pg_class c ON c.oid=r.ev_class JOIN pg_namespace n ON n.oid=c.relnamespace
                WHERE n.nspname='cms_site' AND (c.relkind<>'v' OR r.rulename<>'_RETURN')
            UNION ALL SELECT 1 FROM pg_proc p JOIN pg_namespace n ON n.oid=p.pronamespace WHERE n.nspname='cms_site' AND p.prokind<>'f'
            UNION ALL SELECT 1 FROM pg_collation c JOIN pg_namespace n ON n.oid=c.collnamespace WHERE n.nspname='cms_site'
            UNION ALL SELECT 1 FROM pg_extension e JOIN pg_namespace n ON n.oid=e.extnamespace WHERE n.nspname='cms_site'
            UNION ALL SELECT 1 FROM pg_operator o JOIN pg_namespace n ON n.oid=o.oprnamespace WHERE n.nspname='cms_site'
            UNION ALL SELECT 1 FROM pg_opclass o JOIN pg_namespace n ON n.oid=o.opcnamespace WHERE n.nspname='cms_site'
            UNION ALL SELECT 1 FROM pg_opfamily o JOIN pg_namespace n ON n.oid=o.opfnamespace WHERE n.nspname='cms_site'
            UNION ALL SELECT 1 FROM pg_conversion c JOIN pg_namespace n ON n.oid=c.connamespace WHERE n.nspname='cms_site'
            UNION ALL SELECT 1 FROM pg_ts_config c JOIN pg_namespace n ON n.oid=c.cfgnamespace WHERE n.nspname='cms_site'
            UNION ALL SELECT 1 FROM pg_ts_dict c JOIN pg_namespace n ON n.oid=c.dictnamespace WHERE n.nspname='cms_site'
            UNION ALL SELECT 1 FROM pg_ts_parser c JOIN pg_namespace n ON n.oid=c.prsnamespace WHERE n.nspname='cms_site'
            UNION ALL SELECT 1 FROM pg_ts_template c JOIN pg_namespace n ON n.oid=c.tmplnamespace WHERE n.nspname='cms_site'
            UNION ALL SELECT 1 FROM pg_statistic_ext s JOIN pg_namespace n ON n.oid=s.stxnamespace WHERE n.nspname='cms_site'
            UNION ALL SELECT 1 FROM pg_default_acl a JOIN pg_namespace n ON n.oid=a.defaclnamespace WHERE n.nspname='cms_site'
            LIMIT 1")->fetchColumn();
        if($unsupported!==false) throw new RuntimeException('Unsupported physical schema object.');
        $external=$db->query("SELECT 1 FROM pg_constraint k JOIN pg_class c ON c.oid=k.conrelid
            JOIN pg_namespace n ON n.oid=c.relnamespace JOIN pg_class target ON target.oid=k.confrelid
            JOIN pg_namespace tn ON tn.oid=target.relnamespace WHERE k.contype='f'
            AND (n.nspname='cms_site')<>(tn.nspname='cms_site') LIMIT 1")->fetchColumn();
        if($external!==false) throw new RuntimeException('Foreign key crosses site schema boundary.');
        $relations=[];
        foreach($db->query("SELECT c.relname AS name,c.relkind AS kind,pg_get_userbyid(c.relowner) AS owner,
            c.relpersistence,c.relrowsecurity,c.relforcerowsecurity,c.relreplident,c.reloptions::text AS options,
            c.relacl::text AS acl,am.amname AS access_method,ts.spcname AS tablespace,
            CASE WHEN c.relkind='v' THEN pg_get_viewdef(c.oid,false) END AS definition
            FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace LEFT JOIN pg_am am ON am.oid=c.relam
            LEFT JOIN pg_tablespace ts ON ts.oid=c.reltablespace
            WHERE n.nspname='cms_site' AND c.relkind IN ('r','v') ORDER BY c.relname COLLATE \"C\"") as $row) {
            $relations[$row['name']]=['relation'=>$row,'columns'=>[],'constraints'=>[],'internal_triggers'=>[]];
        }
        foreach($db->query("SELECT c.relname AS relation,a.attnum,a.attname AS name,a.attisdropped,
            format_type(a.atttypid,a.atttypmod) AS type,a.attnotnull,a.attidentity,a.attgenerated,
            a.attstorage,a.attcompression,a.attacl::text AS acl,co.collname AS collation,cn.nspname AS collation_schema,
            pg_get_expr(d.adbin,d.adrelid,false) AS expression
            FROM pg_attribute a JOIN pg_class c ON c.oid=a.attrelid JOIN pg_namespace n ON n.oid=c.relnamespace
            LEFT JOIN pg_attrdef d ON d.adrelid=a.attrelid AND d.adnum=a.attnum
            LEFT JOIN pg_collation co ON co.oid=a.attcollation LEFT JOIN pg_namespace cn ON cn.oid=co.collnamespace
            WHERE n.nspname='cms_site' AND c.relkind IN ('r','v') AND a.attnum>0
            ORDER BY c.relname COLLATE \"C\",a.attnum") as $row)
            $relations[$row['relation']]['columns'][]=$row;
        $foreignKeys=[];
        foreach($db->query("SELECT c.relname AS relation,k.conname AS name,k.contype,k.convalidated,k.condeferrable,
            k.condeferred,k.connoinherit,coalesce(to_jsonb(k)->>'conenforced','true') AS enforced,
            pg_get_constraintdef(k.oid,false) AS definition,target.relname AS target
            FROM pg_constraint k JOIN pg_class c ON c.oid=k.conrelid JOIN pg_namespace n ON n.oid=c.relnamespace
            LEFT JOIN pg_class target ON target.oid=k.confrelid WHERE n.nspname='cms_site'
            ORDER BY c.relname COLLATE \"C\",k.conname COLLATE \"C\"") as $row) {
            $relations[$row['relation']]['constraints'][]=$row;
            if($row['contype']==='f') $foreignKeys[]=[$row['relation'],$row['target']];
        }
        // RI trigger names embed transient OIDs. Fingerprint their stable
        // target, constraint, action and enabled state, including duplicates.
        foreach($db->query("SELECT c.relname AS relation,t.tgtype,t.tgenabled,p.proname AS function,
            pn.nspname AS function_schema,k.conname AS constraint_name,source.relname AS constraint_relation,
            t.tgdeferrable,t.tginitdeferred
            FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid JOIN pg_namespace n ON n.oid=c.relnamespace
            JOIN pg_proc p ON p.oid=t.tgfoid JOIN pg_namespace pn ON pn.oid=p.pronamespace
            LEFT JOIN pg_constraint k ON k.oid=t.tgconstraint LEFT JOIN pg_class source ON source.oid=k.conrelid
            WHERE n.nspname='cms_site' AND t.tgisinternal
            ORDER BY c.relname COLLATE \"C\",k.conname COLLATE \"C\",source.relname COLLATE \"C\",t.tgtype,p.proname COLLATE \"C\",t.tgenabled") as $row)
            $relations[$row['relation']]['internal_triggers'][]=$row;
        foreach($relations as $name=>$definition) {
            $type=$definition['relation']['kind']==='r'?'table':'view';
            $add($type,$name,$name,$definition);
        }
        foreach($db->query("SELECT i.relname AS name,c.relname AS relation,pg_get_userbyid(i.relowner) AS owner,
            i.reloptions::text AS options,ts.spcname AS tablespace,
            x.indisunique,x.indisprimary,x.indisexclusion,x.indimmediate,x.indisclustered,x.indisvalid,
            x.indisready,x.indislive,x.indisreplident,x.indnullsnotdistinct,pg_get_indexdef(i.oid,0,false) AS definition
            FROM pg_index x JOIN pg_class c ON c.oid=x.indrelid JOIN pg_namespace n ON n.oid=c.relnamespace
            JOIN pg_class i ON i.oid=x.indexrelid LEFT JOIN pg_tablespace ts ON ts.oid=i.reltablespace
            WHERE n.nspname='cms_site' ORDER BY i.relname COLLATE \"C\"") as $row)
            $add('index',$row['name'],$row['relation'],$row);
        $triggerFunctions=[];
        foreach($db->query("SELECT c.relname AS relation,t.tgname AS name,t.tgtype,t.tgenabled,
            pn.nspname AS function_schema,p.proname AS function,pg_get_function_identity_arguments(p.oid) AS arguments,
            pg_get_triggerdef(t.oid,false) AS definition
            FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid JOIN pg_namespace n ON n.oid=c.relnamespace
            JOIN pg_proc p ON p.oid=t.tgfoid JOIN pg_namespace pn ON pn.oid=p.pronamespace
            WHERE n.nspname='cms_site' AND NOT t.tgisinternal ORDER BY c.relname COLLATE \"C\",t.tgname COLLATE \"C\"") as $row) {
            $add('trigger',$row['relation'].'.'.$row['name'],$row['relation'],$row);
            $triggerFunctions[]=[$row['relation'],$row['function_schema'],$row['function'].'('.$row['arguments'].')'];
        }
        foreach($db->query("SELECT p.proname AS name,pg_get_function_identity_arguments(p.oid) AS arguments,
            pg_get_userbyid(p.proowner) AS owner,p.proacl::text AS acl,pg_get_functiondef(p.oid) AS definition
            FROM pg_proc p JOIN pg_namespace n ON n.oid=p.pronamespace WHERE n.nspname='cms_site'
            ORDER BY p.proname COLLATE \"C\",pg_get_function_identity_arguments(p.oid) COLLATE \"C\"") as $row)
            $add('function',$row['name'].'('.$row['arguments'].')','',$row);
        foreach(cms_pg_schema_sequences($db) as $row) {
            if($row['relation']===null||!isset($relations[$row['relation']]))
                throw new RuntimeException('Unowned physical sequence.');
            // Sequence current counters are data, not physical definitions.
            $add('sequence',$row['name'],$row['relation'],$row);
        }
        ksort($objects,SORT_STRING);
        sort($foreignKeys,SORT_REGULAR);sort($triggerFunctions,SORT_REGULAR);
        return ['format'=>1,'backend'=>'postgresql',
            'server_major'=>intdiv((int)$db->query('SHOW server_version_num')->fetchColumn(),10000),
            'objects'=>$objects,'foreign_keys'=>$foreignKeys,'trigger_functions'=>$triggerFunctions];
    });
}

// Shared owned-sequence metadata for fingerprinting and offline recovery.
// This query excludes counters; reading them is a separate recovery action.
function cms_pg_schema_sequences(PDO $db): array {
    cms_pg_schema_transaction($db);
    return $db->query("SELECT c.relname AS name,pg_get_userbyid(c.relowner) AS owner,c.relacl::text AS acl,
            format_type(s.seqtypid,NULL) AS type,s.seqstart,s.seqincrement,s.seqmax,s.seqmin,s.seqcache,s.seqcycle,
            target.relname AS relation,a.attname AS column,d.deptype,
            c.relpersistence
            FROM pg_sequence s JOIN pg_class c ON c.oid=s.seqrelid JOIN pg_namespace n ON n.oid=c.relnamespace
            LEFT JOIN pg_depend d ON d.classid='pg_class'::regclass AND d.objid=c.oid AND d.refclassid='pg_class'::regclass
                AND d.deptype IN ('a','i') AND d.refobjsubid>0
            LEFT JOIN pg_class target ON target.oid=d.refobjid
            LEFT JOIN pg_attribute a ON a.attrelid=d.refobjid AND a.attnum=d.refobjsubid
            WHERE n.nspname='cms_site' ORDER BY c.relname COLLATE \"C\"")->fetchAll();
}
