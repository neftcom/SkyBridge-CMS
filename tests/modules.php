<?php
// Copy only benign fixture handlers; metadata comes from the deployment registry.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require __DIR__.'/publication.php';
require_once $source.'/system/classes/Module.dat';
require_once $source.'/system/content-backup.php';
require_once $source.'/system/classes/EngineStorage.dat';
$store=new EngineStorage('module.sample');
check($store->set('entry','one') && $store->set('entry',' two','a+') && $store->get('entry')==='one two','atomic and append storage');
symlink(DR.'/data/pages/list.dat',DR.'/data/modules/sample/linked.dat');
check($store->scan()===['entry'],'links are excluded from module data');
try {$store->get('linked');throw new LogicException('linked value accepted');} catch (RuntimeException $expected) {}
$registry=Module::registry();
if (!is_dir(DR.'/data/config')) mkdir(DR.'/data/config');
copy($source.'/data/config/modules.dat',DR.'/data/config/modules.dat');
foreach ($registry as $id=>$def) {
    $dir=DR.'/modules/'.$id;
    if (!is_dir($dir)) mkdir($dir);
    check(!is_file($source.'/modules/'.$id.'/info.ini'),'no redundant INI '.$id);
    foreach ($def['hooks'] as $hook) {
        $path=Module::hookFile($id,$hook);
        check(is_string($path)&&is_file($source.'/'.$path),$id.' declares a shipped hook');
        $target=DR.'/'.$path;
        if (!is_dir(dirname($target))) mkdir(dirname($target),0700,true);
        file_put_contents($target,"<?php return true;");
    }
    foreach (array_keys($def['http'] ?? []) as $endpoint) {
        check(is_file($source.'/modules/'.$id.'/'.$endpoint),$id.' declares a shipped endpoint');
        touch($dir.'/'.$endpoint);
    }
    check(!Module::missingHandlers($id),'complete bundle '.$id);
}
check(count(System::listModules())===count($registry),'discover shipped modules');
check(count(System::listRunModules()->system)===3,'public bootstrap only runs three declared system hooks');
$dir=DR.'/modules/test-fixture';mkdir($dir);
file_put_contents($dir.'/info.ini','name="Test fixture"');file_put_contents($dir.'/admin.php','<?php return true;');
check(!Module::exists('test-fixture') && !Module::isAdminPage('test-fixture'),'ignore unregistered fixture');
// Old INI metadata in a registered directory must not override the deployed registry.
$legacy=DR.'/modules/newstape/info.ini';
file_put_contents($legacy,"name=\"Incorrect\"\nleft_menu=0\nright_menu=0\n");
check(Module::info('newstape')['name']===$registry['newstape']['title']
    && Module::info('newstape')['left_menu']===1,'legacy INI has no authority');
unlink($legacy);
foreach ($registry as $id=>$def) {
    $meta=Module::info($id);
    $template=in_array($id,['sps-expert','sps-expert-industrial','sps-expert.home','sps-expert.contacts','base-minimal','base-minimal.contacts'],true);
    check($meta['gorizont_menu']===1 && $meta['left_menu']===($template?'0':1)
        && $meta['right_menu']===($template?'0':1),'preserved menu capabilities '.$id);
}
$dir=DR.'/modules/jobs';rename($dir,$dir.'-real');
check(!Module::exists('jobs')&&!Module::isAdminPage('jobs'),'missing code directory');
symlink($dir.'-real',$dir);
check(!Module::exists('jobs')&&!Module::isAdminPage('jobs'),'symlink code directory refused');
unlink($dir);rename($dir.'-real',$dir);
check(Module::exists('jobs')&&Module::isAdminPage('jobs'),'normal directory restored');
file_put_contents(DR.'/modules/indexnow/template.php','<?php return true;');
check(!Module::isTemlate('indexnow'),'ignore undeclared role in registered module');
foreach (['newstape','jobs','scientific','events'] as $id) {
    check(Module::pathRun($id,'admin')===DR.'/modules/publication/admin.php','shared publication admin '.$id);
    check(Module::pathRun($id,'integration_page')===DR.'/modules/publication/integration_page.php','shared publication page '.$id);
    check(!is_file($source.'/modules/'.$id.'/admin.php')&&!is_file($source.'/modules/'.$id.'/integration_page.php'),'obsolete publication adapters removed '.$id);
}
foreach (['documents','experts','advantages','gratitude'] as $id)
    check(Module::pathRun($id,'admin')===DR.'/system/admin-catalog.php'&&!is_file($source.'/modules/'.$id.'/admin.php'),'shared catalog admin '.$id);
check(Module::pathRun('max','admin')===Module::pathRun('telegram','admin')&&!is_file($source.'/modules/max/admin.php'),'shared channels');
check(Module::hookFile('advantages','integration_page')===false && Module::hookFile('../bad','admin')===false
    && Module::hookFile('news-digest','../admin')===false,'no undeclared or arbitrary hook');
$path=DR.'/modules/publication/admin.php';
rename($path,$path.'.old');symlink($path.'.old',$path);
// An obsolete local wrapper cannot override the deployment mapping.
file_put_contents(DR.'/modules/newstape/admin.php','<?php return false;');
foreach (['newstape','jobs','scientific','events','publication'] as $id)
    check(!Module::isAdminPage($id) && in_array('modules/publication/admin.php',Module::missingHandlers($id),true),'refuse linked shared handler '.$id);
check(Module::isAdminPage('documents')&&Module::isIntegrationPage('newstape'),'unrelated hooks remain available');
unlink(DR.'/modules/newstape/admin.php');unlink($path);rename($path.'.old',$path);
check(Module::adminRequest('newstape','editor','GET')===200 && Module::adminRequest('snippets','add','GET')===200
    && Module::adminRequest('indexnow','add','GET')===403 && Module::adminRequest('sps-expert','settings','GET')===403
    && Module::adminRequest('telegram','index','POST')===200 && Module::adminRequest('newstape','other','GET')===404,'module-specific method policy');
Module::setEnabled('indexnow',false,true);
check(!Module::isAdminPage('indexnow') && !in_array('indexnow',System::listRunModules()->system,true),'disable across dispatch and hooks');
try {Module::setEnabled('indexnow',false,true);throw new LogicException('stale switch accepted');} catch (RuntimeException $expected) {}
try {Module::setEnabled('newstape',false,true);throw new LogicException('required module disabled');} catch (RuntimeException $expected) {}
Module::setEnabled('indexnow',true,false);check(Module::enabled('indexnow'),'reenable');
$statePath=DR.'/data/config/module-state.dat';$stateBytes=file_get_contents($statePath);
$lockPath=DR.'/data/config/module-state.lock';unlink($lockPath);mkdir($lockPath);
try {Module::setEnabled('indexnow',false,true);throw new LogicException('directory lock accepted');}
catch (RuntimeException $expected) {}
check(file_get_contents($statePath)===$stateBytes,'invalid lock preserves module state');
rmdir($lockPath);
file_put_contents($statePath,'{"indexnow":"yes"}');
try {Module::setEnabled('indexnow',false,true);throw new LogicException('malformed state accepted');}
catch (RuntimeException $expected) {}
check(!Module::enabled('indexnow'),'malformed state fails closed');
file_put_contents($statePath,$stateBytes);
Module::setEnabled('indexnow',true,true);
foreach(['newstape','jobs','scientific','events','experts','gratitude','mod.sitemap'] as $id) {
    $defaults=DR.'/data/modules/'.$id.'/defaults.json';$hash=hash_file('sha256',$defaults);
    $settings=sps_module_settings($id);sps_module_settings_save($id,$settings);
    check(sps_module_settings($id)===$settings && hash_file('sha256',$defaults)===$hash && is_file(DR.'/data/modules/'.$id.'/config.json'),'settings saved independently of defaults and code '.$id);
}
$settings=sps_module_settings('newstape');$settings['amt_rss']='1';$settings['name_rss']='Редактор &amp; RSS';
sps_module_settings_save('newstape',$settings);
$feed=json_decode(sps_feed('news','json'),true);
check(count($feed['items'])===1 && $feed['title']==='Редактор & RSS','normal public feed reads saved settings');
try {sps_module_settings_save('newstape',array_merge($settings,['amt_rss'=>'invalid']));throw new LogicException('invalid count');}catch (InvalidArgumentException $expected) {}
check(sps_module_settings('newstape')===$settings,'invalid settings do not replace working values');
$revision=sps_module_settings_revision('newstape');
$changed=array_replace($settings,['amt_rss'=>'2']);
sps_module_settings_save('newstape',$changed,$revision);
check(sps_module_settings('newstape')===$changed,'revision-based settings save');
try {sps_module_settings_save('newstape',$settings,$revision);throw new LogicException('stale settings accepted');}
catch (RuntimeException $expected) {}
check(sps_module_settings('newstape')===$changed,'stale write keeps current settings');
sps_module_settings_save('newstape',$settings);
foreach (Module::registry() as $id=>$def) {
    $meta=Module::info($id);
    check($meta['description']===$def['description'] && !isset($meta['developer'],$meta['site']),'current module metadata '.$id);
}

$other=DR.'/data/modules/newstape/other.dat';$config=DR.'/data/modules/newstape/config.json';
rename($config,$other);symlink($other,$config);
try {sps_module_settings_save('newstape',$settings);throw new LogicException('linked settings accepted');}catch (RuntimeException $expected) {}
unlink($config);rename($other,$config);
echo "OK: ".count($registry)." modules, capabilities, role dispatch, optional state, seven setting migrations and public feed.\n";
