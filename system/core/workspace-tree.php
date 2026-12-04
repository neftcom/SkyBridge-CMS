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
function cms_workspace_tree_lineage(PDO $db,string $workspace,string $node,bool $allowDeleted=false): array {
    $sql='WITH RECURSIVE chain(node_id,parent_id,deleted_at,kind,name) AS (
        SELECT node_id,parent_id,deleted_at,kind,name FROM core_workspace_nodes WHERE workspace_id=? AND node_id=?
        UNION SELECT n.node_id,n.parent_id,n.deleted_at,n.kind,n.name FROM core_workspace_nodes n JOIN chain c ON n.node_id=c.parent_id WHERE n.workspace_id=?
    ) SELECT node_id,parent_id,deleted_at,kind,name FROM chain';
    return cms_file_tree_lineage(cms_query($db,$sql,[$workspace,$node,$workspace]),$node,$allowDeleted);
}
