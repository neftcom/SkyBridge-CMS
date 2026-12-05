<?php
if (PHP_SAPI!=='cli') exit;
$root=sys_get_temp_dir().'/sps-media-fixture-'.bin2hex(random_bytes(8));
mkdir($root,0700);define('DR',$root);
require dirname(__DIR__).'/system/media-admin.php';
require_once dirname(__DIR__).'/system/media-resume.php';
require __DIR__.'/media-record-fixture.php';
if (!cms_sqlite_supported(cms_sqlite_version())) {rmdir(DR);echo 'BLOCKED: target PDO_SQLITE required.'.PHP_EOL;exit(1);}
$n=0;
function media_check($ok,$label) {global $n;if (!$ok) throw new LogicException($label);++$n;}
function media_reject(callable $run) {try {$run();}catch (RuntimeException|InvalidArgumentException|DomainException|LengthException $e) {media_check(true,'rejected');return;}throw new LogicException('Unexpected successful operation');}
try {
    mkdir(DR.'/data/media/Документы',0755,true);
    $dir=DR.'/data/media/Документы';$base=sps_media_root();
    $db=cms_db();cms_transaction($db,static function(PDO $db){cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'fixture','fixture@example.test','test',1,1)");cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)');});$GLOBALS['status']='admin';
    $file=$dir.'/Отчет 1.txt';$asset=fixture_media($db,'Документы/Отчет 1.txt',"\r\nПервый\r\n");
    media_check(sps_media_resolve_ref('Документы/Отчет 1.txt','file')===$file,'file reference');
    media_check(sps_media_folder(['folder'=>'Документы'])===$dir,'shared folder reference');
    media_check(sps_media_folder([])===$base&&sps_media_relative($base)==='','root');
    media_reject(fn()=>sps_media_resolve_ref('','dir',false));
    media_reject(fn()=>sps_media_folder([],true));
    media_check(sps_media_folder(['folder'=>''],true)===$base,'explicit root write');
    media_reject(fn()=>sps_media_resolve_path($base.'/','dir'));
    media_check(sps_media_upload_directory($dir)&&!sps_media_upload_directory($base.'/'),'shared upload folder');
    foreach ([['dir'=>'../files'],['dir'=>'../data/media','folder'=>'Документы'],['folder'=>null],['folder'=>[]]] as $bad) media_reject(fn()=>sps_media_folder($bad));
    media_check(sps_media_public_url($file)===cms_media_url($asset['address']),'canonical encoded URL');
    parse_str(parse_url(sps_admin_media_href($dir,['act'=>'editor','file'=>sps_media_relative($file)]),PHP_URL_QUERY),$params);
    media_check($params['folder']==='Документы'&&$params['file']==='Документы/Отчет 1.txt','encoded navigation');
    foreach ([null,[],DR.'/data/config/config.dat','../files/Документы','../data/media/Документы','/Документы','Документы//','Документы/.hidden','Документы/%2e%2e','Документы/../Документы','Документы/'] as $bad) media_reject(fn()=>sps_media_resolve_ref($bad));
    media_check(sps_media_resolve_path($dir,'dir')===$dir,'internal canonical path');
    media_reject(fn()=>sps_media_resolve_path('Документы','dir'));
    symlink($file,$dir.'/alias.txt');file_put_contents($dir.'/.hidden','hidden');file_put_contents($dir.'/write.lock','lock');
    media_reject(fn()=>sps_media_resolve_path($dir.'/alias.txt','file'));
    media_reject(fn()=>sps_media_resolve_path($dir.'/write.lock','file'));
    sps_admin_media_create_folder($dir,'Folder');mkdir($dir.'/Folder');$second=fixture_media($db,'Документы/second.txt','second');
    symlink($dir.'/Folder',$dir.'/link-folder');mkdir($dir.'/.hidden-folder');mkdir($dir.'/private.lock');
    foreach (['link-folder','.hidden-folder','private.lock','../Документы','Folder/'] as $name) {
        media_reject(fn()=>sps_media_folder(['folder'=>'Документы/'.$name]));
        media_check(!sps_media_upload_directory($dir.'/'.$name),'shared upload rejects '.$name);
    }
    $block=sps_resume_block_size();
    if ($block>0) {
        $form=['resume'=>'status','name'=>'Отчет 1.txt','folder'=>'Документы','size'=>strlen("\r\nПервый\r\n"),'signature'=>hash('sha256',hash('sha256',"\r\nПервый\r\n",true))];
        media_check(sps_resume_receive($form,[])===['offset'=>strlen("\r\nПервый\r\n"),'done'=>true],'completed upload reopens same file');
        foreach (['../data/media/Документы','Документы/link-folder','Документы/private.lock','Документы/'] as $bad)
            media_reject(fn()=>sps_resume_receive(array_replace($form,['folder'=>$bad]),[]));
        media_reject(fn()=>sps_resume_receive($form+['dir'=>'../files'],[]));
    }
    $items=sps_admin_media_children($dir);
    media_check(count($items)===3&&$items[0]['directory'],'only regular visible objects, directories first');
    media_check(array_column(sps_admin_media_children($dir,'оТчЕТ'),'name')===['Отчет 1.txt'],'case-insensitive Unicode search');
    $projection=sps_admin_media_snapshot($dir);
    media_check(sps_admin_media_children($dir,'',false,$projection)===$items,'single snapshot equals fresh list');
    media_check(sps_admin_media_tree($dir,[],$projection)===sps_admin_media_tree($dir),'single snapshot equals fresh tree');
    media_check(array_column(sps_admin_media_children($dir,'оТчЕТ',false,$projection),'name')===['Отчет 1.txt'],'shared snapshot preserves filter');
    $later=fixture_media($db,'Документы/later.txt','later');
    media_check(count(sps_admin_media_children($dir,'',false,$projection))===3,'request-local snapshot stable');
    media_check(count(sps_admin_media_children($dir))===4,'new request reads fresh tree');cms_transaction($db,fn()=>cms_file_record_purge_inside($db,CMS_MEDIA_WORKSPACE,[$later['node_id']]));
    $snap=sps_admin_media_text($file);
    media_check($snap['body']==="\r\nПервый\r\n"&&strlen($snap['revision'])===64,'complete snapshot');
    media_check(!sps_admin_media_save_text($file,$snap['revision'],"\nПервый\n",1000)&&fixture_media_read($db,$asset['address'])===$snap['body'],'unchanged CRLF bytes');
    media_reject(fn()=>sps_admin_media_save_text($file,'stale','bad',1000));
    media_reject(fn()=>sps_admin_media_save_text($file,$snap['revision'],"bad\0text",1000));
    media_reject(fn()=>sps_admin_media_save_text($file,$snap['revision'],'too long',2));
    media_check(fixture_media_read($db,$asset['address'])===$snap['body'],'refused writes leave source intact');
    media_check(sps_admin_media_save_text($file,$snap['revision'],"\nВторой\n",1000),'atomic write');
    clearstatcache(true,$file);
    media_check(fixture_media_read($db,$asset['address'])==="\r\nВторой\r\n"&&!is_file($file),'CRLF preserved without disk original');
    media_reject(fn()=>sps_admin_media_save_text($file,$snap['revision'],'old form',1000));
    $new=sps_admin_media_create_text($dir,'Новый.txt');
    media_check(cms_media_admin_node($new)['bytes']===0&&!is_file($new),'create empty text');
    media_reject(fn()=>sps_admin_media_create_text($dir,'Новый.txt'));
    media_reject(fn()=>sps_admin_media_create_text($dir,'unsafe.php'));
    media_reject(fn()=>sps_admin_media_rename($new,'second.txt',false));
    media_reject(fn()=>sps_admin_media_rename($new,'new.pdf',false));
    $newUrl=sps_media_public_url($new);$renamed=sps_admin_media_rename($new,'Переименован.txt',false);
    media_check(cms_media_admin_node($new)===null&&sps_media_public_url($renamed)===$newUrl,'exclusive rename');
    $folder=sps_admin_media_rename($dir.'/Folder','Новая папка',true);
    media_check(cms_media_admin_node($folder)['kind']==='folder'&&cms_media_admin_node($dir.'/Folder')===null,'folder rename');
    media_reject(fn()=>sps_admin_media_rename($base,'bad',true));
    file_put_contents($dir.'/binary.txt',"\xff\x00");media_reject(fn()=>sps_admin_media_text($dir.'/binary.txt'));
    media_check(fixture_media_read($db,$second['address'])==='second','existing target untouched');
    echo "PASS: $n media administration checks.\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $entry) $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir(DR);
}
