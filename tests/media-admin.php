<?php
if (PHP_SAPI!=='cli') exit;
$root=sys_get_temp_dir().'/sps-media-fixture-'.bin2hex(random_bytes(8));
mkdir($root,0700);define('DR',$root);
require dirname(__DIR__).'/system/media-admin.php';
$n=0;
function media_check($ok,$label) {global $n;if (!$ok) throw new LogicException($label);++$n;}
function media_reject(callable $run) {try {$run();}catch (RuntimeException|InvalidArgumentException $e) {media_check(true,'rejected');return;}throw new LogicException('Unexpected successful operation');}
try {
    mkdir(DR.'/data/media/Документы',0755,true);
    $dir=DR.'/data/media/Документы';$base=sps_media_root();
    $file=$dir.'/Отчет 1.txt';file_put_contents($file,"\r\nПервый\r\n");chmod($file,0640);
    media_check(sps_admin_media_resolve('../files/Документы/Отчет 1.txt','file')===$file,'old file alias');
    media_check(sps_admin_media_resolve('../data/media/Документы','dir')===$dir,'current folder alias');
    media_check(sps_admin_media_resolve($base,'dir')===$base,'root');
    media_reject(fn()=>sps_admin_media_resolve($base,'dir',false));
    media_check(rawurldecode(sps_admin_media_public_url($file))==='/files/Документы/Отчет 1.txt','canonical encoded URL');
    parse_str(parse_url(sps_admin_media_href($dir,['act'=>'editor','file'=>sps_admin_media_ref($file)]),PHP_URL_QUERY),$params);
    media_check($params['dir']==='../data/media/Документы'&&$params['file']==='../data/media/Документы/Отчет 1.txt','encoded navigation');
    foreach ([null,[],DR.'/data/config/config.dat','../files/../config','../files//Документы','../files/.hidden','../files/Документы/%2e%2e','../files/Документы/../Документы','../files/Документы/'] as $bad) media_reject(fn()=>sps_admin_media_resolve($bad));
    symlink($file,$dir.'/alias.txt');file_put_contents($dir.'/.hidden','hidden');file_put_contents($dir.'/write.lock','lock');
    media_reject(fn()=>sps_admin_media_resolve($dir.'/alias.txt','file'));
    media_reject(fn()=>sps_admin_media_resolve($dir.'/write.lock','file'));
    mkdir($dir.'/Folder');file_put_contents($dir.'/second.txt','second');
    $items=sps_admin_media_children($dir);
    media_check(count($items)===3&&$items[0]['directory'],'only regular visible objects, directories first');
    media_check(array_column(sps_admin_media_children($dir,'оТчЕТ'),'name')===['Отчет 1.txt'],'case-insensitive Unicode search');
    $snap=sps_admin_media_text($file);
    media_check($snap['body']==="\r\nПервый\r\n"&&strlen($snap['revision'])===64,'complete snapshot');
    media_check(!sps_admin_media_save_text($file,$snap['revision'],"\nПервый\n",1000)&&file_get_contents($file)===$snap['body'],'unchanged CRLF bytes');
    media_reject(fn()=>sps_admin_media_save_text($file,'stale','bad',1000));
    media_reject(fn()=>sps_admin_media_save_text($file,$snap['revision'],"bad\0text",1000));
    media_reject(fn()=>sps_admin_media_save_text($file,$snap['revision'],'too long',2));
    media_check(file_get_contents($file)===$snap['body'],'refused writes leave source intact');
    media_check(sps_admin_media_save_text($file,$snap['revision'],"\nВторой\n",1000),'atomic write');
    clearstatcache(true,$file);
    media_check(file_get_contents($file)==="\r\nВторой\r\n"&&(fileperms($file)&0777)===0640,'CRLF and permissions preserved');
    media_reject(fn()=>sps_admin_media_save_text($file,$snap['revision'],'old form',1000));
    $new=sps_admin_media_create_text($dir,'Новый.txt');
    media_check(is_file($new)&&filesize($new)===0&&(fileperms($new)&0777)===0644,'create empty text');
    media_reject(fn()=>sps_admin_media_create_text($dir,'Новый.txt'));
    media_reject(fn()=>sps_admin_media_create_text($dir,'unsafe.php'));
    media_reject(fn()=>sps_admin_media_rename($new,'second.txt',false));
    media_reject(fn()=>sps_admin_media_rename($new,'new.pdf',false));
    $renamed=sps_admin_media_rename($new,'Переименован.txt',false);
    media_check(!file_exists($new)&&is_file($renamed),'exclusive rename');
    $folder=sps_admin_media_rename($dir.'/Folder','Новая папка',true);
    media_check(is_dir($folder)&&!is_dir($dir.'/Folder'),'folder rename');
    media_reject(fn()=>sps_admin_media_rename($base,'bad',true));
    file_put_contents($dir.'/binary.txt',"\xff\x00");media_reject(fn()=>sps_admin_media_text($dir.'/binary.txt'));
    media_check(file_get_contents($dir.'/second.txt')==='second','existing target untouched');
    echo "PASS: $n media administration checks.\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $entry) $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir(DR);
}
