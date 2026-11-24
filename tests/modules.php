<?php
// Copy module metadata and benign fixture handlers into a temporary site.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require __DIR__.'/publication.php';
require_once $source.'/system/classes/Module.dat';
require_once $source.'/system/content-backup.php';
require_once $source.'/system/classes/EngineStorage.dat';
$store=new EngineStorage('module.sample');
check($store->set('entry','one') && $store->set('entry',' two','a+') && $store->get('entry')==='one two','atomic and append storage');
symlink(DR.'/data/pages/list.dat',DR.'/data/storage/module.sample/linked.dat');
check($store->scan()===['entry'],'links are excluded from module data');
try {$store->get('linked');throw new LogicException('linked value accepted');} catch (RuntimeException $expected) {}
$registry=Module::registry();
if (!is_dir(DR.'/data/cfg')) mkdir(DR.'/data/cfg');
copy($source.'/data/cfg/modules.dat',DR.'/data/cfg/modules.dat');
foreach ($registry as $id=>$def) {
    $dir=DR.'/modules/'.$id;
    if (!is_dir($dir)) mkdir($dir);
    copy($source.'/modules/'.$id.'/info.ini',$dir.'/info.ini');
    foreach ($def['hooks'] as $hook) {
        check(is_file($source.'/modules/'.$id.'/'.$hook.'.php'),$id.' declares a shipped hook');
        file_put_contents($dir.'/'.$hook.'.php',"<?php return true;");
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
file_put_contents(DR.'/modules/indexnow/template.php','<?php return true;');
check(!Module::isTemlate('indexnow'),'ignore undeclared role in registered module');
$dir=DR.'/modules/newstape';rename($dir.'/admin.php',$dir.'/other.php');symlink($dir.'/other.php',$dir.'/admin.php');
check(!Module::isAdminPage('newstape') && in_array('admin.php',Module::missingHandlers('newstape'),true),'refuse linked handler');
unlink($dir.'/admin.php');rename($dir.'/other.php',$dir.'/admin.php');
check(Module::adminRequest('newstape','editor','GET')===200 && Module::adminRequest('snippets','add','GET')===200
    && Module::adminRequest('indexnow','add','GET')===403 && Module::adminRequest('sps-expert','settings','GET')===403
    && Module::adminRequest('telegram','index','POST')===200 && Module::adminRequest('newstape','other','GET')===404,'module-specific method policy');
Module::setEnabled('indexnow',false,true);
check(!Module::isAdminPage('indexnow') && !in_array('indexnow',System::listRunModules()->system,true),'disable across dispatch and hooks');
try {Module::setEnabled('indexnow',false,true);throw new LogicException('stale switch accepted');} catch (RuntimeException $expected) {}
try {Module::setEnabled('newstape',false,true);throw new LogicException('required module disabled');} catch (RuntimeException $expected) {}
Module::setEnabled('indexnow',true,false);check(Module::enabled('indexnow'),'reenable');
foreach(['newstape','jobs','scientific','events','experts','gratitude','mod.sitemap'] as $id) {
    $filename=$id==='experts'?'config.dat':'cfg.dat';$legacy=DR.'/modules/'.$id.'/'.$filename;
    copy($source.'/modules/'.$id.'/'.$filename,$legacy);$hash=hash_file('sha256',$legacy);
    $settings=sps_module_settings($id);sps_module_settings_save($id,$settings);
    check(sps_module_settings($id)===$settings && hash_file('sha256',$legacy)===$hash,'settings migrate without writing code '.$id);
}
$settings=sps_module_settings('newstape');$settings['amt_rss']='1';$settings['name_rss']='Редактор &amp; RSS';
sps_module_settings_save('newstape',$settings);
$feed=json_decode(sps_feed('news','json'),true);
check(count($feed['items'])===1 && $feed['title']==='Редактор & RSS','normal public feed reads saved settings');
try {sps_module_settings_save('newstape',array_merge($settings,['amt_rss'=>'invalid']));throw new LogicException('invalid count');}catch (InvalidArgumentException $expected) {}
check(sps_module_settings('newstape')===$settings,'invalid settings do not replace working values');
$other=DR.'/data/storage/module-settings/other.dat';$config=DR.'/data/storage/module-settings/newstape.dat';
rename($config,$other);symlink($other,$config);
try {sps_module_settings_save('newstape',$settings);throw new LogicException('linked settings accepted');}catch (RuntimeException $expected) {}
unlink($config);rename($other,$config);
echo "OK: ".count($registry)." modules, capabilities, role dispatch, optional state, seven setting migrations and public feed.\n";
