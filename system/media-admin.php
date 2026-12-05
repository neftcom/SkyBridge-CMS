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
// One request-local snapshot for the tree and the list. Never use as a
// mutation or authorization receipt; writers always revalidate live paths.
function sps_admin_media_scan(string $directory): iterable {
    $directory=sps_media_resolve_path($directory,'dir');
    $relative=sps_media_relative($directory);
    $rows=cms_media_snapshot(null,static function(PDO $db)use($relative){$p=cms_media_record_parent($db,$relative);return cms_media_record_children($db,$p['node_id']);})??[];
    foreach($rows as $row) yield array_replace($row,['file_id'=>$row['node_id'],'public_url'=>$row['kind']==='file'?cms_media_url(cms_media_record_address($row)):'','node_id'=>$directory.'/'.$row['name'],'bytes'=>(int)($row['bytes']??0),'modified'=>(int)$row['updated_at'],'mode'=>$row['kind']==='folder'?0755:0600]);
}
function sps_admin_media_snapshot(string $directory): array {
    return iterator_to_array(sps_admin_media_scan($directory),false);
}
function sps_admin_media_children(string $directory,string $query='',bool $foldersOnly=false,?array $snapshot=null): array {
    $directory=sps_media_resolve_path($directory,'dir');
    if (!preg_match('//u',$query)) throw new InvalidArgumentException(cms_mt('file_manager','check_search'));
    $query=trim($query);$items=[];
    foreach($snapshot??sps_admin_media_scan($directory) as $entry) {
        $name=$entry['name'];$folder=$entry['kind']==='folder';
        if ($foldersOnly&&!$folder) continue;
        if ($query!=='' && preg_match('~'.preg_quote($query,'~').'~iu',$name)!==1) continue;
        $items[]=['name'=>$name,'path'=>$entry['node_id'],'directory'=>$folder,'size'=>$entry['bytes'],
            'modified'=>$entry['modified'],'mode'=>$entry['mode'],'url'=>$entry['public_url'],'file_id'=>$entry['file_id'],
            'image'=>!$folder && preg_match('/\.(?:png|gif|webp|jpe?g|ico|svg)$/iD',$name)===1];
    }
    usort($items,static fn($a,$b)=>($b['directory']<=>$a['directory']) ?: strnatcasecmp($a['name'],$b['name']) ?: strcmp($a['name'],$b['name']));
    return $items;
}
// Only the active branch is expanded: no recursive scan, and no new path policy.
function sps_admin_media_tree(string $dir,array $query=[],?array $snapshot=null): array {
    $dir=sps_media_resolve_path($dir,'dir');$root=sps_media_root();
    $options=sps_media_view_options($query);
    // Folder navigation preserves display preferences, but a search is local to its folder.
    $trail=[];
    $lineage=[['node_id'=>$root,'name'=>'']];$at=$root;
    foreach(array_filter(explode('/',sps_media_relative($dir)),'strlen') as $segment) {$at.='/'.$segment;$lineage[]=['node_id'=>$at,'name'=>$segment];}
    foreach($lineage as $entry) {
        $path=$entry['node_id'];
        $trail[]=['title'=>$path===$root?cms_t('files'):$entry['name'],'href'=>sps_admin_media_href($path,$options),'current'=>$path===$dir];
    }
    $folders=sps_admin_media_children($dir,'',true,$snapshot);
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
    return cms_media_snapshot(null,static function(PDO $db)use($path){
        $row=cms_media_record_by_path($db,sps_media_relative($path));
        if (!$row||$row['mime']!=='text/plain') throw new DomainException('Media text unavailable.');
        $f=cms_file_record_open($db,$row+['version'=>(int)$row['head_version']]);
        try {$body=stream_get_contents($f['stream']);}finally{fclose($f['stream']);}
        if (!is_string($body)||!cms_file_utf8_valid($body,true)) throw new RuntimeException(cms_mt('file_manager','not_utf8'));
        return ['body'=>$body,'revision'=>hash('sha256',$row['node_id'].':'.$row['revision']),'writable'=>true];
    });
}
function sps_admin_media_save_text(string $path,$revision,$body,int $limit): bool {
    $path=sps_media_resolve_path($path,'file',false);
    if (!is_string($body)||!cms_file_utf8_valid($body,true)||!is_string($revision)) throw new InvalidArgumentException(cms_mt('file_manager','utf8_required'));
    return cms_media_admin_write(static function(PDO $db,int $actor)use($path,$revision,$body,$limit){
        $row=cms_media_record_by_path($db,sps_media_relative($path));
        if (!$row||!hash_equals(hash('sha256',$row['node_id'].':'.$row['revision']),$revision)) throw new DomainException(cms_mt('file_manager','file_changed'));
        $old=sps_admin_media_text($path);$normalized=static fn($text)=>str_replace(["\r\n","\r"],"\n",$text);
        if ($normalized($body)===$normalized($old['body'])) return false;
        $body=$normalized($body);
        if (str_contains($old['body'],"\r\n")&&!str_contains(str_replace("\r\n",'',$old['body']),"\n")) $body=str_replace("\n","\r\n",$body);
        $source=cms_file_stream_temp();try {cms_file_stream_write($source,$body);rewind($source);$prepared=CmsFilePreparedSource::prepare($source,$limit>0?$limit:null,true);}finally{fclose($source);}
        return cms_media_record_save_inside($db,$row['node_id'],(int)$row['revision'],$actor,$prepared,$limit>0?$limit:PHP_INT_MAX)['changed'];
    });
}
function sps_admin_media_create_text(string $directory,$name): string {
    $directory=sps_media_resolve_path($directory,'dir');
    $name=sps_admin_media_name($name,false);
    if (strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='txt') throw new InvalidArgumentException(cms_mt('file_manager','txt_extension'));
    $path=$directory.'/'.$name;
    cms_media_admin_write(static function(PDO $db,int $actor)use($directory,$name){
        $empty=cms_file_stream_temp();try {$prepared=CmsFilePreparedSource::prepare($empty,0,true);}finally{fclose($empty);}
        cms_media_record_create_inside($db,sps_media_relative($directory),$name,$actor,$prepared,'text/plain',0);
    });
    return $path;
}
function sps_admin_media_create_folder(string $directory,string $name): string {
    $directory=sps_media_resolve_path($directory,'dir');$name=sps_admin_media_name($name,true);
    cms_media_admin_write(static fn(PDO $db)=>cms_media_record_folder_inside($db,sps_media_relative($directory),$name));
    return $directory.'/'.$name;
}
function sps_admin_media_rename(string $path,$name,bool $directory): string {
    $path=sps_media_resolve_path($path,$directory?'dir':'file',false);
    $name=sps_admin_media_name($name,$directory);
    if (!$directory && strtolower(pathinfo($path,PATHINFO_EXTENSION))!==strtolower(pathinfo($name,PATHINFO_EXTENSION)))
        throw new InvalidArgumentException(cms_mt('file_manager','keep_extension'));
    $target=dirname($path).'/'.$name;
    if ($path===$target) return $path;
    cms_media_admin_write(static function(PDO $db)use($path,$name){
        $relative=sps_media_relative($path);$row=cms_media_record_by_path($db,$relative);
        if (!$row) throw new DomainException('Media resource unavailable.');
        $parent=dirname($relative);cms_media_record_move_inside($db,$row['node_id'],(int)$row['revision'],$parent==='.'?'':$parent,$name);
    });
    return $target;
}
