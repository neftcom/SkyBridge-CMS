<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-discovery-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function() {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e)
        $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir(DR);
});
require $root.'/system/core/db.php';
require $root.'/system/core/public-addresses.php';
require_once $root.'/system/core/query-page.php';
require $root.'/modules/ai-chat/search.php';
require $root.'/system/core/account-directory.php';
$bridge=($argv[1]??'')==='--bridge';
if ($bridge) {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql) $db->exec($sql);}
$n=0;
function dq_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function dq_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException $e){dq_check(true,'rejected');return;}throw new RuntimeException('Invalid discovery operation accepted.');}
foreach([0,1,2,7,12,100,PHP_INT_MAX] as $total) foreach([1,2,7,PHP_INT_MAX] as $size) foreach([-1,1,2,PHP_INT_MAX] as $page) {
    $w=cms_page_window($total,$page,$size);
    dq_check($w['number']>=1&&$w['number']<=$w['pages']&&$w['offset']>=0&&$w['offset']<max(1,$total)&&is_int($w['offset']),'bounded integer page window');
    dq_check($w['pages']===($total?cms_page_number_at($total,$size):1),'same position and page arithmetic');
}
foreach([[-1,1,1],[1,1,0],[1,1,-1]] as $bad) dq_reject(fn()=>cms_page_window(...$bad));
dq_reject(fn()=>cms_page_number_at(0,1));
$rows=['a'=>1,'b'=>2,'c'=>3];
dq_check(cms_array_page($rows,99,2,true)===['items'=>['c'=>3],'total'=>3,'pages'=>2,'number'=>2],'preserved keys');
dq_check(cms_array_page(range(1,5),99,2)===['items'=>[5],'total'=>5,'pages'=>3,'number'=>3],'last page');
dq_check(cms_array_page([],9,5)===['items'=>[],'total'=>0,'pages'=>1,'number'=>1],'empty page');
dq_check(cms_discovery_selectors(['b','a','a','b'],['a','b'])===['a','b'],'sorted unique selectors');
dq_check(cms_discovery_selectors(['missing','a'],['a'],false)===['a'],'removed provider ignored on read');
dq_check(cms_discovery_selectors(['1'],['1'])===['1'],'string selectors remain strings');
foreach([['bad'],[1],['key'=>'a'],'a',null] as $bad) dq_reject(fn()=>cms_discovery_selectors($bad,['a']));
$search=['alpha'=>['files'=>true,'types'=>['item'=>['fields'=>['title','text'],'label'=>'title']]]];
$addresses=['alpha|item'];
$read=static fn($kind,$catalog)=>cms_discovery_policy_read($kind,$catalog,$db);
$token=static fn($kind,$catalog)=>cms_discovery_policy_token($kind,$catalog,$read($kind,$catalog));
$save=static fn($kind,$catalog,$input,$revision)=>cms_transaction($db,static fn(PDO $db)=>cms_discovery_policy_write_inside($db,$kind,$catalog,$input,$revision));
$searchBefore=$read('search',$search);$addressBefore=$read('public_addresses',$addresses);
$sr=$token('search',$search);$ar=$token('public_addresses',$addresses);
dq_check($sr===hash('sha256',json_encode([$search,$searchBefore],JSON_THROW_ON_ERROR)),'search token contract');
dq_check($ar===hash('sha256',json_encode([$addressBefore,$addresses],JSON_THROW_ON_ERROR)),'public-address token contract');
dq_reject(fn()=>cms_discovery_policy_write_inside($db,'search',$search,[],$sr));
dq_reject(fn()=>$save('invalid',[],[],'bad'));
dq_reject(fn()=>$save('search',$search,['disabled'=>['unknown']],$sr));
dq_reject(fn()=>$save('public_addresses',$addresses,['tabs'=>'0'],$ar));
$save('search',$search,['disabled'=>['alpha']],$sr);
dq_check($read('search',$search)['disabled']===['alpha']&&$read('public_addresses',$addresses)===$addressBefore,'separate policies');
dq_reject(fn()=>$save('search',$search,[],$sr));
dq_reject(fn()=>$save('public_addresses',$addresses,[],$sr));
$save('public_addresses',$addresses,['tabs'=>false,'types_off'=>['alpha|item']],$ar);
dq_check($read('public_addresses',$addresses)===['tabs'=>false,'types_off'=>['alpha|item']]&&$read('search',$search)['disabled']===['alpha'],'independent writes');
$sr=$token('search',$search);
$before=(int)cms_query($db,"SELECT revision FROM core_records WHERE space='core' AND record_key='search.json'")->fetchColumn();
$save('search',$search,['disabled'=>['alpha','alpha']],$sr);
dq_check((int)cms_query($db,"SELECT revision FROM core_records WHERE space='core' AND record_key='search.json'")->fetchColumn()===$before,'normalized no-op');
dq_reject(fn()=>cms_transaction($db,function(PDO $db) use($search,$sr,$addresses) {
    cms_discovery_policy_write_inside($db,'search',$search,[],$sr);
    cms_discovery_policy_write_inside($db,'public_addresses',$addresses,[],'stale');
}));
dq_check($token('search',$search)===$sr,'batch rollback');
$oldCatalog=$search+['removed'=>['files'=>false,'types'=>[]]];
dq_reject(fn()=>$save('search',$search,[],cms_discovery_policy_token('search',$oldCatalog,$read('search',$search))));
$save('search',$search,[],$sr);
dq_check($read('search',$search)['disabled']===[],'reset search only');
foreach(range(1,5) as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'user'.$i,'user'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');
$directory=cms_directory_list($db,['p'=>999],false);
dq_check($directory['total']===4&&array_column($directory['items'],'id')===[2,3,4,5]&&$directory['page']===1,'directory excludes protected owner before count and page');
dq_check(cms_directory_list($db,['q'=>'user1'],true)['total']===0,'owner not found by search');
dq_check(cms_directory_list($db,['q'=>''],true)['items']===[],'blank directory search does not enumerate');
$select=' FROM core_accounts WHERE id>?';
$p=cms_query_page($db,'SELECT count(*)'.$select,'SELECT id'.$select.' ORDER BY id DESC LIMIT ? OFFSET ?',[1],999,3,fetchMode:PDO::FETCH_COLUMN);
dq_check($p===['items'=>[2],'total'=>4,'pages'=>2,'number'=>2]&&!$db->inTransaction(),'shared counted page, read snapshot committed');
cms_transaction($db,function(PDO $db) use($select) {
    $p=cms_query_page($db,'SELECT count(*)'.$select,'SELECT id'.$select.' ORDER BY id LIMIT ? OFFSET ?',[1],1,2);
    dq_check($db->inTransaction()&&array_column($p['items'],'id')===[2,3],'preserve caller snapshot');
});
$empty=cms_query_page($db,'SELECT count(*)'.$select,'SELECT missing'.$select.' LIMIT ? OFFSET ?',[99],999,3);
dq_check($empty===['items'=>[],'total'=>0,'pages'=>1,'number'=>1]&&!$db->inTransaction(),'empty scope skips row projection');
cms_transaction($db,function(PDO $db) use($select) {
    $empty=cms_query_page($db,'SELECT count(*)'.$select,'SELECT missing'.$select.' LIMIT ? OFFSET ?',[99],999,3);
    dq_check($empty===['items'=>[],'total'=>0,'pages'=>1,'number'=>1]&&$db->inTransaction(),'empty scope preserves caller snapshot');
});
$failed=false;
try {cms_query_page($db,'SELECT count(*)'.$select,'SELECT missing'.$select.' LIMIT ? OFFSET ?',[1],1,3);} catch(PDOException $e) {$failed=true;}
dq_check($failed&&!$db->inTransaction(),'read rollback on SQL error');
dq_check(!file_exists(DR.'/data/config/search.json')&&!file_exists(DR.'/data/config/sitemap.json'),'no separate physical policy files');
dq_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n common pagination, discovery policy and read-snapshot checks.\n";
