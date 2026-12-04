<?php
require_once __DIR__.'/core/locale.php';
require_once __DIR__.'/media-scope.php';
require_once __DIR__.'/storage-atomic.php';
require_once __DIR__.'/media-list-view.php';
require_once __DIR__.'/storage/file-stream.php';

function sps_admin_media_href(string $dir,array $extra=[]): string {
    return 'files.php?'.http_build_query(['folder'=>sps_media_relative($dir)]+$extra,'','&',PHP_QUERY_RFC3986);
}
function sps_admin_media_name($value,bool $directory): string {
    $pattern=$directory?'/^[\pL\pN _()-]+$/uD':'/^[\pL\pN _().-]+\.[a-zA-Z0-9]+$/uD';
    if (!is_string($value) || strlen($value)>255 || trim($value)!==$value || !preg_match($pattern,$value)
        || $value[0]==='.' || str_ends_with(strtolower($value),'.lock'))
        throw new InvalidArgumentException(cms_mt('file_manager','check_name'));
    return $value;
}
function sps_admin_media_children(string $directory,string $query='',bool $foldersOnly=false): array {
    $directory=sps_media_resolve_path($directory,'dir');
    if (!preg_match('//u',$query)) throw new InvalidArgumentException(cms_mt('file_manager','check_search'));
    $query=trim($query);$items=[];
    foreach (new FilesystemIterator($directory,FilesystemIterator::SKIP_DOTS) as $entry) {
        $name=$entry->getFilename();
        if (!preg_match('//u',$name) || !sps_media_listable('/'.$name) || $name==='Thumbs.db'
            || str_ends_with(strtolower($name),'.lock') || $entry->isLink() || (!$entry->isDir() && !$entry->isFile())) continue;
        if ($foldersOnly&&!$entry->isDir()) continue;
        if ($query!=='' && preg_match('~'.preg_quote($query,'~').'~iu',$name)!==1) continue;
        $path=$entry->getPathname();
        $items[]=['name'=>$name,'path'=>$path,'directory'=>$entry->isDir(),'size'=>$entry->isDir()?0:$entry->getSize(),
            'modified'=>$entry->getMTime(),'mode'=>$entry->getPerms()&0777,
            'image'=>!$entry->isDir() && preg_match('/\.(?:png|gif|webp|jpe?g|ico|svg)$/iD',$name)===1];
    }
    usort($items,static fn($a,$b)=>($b['directory']<=>$a['directory']) ?: strnatcasecmp($a['name'],$b['name']) ?: strcmp($a['name'],$b['name']));
    return $items;
}
// Only the active branch is expanded: no recursive scan, and no new path policy.
function sps_admin_media_tree(string $dir,array $query=[]): array {
    $dir=sps_media_resolve_path($dir,'dir');$root=sps_media_root();
    $options=sps_media_view_options($query);
    // Folder navigation preserves display preferences, but a search is local to its folder.
    $trail=[];$path=$root;$parts=sps_media_relative($dir)===''?[]:explode('/',sps_media_relative($dir));
    foreach(['',...$parts] as $part) {
        if($part!=='')$path.='/'.$part;
        $trail[]=['title'=>$part===''?cms_t('files'):$part,'href'=>sps_admin_media_href($path,$options),'current'=>$path===$dir];
    }
    $folders=sps_admin_media_children($dir,'',true);
    $size=8;$pages=max(1,(int)ceil(count($folders)/$size));
    $page=min($pages,filter_var($query['tree_p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1);
    $children=[];
    foreach(array_slice($folders,($page-1)*$size,$size) as $row) {
        $children[]=['title'=>$row['name'],'href'=>sps_admin_media_href($row['path'],$options)];
    }
    // Preserve the main table when paging folders independently.
    $search=is_string($query['q']??null)&&preg_match('//u',$query['q'])?$query['q']:'';
    $listPage=filter_var($query['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    $pager=['q'=>$search,'page'=>$listPage]+$options;
    if(($query['act']??null)==='editor'&&is_string($query['file']??null)) {
        try {$file=sps_media_resolve_ref($query['file'],'file',false);
            if(dirname($file)===$dir)$pager+=['act'=>'editor','file'=>sps_media_relative($file)];
        } catch(RuntimeException|InvalidArgumentException $e) {}
    }
    return ['trail'=>$trail,'children'=>$children,'page'=>$page,'pages'=>$pages,
        'previous'=>$page>1?sps_admin_media_href($dir,['tree_p'=>$page-1]+$pager):null,
        'next'=>$page<$pages?sps_admin_media_href($dir,['tree_p'=>$page+1]+$pager):null];
}
function sps_admin_media_text(string $path): array {
    $path=sps_media_resolve_path($path,'file',false);
    if (strtolower(pathinfo($path,PATHINFO_EXTENSION))!=='txt') throw new InvalidArgumentException(cms_mt('file_manager','txt_only'));
    $in=cms_file_open_regular($path);
    if ($in===null) throw new RuntimeException(cms_mt('file_manager','not_utf8'));
    try {$body=stream_get_contents($in);} finally {fclose($in);}
    if ($body===false || !cms_file_utf8_valid($body,true))
        throw new RuntimeException(cms_mt('file_manager','not_utf8'));
    return ['body'=>$body,'revision'=>hash('sha256',$path."\0".$body),'writable'=>is_writable($path)];
}
function sps_admin_media_save_text(string $path,$revision,$body,int $limit): bool {
    $path=sps_media_resolve_path($path,'file',false);
    $old=sps_admin_media_text($path);
    if (!is_string($revision) || !hash_equals($old['revision'],$revision))
        throw new RuntimeException(cms_mt('file_manager','file_changed'));
    if (!$old['writable']) throw new RuntimeException(cms_mt('file_manager','read_only'));
    if (!is_string($body) || !cms_file_utf8_valid($body,true))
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
    $directory=sps_media_resolve_path($directory,'dir');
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
    $path=sps_media_resolve_path($path,$directory?'dir':'file',false);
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
