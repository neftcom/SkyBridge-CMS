<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
require_once $root.'/system/core/workspace-tree.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');$db->exec(file_get_contents(__DIR__.'/workspace-tree.sql'));}
$n=0;
function wt_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function wt_reject(callable $fn): void {try {$fn();}catch(DomainException|RuntimeException $e){wt_check(true,'rejected');return;}throw new LogicException('Invalid workspace tree accepted.');}
function wt_ids(array $rows): array {return array_column($rows,'node_id');}
$all=cms_file_tree_from_rows(cms_workspace_tree_rows($db,'one'),null,false,true);
wt_check(count($all)===8&&!in_array('secret',wt_ids($all),true),'workspace isolation');
$index=array_column($all,null,'node_id');
wt_check($index['file']['tree_path']==='Alpha/sub/a.txt'&&$index['file']['tree_scope']==='root','relative path and scope');
wt_check($index['other-file']['tree_scope']==='other','independent root');
$folders=cms_file_tree_from_rows(cms_workspace_tree_rows($db,'one',null,null,true),null,false,true);
$ids=wt_ids($folders);sort($ids,SORT_STRING);
wt_check($ids===['deep','other','root','sub'],'live folders exclude files and deleted ancestors');
$folders=cms_file_tree_from_rows(cms_workspace_tree_rows($db,'one',null,'sub',true),null,false,true);
$ids=wt_ids($folders);sort($ids,SORT_STRING);wt_check($ids===['other','root'],'moving folder and descendants excluded');
$purge=cms_file_tree_from_rows(cms_workspace_tree_rows($db,'one','root'),'root',true);
$idx=array_flip(wt_ids($purge));wt_check(count($purge)===6&&end($purge)['node_id']==='root','purge includes exact subtree and trash');
foreach($purge as $row) if ($row['parent_id']!==null) wt_check($idx[$row['node_id']]<$idx[$row['parent_id']],'purge descendant order');
wt_check(wt_ids(cms_workspace_tree_lineage($db,'one','file'))===['root','sub','file'],'ancestor projection');
$many=iterator_to_array(cms_workspace_tree_lineages($db,'one',['file','other-file','hidden','secret','trash','file']));
wt_check(count($many)===2&&wt_ids($many['file'])===['root','sub','file']&&wt_ids($many['other-file'])===['other','other-file'],'batch ancestry, duplicate identity and namespace isolation');
$many=iterator_to_array(cms_workspace_tree_lineages($db,'one',['trash','hidden','file'],true));
wt_check(count($many)===2&&wt_ids($many['trash'])===['root','trash']&&!isset($many['hidden']),'batch deleted leaf does not admit deleted ancestors');
wt_reject(fn()=>iterator_to_array(cms_workspace_tree_lineages($db,'broken',['cycle-a','missing'])));
wt_check(array_column(cms_workspace_tree_lineage($db,'two','secret'),'name')===['Private','private sub','secret.txt'],'namespace-specific ancestor names');
wt_check(wt_ids(cms_workspace_tree_lineage($db,'one','trash',true))===['root','trash'],'trash leaf explicitly admitted');
wt_reject(fn()=>cms_workspace_tree_lineage($db,'one','trash'));
wt_reject(fn()=>cms_workspace_tree_lineage($db,'one','hidden',true));
wt_reject(fn()=>cms_workspace_tree_lineage($db,'one','secret'));
wt_reject(fn()=>cms_workspace_tree_lineage($db,'broken','cycle-a'));
wt_reject(fn()=>cms_workspace_tree_lineage($db,'broken','missing'));
wt_reject(fn()=>cms_workspace_tree_lineage($db,'broken','bad-child'));
wt_reject(fn()=>cms_file_tree_from_rows(cms_workspace_tree_rows($db,'broken','cycle-a'),'cycle-a',true));
wt_check(cms_file_tree_from_rows(cms_workspace_tree_rows($db,'absent'))===[],'empty namespace');
echo "PASS: $n workspace tree projection and corruption checks.\n";
