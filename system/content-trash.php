<?php
require_once __DIR__.'/core/module-store.php';
require_once __DIR__.'/editor-revision.php';
require_once __DIR__.'/storage-atomic.php';
require_once __DIR__.'/core/catalogs.php';

function sps_content_trash_kinds(): array {
    return ['newstape','jobs','scientific','events','documents','experts','advantages','gratitude'];
}
function sps_content_trash_root(string $dir,bool $create=true): string {
    $root=$dir.'/trash';
    if (is_link($root) || realpath($dir)!==$dir) throw new RuntimeException('Недопустимый каталог корзины.');
    if (!cms_record_exists($root) && !$create) return $root;
    if (!is_dir($root) && !mkdir($root,0700) && !is_dir($root)) throw new RuntimeException('Корзина недоступна.');
    if (realpath($root)!==$root) throw new RuntimeException('Недопустимый каталог корзины.');
    return $root;
}
// One exact copy of each body. Media inventory reads decoded bytes, not a
// second, potentially inconsistent copy of the text.
function sps_content_trash_capture(string $kind,string $dir,string $row,int $position): string {
    if (!in_array($kind,sps_content_trash_kinds(),true) || $position<0 || !preg_match('//u',$row)
        || sps_content_index_decode($row."\n",$kind==='events')!==[$row])
        throw new RuntimeException('Некорректная запись материала.');
    $id=sps_content_record_id($kind,$row);$files=[];
    foreach(sps_content_record_files($kind,$id) as $name) {
        $raw=sps_editor_revision_file($dir.'/'.$name);
        $files[$name]=['bytes'=>base64_encode($raw),'sha256'=>hash('sha256',$raw)];
    }
    $token=bin2hex(random_bytes(16));$path=sps_content_trash_root($dir).'/'.$token.'.json';
    $scopes=cms_catalog_supported($kind)?cms_catalog_memberships(cms_db(),$kind,$id):[];
    $metadata=cms_catalog_supported($kind)?cms_meta_snapshot(cms_db(),$kind,$id):['categories'=>[],'values'=>[]];
    $metadata['values']=(object)$metadata['values'];
    $record=['schema'=>'sps.content-trash','version'=>3,'metadata'=>$metadata,'kind'=>$kind,'id'=>$id,'row'=>$row,'position'=>$position,'removed'=>time(),'files'=>$files,'catalog_scopes'=>$scopes];
    sps_storage_atomic($path,json_encode($record,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    return $token;
}
function sps_content_trash_decode(string $kind,string $token,string $raw): array {
    if (!in_array($kind,sps_content_trash_kinds(),true)||!preg_match('/^[a-f0-9]{32}$/D',$token))
        throw new InvalidArgumentException('Некорректная запись корзины.');
    $r=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
    if (!is_array($r)||($r['schema']??null)!=='sps.content-trash'||($r['version']??null)!==3||($r['kind']??null)!==$kind
        ||!is_string($r['row']??null)||!is_string($r['id']??null)||!is_int($r['position']??null)||$r['position']<0
        ||!is_int($r['removed']??null)||!is_array($r['files']??null)) throw new RuntimeException('Повреждена запись корзины.');
    if(sps_content_index_decode($r['row']."\n",$kind==='events')!==[$r['row']]||sps_content_record_id($kind,$r['row'])!==$r['id'])
        throw new RuntimeException('Поврежден адрес материала.');
    if(array_keys($r['files'])!==sps_content_record_files($kind,$r['id'])) throw new RuntimeException('Поврежден состав записи.');
    $files=[];
    foreach($r['files'] as $name=>$item) {
        $bytes=is_array($item)&&is_string($item['bytes']??null)?base64_decode($item['bytes'],true):false;
        if($bytes===false||!is_string($item['sha256']??null)||!hash_equals($item['sha256'],hash('sha256',$bytes)))
            throw new RuntimeException('Поврежден файл корзины.');
        $files[$name]=$bytes;
    }
    $scopes=cms_catalog_scope_list($r['catalog_scopes']??null);
    if (!cms_catalog_supported($kind)&&$scopes) throw new RuntimeException('Unexpected catalog assignment.');
    $metadata=cms_material_metadata_normalize($r['metadata']??null);
    if (!cms_catalog_supported($kind)&&($metadata['categories']||$metadata['values'])) throw new RuntimeException('Unexpected material metadata.');
    return ['metadata'=>$metadata,'catalog_scopes'=>$scopes,'kind'=>$kind,'id'=>$r['id'],'row'=>$r['row'],'position'=>$r['position'],'removed'=>$r['removed'],
        'files'=>$files,'token'=>$token,'revision'=>hash('sha256',$raw)];
}
function sps_content_trash_read(string $kind,string $dir,string $token): array {
    if (!preg_match('/^[a-f0-9]{32}$/D',$token)) throw new InvalidArgumentException('Некорректная запись корзины.');
    $path=sps_content_trash_root($dir,false).'/'.$token.'.json';
    return sps_content_trash_decode($kind,$token,sps_editor_revision_file($path))+['path'=>$path];
}
// The section lock is held by the caller. Listing does not create directories
// or retain all article bodies in memory.
function sps_content_trash_entries(string $kind,string $dir): array {
    $root=sps_content_trash_root($dir,false);$entries=[];$errors=[];
    foreach (cms_store_glob($root.'/*.json') ?: [] as $file) {
        $name=basename($file);
        if (!preg_match('/^[a-f0-9]{32}\.json$/D',$name)) continue;
        try {
            $r=sps_content_trash_read($kind,$dir,basename($name,'.json'));
            $r['title']=html_entity_decode(explode('^',$r['row'])[1]??$r['id'],ENT_QUOTES|ENT_HTML5,'UTF-8');
            unset($r['files'],$r['row'],$r['path']);$entries[]=$r;
        } catch(Throwable $error) {$errors[]=$name;}
    }
    return compact('entries','errors');
}
// Caller holds section write lock and the existing global content-backup gate.
function sps_content_trash_restore(string $kind,string $dir,string $token,$revision): string {
    $r=sps_content_trash_read($kind,$dir,$token);sps_editor_revision_require($r['revision'],$revision);
    $index=$dir.'/list.dat';[$raw,$rows]=sps_content_index_read($index,$kind==='events');
    if ($kind==='newstape') {
        require_once dirname(__DIR__).'/modules/newstape/related.php';
        $saved=explode('^',$r['row']);
    }
    foreach($rows as $row) {
        if(sps_content_record_id($kind,$row)===$r['id']) throw new RuntimeException('Адрес уже занят.');
        if($kind==='newstape') {
            $live=explode('^',$row);
            if(sps_news_ref($live)===sps_news_ref($saved)
                || (($saved[15]??'')!=='' && ($live[15]??'')===$saved[15]))
                throw new RuntimeException('Эта новость или ее источник уже опубликованы.');
        }
    }
    $files=[];$expected=[];
    foreach($r['files'] as $name=>$bytes) {
        $path=$dir.'/'.$name;
        // Interrupted deletion may leave an identical body behind. Reuse
        // that exact file; never replace an occupied, different destination.
        $before=(cms_record_exists($path)||is_link($path))?sps_editor_revision_file($path):null;
        if($before!==null && $before!==$bytes) throw new RuntimeException('Исходный файл уже существует.');
        $files[$path]=$bytes;$expected[$path]=$before;
    }
    array_splice($rows,min($r['position'],count($rows)),0,[$r['row']]);
    $files[$index]=sps_content_index_bytes($rows);$expected[$index]=$raw;
    $change=cms_catalog_supported($kind)?cms_catalog_change($kind,null,$r['id']):null;
    if ($change!==null) {
        $change['scopes']=$r['catalog_scopes'];
        $change['metadata']=$r['metadata'];
    }
    cms_transaction(cms_db(),static function(PDO $db) use($files,$expected,$change,$r) {
        sps_storage_write_batch($files,$expected,$change);
        if (!cms_record_unlink($r['path'])) throw new RuntimeException('Unable to remove restored trash entry.');
    });
    return $r['id'];
}
