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
function cms_workspace_tree_lineage(PDO $db,string $workspace,string $node,bool $allowDeleted=false,bool $current=false): array {
    // UNION, not UNION ALL: a corrupted cycle terminates and the common
    // lineage validator rejects it. Only the selected leaf joins its version.
    $fields=$current?'n.*':'n.node_id,n.parent_id,n.deleted_at,n.kind,n.name';
    $sql="WITH RECURSIVE chain AS (
        SELECT $fields FROM core_workspace_nodes n WHERE n.workspace_id=? AND n.node_id=?
        UNION SELECT $fields FROM core_workspace_nodes n JOIN chain c ON n.node_id=c.parent_id WHERE n.workspace_id=?
    ) ";
    $args=[$workspace,$node,$workspace];
    if ($current) {
        $sql.='SELECT c.*,v.bytes,v.mime,v.sha256 FROM chain c LEFT JOIN core_workspace_versions v
            ON c.node_id=? AND v.workspace_id=c.workspace_id AND v.node_id=c.node_id AND v.version=c.head_version';
        $args[]=$node;
    } else $sql.='SELECT * FROM chain';
    return cms_file_tree_lineage(cms_query($db,$sql,$args),$node,$allowDeleted);
}
