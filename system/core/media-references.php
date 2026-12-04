<?php
require_once __DIR__.'/db.php';
require_once dirname(__DIR__).'/page-routes.php';
require_once __DIR__.'/media-identity.php';

// File identity and visibility belong to the core. Modules submit references,
// never paths on disk or a decision to bypass the core media endpoint.
function cms_media_read_existing(string $site): ?PDO {
    $path=sps_data_path('private/core/site.sqlite3',$site);
    if (!file_exists($path)) return null;
    if (!is_file($path) || realpath($path)!==$path || (fileperms($path)&0077)!==0)
        throw new RuntimeException('Invalid media reference database.');
    $db=cms_db_connect($path);cms_db_require_version($db);
    if ((int)$db->query('PRAGMA user_version')->fetchColumn()!==CMS_DB_SCHEMA)
        throw new RuntimeException('Invalid media reference schema.');
    $db->exec('PRAGMA query_only=ON');
    return $db;
}
// Public modules can declare scoped ownership, but cannot register a page
// owner. Validate the entire replacement before changing anything.
function cms_media_ref_replace(PDO $db,string $module,string $scope,string $record,array $references): void {
    if (!cms_module_id_valid($module)||(cms_module_capabilities($module)['media']['source']??null)!=='scope')
        throw new InvalidArgumentException('Module has no file-reference capability.');
    $installed=cms_module_installed($db,$module);
    if (!$installed) throw new DomainException('Module storage is not prepared.');
    cms_module_runtime_check($db,cms_module_package($module),$installed);
    cms_media_owner_replace_inside($db,$module,$scope,$record,$references);
}
function cms_media_owner_replace_inside(PDO $db,string $module,string $scope,string $record,array $references,bool $retainHistory=false): void {
    if (!$db->inTransaction()) throw new LogicException('File references must share the record transaction.');
    if ((!cms_module_id_valid($module)&&!in_array($module,['@page','@content','@branding'],true))||!cms_media_owner_key($scope)||!cms_media_owner_key($record))
        throw new InvalidArgumentException('Invalid media reference owner.');
    if ($retainHistory&&($module!=='@content'||$scope!=='catalog')) throw new InvalidArgumentException('Invalid historical reference owner.');
    $next=[];
    foreach($references as $field=>$ref) {
        if (!is_array($ref)||!is_bool($ref['public']??null)||!cms_media_owner_key((string)$field))
            throw new InvalidArgumentException('Invalid media reference.');
        $next[(string)$field]=['path'=>cms_media_reference_key($ref['path']??null),'public'=>$ref['public']];
    }
    $owner=[$module,$scope,$record];$old=[];
    foreach(cms_query($db,'SELECT field_key,path,public FROM core_media_references WHERE module_id=? AND scope_key=? AND record_key=?',$owner) as $row)
        $old[$row['field_key']]=['path'=>$row['path'],'public'=>(int)$row['public']===1];
    // A material's historical paths stay claimed but never confer public access.
    // The existing owner rows already prove their claim exists through the FK.
    if ($retainHistory) foreach($old as $ref) if (!isset($next[$ref['path']])) {
        if (!cms_media_owner_key($ref['path'])) throw new InvalidArgumentException('Invalid historical reference.');
        $next[$ref['path']]=['path'=>cms_media_reference_key($ref['path']),'public'=>false];
    }
    $known=array_fill_keys(array_column($old,'path'),true);$claims=$rows=[];
    foreach($next as $field=>$ref) if (($old[$field]??null)!==$ref) {
        if (!isset($known[$ref['path']])) $claims[$ref['path']]=[$ref['path']];
        $rows[]=[...$owner,(string)$field,$ref['path'],$ref['public']?1:0];
    }
    foreach(array_chunk(array_keys(array_diff_key($old,$next)),797) as $fields)
        cms_query($db,'DELETE FROM core_media_references WHERE module_id=? AND scope_key=? AND record_key=? AND field_key IN ('.implode(',',array_fill(0,count($fields),'?')).')',[...$owner,...array_map('strval',$fields)]);
    cms_insert_batches($db,'INSERT OR IGNORE INTO core_media_claims(path) VALUES',array_values($claims));
    cms_insert_batches($db,'INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES',$rows,
        ' ON CONFLICT(module_id,scope_key,record_key,field_key) DO UPDATE SET path=excluded.path,public=excluded.public');
}
function cms_media_module_state(PDO $db): array {
    $raw=cms_query($db,"SELECT payload FROM core_records WHERE space='core' AND record_key='module-state.dat'")->fetchColumn();
    $raw=$raw===false?(cms_store_defaults()['@core/module-state.dat']??'{}'):$raw;
    $state=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($state)) throw new RuntimeException('Invalid module state.');
    foreach($state as $id=>$active) if (!cms_module_id_valid($id)||!is_bool($active))
        throw new RuntimeException('Invalid module state.');
    return $state;
}
function cms_media_module_ready(PDO $db,string $module,array $registry,array $state): bool {
    return cms_module_installed($db,$module)!==null&&cms_module_runtime_enabled($module,$registry,$state,$db);
}
// Only the requested identities are joined against live page placements.
// Core pages use the same claims table but never enter the module registry.
function cms_media_marks(string $site,array $relatives,?PDO $db=null,bool $authenticated=false): array {
    $db??=cms_media_read_existing($site);if (!$db||!$relatives) return [];
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_media_marks($site,$relatives,$db,$authenticated));
    $urls=array_values(array_unique(array_map('cms_media_url',$relatives)));$marks=[];
    $registry=cms_module_raw_registry();$state=cms_media_module_state($db);
    require_once __DIR__.'/site-section-routes.php';
    $actor=$authenticated?cms_content_access_session_actor($db):null;$ready=[];$pagePaths=[];$catalogPaths=[];
    $pageAccess=$actor!==null&&cms_access_allowed($db,$actor,'page.restricted')?'1,2':'1';
    $media=cms_module_capability_registry('media');
    foreach(array_chunk($urls,400) as $chunk) {
        $bind=implode(',',array_fill(0,count($chunk),'?'));
        foreach(cms_query($db,'SELECT path FROM core_media_claims WHERE path IN ('.$bind.')',$chunk) as $row)
            $marks[$row['path']]=false;
        $sql="SELECT r.module_id,r.scope_key,r.record_key,r.path FROM core_media_references r
              LEFT JOIN core_pages p ON r.module_id='@page' AND p.uid=r.scope_key AND r.record_key=p.uid
              WHERE r.public=1 AND r.path IN (".$bind.") AND (
                (r.module_id='@page' AND p.access IN ($pageAccess) AND p.published=1 AND p.module='no/module' AND ".cms_site_section_active_sql('p',false).")
                OR (r.module_id<>'@page' AND (r.scope_key='catalog' OR EXISTS (
                    SELECT 1 FROM core_page_blocks b JOIN core_pages v ON v.uid=b.page_uid
                    WHERE b.module_id=r.module_id AND b.scope_key=r.scope_key AND b.enabled=1
                    AND v.access=1 AND v.published=1 AND v.module='no/module' AND ".cms_site_section_active_sql('v')."
                ))))";
        $contentPaths=[];
        foreach(cms_query($db,$sql,$chunk) as $row) {
            $id=$row['module_id'];$path=$row['path'];
            if ($marks[$path]??false) continue;
            if ($id==='@page') {
                require_once __DIR__.'/page-media.php';
                $scope=$row['scope_key'];
                if (!cms_content_page_scope_allowed($db,$scope,$actor)) continue;
                if (!isset($pagePaths[$scope])) {
                    $bytes=cms_query($db,'SELECT body_json FROM core_pages WHERE uid=?',[$scope])->fetchColumn();
                    $pagePaths[$scope]=$bytes===false?[]:cms_page_media_public_paths($bytes,$site);
                }
                if (isset($pagePaths[$scope][$path])) $marks[$path]=true;
                continue;
            }
            if ($id==='@branding') {
                // A reference alone cannot publish an image after it is cleared.
                if ($row['scope_key']==='catalog'&&$row['record_key']==='site'&&
                    cms_query($db,'SELECT 1 FROM core_site_branding WHERE singleton=1 AND (logo_path=? OR icon_path=?)',[$path,$path])->fetchColumn()!==false)
                    $marks[$path]=true;
                continue;
            }
            if ($id==='@content') {
                if ($row['scope_key']==='catalog') $contentPaths[$row['record_key']][$path]=true;
                continue;
            }
            if (!isset($media[$id],$registry[$id]['block'])) continue;
            $ready[$id]??=cms_media_module_ready($db,$id,$registry,$state);
            if (!$ready[$id]) continue;
            if ($media[$id]['source']==='catalog') {
                if ($row['scope_key']!=='catalog') continue;
                require_once __DIR__.'/media-catalog.php';
                try {
                    $record=$row['record_key'];
                    if (cms_query($db,"SELECT 1 FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid WHERE b.module_id=? AND b.scope_key='catalog' AND b.enabled=1 AND p.access=1 AND p.published=1 AND p.module='no/module' AND ".cms_site_section_active_sql()." LIMIT 1",[$id])->fetchColumn()===false) continue;
                    $catalogPaths[$id][$record]??=cms_media_catalog_refs($db,$site,$id,$record,true);
                    if (isset($catalogPaths[$id][$record][$path])&&($catalogPaths[$id][$record][$path]['public']??false)===true) $marks[$path]=true;
                } catch(Throwable $e) {error_log('CMS: file reference provider unavailable: '.$id);}
            } elseif ($row['scope_key']!=='catalog'||cms_query($db,"SELECT 1 FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid WHERE b.module_id=? AND b.scope_key=? AND b.enabled=1 AND p.access=1 AND p.published=1 AND p.module='no/module' AND ".cms_site_section_active_sql()." LIMIT 1",[$id,$row['scope_key']])->fetchColumn()!==false) $marks[$path]=true;
        }
        if ($contentPaths) {
            require_once __DIR__.'/content-media.php';
            foreach(cms_content_visible_media_many($db,array_keys($contentPaths),$site,$actor) as $record=>$refs)
                foreach(array_intersect_key($contentPaths[$record],$refs) as $path=>$_) $marks[$path]=true;
        }
    }
    return $marks;
}
function cms_media_usage_sources(string $site,array $relatives): array {
    $db=cms_media_read_existing($site);if (!$db||!$relatives) return [];
    $out=[];$map=[];
    foreach($relatives as $relative) $map[cms_media_url($relative)]=$relative;
    foreach(array_chunk(array_keys($map),400) as $chunk) {
        $bind=implode(',',array_fill(0,count($chunk),'?'));
        foreach(cms_query($db,'SELECT path,module_id,scope_key,record_key,field_key FROM core_media_references WHERE path IN ('.$bind.')',$chunk) as $r)
            $out[$map[$r['path']]][]='SQLite: '.$r['module_id'].'/'.$r['scope_key'].'/'.$r['record_key'].'/'.$r['field_key'];
    }
    return $out;
}
// Keep a private file controlled after an unreferenced file/folder rename.
// Claims are copied before the filesystem change; failure cannot expose data.
function cms_media_copy_claims(string $from,string $to,bool $directory): void {
    if (!cms_db_exists()) return;
    $root=sps_media_root().'/';
    if (!str_starts_with($from,$root)||!str_starts_with($to,$root)) throw new InvalidArgumentException('Invalid media rename.');
    $a=cms_media_url(substr($from,strlen($root)));$b=cms_media_url(substr($to,strlen($root)));
    $db=cms_db();
    cms_transaction($db,static function(PDO $db) use($a,$b,$directory) {
        $rows=$directory?cms_query($db,'SELECT path FROM core_media_claims WHERE path=? OR substr(path,1,?)=?',[$a,strlen($a)+1,$a.'/']):cms_query($db,'SELECT path FROM core_media_claims WHERE path=?',[$a]);
        foreach($rows->fetchAll(PDO::FETCH_COLUMN) as $path)
            cms_query($db,'INSERT OR IGNORE INTO core_media_claims(path) VALUES(?)',[$b.substr($path,strlen($a))]);
    });
}
