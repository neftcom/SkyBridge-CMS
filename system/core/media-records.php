<?php
require_once __DIR__.'/file-records.php';
require_once __DIR__.'/workspace-tree.php';
require_once __DIR__.'/media-identity.php';
require_once __DIR__.'/media-references.php';

// A site media namespace uses the exact same node, revision and byte writers
// as an account workspace. This layer supplies media policy, not storage.
function cms_media_record_extensions(): array {
    return ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif',
        'webp'=>'image/webp','pdf'=>'application/pdf','txt'=>'text/plain','zip'=>'application/zip','mp4'=>'video/mp4'];
}
function cms_media_record_name(string $name,string $kind): string {
    if (!cms_file_name_valid($name,'media-admin')||!cms_file_name_valid($name,'media-public')||strlen($name)>255||
        ($kind==='file'&&!isset(cms_media_record_extensions()[strtolower(pathinfo($name,PATHINFO_EXTENSION))])))
        throw new InvalidArgumentException('Invalid media name.');
    return $name;
}
function cms_media_record_address(array $row): string {
    if (($row['workspace_id']??null)!==CMS_MEDIA_WORKSPACE||($row['kind']??null)!=='file') throw new InvalidArgumentException('Not a media file.');
    return cms_file_id128($row['node_id']).'.'.strtolower(pathinfo(cms_media_record_name($row['name'],'file'),PATHINFO_EXTENSION));
}
function cms_media_record_id_from_address(string $address): ?string {
    if (!preg_match('/^([a-f0-9]{32})\.([a-z0-9]+)$/D',$address,$m)||!isset(cms_media_record_extensions()[$m[2]])) return null;
    return $m[1];
}
function cms_media_record_root_inside(PDO $db): void {
    cms_file_record_transaction($db);
    cms_query($db,"INSERT INTO core_workspaces(workspace_id,state,created_at) VALUES(?,'media',?) ON CONFLICT(workspace_id) DO NOTHING",[CMS_MEDIA_WORKSPACE,time()]);
}
// Names are presentation addresses. Resolve a complete live chain in one
// indexed recursive statement; no per-segment SQL and no filesystem scan.
function cms_media_record_by_path(PDO $db,string $path): ?array {
    if (!cms_file_relative_valid($path,'media-admin',true)||!cms_file_relative_valid($path,'media-public',true)) throw new InvalidArgumentException('Invalid media path.');
    if ($path==='') return ['workspace_id'=>CMS_MEDIA_WORKSPACE,'node_id'=>'','kind'=>'folder','name'=>'','parent_id'=>null,'deleted_at'=>null];
    $segments=json_encode(explode('/',$path),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    $sql="WITH RECURSIVE wanted(i,name) AS (SELECT CAST(key AS INTEGER),value FROM json_each(?)),
        trail(i,node_id) AS (SELECT 0,n.node_id FROM core_workspace_nodes n JOIN wanted w ON w.i=0 AND w.name=n.name
            WHERE n.workspace_id=? AND n.parent_id IS NULL AND n.deleted_at IS NULL
        UNION ALL SELECT t.i+1,n.node_id FROM trail t JOIN wanted w ON w.i=t.i+1 JOIN core_workspace_nodes n
            ON n.workspace_id=? AND n.parent_id=t.node_id AND n.name=w.name AND n.deleted_at IS NULL)
        SELECT n.*,v.bytes,v.mime,v.sha256 FROM trail t JOIN core_workspace_nodes n ON n.workspace_id=? AND n.node_id=t.node_id
        LEFT JOIN core_workspace_versions v ON v.workspace_id=n.workspace_id AND v.node_id=n.node_id AND v.version=n.head_version
        WHERE t.i=?";
    return cms_query($db,$sql,[$segments,CMS_MEDIA_WORKSPACE,CMS_MEDIA_WORKSPACE,CMS_MEDIA_WORKSPACE,substr_count($path,'/')])->fetch()?:null;
}
function cms_media_record_lineage(PDO $db,string $id,bool $deleted=false): array {
    return cms_workspace_tree_lineage($db,CMS_MEDIA_WORKSPACE,cms_file_id128($id),$deleted,true);
}
// Only stable current media addresses enter the structural batch. A private
// workspace, folder, wrong extension or deleted ancestor cannot resolve.
function cms_media_records_by_addresses(PDO $db,array $addresses): array {
    $wanted=[];
    foreach($addresses as $address) {
        if (!is_string($address)) throw new InvalidArgumentException('Invalid media address.');
        $id=cms_media_record_id_from_address($address);
        if ($id!==null) $wanted[$id][$address]=true;
    }
    $out=[];
    foreach(cms_workspace_tree_lineages($db,CMS_MEDIA_WORKSPACE,array_keys($wanted),false,true) as $id=>$trail) {
        $row=end($trail);
        if ($row['kind']!=='file'||$row['sha256']===null||$row['bytes']===null||$row['mime']===null) continue;
        $address=cms_media_record_address($row);
        if (isset($wanted[$id][$address])) $out[$address]=$row+['controlled_root'=>cms_media_record_controlled_root($trail[0]['name'])];
    }
    return $out;
}
function cms_media_record_by_address(PDO $db,string $address): ?array {
    return cms_media_records_by_addresses($db,[$address])[$address]??null;
}
// Resolve a retained logical version of an active site media node. This
// is a storage primitive, NOT a permission grant; the caller must authorize
// historical access separately from permission to read the current file.
function cms_media_record_version(PDO $db,string $address,int $version,string $sha256): ?array {
    cms_file_record_transaction($db);
    if($version<1||!preg_match('/^[a-f0-9]{64}$/D',$sha256)) return null;
    $head=cms_media_record_by_address($db,$address);
    if(!$head||$version>(int)$head['head_version']) return null;
    $row=cms_query($db,'SELECT * FROM core_workspace_versions WHERE workspace_id=? AND node_id=? AND version=? AND sha256=?',
        [CMS_MEDIA_WORKSPACE,$head['node_id'],$version,$sha256])->fetch();
    if(!$row||$row['mime']!==$head['mime']) return null;
    return $row+['name'=>$head['name'],'head_version'=>(int)$head['head_version']];
}
function cms_media_record_path(PDO $db,string $id,bool $deleted=false): string {
    return $id===''?'':implode('/',array_column(cms_media_record_lineage($db,$id,$deleted),'name'));
}
function cms_media_record_children(PDO $db,string $parent): array {
    if ($parent!=='') {
        $trail=cms_media_record_lineage($db,$parent);if (end($trail)['kind']!=='folder') throw new DomainException('Media folder unavailable.');
    }
    return cms_query($db,'SELECT n.*,v.bytes,v.mime,v.sha256 FROM core_workspace_nodes n LEFT JOIN core_workspace_versions v
        ON v.workspace_id=n.workspace_id AND v.node_id=n.node_id AND v.version=n.head_version
        WHERE n.workspace_id=? AND n.parent_id IS ? AND n.deleted_at IS NULL ORDER BY n.name',
        [CMS_MEDIA_WORKSPACE,$parent===''?null:$parent])->fetchAll();
}
function cms_media_record_parent(PDO $db,string $parent): array {
    $row=cms_media_record_by_path($db,$parent);
    if (!$row||$row['kind']!=='folder') throw new DomainException('Media folder unavailable.');
    return $row;
}
function cms_media_record_controlled_root(string $path): bool {
    return in_array(explode('/',$path,2)[0],['experts','news','jobs','scientific','events','documents','article','patent','gratitude','advantages','editor'],true);
}
// Once controlled, always controlled. The claim is keyed by immutable URL,
// never by a current directory name or by a content hash shared with others.
function cms_media_record_claim_inside(PDO $db,array $row): void {
    cms_file_record_transaction($db);
    cms_media_claim_many_inside($db,[cms_media_url(cms_media_record_address($row))]);
}
function cms_media_record_folder_inside(PDO $db,string $parent,string $name): string {
    cms_file_record_transaction($db);cms_media_record_root_inside($db);
    $p=cms_media_record_parent($db,$parent);
    return cms_file_record_insert_inside($db,CMS_MEDIA_WORKSPACE,$p['node_id'],cms_media_record_name($name,'folder'),'folder');
}
function cms_media_record_create_inside(PDO $db,string $parent,string $name,int $actor,CmsFilePreparedSource $source,string $mime,int $limit): array {
    cms_file_record_transaction($db);cms_media_record_root_inside($db);$name=cms_media_record_name($name,'file');
    if (cms_media_record_extensions()[strtolower(pathinfo($name,PATHINFO_EXTENSION))]!==$mime) throw new InvalidArgumentException('Media extension and MIME mismatch.');
    $p=cms_media_record_parent($db,$parent);
    $id=cms_file_record_insert_inside($db,CMS_MEDIA_WORKSPACE,$p['node_id'],$name,'file');
    $receipt=cms_file_record_write_inside($db,CMS_MEDIA_WORKSPACE,$id,1,$actor,$source,$mime,$limit);
    $row=['workspace_id'=>CMS_MEDIA_WORKSPACE,'node_id'=>$id,'name'=>$name,'kind'=>'file','revision'=>1]+$receipt;
    if (cms_media_record_controlled_root($parent===''?$name:$parent)) cms_media_record_claim_inside($db,$row);
    return $row+['address'=>cms_media_record_address($row)];
}
function cms_media_record_save_inside(PDO $db,string $id,int $revision,int $actor,CmsFilePreparedSource $source,int $limit): array {
    cms_file_record_transaction($db);$trail=cms_media_record_lineage($db,$id);$row=end($trail);
    if ($row['kind']!=='file'||(int)$row['revision']!==$revision||$row['mime']!=='text/plain') throw new DomainException('Media text revision changed.');
    $source->requireBudget($limit);
    if (hash_equals($row['sha256'],$source->sha256)&&(int)$row['bytes']===$source->bytes) return ['changed'=>false,'revision'=>$revision,'version'=>(int)$row['head_version']];
    $version=(int)$row['head_version']+1;
    $receipt=cms_file_record_write_inside($db,CMS_MEDIA_WORKSPACE,$id,$version,$actor,$source,'text/plain',$limit);
    cms_file_record_advance_inside($db,CMS_MEDIA_WORKSPACE,$id,$revision,$version);
    return ['changed'=>true,'revision'=>$revision+1]+$receipt;
}
function cms_media_record_move_inside(PDO $db,string $id,int $revision,string $parent,string $name): void {
    cms_file_record_transaction($db);$trail=cms_media_record_lineage($db,$id);$row=end($trail);
    if ((int)$row['revision']!==$revision) throw new DomainException('Media revision changed.');
    $name=cms_media_record_name($name,$row['kind']);$p=cms_media_record_parent($db,$parent);
    if ($row['kind']==='file'&&strtolower(pathinfo($name,PATHINFO_EXTENSION))!==strtolower(pathinfo($row['name'],PATHINFO_EXTENSION)))
        throw new InvalidArgumentException('Media extension is immutable.');
    if ($row['name']===$name&&($row['parent_id']??'')===$p['node_id']) return;
    $before=implode('/',array_column($trail,'name'));$after=($parent===''?'':$parent.'/').$name;
    if (cms_media_record_controlled_root($before)||cms_media_record_controlled_root($after)) {
        // Claim every file of a moved subtree in one SELECT. The common
        // tree plan excludes no deleted descendants: restore must not leak.
        $rows=cms_workspace_tree_rows($db,CMS_MEDIA_WORKSPACE,$id);$claims=[];
        foreach($rows as $node) if ($node['kind']==='file') $claims[]=cms_media_url(cms_media_record_address($node+['workspace_id'=>CMS_MEDIA_WORKSPACE]));
        cms_media_claim_many_inside($db,$claims);
    }
    cms_file_record_move_inside($db,CMS_MEDIA_WORKSPACE,$id,$revision,$p['node_id'],$name);
}
function cms_media_record_trash_inside(PDO $db,string $id,int $revision,bool $restore): void {
    cms_file_record_transaction($db);$trail=cms_media_record_lineage($db,$id,$restore);$row=end($trail);
    if ((int)$row['revision']!==$revision) throw new DomainException('Media revision changed.');
    cms_file_record_trash_inside($db,CMS_MEDIA_WORKSPACE,$id,$revision,$restore);
}
// Internal read only: public route must authorize actual claims in its same
// snapshot before calling this. The immutable URL alone grants no permission.
function cms_media_record_open(PDO $db,string $address): array {
    cms_file_record_transaction($db);$row=cms_media_record_by_address($db,$address);
    if (!$row) throw new DomainException('Media file unavailable.');
    return cms_file_record_open($db,$row+['version'=>(int)$row['head_version']])+['node_id'=>$row['node_id'],'revision'=>(int)$row['revision'],'modified'=>(int)$row['updated_at']];
}
function cms_media_record_inventory(PDO $db,bool $includeVersion=false): array {
    // Include the complete structural forest once, then skip deleted branches
    // without accidentally treating a child of a trashed folder as live.
    $rows=cms_query($db,'SELECT n.*,v.bytes,v.mime,v.sha256 FROM core_workspace_nodes n LEFT JOIN core_workspace_versions v
        ON v.workspace_id=n.workspace_id AND v.node_id=n.node_id AND v.version=n.head_version WHERE n.workspace_id=? ORDER BY n.node_id',[CMS_MEDIA_WORKSPACE]);
    $tree=cms_file_tree_from_rows($rows,null,false,true);$hidden=[];$out=[];
    foreach($tree as $row) {
        if ($row['deleted_at']!==null||isset($hidden[$row['parent_id']??''])) {$hidden[$row['node_id']]=true;continue;}
        if ($row['kind']==='file') {
            $item=['bytes'=>(int)$row['bytes'],'sha256'=>$row['sha256'],'path'=>$row['tree_path'],'node_id'=>$row['node_id']];
            if ($includeVersion) $item['head_version']=(int)$row['head_version'];
            $out[cms_media_record_address($row)]=$item;
        }
    }
    ksort($out,SORT_STRING);return $out;
}
