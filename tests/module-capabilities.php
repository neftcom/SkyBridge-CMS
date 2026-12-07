<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/module-catalog.php';
function cap_check(bool $ok): void {if (!$ok) throw new LogicException('Capability check failed.');}
function cap_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){return;}throw new LogicException('Invalid capability accepted.');}
$m=['id'=>'notes','api'=>1,'schema_version'=>1,'storage'=>'sql','requires'=>[],'title'=>'Notes','description'=>'Notes catalog','group'=>'materials','block'=>true,'uses'=>['search','wysiwyg','files','public_addresses'],'capabilities'=>['search'=>['api'=>1,'source'=>'block','deduplicate'=>'scope','types'=>['notes'=>['fields'=>['title','text'],'label'=>'title']]],'public_addresses'=>['api'=>1,'types'=>['notes']]]];
cap_check(cms_module_manifest_validate($m,'notes')['uses']===$m['uses']);
$api=$m;$api['api_operations']=['search.query'=>1,'search.evidence'=>1];
cap_check(cms_module_manifest_validate($api,'notes')['api_operations']===$api['api_operations']);
foreach([['search.query'=>2],['search.query'=>'1'],['database.raw'=>1],['search.query'],null] as $requirements) {
    $bad=$api;$bad['api_operations']=$requirements;cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
}
$bad=$api;$bad['uses']=['files'];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
cap_check(cms_module_package('telegram')['api_operations']===['search.evidence'=>1]);
foreach(['telegram','max'] as $id) {
    $provider=cms_module_package($id);
    cap_check($provider['delivery_provider']===1&&in_array('delivery.php',cms_module_required_members($provider),true));
    foreach([0,'1',true,2,null] as $value) cap_reject(fn()=>cms_module_manifest_validate(array_replace($provider,['delivery_provider'=>$value]),$id));
    $bad=$provider;unset($bad['delivery_provider']);cap_reject(fn()=>cms_module_manifest_validate($bad,$id));
    $bad=$provider;$bad['uses']=array_values(array_diff($bad['uses'],['scheduler']));cap_reject(fn()=>cms_module_manifest_validate($bad,$id));
}
$delivery=['id'=>'email','api'=>1,'schema_version'=>1,'storage'=>'none','uses'=>['delivery','scheduler'],'delivery_provider'=>1,'purpose'=>'output','title'=>'Email','description'=>'Fixture delivery','group'=>'services','capabilities'=>['backup'=>['api'=>1,'shared'=>['delivery']]]];
cap_check(cms_module_manifest_validate($delivery,'email')['delivery_provider']===1);
cap_check(in_array('delivery.php',cms_module_required_members($delivery),true));
$feeds=cms_module_package('feeds');
cap_check($feeds['feed_formats']===['rss','json']&&$feeds['storage']==='none');
foreach ([['feed_formats'=>['rss']],['public_routes'=>['/feeds/block-{id}/rss.xml']],['package_files'=>['rss.php']]] as $change) {
    $bad=array_replace($feeds,$change);cap_reject(fn()=>cms_module_manifest_validate($bad,'feeds'));
}
$map=cms_module_package('sitemap');
cap_check($map['data_requests']===['page.render'=>['public_addresses.page']]&&$map['storage']==='sql'&&$map['delivery_provider']===1&&!cms_core_package('sitemap'));
cap_check($map['public_routes']===['/sitemap.xml','/{key}.txt']&&cms_module_template_files($map)===['templates/base-minimal/modules/sitemap/block.php']);
foreach(['../x.php','/x.php','a/../x.php','a\\x.php'] as $member) {
    $bad=$map;$bad['package_files']=[$member];cap_reject(fn()=>cms_module_manifest_validate($bad,'sitemap'));
}
$bad=$map;$bad['public_routes']=['/feeds/x.xml'];cap_reject(fn()=>cms_module_manifest_validate($bad,'sitemap'));
$bad=$map;$bad['public_routes']=['/sitemap.xml','/sitemap.xml'];cap_reject(fn()=>cms_module_manifest_validate($bad,'sitemap'));
$bad=$m;$bad['uses']=array_values(array_diff($bad['uses'],['public_addresses']));cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$events=$api;$events['uses'][]='events';$events['event_subscriptions']=['public.catalog.changed'=>1];
cap_check(cms_module_manifest_validate($events,'notes')['event_subscriptions']===$events['event_subscriptions']);
foreach([['scheduler.completed'=>1],['public.catalog.changed'=>2],['unknown'=>null],['public.catalog.changed'=>'1'],[],null] as $bad) {
    $next=$events;$next['event_subscriptions']=$bad;cap_reject(fn()=>cms_module_manifest_validate($next,'notes'));
}
$bad=$events;$bad['uses']=$api['uses'];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
cap_check($map['event_subscriptions']===['public.catalog.changed'=>1]);
cap_check($map['provides_operations']['observations']['access']==='owner');
cap_check(!isset($map['optional_api_operations'])&&$map['requires']===[]&&!is_dir(dirname(__DIR__).'/modules/indexnow'));
$provider=cms_module_package('avatars');
cap_check($provider['provides_operations']['image']['result']===['svg'=>'string']);
$consumer=$m;$consumer['uses'][]='modules';
foreach([['avatars'],['file_manager'],null,'avatars'] as $depends)
    cap_reject(fn()=>cms_module_manifest_validate(array_replace($consumer,['requires'=>$depends]),'notes'));
$bad=$consumer;$bad['api_operations']=['module.avatars.image'=>1];
cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad['data_requests']=['page.render'=>['module.avatars.image']];
cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
foreach([[],['module.avatars.image'=>1]] as $optional)
    cap_reject(fn()=>cms_module_manifest_validate(array_replace($consumer,['optional_api_operations'=>$optional]),'notes'));
$ownApi=$provider;$ownApi['api_operations']=['module.avatars.image'=>1];
cap_check(cms_module_manifest_validate($ownApi,'avatars')['api_operations']===$ownApi['api_operations']);
$ownApi['api_operations']['module.avatars.image']=2;
cap_reject(fn()=>cms_module_manifest_validate($ownApi,'avatars'));
$intake=cms_module_package('contact-inbox');
cap_check($intake['intake_provider']===1&&in_array('intake.php',cms_module_required_members($intake),true));
foreach([0,true,'1',2,null] as $v) cap_reject(fn()=>cms_module_manifest_validate(array_replace($intake,['intake_provider'=>$v]),'contact-inbox'));
$bad=$intake;$bad['uses']=array_values(array_diff($bad['uses'],['forms']));cap_reject(fn()=>cms_module_manifest_validate($bad,'contact-inbox'));
$bad=$intake;$bad['storage']='none';cap_reject(fn()=>cms_module_manifest_validate($bad,'contact-inbox'));
$bad=$provider;$bad['provides_operations']['image']['effect']='write';
cap_reject(fn()=>cms_module_manifest_validate($bad,'avatars'));
$bad=$provider;$bad['provides_operations']['image']['handler']='system';
cap_reject(fn()=>cms_module_manifest_validate($bad,'avatars'));
$bad=$provider;$bad['provides_operations']['image']['result']=['data'=>'array'];
cap_reject(fn()=>cms_module_manifest_validate($bad,'avatars'));
$bad=$provider;$bad['provides_operations']['image']['access']='account';
cap_reject(fn()=>cms_module_manifest_validate($bad,'avatars'));
$bad['permissions']=['render'];$bad['provides_operations']['image']['permission']='render';
cap_check(cms_module_manifest_validate($bad,'avatars')['provides_operations']['image']['access']==='account');
$bad=$provider;$bad['provides_operations']['image']['fields']['size']='positive';
cap_reject(fn()=>cms_module_api_check_upgrade($provider,$bad));
$bad['provides_operations']['image']['version']=2;cms_module_api_check_upgrade($provider,$bad);
$planned=$api;$planned['data_requests']=['page.render'=>['search.query']];
cap_check(cms_module_manifest_validate($planned,'notes')['data_requests']===$planned['data_requests']);
$own=$planned;$own['uses'][]='modules';$own['data_requests']['page.render'][]='module.placement.render';
cap_check(cms_module_manifest_validate($own,'notes')['data_requests']===$own['data_requests']);
$bad=$own;$bad['uses']=array_values(array_diff($bad['uses'],['modules']));cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad=$own;$bad['api_operations']['module.placement.render']=1;cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad=$own;$bad['block']=false;cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
cap_check(cms_module_package('ai-chat')['data_requests']===['page.render'=>['module.placement.render']]);
foreach([['page.render'=>['database.raw']],['page.render'=>['search.query','search.query']],['page.render'=>['search.evidence'=>1]],['after.write'=>['search.query']],['page.render'=>[]]] as $bad) {
    $next=$planned;$next['data_requests']=$bad;cap_reject(fn()=>cms_module_manifest_validate($next,'notes'));
}
$next=$planned;$next['uses'][]='content_types';$next['api_operations']['types.rules.write']=1;$next['data_requests']['page.render']=['types.rules.write'];
cap_reject(fn()=>cms_module_manifest_validate($next,'notes'));
cap_check(cms_module_manifest_validate($m,'notes')['capabilities']['search']['files']===false);
foreach(['core'=>true,'grants'=>['admin'],'storage'=>'core','uses'=>['missing']] as $k=>$v) cap_reject(fn()=>cms_module_manifest_validate(array_replace($m,[$k=>$v]),'notes'));
foreach(['source'=>'raw-sql','api'=>2,'types'=>['other'=>['fields'=>['title'],'label'=>'title']],'deduplicate'=>'global','files'=>'yes'] as $k=>$v) {
    $bad=$m;$bad['capabilities']['search'][$k]=$v;cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
}
$bad=$m;$bad['capabilities']['search']['types']['notes']['fields']=['title','secret'];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$selectors=$m;$selectors['capabilities']['search']['types']['notes']['selectors']=['record'];
cap_check(cms_module_manifest_validate($selectors,'notes')['capabilities']['search']['types']['notes']['selectors']===['record']);
foreach([[],['lang'],['../x'],['own'],['record','record'],['record'=>1],[1]] as $list) {
    $bad=$selectors;$bad['capabilities']['search']['types']['notes']['selectors']=$list;
    cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
}
$bad=$m;$bad['capabilities']['public_addresses']['types']=['private'];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
cap_check(cms_core_package('site-editor')&&cms_core_package('file_manager')&&!cms_core_package('notes'));
cap_check(array_keys(cms_module_capability_registry('search'))===['content-blocks','text-library']);
cap_check(!isset(cms_module_capability_registry('search')['ai-chat']));
$library=cms_module_package('text-library');
cap_check($library['setup_localized_fields']===['collection_labels'=>'keyed_labels']);
foreach([['collection_labels'=>'integer'],['undeclared'=>'text'],['title'=>'text'],[],['collection_labels'=>true]] as $fields) {
    $bad=$library;$bad['setup_localized_fields']=$fields;
    cap_reject(fn()=>cms_module_manifest_validate($bad,'text-library'));
}
cap_check(!isset(cms_module_discovery()['packages']['gallery'])&&!isset(cms_module_discovery()['packages']['forum'])&&isset(cms_tool_registry('search')['@content']));
foreach (['experts','documents','advantages','gratitude','newstape','jobs','scientific','events','publication'] as $retired) cap_check(!isset(cms_module_discovery()['packages'][$retired]));
cap_check(isset(cms_tool_capabilities('@content')['search']['types']['core-comment'])&&!in_array('core-comment',cms_tool_capabilities('@content')['public_addresses']['types'],true));
foreach(cms_core_packages() as $id) {
    cap_check(cms_module_package($id)['storage']==='core');
    cap_check(cms_package_relative($id)==='system/core/'.$id);
    cap_check(!is_dir(cms_module_code_root().'/'.$id));
}
$media=$m;$media['capabilities']['media']=['api'=>1,'source'=>'scope'];
cap_check(cms_module_manifest_validate($media,'notes')['capabilities']['media']['source']==='scope');
$bad=$media;$bad['uses']=['search'];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad=$media;$bad['storage']='none';cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad=$media;$bad['capabilities']['media']['records']=[];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$catalog=$media;$catalog['storage']='records';$catalog['capabilities']['media']=['api'=>1,'source'=>'catalog','records'=>['txt-{id}.dat']];
cap_check(cms_module_manifest_validate($catalog,'notes')['capabilities']['media']['source']==='catalog');
foreach(['../{id}.dat','{id}.php','txt-*.dat','txt-{id}/{id}.dat'] as $pattern) {
    $bad=$catalog;$bad['capabilities']['media']['records']=[$pattern];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
}
cap_check(cms_module_capability_registry('media')===[]);
$multi=$catalog;$multi['schema_version']=3;$multi['capabilities']['catalogs']=['api'=>1];
cap_reject(fn()=>cms_module_manifest_validate($multi,'notes'));
$multi=$catalog;$multi['schema_version']=3;cap_reject(fn()=>cms_module_manifest_validate($multi,'notes'));
cap_reject(fn()=>cms_module_capability_registry('catalogs'));
$common=['id'=>'notes','api'=>1,'schema_version'=>1,'storage'=>'none','uses'=>['content','content_types','content_queries','content_views']];
cap_check(cms_module_manifest_validate($common,'notes')['uses']===$common['uses']);
$ai=$m;$ai['uses'][]='ai';$ai['capabilities']['ai']=['api'=>1,'tasks'=>['summarize'=>['data'=>'editorial','description'=>'Summarize selected material']]];
cap_check(cms_module_manifest_validate($ai,'notes')['capabilities']['ai']['tasks']['summarize']['data']==='editorial');
$bad=$ai;unset($bad['capabilities']['ai']);cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad=$ai;$bad['uses']=$m['uses'];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad=$ai;$bad['capabilities']['ai']['tasks']['summarize']['granted']=true;cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$requests=cms_module_capability_registry('ai');
cap_check(isset($requests['site-editor']['tasks']['article-format'],$requests['site-editor']['tasks']['web-search'],$requests['site-editor']['tasks']['web-fetch'],$requests['news-digest']['tasks']['selection'],$requests['news-digest']['tasks']['draft'],$requests['telegram']['tasks']['assistant'],$requests['ai-chat']['tasks']['private-chat'],$requests['ai-chat']['tasks']['mixed-chat'],$requests['diagnostics']['tasks']['health-analysis']));
cap_check($requests['diagnostics']['tasks']['health-analysis']['data']==='diagnostic-summary');
$grouped=$m;$grouped['uses'][]='backups';$grouped['capabilities']['backup']=['api'=>1,'shared'=>[],
    'groups'=>['folder'=>['root'=>'folders','key'=>'folder_id','label'=>'title','tables'=>['folders','items']]]];
cap_check(isset(cms_module_manifest_validate($grouped,'notes')['capabilities']['backup']['groups']['folder']));
$bad=$grouped;$bad['capabilities']['backup']['groups']['folder']['tables']=['../core_accounts'];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad=$grouped;$bad['storage']='records';cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bound=$m;$bound['capabilities']['presentation']=['api'=>1,'partials'=>[],
    'functions'=>['summary'=>['heading','text','heading'],'detail'=>['body','text','body']]];
$bound['function_settings']=['length'=>['summary','detail']];
cap_check(cms_module_manifest_validate($bound,'notes')['function_settings']===$bound['function_settings']);
foreach([[],['length'=>[]],['length'=>['unknown']],['length'=>['summary','summary']],['length'=>['slot'=>'summary']],
    ['length'=>[false]],['length'=>'summary'],['../length'=>['summary']],['title'=>['summary']],
    ['display_variant'=>['summary']],['pagination_variant'=>['summary']],['length'=>['output:other:summary']]] as $bindings) {
    $bad=$bound;$bad['function_settings']=$bindings;cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
}
$bad=$bound;unset($bad['capabilities']['presentation']);cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$contact=cms_module_package('contact-inbox');
cap_check($contact['intake_provider']===1&&$contact['delivery_provider']===1&&$contact['storage']==='records');
cap_check(in_array('queue.php',$contact['package_files'],true)&&
    cms_module_template_files($contact)===['templates/admin/modules/contact-inbox/panel.php','templates/admin/modules/contact-inbox/settings.php']);
$max=cms_module_package('max');
cap_check($max['requires']===[]&&cms_module_template_files($max)===['templates/admin/modules/max/forum.php']);
$telegram=cms_module_package('telegram');
cap_check($telegram['delivery_provider']===1&&$telegram['requires']===[]&&
    cms_module_template_files($telegram)===['templates/admin/modules/telegram/assistant.php','templates/admin/modules/telegram/forum.php']);
echo "PASS: core capability declarations, ownership and rejection cases.\n";
