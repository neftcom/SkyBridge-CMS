<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);$tmp=sys_get_temp_dir().'/cms-root-boundary-'.bin2hex(random_bytes(8));
define('DR',$tmp.'/data/config/site');
mkdir(DR.'/data',0700,true);
register_shutdown_function(static function() use($tmp) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir($tmp);
});
require $source.'/system/core/db.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException $e){ck(true,'rejected');return;}throw new LogicException('Expected rejection');}
function addr(string $root,string $relative,string $space,string $key): void {
    ck(cms_store_address($root.'/data/'.$relative)===['site'=>$root,'relative'=>$relative,'space'=>$space,'key'=>$key],$relative);
}
addr(DR,'config/site-profile.json','core','site-profile.json');
addr(DR,'config/module-state.dat','core','module-state.dat');
addr(DR,'modules/contact-inbox/data/list.dat','module:contact-inbox','data/list.dat');
addr(DR,'private/ai/connection.json','private','ai/connection.json');
addr(DR,'pages/page_index.dat','pages','page_index.dat');
addr(DR,'navigation/links_gorizont.dat','navigation','links_gorizont.dat');
ck(cms_store_address(DR.'/data/media/data/config/site-profile.json')===null,'media remains physical');
ck(cms_store_address(DR.'/data/private/diagnostics/settings.json')===null,'diagnostic file remains physical');
ck(cms_store_address(DR.'/data/temp/nested/data/config/site-profile.json')===null,'temporary physical file remains physical');
reject(fn()=>cms_store_address(DR.'/data/modules/contact-inbox/../settings.dat'));
reject(fn()=>cms_store_address(DR.'/data/modules/diagnostics/settings.json'));
ck(sps_storage_json_read(sps_data_path('config/site-profile.json'))['profile']==='generic','neutral default read at nested root');
ck(!cms_db_exists(),'read does not initialize database');
$foreign=$tmp.'/data/foreign';mkdir($foreign.'/data',0700,true);copy($source.'/data/layout.json',$foreign.'/data/layout.json');
addr($foreign,'config/site-profile.json','core','site-profile.json');
addr($foreign,'modules/contact-inbox/data/settings.dat','module:contact-inbox','data/settings.dat');
ck(cms_store_address($foreign.'/data/media/data/config/site-profile.json')===null,'foreign physical file remains physical');
ck(sps_storage_json_read(sps_data_path('config/site-profile.json',$foreign))['profile']==='generic','foreign neutral default');
reject(fn()=>sps_storage_json_write(sps_data_path('config/site-profile.json',$foreign),['profile'=>'bad']));
$stage=DR.'/data/temp/restore/.base-fixture';mkdir($stage.'/data',0700,true);copy($source.'/data/layout.json',$stage.'/data/layout.json');
addr($stage,'config/site-profile.json','core','site-profile.json');
addr($stage,'private/ai/connection.json','private','ai/connection.json');
ck(cms_store_address($stage.'/data/media/data/config/site-profile.json')===null,'stage media remains physical');
reject(fn()=>sps_storage_json_write(sps_data_path('config/site-profile.json',$stage),['profile'=>'bad']));
$fake=DR.'/data/media/nested';mkdir($fake.'/data',0700,true);copy($source.'/data/layout.json',$fake.'/data/layout.json');
ck(cms_store_address($fake.'/data/config/site-profile.json')===null,'fake media root does not override actual site');
reject(fn()=>cms_store_address($tmp.'/unmarked/data/other/data/config/site-profile.json'));
ck(cms_store_address($tmp.'/unmarked/data/other/data/media/file.jpg')===null,'ambiguous non-record path remains physical');
ck(cms_store_address('data/config/site-profile.json')===null,'relative path is not a logical record');
echo "PASS: $n local, nested, foreign, recovery and physical storage-boundary checks.\n";
