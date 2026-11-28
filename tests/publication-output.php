<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/sps-output-test-'.bin2hex(random_bytes(6)));
mkdir(DR.'/data/modules',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}rmdir(DR);
});
require_once $root.'/modules/publication/output-admin.php';
require_once $root.'/modules/publication/feeds.php';
require_once $root.'/system/module-settings.php';
require_once $root.'/modules/gratitude/review-selection.php';
class System {public static function validPath($id): bool {return is_string($id)&&preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)===1;}}
function sps_panel_h($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function sps_feed_modules(): array {return ['news'=>'newstape','jobs'=>'jobs','scientific'=>'scientific','events'=>'events'];}
function sps_module_feed_config($module): array {global $broken; if (in_array($module,$broken ?? [],true)) throw new RuntimeException('fixture broken settings');return ['title'=>$module,'description'=>'default','limit'=>10];}
function sps_feed_section($module) {global $hidden;return in_array($module,$hidden,true)?null:(object)['module'=>$module,'id'=>$module==='newstape'?'news':$module];}
function sps_origin(): string {return 'https://example.test';}
function sps_site_page_path($id): string {return '/'.$id;}
function sps_sections(): array {return ['publications'=>(object)['id'=>'publications']];}
function sps_xml($s): string {return htmlspecialchars((string)$s,ENT_XML1|ENT_QUOTES,'UTF-8');}
function sps_site_rows($module): array {global $rows;return $rows[$module] ?? [];}
function sps_records($page,$body=false,$latest=null,?array $rows=null): iterable {
    global $bodyReads;
    $rows ??= sps_site_rows($page->module);
    if ($latest!==null) $rows=array_slice(array_reverse($rows,true),0,$latest,true);
    foreach ($rows as $id=>$row) {
        $url=sps_origin().'/'.$page->id.'?id='.$id;
        if ($body) ++$bodyReads;
        yield ['id'=>$id,'guid'=>$url,'url'=>$url,'title'=>$row[1],'date'=>$row[2],'modified'=>$row[3],
            'text'=>$body?$row[4]:'','summary'=>$body?$row[5]:'',
            'attachment'=>['url'=>sps_origin().'/files/a.png','mime_type'=>'image/png','size_in_bytes'=>20]];
    }
}
$n=0;function output_check($ok,$msg): void {global $n;if (!$ok) throw new LogicException($msg);++$n;}
function output_reject(callable $fn,$label): void {try {$fn();} catch (InvalidArgumentException|RuntimeException|DomainException $e) {output_check(true,$label);return;}throw new LogicException('Accepted: '.$label);}
$hidden=[];$bodyReads=0;
$rows=['newstape'=>['n1'=>['n1','Older',100,110,'Long news text','News summary'],'n2'=>['n2','Newer',300,310,'Newer text','']],
       'jobs'=>['j1'=>['j1','Work',200,210,'Full work','Work summary']],
       'scientific'=>['s1'=>['s1','Science',400,410,'Full science','Science summary']]];
$base=sps_publication_output();
function sps_admin_module_url($id,$view='index'): string {return 'module.php?module='.$id.'&act='.$view;}
function sps_admin_view_for_action($act): string {return $act;}
function sps_admin_csrf_input(): string {return '<input name="csrf" value="fixture">';}
$render=static function(string $view): string {
    ob_start();sps_publication_admin_screen($view);return ob_get_clean();
};
$show=$render('cfg');$feeds=$render('feeds');
output_check(str_contains($show,'name="sections[news][enabled]"') && str_contains($show,'name="sections[events][enabled]"') && str_contains($show,'Сохранить витрину'),'actual showcase forms render');
output_check(str_contains($feeds,'name="slug"') && str_contains($feeds,'name="footer[rss]"') && str_contains($feeds,'name="formats[]" value="rss"'),'actual feed forms render');
$broken=['jobs'];$show=$render('cfg');$feeds=$render('feeds');
output_check(str_contains($show,'role="alert"') && str_contains($show,'name="sections[scientific][enabled]"') && str_contains($show,'Сохранить витрину'),'broken catalog isolated in showcase');
output_check(str_contains($feeds,'role="alert"') && str_contains($feeds,'name="slug"') && str_contains($feeds,'name="footer[rss]"'),'broken feed section isolated');
$broken=[];

output_check($base===sps_publication_output_defaults(),'defaults preserve all standard sections and feeds');
output_check(sps_publication_feed_route('/news-rss.xml')===['news','rss'],'legacy route');
output_check(sps_publication_feed_route('/feeds/engineering/feed.json')===['custom:engineering','json'],'custom route');
foreach (['/feeds/../rss.xml','/feeds/123/rss.xml','/feeds/a/unknown','/feeds/a/rss.xml/extra'] as $bad)
    output_check(sps_publication_feed_route($bad)===null,'unknown route');
$legacy=json_decode(sps_feed('news','json'),true,512,JSON_THROW_ON_ERROR);
output_check(array_column($legacy['items'],'title')===['Newer','Older'] && $legacy['items'][1]['content_text']==='Long news text','legacy JSON and order');
output_check(str_contains(sps_feed('news','rss'),'News summary'),'legacy RSS summary');
output_check(sps_publication_footer_links()===['rss'=>'/news-rss.xml','json'=>'/news-feed.json'],'legacy footer');
$post=['action'=>'create','slug'=>'engineering','title'=>'Engineering','description'=>'News and works','sections'=>['news','jobs'],
    'limit'=>'2','formats'=>['rss','json'],'content'=>'summary','order'=>'latest','revision'=>sps_publication_output_revision($base)];
$out=sps_publication_admin_save('save_feeds',$post);
output_check($out===sps_publication_output(),'persisted profile');
output_check(!str_contains(sps_publication_admin_checkbox('formats[]','RSS',true,'rss'),'value="1"'),'correct checkbox value');
$bodyReads=0;$combined=json_decode(sps_feed('custom:engineering','json'),true,512,JSON_THROW_ON_ERROR);
output_check(array_column($combined['items'],'title')===['Newer','Work'],'merge then global sort/limit');
output_check($bodyReads===2,'only selected bodies read');
output_check($combined['items'][1]['content_text']==='Work summary' && !isset($combined['items'][1]['attachments']),'summary and attachment policy');
output_check($combined['items'][1]['tags']===['Наши работы'] && $combined['feed_url']==='https://example.test/feeds/engineering/feed.json','section and self link');
output_check(str_contains(sps_feed('custom:engineering','rss'),'<category>Наши работы</category>'),'RSS category');
$hidden=['jobs'];
output_check(array_column(json_decode(sps_feed('custom:engineering','json'),true)['items'],'title')===['Newer','Older'],'hidden page excluded');
$hidden=['jobs','newstape'];
output_check(sps_feed('custom:engineering','rss')===null,'no public pages means unavailable');
$hidden=[];
output_reject(fn()=>sps_publication_admin_save('save_feeds',$post),'stale write');
output_reject(fn()=>sps_publication_admin_save('save_feeds',array_replace($post,['revision'=>sps_publication_output_revision($out)])),'duplicate address');
output_reject(fn()=>sps_publication_admin_save('save_feeds',array_replace($post,['slug'=>'other','sections'=>[],'revision'=>sps_publication_output_revision($out)])),'empty section set');
output_check(sps_publication_output()===$out,'rejected writes do not replace state');
$out=sps_publication_admin_save('save_feeds',['action'=>'standard','key'=>'news','formats'=>['json'],'content'=>'full','order'=>'oldest','attachments'=>'1','revision'=>sps_publication_output_revision($out)]);
output_check(sps_feed('news','rss')===null && sps_feed('news','json')!==null,'format disable independent');
output_check(array_column(json_decode(sps_feed('news','json'),true)['items'],'title')===['Older','Newer'],'standard sorting');
$out=sps_publication_admin_save('save_feeds',['action'=>'footer','footer'=>['rss'=>'custom:engineering','json'=>''],'revision'=>sps_publication_output_revision($out)]);
output_check(sps_publication_footer_links()===['rss'=>'/feeds/engineering/rss.xml'],'footer selection and hide');
$fields=[];foreach ($out['showcase'] as $key=>$cfg) $fields[$key]=['enabled'=>'1','mode'=>'cards','count'=>'2','order'=>'title','pin'=>'','show_image'=>'1','show_summary'=>'1'];
unset($fields['jobs']['enabled']);
$out=sps_publication_admin_save('save_showcase',['action'=>'showcase','sections'=>$fields,'revision'=>sps_publication_output_revision($out)]);
output_check(!$out['showcase']['jobs']['enabled'] && !$out['showcase']['news']['show_date'],'showcase field switches');
output_check(sps_feed('jobs','json')!==null,'showcase independent of feed');
$out=sps_publication_admin_save('save_feeds',array_replace($post,['action'=>'custom','formats'=>[],'revision'=>sps_publication_output_revision($out)]));
output_check(isset($out['custom']['engineering']) && sps_feed('custom:engineering','rss')===null && sps_publication_footer_links()===[],'disable without deletion');
$output=sps_publication_output();output_check($output===$out,'full config reload');
$out=sps_publication_output_change(sps_publication_output_revision($out),static function(&$v){$v['showcase']['jobs']['pin']='j1';});
unset($fields['jobs']['pin']);
$out=sps_publication_admin_save('save_showcase',['action'=>'showcase','sections'=>$fields,'revision'=>sps_publication_output_revision($out)]);
output_check($out['showcase']['jobs']['pin']==='j1','unavailable pin selector does not clear stored selection');

foreach (['mod.sitemap','gratitude','experts','documents'] as $module) mkdir(DR.'/data/modules/'.$module,0700,true);
file_put_contents(DR.'/data/modules/mod.sitemap/defaults.json','{"filtr_page":"","show_style":"0"}');
file_put_contents(DR.'/data/modules/gratitude/defaults.json','{"name_section":"Отзывы","amt_reviews":"1","show_section":"1"}');
file_put_contents(DR.'/data/modules/experts/defaults.json','{"id_page":"experts","position_prev":"3","amt_experts":"3"}');
$map=sps_module_settings('mod.sitemap');
output_check($map['map_news']==='1' && $map['map_expert_docs']==='1','new map defaults');
sps_module_settings_save('mod.sitemap',array_replace($map,['map_news'=>'0']));
sps_module_settings_save('mod.sitemap',['filtr_page'=>'news','show_style'=>'0']);
output_check(sps_module_settings('mod.sitemap')['map_news']==='0','legacy save preserves expanded fields');
$docs=sps_module_settings('documents');sps_module_settings_save('documents',array_replace($docs,['doc_company_description'=>'expanded']));
output_check(sps_module_settings('documents')['doc_company_description']==='expanded' && sps_module_settings('documents')['doc_council_description']==='collapsed','independent document catalogs');
output_check(array_keys(sps_module_display_rows(['a'=>['a','Z'], 'b'=>['b','A']],'title'))===['b','a'],'display sort');
$people=sps_module_settings('experts');sps_module_settings_save('experts',array_replace($people,['position_prev'=>'4','people_bio'=>'0']));
output_check(sps_module_settings('experts')['position_prev']==='4' && sps_module_settings('experts')['people_bio']==='0','expert display controls');
$cards=[['name'=>'one','image'=>'','document'=>'a'],['name'=>'two','image'=>'b','document'=>''],['name'=>'empty','image'=>'','document'=>'']];
output_check(array_column(sps_review_home_cards($cards,2,'reverse'),'name')===['two','one'],'ordered review sample');
output_check(count(sps_review_home_cards($cards,10,'random'))===2 && sps_review_home_cards($cards,0)===[],'sample without replacement and zero');
echo "PASS: $n publication output, feed, storage and catalog settings checks.\n";
