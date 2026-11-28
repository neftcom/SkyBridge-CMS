<?php
require_once __DIR__.'/db.php';
require_once dirname(__DIR__).'/page-routes.php';

// File identity and visibility belong to the core. Modules submit references,
// never paths on disk or a decision to bypass the core media endpoint.
function cms_media_url(string $relative): string {
    return '/files/'.implode('/',array_map('rawurlencode',explode('/',$relative)));
}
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
function cms_media_ref_replace(PDO $db,string $module,string $scope,string $record,array $references): void {
    if (!$db->inTransaction()) throw new LogicException('File references must share the record transaction.');
    if (!preg_match('/^[a-z][a-z0-9._-]*$/D',$module) || $scope==='' || $record==='')
        throw new InvalidArgumentException('Invalid media reference owner.');
    cms_query($db,'DELETE FROM core_media_references WHERE module_id=? AND record_key=?',[$module,$record]);
    foreach($references as $field=>$ref) {
        $path=$ref['path']??null;$public=$ref['public']??null;
        if (!is_string($path)||!str_starts_with($path,'/files/')||!is_bool($public))
            throw new InvalidArgumentException('Invalid media reference.');
        cms_query($db,'INSERT OR IGNORE INTO core_media_claims(path) VALUES(?)',[$path]);
        cms_query($db,'INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES(?,?,?,?,?,?)',
            [$module,$scope,$record,(string)$field,$path,$public?1:0]);
    }
}
function cms_media_marks(string $site,array $relatives,array $publishedPages): array {
    $db=cms_media_read_existing($site);if (!$db||!$relatives) return [];
    $urls=array_map('cms_media_url',$relatives);$marks=[];
    $uids=[];$routes=sps_page_route_list($site);
    foreach($publishedPages as $id) {
        $meta=sps_page_read_metadata($id,$site,$routes);
        if ($meta!==null&&$meta['public']) $uids[$meta['uid']]=true;
    }
    $state=sps_storage_json_read(sps_data_path('config/module-state.dat',$site),[]);
    $scopes=[];
    foreach($db->query('SELECT page_uid,module_id,scope_key FROM core_page_blocks WHERE enabled=1 AND scope_key<>\'\'') as $b)
        if (isset($uids[$b['page_uid']])&&($state[$b['module_id']]??false)===true)
            $scopes[$b['module_id']][$b['scope_key']]=true;
    foreach(array_chunk($urls,400) as $chunk) {
        $bind=implode(',',array_fill(0,count($chunk),'?'));
        foreach(cms_query($db,'SELECT path FROM core_media_claims WHERE path IN ('.$bind.')',$chunk) as $row)
            $marks[$row['path']]=false;
        foreach(cms_query($db,'SELECT module_id,scope_key,path,public FROM core_media_references WHERE path IN ('.$bind.')',$chunk) as $row)
            if ((int)$row['public']===1 && isset($scopes[$row['module_id']][$row['scope_key']])) $marks[$row['path']]=true;
    }
    return $marks;
}
function cms_media_usage_sources(string $site,array $relatives): array {
    $db=cms_media_read_existing($site);if (!$db||!$relatives) return [];
    $out=[];$map=[];
    foreach($relatives as $relative) $map[cms_media_url($relative)]=$relative;
    foreach(array_chunk(array_keys($map),400) as $chunk) {
        $bind=implode(',',array_fill(0,count($chunk),'?'));
        foreach(cms_query($db,'SELECT path,module_id,record_key,field_key FROM core_media_references WHERE path IN ('.$bind.')',$chunk) as $r)
            $out[$map[$r['path']]][]='SQLite: '.$r['module_id'].'/'.$r['record_key'].'/'.$r['field_key'];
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
