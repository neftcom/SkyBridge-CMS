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
$sections=array_column(cms_site_builder_rows($db),null,'route_path');
demo_check(count($sections)===5&&array_diff(['/news','/forum1','/forum2','/blog','/gallery'],array_keys($sections))===[],'five demo sections');
require_once $source.'/system/core/site-builder-admin.php';
$choices=cms_site_builder_definitions($db);
$catalog=cms_structure_catalog($db,'https://example.test','forum');
demo_check(count($catalog['rows'])===3,'constructor lists all three forum instances on two pages');
$additional=array_values(array_filter($catalog['rows'],static fn($r)=>!empty($r['instance_block'])));
demo_check(count($additional)===1&&str_contains($additional[0]['address'],'/forum2#block-')&&str_contains($additional[0]['settings_url'],'block_id='.$additional[0]['id']),'secondary forum settings and address identify the actual block');
foreach (['forum','blog','gallery'] as $preset) {
    $path=$preset==='forum'?'/forum2':'/'.$preset;
    $row=$sections[$path];
    demo_check($row['route_path']===$path,'demo route '.$preset);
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
        demo_check($a['forum_order']==='activity'&&$b['forum_order']==='activity','different forum ordering');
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
$newsPage=(object)['id'=>$sections['/news']['slug'],'uid'=>$sections['/news']['page_uid']];
$_GET=[];$newsModels=cms_block_models($newsPage);
demo_check(count($newsModels)===1&&$newsModels[0]['data']['mode']==='catalog'&&$newsModels[0]['data']['layout']['navigation']==='vertical'&&count($newsModels[0]['data']['items'])===count($demo['news'])&&$newsModels[0]['data']['pages']===1,'scrollable news catalog contains all fixture records');
// Exercise the real two-forum fixture through the public placement models.
require_once $source.'/system/core/blocks.php';
$forumPage=(object)['id'=>$sections['/forum2']['slug'],'uid'=>$sections['/forum2']['page_uid']];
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
$singlePage=(object)['id'=>$sections['/forum1']['slug'],'uid'=>$sections['/forum1']['page_uid']];
$singleIndex=cms_block_models($singlePage);
demo_check(count($singleIndex)===1&&count($singleIndex[0]['data']['subforums'])===3&&$singleIndex[0]['data']['pages']===1,'one independent forum at /forum1');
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
demo_check(count($widgets)===4,'four independent read-only home widgets');
$theme=$source.'/templates/base-minimal';
$render=static function(array $row,array $config,array $model) use($theme): string {
    ob_start();try {cms_theme_render_block($theme,['id'=>$row['id'],'view'=>'selection','data'=>$model,'display_variant'=>$config['display_variant']]);return ob_get_contents();}
    finally {ob_end_clean();}
};
$planned=array_column(cms_block_models((object)['id'=>'index','uid'=>$home]),null,'id');
foreach($widgets as $row) demo_check(($planned[$row['id']]['view']??null)==='selection'&&!empty($planned[$row['id']]['data']['items']),'planned home selection renders');
$expectedRoutes=['/forum1','/news','/blog','/gallery'];$expectedCounts=[4,1,1,1];$expectedOrders=['newest','random','newest','random'];
foreach($widgets as $i=>$row) {
    $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
    $model=cms_selection_model($db,$config,'ru',null);
    demo_check(count($model['items'])===$expectedCounts[$i]&&$config['selection_order']===$expectedOrders[$i],'visible home widget entries and order');
    $html=$render($row,$config,$model);
    demo_check(str_contains($html,'cms-selection-'.$config['display_variant']),'actual widget template');
    foreach($model['items'] as $item) demo_check(str_starts_with($item['href'],$expectedRoutes[$i].'?'),'widget points to the original collection');
    if ($config['record_kind']==='images') {
        demo_check(count(cms_selection_source_ids($config['selection_sources']))===2,'gallery sources intentionally overlap');
        $image=cms_file_url_relative($model['items'][0]['image'],'/files/','media-public');
        $imageRecord=cms_media_record_by_address($db,$image);
        demo_check($imageRecord!==null&&str_starts_with($imageRecord['mime'],'image/')&&cms_media_marks(DR,[$image])===[$model['items'][0]['image']=>true],'authorized stable image and original material address');
        $randomConfig=array_replace($config,['size'=>100]);$randomItems=cms_selection_model($db,$randomConfig,'ru',null)['items'];
        demo_check(count($randomItems)===8&&count(array_unique(array_column($randomItems,'href')))===8,'random union deduplicates all eight gallery entries');
        demo_check(count(array_unique(array_column($randomItems,'image')))===4,'random gallery uses distinct image files');
    }
}
foreach(['/blog','/gallery'] as $path) {
    $page=(object)['id'=>$sections[$path]['slug'],'uid'=>$sections[$path]['page_uid']];
    $blockId=(int)$sections[$path]['block_id'];
    $type=$sections[$path]['type_key'];$topic=cms_query($db,'SELECT thread_id FROM core_content_entries WHERE type_key=? AND thread_id IS NOT NULL LIMIT 1',[$type])->fetchColumn();
    demo_check(is_string($topic),'collection has real comments '.$path);
    $_GET=['pi_'.$blockId=>$topic];
    $detail=array_column(cms_block_models($page),null,'id')[$blockId]['data'];
    demo_check($detail['detail']&&$detail['discussion']&&count($detail['comments'])>0,'detail renders discussion '.$path);
}
$_GET=[];
$all=['source_scope'=>'all','record_kind'=>'both','size'=>100];
$items=cms_selection_model($db,$all,'ru',null)['items'];
demo_check(count($items)===57&&count(array_unique(array_column($items,'href')))===57,'all materials and replies from overlapping sources without duplicate identities');
$replies=array_values(array_filter($items,static fn($item)=>$item['kind']==='reply'));
demo_check(count($replies)===19,'all visible replies');
foreach($replies as $item) demo_check(str_contains($item['href'],'&ft_')&&str_contains($item['href'],'-comment-'),'reply link has page and anchor');
$galleryType=$sections['/gallery']['type_key'];
cms_query($db,"UPDATE core_content_access SET visibility='assigned' WHERE type_key=?",[$galleryType]);
$galleryConfig=json_decode($widgets[3]['config_json'],true,32,JSON_THROW_ON_ERROR);
demo_check(cms_selection_model($db,$galleryConfig,'ru',null)['items']===[],'revoked gallery is absent from aggregate');
cms_query($db,"UPDATE core_content_access SET visibility='public' WHERE type_key=?",[$galleryType]);
demo_check(count(cms_selection_model($db,$galleryConfig,'ru',null)['items'])===1,'next read restores permitted images');
demo_check((int)$db->query('SELECT count(*) FROM core_content_entries WHERE thread_id IS NULL')->fetchColumn()===38,'no duplicated root materials');
demo_check((int)$db->query('SELECT count(*) FROM core_content_entries WHERE thread_id IS NOT NULL')->fetchColumn()===19,'nineteen replies');
$demoImages=array_values(array_filter(cms_media_record_children($db,''),static fn(array $r)=>$r['kind']==='file'&&$r['mime']==='image/png'&&str_starts_with($r['name'],'demo-')));
demo_check(count($demoImages)===4,'four shared library image records');
$expectedHashes=array_map(static fn(string $png)=>hash('sha256',$png),$demo['images']);
$actualHashes=array_column($demoImages,'sha256');sort($expectedHashes);sort($actualHashes);
demo_check($actualHashes===$expectedHashes,'all four installed image payloads match the demo source');
foreach($demoImages as $r) {
    $hash=cms_transaction($db,static function(PDO $db) use($r): string {
        $f=cms_media_record_open($db,cms_media_record_address($r));
        try {return hash('sha256',stream_get_contents($f['stream']));} finally {fclose($f['stream']);}
    });
    demo_check($hash===$r['sha256'],'current image bytes are readable through common storage');
}
demo_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
// Personal collections use the existing material author, not a second store.
require_once $source.'/system/core/account-lifecycle.php';
$alice=cms_account_create('demoalice','demoalice@example.test','demo-password-one',true);
$bob=cms_account_create('demobob','demobob@example.test','demo-password-two',true);
foreach(['/blog','/gallery'] as $path) {
    $section=$sections[$path];$config=json_decode($section['config_json'],true,32,JSON_THROW_ON_ERROR);
    $one=cms_query($db,'SELECT entry_id FROM core_content_entries WHERE type_key=? AND thread_id IS NULL ORDER BY entry_id LIMIT 1',[$section['type_key']])->fetchColumn();
    cms_query($db,'UPDATE core_content_entries SET author_id=? WHERE entry_id=?',[$alice,$one]);
    $block=array_column(cms_block_rows($section['page_uid'],true),null,'id')[(int)$section['block_id']];
    $selection=cms_content_placed_selection($block)+['author_only'=>true];
    $mine=cms_content_page($db,$selection,1,20,true,null,'ru',$alice);
    demo_check($mine['total']===1&&$mine['items'][0]['entry_id']===$one,'personal selection is exactly one authored material '.$path);
    demo_check(cms_content_page($db,$selection,1,20,true,null,'ru',$bob)['total']===0&&cms_content_page($db,$selection,1,20,true,null,'ru',null)['total']===0,'personal selection never widens '.$path);
    demo_check(cms_content_personal_kind($db,$block,$alice)===$section['preset']&&cms_content_personal_kind($db,$block,null)===null,'personal route requires scoped account '.$path);
    $incomplete=$block;unset($incomplete['revision'],$incomplete['scope_key']);
    demo_check(cms_content_personal_kind($db,$incomplete,$alice)===null,'incomplete placement fails closed '.$path);
    demo_check(cms_content_personal_kind($db,array_replace($block,['revision'=>(int)$block['revision']+1]),$alice)===null,'stale placement fails closed '.$path);
}
// The shared address must survive the primary forum's independent state.
$uid=$forumPage->uid;$primary=$sections['/forum2'];$first=(int)$primary['block_id'];
$second=(int)cms_query($db,"SELECT id FROM core_page_blocks WHERE page_uid=? AND module_id='@content' AND id<>?",[$uid,$first])->fetchColumn();
$token=static fn()=>cms_function_policy_token(cms_site_builder_rows($db,$uid)[$uid],cms_function_policy($db));
cms_structure_toggle($db,['section_uid'=>$uid,'token'=>$token(),'active'=>0]);
demo_check(cms_site_section_page_allowed($db,$uid,'')&&cms_content_page_scope_allowed($db,$uid),'primary disabled while sibling remains public');
demo_check((int)cms_query($db,'SELECT published FROM core_pages WHERE uid=?',[$uid])->fetchColumn()===1,'shared page publication preserved');
demo_check(array_keys(array_column(cms_block_models($forumPage),null,'id'))===[$second],'only enabled sibling rendered');
cms_structure_toggle($db,['section_uid'=>$uid,'token'=>$token(),'active'=>1]);
cms_query($db,"UPDATE core_content_access SET visibility='assigned' WHERE type_key=?",[$primary['type_key']]);
demo_check(cms_content_page_scope_allowed($db,$uid)&&array_keys(array_column(cms_block_models($forumPage),null,'id'))===[$second],'primary ACL does not block or expose sibling');
cms_query($db,"UPDATE core_content_access SET visibility='public' WHERE type_key=?",[$primary['type_key']]);
cms_structure_toggle($db,['section_uid'=>$uid,'token'=>$token(),'active'=>0]);
$secondRevision=static fn()=>(int)cms_query($db,'SELECT revision FROM core_page_blocks WHERE id=?',[$second])->fetchColumn();
cms_structure_block_action($db,'toggle_structure_block',['block_id'=>$second,'revision'=>$secondRevision(),'active'=>0],'forum');
demo_check(!cms_site_section_page_allowed($db,$uid,''),'both forums disabled close the address');
cms_structure_block_action($db,'toggle_structure_block',['block_id'=>$second,'revision'=>$secondRevision(),'active'=>1],'forum');
demo_check(cms_site_section_page_allowed($db,$uid,''),'sibling can reopen the shared address');
$materials=(int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn();
cms_structure_delete($db,['section_uid'=>$uid,'token'=>$token(),'confirm'=>'1']);
$promoted=cms_site_builder_rows($db,$uid)[$uid];
demo_check((int)$promoted['block_id']===$second&&$promoted['route_path']==='/forum2','primary removal transfers address to remaining instance');
demo_check(cms_query($db,'SELECT 1 FROM core_page_blocks WHERE id=?',[$first])->fetchColumn()===false&&(int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn()===$materials,'only removed placement deleted, all materials retained');
demo_check(cms_site_section_page_allowed($db,$uid,'')&&$db->query('PRAGMA foreign_key_check')->fetch()===false,'promoted route and foreign keys');
echo "PASS: $n demo installation and shared presentation checks.\n";
