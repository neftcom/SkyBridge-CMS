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

$demo=sps_install_demo_decode(file_get_contents($source.'/install/demo/site.json'));
sps_install_site($root,'Demo fixture','demo@example.test','https://example.test','fixture-'.bin2hex(random_bytes(12)),['site_language'=>'ru'],$demo);
$db=cms_db();
$sections=array_column(cms_site_builder_rows($db),null,'preset');
demo_check(count($sections)===3,'three demo sections');
require_once $source.'/system/core/site-builder-admin.php';
$choices=cms_site_builder_definitions($db);
foreach (['forum','blog','gallery'] as $preset) {
    $row=$sections[$preset];
    demo_check($row['route_path']==='/'.$preset,'demo route '.$preset);
    $blocks=cms_query($db,'SELECT id,scope_key,config_json FROM core_page_blocks WHERE page_uid=? AND module_id=? ORDER BY position,id',[$row['page_uid'],'@content'])->fetchAll();
    demo_check(count($blocks)===2,'two placements '.$preset);
    [$a,$b]=array_map(static fn($r)=>json_decode($r['config_json'],true,32,JSON_THROW_ON_ERROR),$blocks);
    if ($preset==='forum') {
        demo_check($a['type']!==$b['type']&&$a['set']!==$b['set'],'independent forums');
        demo_check(isset($choices['forum'])&&!isset($choices[$a['type']],$choices[$b['type']])&&!isset($choices[$b['type']]),'forum instances do not become constructor presets');
        foreach($blocks as $placement) {
            $links=cms_structure_theme_links($source.'/templates/base-minimal',(int)$placement['id'],'forum');
            demo_check(array_keys($links)===['blocks/forum/forum.php','blocks/forum/forum-topic.php'],'real forum templates');
            foreach($links as $file=>$url) {parse_str(parse_url($url,PHP_URL_QUERY),$query);demo_check($query['file']===$file&&$query['placement']===$placement['id'].':'.basename($file,'.php'),'exact contextual template');}
        }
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
// Exercise the real aggregate source resolver, live ACL and rendering.
require_once $source.'/system/core/selection-block.php';
$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true,'primary_origin'=>'https://example.test','locale'=>null];
// Exercise the real two-forum fixture through the public placement models.
require_once $source.'/system/core/blocks.php';
$forumPage=(object)['id'=>'forum','uid'=>$sections['forum']['page_uid']];
$forumTheme=$source.'/templates/base-minimal';
$forumRender=static function(array $models) use($forumTheme): string {
    ob_start();try {foreach($models as $model) cms_theme_render_block($forumTheme,$model);return ob_get_contents();}
    finally {ob_end_clean();}
};
// A topic may carry a companion parent membership. It must still be
// counted only in the subforum, not appear again on the root directory.
$rootPlacement=cms_query($db,"SELECT id,config_json FROM core_page_blocks WHERE page_uid=? AND module_id='@content' ORDER BY position,id LIMIT 1",[$forumPage->uid])->fetch();
$rootSet=json_decode($rootPlacement['config_json'],true,32,JSON_THROW_ON_ERROR)['set'];
$nestedTopic=cms_query($db,"SELECT m.entry_id FROM core_content_members m JOIN core_content_sets g USING(set_key) WHERE g.parent_key=? ORDER BY m.entry_id LIMIT 1",[$rootSet])->fetchColumn();
demo_check(is_string($nestedTopic),'fixture has a nested topic');
cms_query($db,'INSERT OR IGNORE INTO core_content_members(set_key,entry_id) VALUES(?,?)',[$rootSet,$nestedTopic]);
$_GET=[];
$forumIndex=array_column(cms_block_models($forumPage),null,'id');
demo_check(count($forumIndex)===2,'both independent forums at the section index');
$replyPagingChecks=0;
foreach($forumIndex as $forumId=>$indexModel) {
    $data=$indexModel['data'];$children=array_values(array_filter($data['subforums'],static fn($node)=>!$node['parent']));
    demo_check(count($children)===3&&$data['items']===[]&&$data['pages']===1&&$data['page_links']===[],'complete unpaginated directory; no descendant topics');
    demo_check(!str_contains($forumRender([$indexModel]),'class="base-pager"'),'no topic pager on directory-only level');
    foreach($children as $child) {
        parse_str(parse_url($child['href'],PHP_URL_QUERY)??'',$_GET);
        $boardQuery=$_GET;$boardKey=$boardQuery['mc_'.$forumId];
        $models=array_column(cms_block_models($forumPage),null,'id');
        demo_check(array_keys($models)===[$forumId],'only selected forum in subforum view');
        $board=$models[$forumId]['data'];
        demo_check($board['title']===$child['title']&&count($board['items'])===1&&$board['pages']===2&&count($board['page_links'])===2,'selected board has two topic pages');
        demo_check(count(array_filter($board['subforums'],static fn($node)=>!$node['parent']))===0,'leaf board shows topics not sibling boards');
        $first=$board['items'][0]['id'];$secondUrl=$board['page_links'][2];
        parse_str(parse_url($secondUrl,PHP_URL_QUERY)??'',$_GET);
        demo_check($_GET['mc_'.$forumId]===$boardKey,'topic pagination retains subforum');
        $second=array_column(cms_block_models($forumPage),null,'id')[$forumId]['data'];
        demo_check(count($second['items'])===1&&$second['items'][0]['id']!==$first&&$second['number']===2,'next page is a different topic of same board');
        $_GET=$boardQuery;
        parse_str(parse_url($board['items'][0]['href'],PHP_URL_QUERY)??'',$_GET);
        $threadModels=array_column(cms_block_models($forumPage),null,'id');
        $thread=$threadModels[$forumId]['data'];
        demo_check(array_keys($threadModels)===[$forumId]&&$thread['detail']&&$thread['items'][0]['id']===$first&&$thread['pages']===1,'topic detail does not render another forum or topic pager');
        demo_check(str_contains($forumRender($threadModels),'data-content-view="forum-topic"'),'actual topic template rendered');
        parse_str(parse_url($thread['back'],PHP_URL_QUERY)??'',$_GET);
        demo_check($_GET['mc_'.$forumId]===$boardKey&&!isset($_GET['pi_'.$forumId]),'topic back restores board');
        $_GET=['pi_'.$forumId=>$first];
        $direct=array_column(cms_block_models($forumPage),null,'id')[$forumId]['data'];
        parse_str(parse_url($direct['back'],PHP_URL_QUERY)??'',$back);
        demo_check(($back['mc_'.$forumId]??null)===$boardKey,'direct topic link restores actual board');
        if ($thread['comment_pager']['pages']>1) {
            ++$replyPagingChecks;
            parse_str(parse_url($thread['comment_pager']['page_links'][2],PHP_URL_QUERY)??'',$_GET);
            $replyModels=array_column(cms_block_models($forumPage),null,'id');$reply=$replyModels[$forumId]['data'];
            demo_check(array_keys($replyModels)===[$forumId]&&$reply['items'][0]['id']===$first&&$reply['comment_pager']['number']===2,'reply pagination retains topic and forum');
        }
        $_GET=$boardQuery;$rootLink=$board['subforums'][0]['href'];
        parse_str(parse_url($rootLink,PHP_URL_QUERY)??'',$_GET);
        demo_check(count(cms_block_models($forumPage))===2,'parent link restores complete forum directory');
    }
}
demo_check($replyPagingChecks>0,'reply pagination was exercised');
$forumIds=array_keys($forumIndex);
$_GET=['bp_'.$forumIds[0]=>'999'];
$rootModels=cms_block_models($forumPage);
demo_check(count($rootModels)===2&&$rootModels[0]['data']['number']===1&&$rootModels[0]['data']['pages']===1,'forged root page number cannot paginate subforums');
$foreignChild=array_values(array_filter($forumIndex[$forumIds[1]]['data']['subforums'],static fn($node)=>!$node['parent']))[0];
parse_str(parse_url($foreignChild['href'],PHP_URL_QUERY)??'',$foreignQuery);
$_GET=['mc_'.$forumIds[0]=>$foreignQuery['mc_'.$forumIds[1]]];
$foreignModels=array_column(cms_block_models($forumPage),null,'id');
demo_check(array_keys($foreignModels)===[$forumIds[0]]&&$foreignModels[$forumIds[0]]['data']['items']===[],'foreign subforum cannot leak topics or render sibling forum');
cms_query($db,'DELETE FROM core_content_members WHERE set_key=? AND entry_id=?',[$rootSet,$nestedTopic]);
$_GET=[];
$home=cms_page_seed()['uid'];
$widgets=cms_query($db,"SELECT id,config_json FROM core_page_blocks WHERE page_uid=? AND module_id='@selection' AND enabled=1 ORDER BY position,id",[$home])->fetchAll();
demo_check(count($widgets)===2,'two independent read-only home widgets');
$theme=$source.'/templates/base-minimal';
$render=static function(array $row,array $config,array $model) use($theme): string {
    ob_start();try {cms_theme_render_block($theme,['id'=>$row['id'],'view'=>'selection','data'=>$model,'display_variant'=>$config['display_variant']]);return ob_get_contents();}
    finally {ob_end_clean();}
};
foreach($widgets as $row) {
    $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
    $model=cms_selection_model($db,$config,'ru',null);
    demo_check(count($model['items'])===8,'visible home widget entries');
    $html=$render($row,$config,$model);
    demo_check(str_contains($html,'cms-selection-'.$config['display_variant']),'actual widget template');
    if ($config['record_kind']==='images') {
        demo_check(count(cms_selection_source_ids($config['selection_sources']))===2,'gallery sources intentionally overlap');
        demo_check(count(array_unique(array_column($model['items'],'href')))===8,'shared gallery objects deduplicated');
        foreach($model['items'] as $item) demo_check($item['kind']==='material'&&str_starts_with($item['href'],'/gallery?')&&str_starts_with($item['image'],'/files/demo-'),'authorized image and original material address');
    }
}
$all=['source_scope'=>'all','record_kind'=>'both','size'=>100];
$items=cms_selection_model($db,$all,'ru',null)['items'];
demo_check(count($items)===36&&count(array_unique(array_column($items,'href')))===36,'all materials and replies from overlapping sources without duplicate identities');
$replies=array_values(array_filter($items,static fn($item)=>$item['kind']==='reply'));
demo_check(count($replies)===10,'all visible replies');
foreach($replies as $item) demo_check(str_contains($item['href'],'&ft_')&&str_contains($item['href'],'-comment-'),'reply link has page and anchor');
$galleryType=$sections['gallery']['type_key'];
cms_query($db,"UPDATE core_content_access SET visibility='assigned' WHERE type_key=?",[$galleryType]);
$galleryConfig=json_decode($widgets[1]['config_json'],true,32,JSON_THROW_ON_ERROR);
demo_check(cms_selection_model($db,$galleryConfig,'ru',null)['items']===[],'revoked gallery is absent from aggregate');
cms_query($db,"UPDATE core_content_access SET visibility='public' WHERE type_key=?",[$galleryType]);
demo_check(count(cms_selection_model($db,$galleryConfig,'ru',null)['items'])===8,'next read restores permitted images');
demo_check((int)$db->query('SELECT count(*) FROM core_content_entries WHERE thread_id IS NULL')->fetchColumn()===26,'no duplicated root materials');
demo_check((int)$db->query('SELECT count(*) FROM core_content_entries WHERE thread_id IS NOT NULL')->fetchColumn()===10,'ten replies');
demo_check(count(glob($root.'/data/media/demo-*.png'))===1,'one shared image');
demo_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n demo installation and shared presentation checks.\n";
