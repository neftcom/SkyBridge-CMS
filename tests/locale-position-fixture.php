<?php
if (PHP_SAPI!=='cli') exit;
$root=sys_get_temp_dir().'/cms-position-'.bin2hex(random_bytes(8));
mkdir($root.'/system/locales',0700,true);mkdir($root.'/system/core',0700);mkdir($root.'/module',0700);
register_shutdown_function(static function()use($root){
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($root);
});
copy(dirname(__DIR__).'/system/core/dictionary.php',$root.'/system/core/dictionary.php');
require $root.'/system/core/dictionary.php';
$module=$root.'/module';
file_put_contents(CMS_LOCALE_DIR.'/ids.json','{"language_native":1,"language_english":2,"save":3,"settings":4,"deleted":5,"next":6,"alias":3}');
$names=['ru'=>['Русский','Russian','Сохранить','Настройки','Далее'],'en'=>['English','English','Save','Settings','Next'],'de'=>['Deutsch','German','Speichern','Einstellungen','Weiter'],'fr'=>['Français','French','Enregistrer','Paramètres','Suivant'],'it'=>['Italiano','Italian','Salva','Impostazioni','Avanti'],'be'=>['Беларуская','Belarusian','Захаваць','Налады','Далей'],'es'=>['Español','Spanish','Guardar','Ajustes','Siguiente']];
foreach($names as $lang=>$row) {
    array_splice($row,4,0,['']);file_put_contents(CMS_LOCALE_DIR.'/'.$lang.'.txt',implode("\n",$row)."\n");
}
file_put_contents($module.'/ids.json','{"title":1,"save":-3,"description":2}');
file_put_contents($module.'/ru.txt',"Модуль\nОписание\n");file_put_contents($module.'/en.txt',"Module\nDescription\n");
$n=0;function ck($ok,$label){global $n;if(!$ok)throw new LogicException($label);++$n;}
foreach(['ru','en','de','fr','it','be','es'] as $lang) {
    $rows=cms_locale_rows(CMS_LOCALE_DIR,$lang);
    foreach([1,2,3,4,6] as $i) ck(cms_core_text(sprintf('j%04d',$i),$lang)===$rows[$i-1],'exact position');
    ck(cms_core_text('j0005',$lang)==='j0005','empty tombstone');
    ck(cms_core_text('save',$lang)===cms_core_text('j0003',$lang),'semantic key');
    ck(cms_core_text('alias',$lang)===cms_core_text('j0003',$lang),'shared alias');
    ck(cms_locale_slot($module,'j0003')===-3,'module core prefix');
    ck(cms_position_text($module,-3,$lang)===cms_core_text('j0003',$lang),'shared translation');
    ck(cms_locale_slot($module,'m0001')===1,'module prefix');
    ck(cms_position_text($module,1,$lang)===($lang==='en'?'Module':'Модуль'),'module local fallback');
}
ck(cms_locale_names()['es']===['Español','Spanish'],'new language file discovered');
ck(cms_core_text('j0003','es')==='Guardar','new language translated');
foreach(['j0000','m0001','j001','j-001','j9223372036854775808','j99999999999999999999999999','../ru','j0003/../../ru'] as $bad)ck(cms_locale_slot(CMS_LOCALE_DIR,$bad)===0,'invalid id '.$bad);
ck(cms_core_text('j9999','en','fallback')==='fallback','unknown position');
ck(cms_locale_slot(CMS_LOCALE_DIR,'j10000')===10000,'no four-digit cap');
ck(cms_position_text($module,1,'es')==='Модуль','missing module language');
ck(cms_position_dictionary($module)['save']['es']==='Guardar','shared row in explicit audit');
foreach(['../ru','RU','ru/../en','',"ru\0"] as $bad) {try{cms_locale_rows(CMS_LOCALE_DIR,$bad);throw new LogicException('unsafe locale accepted');}catch(InvalidArgumentException $e){ck(true,'invalid locale rejected');}}
foreach(['xx'=>"Name\nEnglish\nshort\n",'xy'=>"Name\nEnglish\nSave\nSettings\n\nNext",'xz'=>"Name\nEnglish\nSave\nSettings\n\nNext\r\n",'xa'=>"\xef\xbb\xbfName\nEnglish\nSave\nSettings\n\nNext\n",'xb'=>"Name\nEnglish\nSave\nSettings\n\n\xff\n",'xc'=>"Name\nEnglish\nSave\nSettings\n\nNext\nextra\n"] as $lang=>$bad) {
    file_put_contents(CMS_LOCALE_DIR.'/'.$lang.'.txt',$bad);
    try{cms_locale_rows(CMS_LOCALE_DIR,$lang);throw new LogicException('malformed row file accepted');}catch(RuntimeException $e){ck(true,'malformed file rejected');}
    ck(cms_core_text('j0003',$lang)==='Сохранить','fallback not shifted');unlink(CMS_LOCALE_DIR.'/'.$lang.'.txt');
}
symlink(CMS_LOCALE_DIR.'/ru.txt',CMS_LOCALE_DIR.'/xd.txt');
try{cms_locale_rows(CMS_LOCALE_DIR,'xd');throw new LogicException('symlink accepted');}catch(RuntimeException $e){ck(true,'symlink rejected');}
unlink(CMS_LOCALE_DIR.'/xd.txt');
echo "PASS: $n isolated PHP positional dictionary assertions.\n";
