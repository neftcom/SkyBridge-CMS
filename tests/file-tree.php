<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/storage/file-tree-disk.php';
$n=0;
function tree_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function tree_reject(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException|RuntimeException $e){tree_check(true,'rejected');return;}throw new LogicException('Invalid file tree accepted.');}
function tree_node(string $id,?string $parent,string $name,string $kind='folder',?int $deleted=null): array {return ['node_id'=>$id,'parent_id'=>$parent,'name'=>$name,'kind'=>$kind,'deleted_at'=>$deleted];}
$rows=[tree_node('file','sub','file.txt','file'),tree_node('right',null,'right'),tree_node('sub','left','sub'),tree_node('left',null,'left'),tree_node('f','right','other.txt','file')];
$trail=cms_file_tree_lineage([$rows[0],$rows[2],$rows[3]],'file');
tree_check(array_column($trail,'node_id')===['left','sub','file'],'unordered ancestry');
tree_check(array_column(cms_file_tree_lineage([$rows[1]],'right'),'node_id')===['right'],'root lineage');
foreach([[],[$rows[0]],[$rows[0],$rows[2]],[$rows[0],$rows[2],$rows[3],$rows[1]],[$rows[0],$rows[2],$rows[3],$rows[0]]] as $bad) tree_reject(fn()=>cms_file_tree_lineage($bad,'file'));
$cycle=[tree_node('a','b','a'),tree_node('b','a','b')];tree_reject(fn()=>cms_file_tree_lineage($cycle,'a'));
$bad=[$rows[0],array_replace($rows[2],['kind'=>'file']),$rows[3]];tree_reject(fn()=>cms_file_tree_lineage($bad,'file'));
$bad=[$rows[0],array_replace($rows[2],['deleted_at'=>1]),$rows[3]];tree_reject(fn()=>cms_file_tree_lineage($bad,'file',true));
$deleted=[array_replace($rows[0],['deleted_at'=>1]),$rows[2],$rows[3]];tree_reject(fn()=>cms_file_tree_lineage($deleted,'file'));
tree_check(count(cms_file_tree_lineage($deleted,'file',true))===3,'explicit trash target only');
tree_reject(fn()=>iterator_to_array(cms_file_tree_walk([],fn()=>[]),false));
$forged=array_replace($rows[3],['tree_depth'=>99,'tree_path'=>'forged']);
tree_check(cms_file_tree_from_rows([$forged],null,false,true)[0]['tree_depth']===1,'derived metadata cannot be supplied by backend');
$pre=cms_file_tree_from_rows($rows,null,false,true);$post=cms_file_tree_from_rows($rows,null,true,true);
$preIndex=array_column($pre,null,'node_id');$postIndex=array_flip(array_column($post,'node_id'));
tree_check(count($pre)===5&&count($post)===5,'whole forest');
foreach(['left'=>['left','left',1],'sub'=>['left/sub','left',2],'file'=>['left/sub/file.txt','left',3],'right'=>['right','right',1],'f'=>['right/other.txt','right',2]] as $id=>$expect) {
    $row=$preIndex[$id];tree_check([$row['tree_path'],$row['tree_scope'],$row['tree_depth']]===$expect,'forest projection');
    if ($row['parent_id']!==null) tree_check($postIndex[$id]<$postIndex[$row['parent_id']],'child before parent');
}
$sub=cms_file_tree_from_rows([$rows[0],$rows[2]],'sub',true,true);
tree_check(array_column($sub,'node_id')===['file','sub']&&$sub[0]['tree_depth']===1&&$sub[0]['tree_scope']==='sub','subtree external parent');
foreach([$cycle,[$rows[0],$rows[1]],[$rows[0],array_replace($rows[2],['kind'=>'file']),$rows[3]],[$rows[0],$rows[2],$rows[3],$rows[0]]] as $bad) tree_reject(fn()=>cms_file_tree_from_rows($bad));
tree_reject(fn()=>cms_file_tree_from_rows($rows,'missing'));
tree_reject(fn()=>iterator_to_array(cms_file_tree_walk($rows[3],fn()=>[$rows[1]]),false));
tree_reject(fn()=>iterator_to_array(cms_file_tree_walk($rows[3],fn()=>[$rows[2],$rows[2]]),false));
cms_file_tree_assert_selection([$trail,[$rows[1]]]);tree_check(true,'disjoint selection');
tree_reject(fn()=>cms_file_tree_assert_selection([$trail,$trail]));
tree_reject(fn()=>cms_file_tree_assert_selection([$trail,[$rows[3]]]));
$deep=[];for($i=0;$i<2048;$i++) $deep[]=tree_node((string)$i,$i===0?null:(string)($i-1),'n');
$ordered=cms_file_tree_from_rows(array_reverse($deep),'0',true);
tree_check(count($ordered)===2048&&$ordered[0]['node_id']==='2047'&&$ordered[2047]['node_id']==='0','unbounded iterative deep traversal');
$root=sys_get_temp_dir().'/cms-tree-'.bin2hex(random_bytes(12));mkdir($root,0700);
try {
    mkdir($root.'/a/sub',0700,true);mkdir($root.'/b');mkdir($root.'/a/.hidden');mkdir($root.'/service.lock');
    file_put_contents($root.'/a/sub/report.pdf','abc');file_put_contents($root.'/b/text.txt','abcd');file_put_contents($root.'/a/.hidden/secret.txt','private');
    $walk=iterator_to_array(cms_file_disk_walk($root),false);$index=array_column($walk,null,'node_id');
    tree_check(count($index)===9,'all disk nodes including empty folders');
    tree_check($index[$root.'/a/sub/report.pdf']['bytes']===3&&$index[$root.'/a/sub/report.pdf']['kind']==='file','file metadata');
    tree_check($index[$root.'/a/.hidden']['kind']==='folder'&&isset($index[$root.'/service.lock']),'service folder visible to strict audit');
    $children=iterator_to_array(cms_file_disk_children($root),false);tree_check(count($children)===3,'one level only');
    $filtered=iterator_to_array(cms_file_disk_walk($root,true,fn(string $name)=>$name[0]!=='.'&&!str_ends_with($name,'.lock')),false);
    tree_check(count($filtered)===6&&!isset(array_column($filtered,null,'node_id')[$root.'/a/.hidden/secret.txt']),'exclude whole service subtree');
    $trail=cms_file_disk_lineage($root,$root.'/a/sub/report.pdf');tree_check(array_column($trail,'node_id')===[$root,$root.'/a',$root.'/a/sub',$root.'/a/sub/report.pdf'],'shared disk ancestry');
    tree_check(count(cms_file_disk_lineage($root,$root))===1,'disk root');
    tree_check(cms_file_disk_lineage($root,$root.'/missing')===null,'missing target');
    tree_reject(fn()=>cms_file_disk_lineage($root,$root.'-outside/file'));
    cms_file_tree_assert_selection([$trail,cms_file_disk_lineage($root,$root.'/b')]);tree_check(true,'disjoint disk selection');
    tree_reject(fn()=>cms_file_tree_assert_selection([$trail,cms_file_disk_lineage($root,$root.'/a')]));
    $post=iterator_to_array(cms_file_disk_walk($root,true,null,true),false);$order=array_flip(array_column($post,'node_id'));
    foreach($post as $node) if ($node['parent_id']!==null) tree_check($order[$node['node_id']]<$order[$node['parent_id']],'disk children first');
    symlink($root.'/b',$root.'/alias');symlink($root.'/b/text.txt',$root.'/link.txt');
    tree_reject(fn()=>iterator_to_array(cms_file_disk_walk($root),false));
    $lenient=iterator_to_array(cms_file_disk_walk($root,false),false);tree_check(count($lenient)===count($walk),'lenient listing never follows links');
    tree_check(cms_file_disk_lineage($root,$root.'/alias/text.txt')===null,'ancestor symlink rejected');
    tree_check(cms_file_disk_tree_node($root.'/link.txt')===null,'file symlink rejected');
    if (function_exists('posix_mkfifo')) {
        posix_mkfifo($root.'/pipe',0600);tree_reject(fn()=>iterator_to_array(cms_file_disk_walk($root),false));
        tree_check(count(iterator_to_array(cms_file_disk_walk($root,false),false))===count($walk),'special file skipped');
    }
    tree_check(file_get_contents($root.'/b/text.txt')==='abcd','read-only traversal');
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e)
        $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($root);
}
echo "PASS: $n common tree, hierarchy, selection, and disk projection checks.\n";
