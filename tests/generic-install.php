<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
require $source.'/system/install-site.php';
require_once $source.'/system/admin-credentials.php';
$n=0;function generic_check($ok,$msg): void {global $n;if (!$ok) throw new LogicException($msg);++$n;}
$root=sys_get_temp_dir().'/cms-init-test-'.bin2hex(random_bytes(8));mkdir($root,0700);
define('DR',$root);
register_shutdown_function(static function() use($root) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}rmdir($root);
});
generic_check(sps_site_is_generic($source),'distribution is generic');
$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source.'/data',FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
foreach ($it as $file) {
    $relative=substr($file->getPathname(),strlen($source)+1);
    generic_check(!$file->isLink(),'seed has no symlink');
    $dest=$root.'/'.$relative;
    if ($file->isDir()) {if (!is_dir($dest)) mkdir($dest,0700,true);}
    else {if (!is_dir(dirname($dest))) mkdir(dirname($dest),0700,true);copy($file->getPathname(),$dest);}
}
$config=cms_site_config();
generic_check($config['adminPassword']==='' && $config['salt']==='' && $config['ticketSalt']==='' && $config['adminEmail']==='','no installed credentials');
generic_check($config['template']==='base-minimal','neutral theme default');
foreach (['newstape','jobs','scientific','events','documents','experts','advantages','gratitude'] as $id) {
    $path=$root.'/data/modules/'.$id.'/list.dat';
    generic_check(!file_exists($path)&&sps_record_read_bytes($path)==='','empty logical module index '.$id);
}
generic_check(!file_exists($root.'/data/config/module-state.dat')&&!file_exists($root.'/data/config/languages.json'),'module settings have no physical record files');
generic_check(!file_exists($root.'/data/private/core/site.sqlite3'),'clean seed contains no initialized database');
generic_check(scandir($root.'/data/media')===['.','..','.gitkeep'],'empty media');
generic_check(scandir($root.'/data/history')===['.','..','.gitkeep'],'empty history');
generic_check(scandir($root.'/data/private')===['.','..','.gitkeep'],'empty private state');
generic_check(sps_storage_json_read($root.'/data/users/list.dat')===[],'empty users');
generic_check(sps_storage_json_read($root.'/data/modules/contact-inbox/settings.dat')['mail']['enabled']===false,'delivery disabled');
$routes=sps_storage_json_read($root.'/data/pages/list.dat');
generic_check($routes===['index'],'only one neutral starter page');
generic_check(!glob($root.'/data/pages/*.dat')&&!glob($root.'/data/navigation/*.dat'),'no physical page or navigation records');
generic_check(sps_record_read_bytes($root.'/data/navigation/links_gorizont.dat')==="page<||>index<||>Главная\n",'neutral starter navigation');
foreach ($routes as $id) {
    $fields=explode('<||>',sps_record_read_bytes($root.'/data/pages/cfg_'.$id.'.dat'));
    generic_check(($fields[9] ?? '')===($id==='index'?'':'hidden'),'only home published '.$id);
    $record=sps_storage_json_read($root.'/data/pages/page_'.$id.'.dat');
    generic_check($record['schema']==='sps.article' && $record['composition_version']===1,'current page format');
}
$before=cms_site_config();
try {sps_install_site($root,'Fixture','admin@example.test','http://example.test','invalid-password');throw new LogicException('HTTP accepted');}
catch (InvalidArgumentException $expected) {generic_check(cms_site_config()===$before,'bad input does not write');}
$password='fixture-'.bin2hex(random_bytes(12));
sps_install_site($root,'Новый & сайт','admin@example.test','https://example.test/',$password);
$after=cms_site_config();
generic_check(sps_admin_password_verify($password,$after['adminPassword']),'new password hash');
generic_check(strlen($after['salt'])===64 && strlen($after['ticketSalt'])===64 && $after['salt']!==$after['ticketSalt'],'fresh independent salts');
generic_check($after['header']==='Новый &amp; сайт' && $after['adminEmail']==='admin@example.test','configured identity');
generic_check(sps_site_profile_record($root)['origin']==='https://example.test','configured origin');
generic_check((fileperms(cms_db_path())&0077)===0,'credentials mode 0600');
generic_check((fileperms($root.'/data/private')&0077)===0,'private directory 0700');
try {sps_install_site($root,'Second','admin@example.test','https://example.test','different-password');throw new LogicException('reset accepted');}
catch (DomainException $expected) {generic_check(cms_site_config()===$after,'repeat setup rejected');}
generic_check(!file_exists($root.'/data/config/config.dat'),'no separate physical credential file');
generic_check(cms_owner_row()['email']==='admin@example.test','owner in unified accounts');
generic_check(cms_account_authenticate('owner',$password)===null,'owner cannot bypass factor via visitor login');
echo "PASS: $n clean seed and installation checks.\n";
