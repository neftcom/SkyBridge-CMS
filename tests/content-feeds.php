<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-feeds-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return in_array($id,['file_manager','site-editor','content-blocks','sitemap','feeds'],true);}
}
require $source.'/system/core/blocks.php';
require $source.'/system/core/content-feeds.php';
putenv('SPS_SITE_URL=https://example.test');
$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true,'locale'=>null,'home_uid'=>''];
function feed_contract_check(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
$db=cms_db();$uid=sps_page_read_metadata('index')['uid'];
$set=cms_content_set_save($db,['set_key'=>'feed-fixture','title'=>'Feed','revision'=>0,'kind'=>'catalog']);
$post=['type_key'=>'news','type_revision'=>cms_content_type($db,'news')['revision'],'entry_id'=>'','revision'=>0,'title'=>'Visible','summary'=>'Public summary','body'=>'','locale'=>'en','state'=>'published','values'=>[],'sets'=>[$set]];
$id=cms_content_save($db,$post);
cms_content_save($db,array_replace($post,['title'=>'Draft','state'=>'draft']));
cms_content_save($db,array_replace($post,['title'=>'Outside','sets'=>[]]));
$config=['type'=>'news','set'=>$set,'view'=>'cards','feed_format'=>'both','feed_size'=>10];
$block=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>1,'enabled'=>1,'config'=>$config]);
$m=cms_content_feed_model($db,$block,'rss','en');
feed_contract_check($m!==null&&count($m['items'])===1&&$m['items'][0]['title']==='Visible','only published matching records');
feed_contract_check(str_contains($m['items'][0]['url'],'pi_'.$block.'='.$id),'correct placement URL');
feed_contract_check(count(cms_content_feed_links($db,$block,'en'))===2,'both feed links');
// A transaction must not reuse a policy cached by an earlier page projection.
$policyAddress=cms_store_address(sps_data_path('config/structure-functions.json'));
cms_transaction($db,static fn(PDO $db)=>cms_store_write_inside($db,$policyAddress,json_encode(['rss'=>'deny'],JSON_THROW_ON_ERROR)));
cms_transaction($db,static function(PDO $db) use($block): void {
    feed_contract_check(cms_content_feed_model($db,$block,'rss','en')===null,'RSS endpoint obeys fresh site prohibition');
    feed_contract_check(array_keys(cms_content_feed_links($db,$block,'en'))===['json'],'feed links use same policy');
    feed_contract_check(cms_content_feed_model($db,$block,'json','en')!==null,'JSON remains available');
});
cms_transaction($db,static fn(PDO $db)=>cms_store_write_inside($db,$policyAddress,'{}'));
cms_transaction($db,static function(PDO $db) use($block): void {
    feed_contract_check(count(cms_content_feed_links($db,$block,'en'))===2,'saved RSS format returns after prohibition removed');
});
cms_query($db,'UPDATE core_content_sets SET public=0 WHERE set_key=?',[$set]);
feed_contract_check(cms_content_feed_model($db,$block,'rss','en')===null,'closed group does not expose feed metadata');
cms_query($db,'UPDATE core_content_sets SET public=1 WHERE set_key=?',[$set]);
cms_query($db,'UPDATE core_page_blocks SET enabled=0 WHERE id=?',[$block]);
feed_contract_check(cms_content_feed_model($db,$block,'rss','en')===null,'disabled block denied');
cms_query($db,'UPDATE core_page_blocks SET enabled=1 WHERE id=?',[$block]);
cms_query($db,'UPDATE core_pages SET access=2 WHERE uid=?',[$uid]);
feed_contract_check(cms_content_feed_model($db,$block,'json','en')===null,'private page denied');
cms_query($db,'UPDATE core_pages SET access=1 WHERE uid=?',[$uid]);
cms_query($db,"UPDATE core_content_access SET visibility='registered' WHERE type_key='news'");
feed_contract_check(cms_content_feed_model($db,$block,'rss','en')===null,'private content type denied');
cms_query($db,"UPDATE core_content_access SET visibility='public' WHERE type_key='news'");
cms_query($db,"UPDATE core_content_types SET enabled=0 WHERE type_key='news'");
feed_contract_check(cms_content_feed_model($db,$block,'rss','en')===null&&cms_content_feed_links($db,$block,'en')===[],'disabled type does not expose feed metadata');
cms_query($db,"UPDATE core_content_types SET enabled=1 WHERE type_key='news'");
cms_content_save($db,array_replace($post,['entry_id'=>$id,'revision'=>1,'state'=>'archived']));
feed_contract_check(cms_content_feed_model($db,$block,'rss','en')['items']===[],'revoked publication disappears');
// The same entry may be in two collections. A pin changes order, not membership.
$type=cms_content_type_save($db,['type_key'=>'feed-fixture-type','title'=>'Feed fixture','revision'=>0,'enabled'=>1]);
foreach ([['date','date',true],['visible_file','file',true],['private_file','file',false],['excluded_file','file',true]] as [$key,$kind,$public]) {
    $def=['type_key'=>$type,'field_key'=>$key,'title'=>$key,'field_type'=>$kind,'type_revision'=>cms_content_type($db,$type)['revision']];
    if ($public) $def['public']=1;
    cms_content_field_save($db,$def);
}
$revision=cms_content_type($db,$type)['revision'];
$sets=[];
foreach (['feed-a','feed-b'] as $key) $sets[]=cms_content_set_save($db,['set_key'=>$key,'title'=>$key,'revision'=>0,'kind'=>'catalog']);
require_once __DIR__.'/media-record-fixture.php';
$files=[];foreach (['body','visible','private','excluded'] as $key)
    $files[$key]=fixture_media($db,$key.'.txt',"Attachment ".$key.".\n")['address'];
$urls=array_map('cms_media_url',$files);
$values=['date'=>'2027-01-03','visible_file'=>$urls['visible'],'private_file'=>$urls['private'],'excluded_file'=>$urls['excluded']];
$post=['type_key'=>$type,'type_revision'=>$revision,'entry_id'=>'','revision'=>0,'title'=>'A','summary'=>'Summary A',
    'body'=>'<p>Complete &amp; text <a href="'.$urls['body'].'">body</a></p>','locale'=>'en','state'=>'published','values'=>$values,'sets'=>$sets];
$a=cms_content_save($db,$post);
$b=cms_content_save($db,array_replace($post,['title'=>'B','body'=>'','values'=>array_replace($values,['date'=>'2027-01-01','visible_file'=>'','private_file'=>'','excluded_file'=>'']),'sets'=>[$sets[1]]]));
$outside=cms_content_save($db,array_replace($post,['title'=>'Outside source','sets'=>[]]));
$draft=cms_content_save($db,array_replace($post,['title'=>'Draft pin','state'=>'draft']));
cms_content_translation_save($db,['entry_id'=>$a,'revision'=>1,'type_revision'=>$revision,'translation_locale'=>'de','title'=>'A Deutsch',
    'summary'=>'Zusammenfassung','body'=>'<p>Vollständiger Text <a href="'.$urls['body'].'">body</a></p>','values'=>[],'complete'=>'1']);
$place=static function(int $position,array $config) use($uid): int {
    return cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>$position,'enabled'=>1,'config'=>$config]);
};
$base=['type'=>$type,'view'=>'cards','detail_fields'=>"visible_file\nprivate_file"];
$p1=$place(2,$base+['set'=>$sets[0]]);
$p2=$place(3,$base+['set'=>$sets[1]]);
$rootConfig=$base+['feed_format'=>'both','feed_sources'=>$p1."\n".$p2."\n".$p1,'feed_text'=>'full','feed_attachments'=>1,
    'feed_title'=>'Combined','feed_description'=>'Two collections','feed_size'=>10,'order'=>'field_asc','sort_field'=>'date','pin'=>$draft];
$root=$place(4,$rootConfig);
feed_contract_check(array_keys(cms_content_collection_catalog($db,[$p1,$p2]))===[$p1,$p2],'same catalogue resolves visual and saved source choices');
$m=cms_transaction($db,static fn(PDO $db)=>cms_content_feed_model($db,$root,'json','de'));
feed_contract_check($m['title']==='Combined'&&$m['description']==='Two collections','custom channel metadata');
feed_contract_check(array_column($m['items'],'title')===['B','A Deutsch'],'union de-duplicates and applies date order; draft pin excluded');
feed_contract_check(str_contains($m['items'][1]['url'],'pi_'.$p1.'='.$a),'first available source used for item URL');
feed_contract_check($m['items'][1]['language']==='de'&&str_contains($m['items'][1]['text'],'Vollständiger Text'),'localized full text');
feed_contract_check($m['items'][0]['language']==='en','untranslated body reports original language');
feed_contract_check($m['items'][0]['summary_language']==='en'&&$m['items'][1]['summary_language']==='de','summary locale comes from its own field');
feed_contract_check($m['items'][0]['title_language']==='en'&&$m['items'][1]['title_language']==='de','title locale comes from its own field');
// The common ordered window and source provenance agree with the
// authoritative ordinary page, including translated titles and body.
cms_transaction($db,static function(PDO $db) use($rootConfig,$p1,$p2,$a,$b): void {
    $sources=array_values(cms_content_public_placements($db,[$p1,$p2],true));
    $rows=iterator_to_array(cms_content_feed_rows($db,$rootConfig,$sources,'de',true,10,[]),false);
    feed_contract_check(count($rows)===2,'bounded ordered source rows');
    feed_contract_check($rows[0][0]['entry_id']===$b&&(int)$rows[0][1]['id']===$p2,'second source supplies B');
    feed_contract_check($rows[1][0]['entry_id']===$a&&(int)$rows[1][1]['id']===$p1&&$rows[1][0]['title_locale']==='de','first source supplies A and actual title locale');
});
$attachments=array_column($m['items'][1]['attachments'],'url');sort($attachments);
$expected=['https://example.test'.$urls['body'],'https://example.test'.$urls['visible']];sort($expected);
feed_contract_check($attachments===$expected,'only displayed, public, existing attachments');
cms_transaction($db,static fn(PDO $db)=>cms_store_write_inside($db,$policyAddress,'{"feed_attachments":"deny"}'));
foreach(['rss','json'] as $format) {
    $restricted=cms_content_feed_model($db,$root,$format,'de');
    feed_contract_check(count($restricted['items'])===2&&!isset($restricted['items'][1]['attachments']),'global prohibition suppresses attachments in both formats');
}
cms_transaction($db,static fn(PDO $db)=>cms_store_write_inside($db,$policyAddress,'{}'));
feed_contract_check(cms_content_feed_model($db,$root,'json','de')['items'][1]['attachments']===$m['items'][1]['attachments'],'removing prohibition restores saved preference');
$projected=glob(DR.'/data/temp/media-projection/*')?:[];
feed_contract_check($projected===[],'feed and field validation release all verified projections');
$metadata=array_column($m['items'][1]['attachments'],null,'url');
feed_contract_check($metadata['https://example.test'.$urls['body']]['title']==='body.txt'&&
    $metadata['https://example.test'.$urls['body']]['size_in_bytes']===strlen("Attachment body.\n"),'inline attachment uses original name and verified length');
// Equal bytes at different addresses do not share access rights.
$alias=fixture_media($db,'alias.txt',"Attachment body.\n")['address'];
$fake=fixture_media($db,'wrong.pdf','not a PDF')['address'];
cms_transaction($db,static function(PDO $db) use($files,$alias,$fake): void {
    $rows=cms_media_records_by_addresses($db,[$files['body'],$alias,$fake]);
    $probe=new CmsMediaMimeProbe($db,DR);
    feed_contract_check($probe->mime($rows[$files['body']])==='text/plain'&&$probe->mime($rows[$alias])==='text/plain','same bytes have one MIME receipt');
    feed_contract_check($probe->mime($rows[$fake])!=='application/pdf','incorrect stored MIME cannot bypass byte probe');
    $access=sps_media_access_records(DR,[$files['body'],$alias],false,$db,true);
    feed_contract_check($access[$files['body']]['allowed']&&!$access[$alias]['allowed']&&$access[$alias]['record']===null,'unclaimed alias not promoted by shared payload');
    feed_contract_check((glob(DR.'/data/temp/media-projection/*')?:[])===[],'temporary bytes released after each inspection');
});
$update=static function(array $config) use($uid,$root,$db): void {
    $row=cms_query($db,'SELECT revision FROM core_page_blocks WHERE id=?',[$root])->fetch();
    cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','block_id'=>$root,'revision'=>$row['revision'],'position'=>4,'enabled'=>1,'config'=>$config]);
};
$update(array_replace($rootConfig,['pin'=>$a]));
$m=cms_transaction($db,static fn(PDO $db)=>cms_content_feed_model($db,$root,'rss','en'));
feed_contract_check(array_column($m['items'],'title')===['A','B'],'public pin precedes sort');
cms_query($db,'UPDATE core_page_blocks SET enabled=0 WHERE id=?',[$p1]);
$m=cms_transaction($db,static fn(PDO $db)=>cms_content_feed_model($db,$root,'json','en'));
feed_contract_check(count($m['items'])===2&&str_contains($m['items'][0]['url'],'pi_'.$p2.'='.$a),'closed first source no longer selected');
cms_query($db,"UPDATE core_content_fields SET public=0 WHERE type_key=? AND field_key='visible_file'",[$type]);
$m=cms_transaction($db,static fn(PDO $db)=>cms_content_feed_model($db,$root,'json','en'));
feed_contract_check(array_column($m['items'][0]['attachments'],'url')===['https://example.test'.$urls['body']],'file privacy rechecked at export');
cms_query($db,'UPDATE core_page_blocks SET enabled=0 WHERE id=?',[$p2]);
$m=cms_transaction($db,static fn(PDO $db)=>cms_content_feed_model($db,$root,'json','en'));
feed_contract_check($m['items']===[],'all explicit sources closed: never fall back to root selection');
// Many distinct placements exercise the bounded source planner rather
// than one large OR. Overlapping sources must not duplicate entries,
// and a last-batch entry can outrank the entire earlier window.
$manySet=cms_content_set_save($db,['set_key'=>'feed-many','title'=>'Many','revision'=>0,'kind'=>'catalog']);
$lateSet=cms_content_set_save($db,['set_key'=>'feed-late','title'=>'Late','revision'=>0,'kind'=>'catalog']);
$manyIds=[];
for($i=1;$i<=37;++$i) {
    $date=sprintf('2027-02-%02d',1+($i%27));
    $manyIds[]=cms_content_save($db,array_replace($post,['title'=>sprintf('Row %02d',$i),'summary'=>'Summary','body'=>'<p>Text</p>',
        'values'=>array_replace($values,['date'=>$date,'visible_file'=>'','private_file'=>'','excluded_file'=>'']),'sets'=>[$manySet]]));
}
$late=cms_content_save($db,array_replace($post,['title'=>'Late source first','body'=>'<p>Late</p>','values'=>array_replace($values,['date'=>'2027-01-01','visible_file'=>'','private_file'=>'','excluded_file'=>'']),'sets'=>[$lateSet]]));
$manySources=[];for($i=0;$i<36;++$i) $manySources[]=$place(10+$i,$base+['set'=>$manySet]);
$lateSource=$place(46,$base+['set'=>$lateSet]);$manySources[]=$lateSource;
$update(array_replace($rootConfig,['feed_sources'=>implode("\n",$manySources),'feed_size'=>35,'pin'=>'','feed_attachments'=>0]));
$combined=cms_content_feed_model($db,$root,'json','de');
feed_contract_check(count($combined['items'])===35&&$combined['items'][0]['title']==='Late source first','many-source top window includes last batch and crosses body batches');
$reference=cms_transaction($db,static function(PDO $db)use($rootConfig,$manySources,$lateSource): array {
    $sources=cms_content_public_placements($db,[$manySources[0],$lateSource],true);
    return cms_content_page($db,array_replace($rootConfig,['pin'=>'']),1,35,true,null,'de',null,array_map('cms_content_placed_selection',array_values($sources)),false,[])['items'];
});
feed_contract_check(array_column($combined['items'],'title')===array_column($reference,'title'),'exact ordinary SQL ordering and deduplication');
feed_contract_check(str_contains($combined['items'][0]['url'],'pi_'.$lateSource.'='.$late),'last source provenance retained');
foreach(array_slice($combined['items'],1) as $row) feed_contract_check(str_contains($row['url'],'pi_'.$manySources[0].'='),'earliest matching source retained across batches');
$update(array_replace($rootConfig,['feed_sources'=>implode("\n",$manySources),'feed_size'=>4,'pin'=>$manyIds[36],'feed_attachments'=>0]));
$pinned=cms_content_feed_model($db,$root,'rss','en');
feed_contract_check(count($pinned['items'])===4&&str_contains($pinned['items'][0]['url'],'='.$manyIds[36].'&'),'pin uses same total order in every batch');
cms_query($db,'UPDATE core_page_blocks SET enabled=0 WHERE id=?',[$manySources[0]]);
$reselected=cms_content_feed_model($db,$root,'rss','en');
feed_contract_check(str_contains($reselected['items'][0]['url'],'pi_'.$manySources[1].'='),'revoked earliest source changes provenance without changing identity');
feed_contract_check($reselected['items'][0]['id']===$pinned['items'][0]['id'],'stable ID after source revocation');
echo "PASS: anonymous feeds, bounded many-source selection, localization, order, attachments and revocation.\n";
