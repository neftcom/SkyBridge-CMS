<?php
require_once __DIR__.'/db.php';
require_once dirname(__DIR__).'/storage/file-tree.php';
// One set-wise projection for subtree destruction and live destination folders.
// This internal adapter supplies structural rows, never effective ACLs.
function cms_workspace_tree_rows(PDO $db,string $workspace,?string $root=null,?string $exclude=null,bool $liveFolders=false): iterable {
    $filter=$liveFolders?" AND n.kind='folder' AND n.deleted_at IS NULL":'';
    $extra=$exclude===null?[]:[$exclude];
    if ($exclude!==null) $filter.=' AND n.node_id<>?';
    $start=$root===null?'n.parent_id IS NULL':'n.node_id=?';
    $roots=$root===null?[]:[$root];
    $sql="WITH RECURSIVE tree(node_id) AS (
        SELECT n.node_id FROM core_workspace_nodes n WHERE n.workspace_id=? AND $start$filter
        UNION SELECT n.node_id FROM core_workspace_nodes n JOIN tree t ON t.node_id=n.parent_id WHERE n.workspace_id=?$filter
    ) SELECT n.node_id,n.parent_id,n.name,n.kind,n.deleted_at FROM core_workspace_nodes n JOIN tree t USING(node_id)
      WHERE n.workspace_id=? ORDER BY n.node_id";
    return cms_query($db,$sql,[$workspace,...$roots,...$extra,$workspace,...$extra,$workspace]);
}
// Read selected ancestry in parameter-bounded batches. Each leaf has its
// own chain identity; shared ancestors must not merge two selections.
// UNION terminates a corrupt cycle; the common structural validator rejects
// cycles, missing parents and nonfolder ancestors without granting access.
function cms_workspace_tree_lineage_query(string $workspace,array $batch,bool $current=false): array {
    if (!$batch) throw new InvalidArgumentException('Empty lineage batch.');
    $fields=$current?'n.*':'n.node_id,n.parent_id,n.deleted_at,n.kind,n.name';
    $wanted=implode(',',array_fill(0,count($batch),'(?)'));
    $sql="WITH RECURSIVE wanted(leaf_id) AS (VALUES $wanted), chain AS (
        SELECT w.leaf_id,$fields FROM wanted w JOIN core_workspace_nodes n ON n.node_id=w.leaf_id WHERE n.workspace_id=?
        UNION SELECT c.leaf_id,$fields FROM chain c JOIN core_workspace_nodes n ON n.node_id=c.parent_id WHERE n.workspace_id=?
    ) ";
    if ($current) $sql.='SELECT c.*,v.bytes,v.mime,v.sha256 FROM chain c LEFT JOIN core_workspace_versions v
            ON c.node_id=c.leaf_id AND v.workspace_id=c.workspace_id AND v.node_id=c.node_id AND v.version=c.head_version ORDER BY c.leaf_id';
    else $sql.='SELECT * FROM chain ORDER BY leaf_id';
    return [$sql,[...$batch,$workspace,$workspace]];
}
function cms_workspace_tree_lineages(PDO $db,string $workspace,array $nodes,bool $allowDeleted=false,bool $current=false): iterable {
    $wanted=[];
    foreach($nodes as $id) {
        if (!is_string($id)||$id==='') throw new InvalidArgumentException('Invalid lineage identity.');
        $wanted[$id]=true;
    }
    foreach(array_chunk(array_map('strval',array_keys($wanted)),400) as $batch) {
        [$sql,$args]=cms_workspace_tree_lineage_query($workspace,$batch,$current);
        $q=cms_query($db,$sql,$args);
        $leaf=null;$rows=[];
        $validate=static function(array $rows,string $leaf) use($allowDeleted): ?array {
            try {return cms_file_tree_lineage($rows,$leaf,$allowDeleted);}
            catch(DomainException $e) {return null;}
        };
        try {
            foreach($q as $row) {
                $id=$row['leaf_id'];unset($row['leaf_id']);
                if ($leaf!==null&&$leaf!==$id) {
                    if (($trail=$validate($rows,$leaf))!==null) yield $leaf=>$trail;
                    $rows=[];
                }
                $leaf=$id;$rows[]=$row;
            }
            if ($leaf!==null&&($trail=$validate($rows,$leaf))!==null) yield $leaf=>$trail;
        } finally {$q->closeCursor();}
    }
}
function cms_workspace_tree_lineage(PDO $db,string $workspace,string $node,bool $allowDeleted=false,bool $current=false): array {
    foreach(cms_workspace_tree_lineages($db,$workspace,[$node],$allowDeleted,$current) as $trail) return $trail;
    throw new DomainException('File resource unavailable.');
}
