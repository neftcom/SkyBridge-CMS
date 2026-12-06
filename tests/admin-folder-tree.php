<?php
if(PHP_SAPI!=='cli')exit;
$root=sys_get_temp_dir().'/cms-folder-tree-'.bin2hex(random_bytes(6));
define('DR',$root);mkdir(DR.'/data/media/parent/current',0700,true);
require dirname(__DIR__).'/system/media-admin.php';require dirname(__DIR__).'/templates/admin/components/icons.php';
$n=0;function ck($ok,$msg): void {global $n;if(!$ok)throw new LogicException($msg);++$n;}
try {
    $base=sps_media_root();$dir=$base.'/parent/current';
    require_once __DIR__.'/media-record-fixture.php';
    $db=fixture_media_database(DR);
    cms_transaction($db,static function(PDO $db): void {
        cms_media_record_folder_inside($db,'','parent');
        cms_media_record_folder_inside($db,'parent','current');
        for($i=1;$i<=19;++$i)cms_media_record_folder_inside($db,'parent/current','Folder '.$i);
        cms_media_record_folder_inside($db,'','sibling');
    });
    fixture_media($db,'parent/current/report.txt','example');
    // Unregistered filesystem debris must not become media records.
    mkdir($dir.'/.hidden');mkdir($dir.'/internal.lock');mkdir($dir.'/bad&name');symlink($base,$dir.'/alias');
    $query=['q'=>'report','page'=>'2','type'=>'documents','order'=>'size-desc','size'=>'25','ext'=>'txt','tree_p'=>'2','token'=>'private'];
    $tree=sps_admin_media_tree($dir,$query);
    ck(array_column($tree['trail'],'title')===[cms_t('files'),'parent','current'],'root and active ancestors');
    ck(array_column($tree['trail'],'current')===[false,false,true],'one current folder');
    ck($tree['page']===2&&$tree['pages']===3&&count($tree['children'])===8,'independent pagination');
    ck(array_column($tree['children'],'title')===array_map(fn($i)=>'Folder '.$i,range(9,16)),'natural sorted folders');
    parse_str(parse_url($tree['children'][0]['href'],PHP_URL_QUERY),$p);
    ck($p===['folder'=>'parent/current/Folder 9','type'=>'documents','order'=>'size-desc','ext'=>'txt','size'=>'25'],'child link preserves display preferences only');
    parse_str(parse_url($tree['next'],PHP_URL_QUERY),$p);
    ck($p['tree_p']==='3'&&$p['q']==='report'&&$p['page']==='2'&&!isset($p['token']),'paging preserves file table, no secrets');
    $all=[];foreach(range(1,3) as $p)$all=array_merge($all,array_column(sps_admin_media_tree($dir,['tree_p'=>$p])['children'],'title'));
    ck(count($all)===19&&count(array_unique($all))===19,'all folders accessible and no hidden/alias folders');
    ck(sps_admin_media_tree($dir,['tree_p'=>'999'])['page']===3,'page clamped');
    ck(sps_admin_media_tree($dir,['tree_p'=>[]])['page']===1,'invalid page normalized');
    ck(count(sps_admin_media_tree($base)['trail'])===1,'root branch');
    ck(array_column(sps_admin_media_tree($base)['children'],'title')===['parent','sibling'],'other branches reachable at root');
    $editor=sps_admin_media_tree($dir,$query+['act'=>'editor','file'=>'parent/current/report.txt']);
    parse_str(parse_url($editor['next'],PHP_URL_QUERY),$p);ck($p['act']==='editor'&&$p['file']==='parent/current/report.txt','editor retained during tree paging');
    $editor=sps_admin_media_tree($dir,$query+['act'=>'editor','file'=>'../private']);
    parse_str(parse_url($editor['next'],PHP_URL_QUERY),$p);ck(!isset($p['file'],$p['act']),'invalid editor path rejected');
    try{sps_admin_media_tree($dir.'/alias');throw new LogicException('alias accepted');}catch(RuntimeException|InvalidArgumentException $e){ck(true,'alias rejected');}
    $folderTree=$tree;$status='admin';ob_start();require dirname(__DIR__).'/templates/admin/components/folder-tree.php';$html=ob_get_clean();
    ck(substr_count($html,'aria-current="page"')===1&&!str_contains($html,DR)&&!str_contains($html,'token='),'safe sidebar output');
    ck(str_contains($html,'data-icon="back"')&&str_contains($html,'data-icon="right"'),'both pager icons');
    if(($argv[1]??'')==='render')echo $html;else echo "PASS: $n folder tree checks.\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e)$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());rmdir(DR);
}
