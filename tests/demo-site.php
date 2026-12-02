<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
require $source.'/system/install-site.php';
require_once $source.'/system/install-demo.php';
$n=0;function demo_check($ok,$msg): void {global $n;if (!$ok) throw new LogicException($msg);++$n;}
$root=sys_get_temp_dir().'/cms-demo-test-'.bin2hex(random_bytes(8));mkdir($root,0700);
define('DR',$root);
register_shutdown_function(static function() use($root) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}rmdir($root);
});
demo_check(sps_site_is_generic($source),'distribution is generic');
$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source.'/data',FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
foreach ($it as $file) {
    $relative=substr($file->getPathname(),strlen($source)+1);
    demo_check(!$file->isLink(),'seed has no symlink');
    $dest=$root.'/'.$relative;
    if ($file->isDir()) {if (!is_dir($dest)) mkdir($dest,0700,true);}
    else {if (!is_dir(dirname($dest))) mkdir(dirname($dest),0700,true);copy($file->getPathname(),$dest);}
}

$demo=sps_install_demo_decode(file_get_contents($source.'/demo/site.json'));
sps_install_site($root,'Demo fixture','demo@example.test','https://example.test','fixture-'.bin2hex(random_bytes(12)),['site_language'=>'ru'],$demo);
$db=cms_db();
$sections=array_column(cms_site_builder_rows($db),null,'preset');
demo_check(count($sections)===3,'three demo sections');
foreach (['forum','blog','gallery'] as $preset) {
    $row=$sections[$preset];
    demo_check($row['route_path']==='/'.$preset,'demo route '.$preset);
    $blocks=cms_query($db,'SELECT id,scope_key,config_json FROM core_page_blocks WHERE page_uid=? AND module_id=? ORDER BY position,id',[$row['page_uid'],'@content'])->fetchAll();
    demo_check(count($blocks)===2,'two placements '.$preset);
    [$a,$b]=array_map(static fn($r)=>json_decode($r['config_json'],true,32,JSON_THROW_ON_ERROR),$blocks);
    if ($preset==='forum') {
        demo_check($a['type']!==$b['type']&&$a['set']!==$b['set'],'independent forums');
        demo_check($a['forum_order']==='position'&&$b['forum_order']==='activity','different forum ordering');
        demo_check((int)$a['size']===1&&(int)$b['size']===1&&(int)$a['comment_size']===1&&(int)$b['comment_size']===1,'forum pagination');
    } else {
        demo_check($a['type']===$b['type']&&$a['set']===$b['set']&&$blocks[0]['scope_key']===$blocks[1]['scope_key'],'same content scope '.$preset);
        demo_check((int)$b['accept_entries']===0,'no duplicate creation form '.$preset);
        $pa=cms_content_page($db,$a,1,20,true,null,'ru');
        $pb=cms_content_page($db,$b,1,20,true,null,'ru');
        $idsA=array_column($pa['items'],'entry_id');$idsB=array_column($pb['items'],'entry_id');sort($idsA);sort($idsB);
        demo_check($idsA===$idsB&&count($idsA)===($preset==='blog'?6:8),'same material identities '.$preset);
        $page=cms_content_page($db,$a,1,(int)$a['size'],true,null,'ru');
        demo_check((int)$page['pages']===2,'two main collection pages '.$preset);
        if ($preset==='blog') {
            demo_check($b['view']==='list'&&$b['order']==='title'&&$b['show_summary']==='0','compact list');
            demo_check(cms_content_feed_formats($a,[])===['rss','json'],'both feed formats');
        } else {
            demo_check($a['grid_columns']==='2'&&$b['view']==='cards'&&$b['navigation']==='horizontal','gallery variants');
        }
    }
}
demo_check((int)$db->query('SELECT count(*) FROM core_content_entries WHERE thread_id IS NULL')->fetchColumn()===26,'no duplicated root materials');
demo_check((int)$db->query('SELECT count(*) FROM core_content_entries WHERE thread_id IS NOT NULL')->fetchColumn()===10,'ten replies');
demo_check(count(glob($root.'/data/media/demo-*.png'))===1,'one shared image');
demo_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n demo installation and shared presentation checks.\n";
