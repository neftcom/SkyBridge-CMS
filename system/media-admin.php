<?php
require_once __DIR__.'/core/locale.php';
require_once __DIR__.'/media-scope.php';
require_once __DIR__.'/storage-atomic.php';
require_once __DIR__.'/media-list-view.php';

// Administrative paths are resolved once, never interpolated into executable JS.
function sps_admin_media_resolve($value,string $type='any',bool $allowRoot=true): string {
    $root=sps_media_root();
    if (!is_string($value) || !preg_match('//u',$value)) throw new InvalidArgumentException(cms_mt('file_manager','bad_path'));
    if (preg_match('~^\.\./(?:files|data/media)(?:/(.*))?$~D',$value,$m))
        $value=$root.(isset($m[1]) && $m[1]!==''?'/'.$m[1]:'');
    if ($value!==$root && !str_starts_with($value,$root.'/')) throw new InvalidArgumentException(cms_mt('file_manager','outside_root'));
    $relative=substr($value,strlen($root));
    if ((!$allowRoot && $relative==='') || !sps_media_listable($relative) || str_contains($relative,'//')
        || str_ends_with($relative,'/') || preg_match('~(?:^|/)[^/]+\.lock(?:/|$)~i',$relative))
        throw new InvalidArgumentException(cms_mt('file_manager','bad_path'));
    if ($relative!=='') $value=sps_data_path('media'.$relative);
    if (realpath($value)!==$value || is_link($value)
        || ($type==='dir'?!is_dir($value):($type==='file'?!is_file($value):!is_file($value)&&!is_dir($value))))
        throw new RuntimeException(cms_mt('file_manager','item_unavailable'));
    return $value;
}
function sps_admin_media_ref(string $path): string {
    $root=sps_media_root();
    if ($path!==$root && !str_starts_with($path,$root.'/')) throw new InvalidArgumentException(cms_mt('file_manager','outside_root'));
    return '../data/media'.substr($path,strlen($root));
}
function sps_admin_media_public_url(string $path): string {
    $ref=sps_admin_media_ref($path);
    return implode('/',array_map('rawurlencode',explode('/','/files'.substr($ref,strlen('../data/media')))));
}
function sps_admin_media_href(string $dir,array $extra=[]): string {
    return 'files.php?'.http_build_query(['dir'=>sps_admin_media_ref($dir)]+$extra,'','&',PHP_QUERY_RFC3986);
}
function sps_admin_media_name($value,bool $directory): string {
    $pattern=$directory?'/^[\pL\pN _()-]+$/uD':'/^[\pL\pN _().-]+\.[a-zA-Z0-9]+$/uD';
    if (!is_string($value) || strlen($value)>255 || trim($value)!==$value || !preg_match($pattern,$value)
        || $value[0]==='.' || str_ends_with(strtolower($value),'.lock'))
        throw new InvalidArgumentException(cms_mt('file_manager','check_name'));
    return $value;
}
function sps_admin_media_children(string $directory,string $query=''): array {
    $directory=sps_admin_media_resolve($directory,'dir');
    if (!preg_match('//u',$query)) throw new InvalidArgumentException(cms_mt('file_manager','check_search'));
    $query=trim($query);$items=[];
    foreach (new FilesystemIterator($directory,FilesystemIterator::SKIP_DOTS) as $entry) {
        $name=$entry->getFilename();
        if (!preg_match('//u',$name) || !sps_media_listable('/'.$name) || $name==='Thumbs.db'
            || str_ends_with(strtolower($name),'.lock') || $entry->isLink() || (!$entry->isDir() && !$entry->isFile())) continue;
        if ($query!=='' && preg_match('~'.preg_quote($query,'~').'~iu',$name)!==1) continue;
        $path=$entry->getPathname();
        $items[]=['name'=>$name,'path'=>$path,'directory'=>$entry->isDir(),'size'=>$entry->isDir()?0:$entry->getSize(),
            'modified'=>$entry->getMTime(),'mode'=>$entry->getPerms()&0777,
            'image'=>!$entry->isDir() && preg_match('/\.(?:png|gif|webp|jpe?g|ico|svg)$/iD',$name)===1];
    }
    usort($items,static fn($a,$b)=>($b['directory']<=>$a['directory']) ?: strnatcasecmp($a['name'],$b['name']) ?: strcmp($a['name'],$b['name']));
    return $items;
}
function sps_admin_media_text(string $path): array {
    $path=sps_admin_media_resolve($path,'file',false);
    if (strtolower(pathinfo($path,PATHINFO_EXTENSION))!=='txt') throw new InvalidArgumentException(cms_mt('file_manager','txt_only'));
    $body=@file_get_contents($path);
    if ($body===false || !preg_match('//u',$body) || str_contains($body,"\0"))
        throw new RuntimeException(cms_mt('file_manager','not_utf8'));
    return ['body'=>$body,'revision'=>hash('sha256',$path."\0".$body),'writable'=>is_writable($path)];
}
function sps_admin_media_save_text(string $path,$revision,$body,int $limit): bool {
    $path=sps_admin_media_resolve($path,'file',false);
    $old=sps_admin_media_text($path);
    if (!is_string($revision) || !hash_equals($old['revision'],$revision))
        throw new RuntimeException(cms_mt('file_manager','file_changed'));
    if (!$old['writable']) throw new RuntimeException(cms_mt('file_manager','read_only'));
    if (!is_string($body) || !preg_match('//u',$body) || str_contains($body,"\0"))
        throw new InvalidArgumentException(cms_mt('file_manager','utf8_required'));
    $normalized=static fn($text)=>str_replace(["\r\n","\r"],"\n",$text);
    if ($normalized($body)===$normalized($old['body'])) return false;
    $body=$normalized($body);
    // Keep the established CRLF convention when editing an existing Windows file.
    if (str_contains($old['body'],"\r\n") && !str_contains(str_replace("\r\n",'',$old['body']),"\n"))
        $body=str_replace("\n","\r\n",$body);
    if ($limit>0 && strlen($body)>$limit) throw new InvalidArgumentException(cms_mt('file_manager','file_limit'));
    sps_storage_atomic($path,$body,true);
    return true;
}
function sps_admin_media_create_text(string $directory,$name): string {
    $directory=sps_admin_media_resolve($directory,'dir');
    $name=sps_admin_media_name($name,false);
    if (strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='txt') throw new InvalidArgumentException(cms_mt('file_manager','txt_extension'));
    $path=$directory.'/'.$name;
    $file=@fopen($path,'x');
    if (!$file) throw new RuntimeException(cms_mt('file_manager','name_or_folder'));
    try {if (!chmod($path,0644)) throw new RuntimeException(cms_mt('file_manager','permissions_failed'));}
    catch (Throwable $error) {fclose($file);@unlink($path);throw $error;}
    fclose($file);
    return $path;
}
function sps_admin_media_rename(string $path,$name,bool $directory): string {
    $path=sps_admin_media_resolve($path,$directory?'dir':'file',false);
    $name=sps_admin_media_name($name,$directory);
    if (!$directory && strtolower(pathinfo($path,PATHINFO_EXTENSION))!==strtolower(pathinfo($name,PATHINFO_EXTENSION)))
        throw new InvalidArgumentException(cms_mt('file_manager','keep_extension'));
    $target=dirname($path).'/'.$name;
    if ($path===$target) return $path;
    if (file_exists($target) || is_link($target)) throw new RuntimeException(cms_mt('file_manager','name_taken'));
    require_once __DIR__.'/core/media-references.php';
    cms_media_copy_claims($path,$target,$directory);
    if ($directory) {
        // All admin media mutations hold the existing content-backup gate.
        if (!@rename($path,$target)) throw new RuntimeException(cms_mt('file_manager','rename_folder_failed'));
    } else {
        if (!@link($path,$target)) throw new RuntimeException(cms_mt('file_manager','rename_file_failed'));
        if (!@unlink($path)) {@unlink($target);throw new RuntimeException(cms_mt('file_manager','rename_finish_failed'));}
    }
    return $target;
}
