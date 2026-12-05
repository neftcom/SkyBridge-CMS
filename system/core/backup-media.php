<?php
require_once __DIR__.'/media-records.php';

// Plan against a single snapshot. The same file tree supplies both category
// archives and logical selections; no disk scan or per-attachment SQL.
function cms_backup_media_plan(PDO $db,array $categories,array $requested=[]): array {
    $forest=cms_file_tree_from_rows(cms_query($db,'SELECT n.*,v.mime FROM core_workspace_nodes n LEFT JOIN core_workspace_versions v
        ON v.workspace_id=n.workspace_id AND v.node_id=n.node_id AND v.version=n.head_version WHERE n.workspace_id=? ORDER BY n.node_id',[CMS_MEDIA_WORKSPACE]));
    $hidden=[];$keep=[];$addresses=[];$live=[];
    foreach($forest as $row) {
        $id=$row['node_id'];
        $trashed=$row['deleted_at']!==null||isset($hidden[$row['parent_id']??'']);
        if ($trashed) $hidden[$id]=true;
        $address=$row['kind']==='file'?cms_media_url(cms_media_record_address($row)):null;
        if ($address!==null&&!$trashed) $live[$address]=true;
        $selected=$trashed?in_array('trash',$categories,true):($row['kind']==='file'&&
            in_array(str_starts_with($row['mime'],'image/')?'images':'files',$categories,true));
        if (!$trashed&&$address!==null&&($requested[$address]??0)===1) $selected=true;
        if ($selected) {
            $keep[$id]=true;
            if ($address!==null) $addresses[$address]=true;
        }
    }
    // Parents precede children in the projection. Reverse walk includes each
    // ancestor once, including empty/deleted folders in the trash category.
    foreach(array_reverse($forest) as $row) if(isset($keep[$row['node_id']])&&$row['parent_id']!==null) $keep[$row['parent_id']]=true;
    $ordered=[];$drop=[];
    foreach($forest as $row) if(isset($keep[$row['node_id']])) $ordered[]=$row['node_id'];else $drop[]=$row['node_id'];
    $missing=[];foreach($requested as $url=>$copy) if($copy===1&&!isset($live[$url])) $missing[]=$url;
    return ['nodes'=>$ordered,'drop'=>array_reverse($drop),'addresses'=>array_keys($addresses),'missing'=>$missing];
}
// A page's old attachment links remain protected even after the current
// media projection has changed. Export them as copied or external dependencies
// according to the same explicit media selection, never as public grants.
function cms_backup_page_history_media(PDO $db): void {
    require_once dirname(__DIR__).'/storage/media-access.php';
    require_once __DIR__.'/history-store.php';
    $site=defined('DR')?DR:dirname(__DIR__,2);$paths=[];
    $sql="SELECT h.subject,h.version,h.snapshot,CASE WHEN m.uid IS NULL THEN 0 ELSE 1 END AS copy
        FROM core_history_snapshots h JOIN backup_page_history p ON p.uid=h.subject
        LEFT JOIN backup_page_media m ON m.uid=p.uid WHERE h.kind='page'";
    foreach($db->query($sql) as $row) {
        $article=cms_history_decode('page',$row['subject'],$row['version'],$row['snapshot'])['article'];
        $htmls=[$article['source_html']??''];
        foreach($article['page_tabs']??[] as $tab) $htmls[]=$tab['html']??'';
        foreach($htmls as $html) foreach(sps_media_html_paths($html,$site) as $relative) {
            $url=cms_media_url($relative);$paths[$url]=max($paths[$url]??0,(int)$row['copy']);
        }
    }
    $rows=[];foreach($paths as $path=>$copy) $rows[]=[$path,$copy];
    cms_insert_batches($db,'INSERT INTO backup_media(path,copy) VALUES',$rows,' ON CONFLICT(path) DO UPDATE SET copy=max(copy,excluded.copy)');
}
function cms_backup_media_prepare(PDO $db,array $categories): array {
    $requested=[];foreach($db->query('SELECT path,copy FROM backup_media') as $row) $requested[$row['path']]=(int)$row['copy'];
    $plan=cms_backup_media_plan($db,$categories,$requested);
    if ($plan['missing']) throw new RuntimeException('Requested attachment missing: '.$plan['missing'][0]);
    $db->exec('CREATE TEMP TABLE backup_media_nodes(node_id TEXT PRIMARY KEY, position INTEGER NOT NULL) WITHOUT ROWID');
    cms_query($db,'INSERT INTO backup_media_nodes SELECT value,CAST(key AS INTEGER) FROM json_each(?)',[json_encode($plan['nodes'],JSON_THROW_ON_ERROR)]);
    // Union the category and logical choices; keep claims of unselected
    // references as explicit dependencies, not as implicit file copies.
    cms_query($db,'INSERT INTO backup_media SELECT value,1 FROM json_each(?) WHERE true ON CONFLICT(path) DO UPDATE SET copy=1',[json_encode($plan['addresses'],JSON_THROW_ON_ERROR)]);
    $db->exec("CREATE TEMP TABLE backup_media_payloads(sha256 TEXT PRIMARY KEY) WITHOUT ROWID");
    cms_query($db,'INSERT INTO backup_media_payloads SELECT DISTINCT v.sha256 FROM core_workspace_versions v JOIN backup_media_nodes n USING(node_id) WHERE v.workspace_id=?',[CMS_MEDIA_WORKSPACE]);
    return $plan;
}
function cms_backup_media_specs(): array {
    $scope="workspace_id='".CMS_MEDIA_WORKSPACE."'";
    return [
        'core_workspaces'=>$scope.' AND EXISTS(SELECT 1 FROM backup_media_nodes)',
        'core_workspace_nodes'=>$scope.' AND node_id IN (SELECT node_id FROM backup_media_nodes)',
        'core_file_payloads'=>'sha256 IN (SELECT sha256 FROM backup_media_payloads)',
        'core_file_payload_chunks'=>'sha256 IN (SELECT sha256 FROM backup_media_payloads)',
        'core_workspace_versions'=>$scope.' AND node_id IN (SELECT node_id FROM backup_media_nodes)'
    ];
}
// Filter only a disposable full SQLite snapshot, never the source. Last
// reference cleanup uses the same common purge service as the live tree.
function cms_backup_media_filter_inside(PDO $db,array $categories): void {
    cms_file_record_transaction($db);
    $plan=cms_backup_media_plan($db,$categories);
    cms_file_record_purge_inside($db,CMS_MEDIA_WORKSPACE,$plan['drop']);
    cms_db_integrity($db,true);
}
