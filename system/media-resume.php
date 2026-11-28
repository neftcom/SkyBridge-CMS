<?php
require_once __DIR__.'/media-upload.php';
require_once __DIR__.'/private-storage.php';
require_once __DIR__.'/storage-atomic.php';

// The client identifies a file by the SHA-256 of its ordered binary block digests.
function sps_resume_block_size() {
    [, $batch]=sps_media_limits();
    $php=sps_media_ini_bytes('upload_max_filesize');
    return max(0,min(262144,$batch?max(0,$batch-8192):PHP_INT_MAX,$php?:PHP_INT_MAX));
}
function sps_resume_digest($path,$blockSize) {
    if (!is_int($blockSize) || $blockSize<1) throw new InvalidArgumentException('Некорректный размер фрагмента.');
    $input=fopen($path,'rb');
    if (!$input) throw new RuntimeException('Не удалось открыть файл.');
    $hash=hash_init('sha256');
    try {
        while (!feof($input)) {
            $block='';
            while (strlen($block)<$blockSize && !feof($input)) {
                $chunk=fread($input,$blockSize-strlen($block));
                if ($chunk===false || ($chunk==='' && !feof($input))) throw new RuntimeException('Не удалось прочитать файл.');
                $block.=$chunk;
            }
            if ($block!=='') hash_update($hash,hash('sha256',$block,true));
        }
    } finally {fclose($input);}
    return hash_final($hash);
}
function sps_resume_receive($form,$upload) {
    if (!cms_file_policy()['uploads_enabled']) throw new CmsUploadForbidden('Загрузка файлов запрещена настройками хранилища.');
    $action=$form['resume'] ?? '';
    $name=$form['name'] ?? null;
    $folder=$form['folder'] ?? null;
    $signature=$form['signature'] ?? null;
    $size=filter_var($form['size'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $block=sps_resume_block_size();
    $limit=sps_media_total_limit();
    if (!in_array($action,['status','append'],true) || !$size || !$block || ($limit && $size>$limit)
        || !is_string($signature) || !preg_match('/^[a-f0-9]{64}$/D',$signature) || !is_string($folder)
        || !sps_media_upload_name($name)) throw new InvalidArgumentException('Проверьте имя, тип и размер файла.');
    $destination=sps_media_root().($folder===''?'':'/'.$folder);
    if (!sps_media_upload_directory($destination) || str_contains($folder,'\\') || !sps_media_listable('/'.$folder))
        throw new InvalidArgumentException('Папка недоступна.');
    $dir=sps_private_area('partial-uploads');
    $id=hash('sha256',json_encode([$folder,$name,$size,$block,$signature],JSON_THROW_ON_ERROR));
    $part=$dir.'/'.$id.'.part';$target=$destination.'/'.$name;
    $gate=sps_storage_lock($dir.'/write.lock',true);
    try {
        $parts=0;$bytes=0;
        foreach (glob($dir.'/*.part') ?: [] as $old) {
            if (is_link($old) || !is_file($old)) throw new RuntimeException('Недопустимый временный файл.');
            $stat=stat($old);
            if (!$stat) throw new RuntimeException('Недоступен временный файл.');
            if ($stat['mtime']<time()-172800 && @unlink($old)) continue;
            // Count expired files that could not be removed as occupied space.
            ++$parts;$bytes+=$stat['size'];
        }
        if (is_link($part)) throw new RuntimeException('Недопустимый временный файл.');
        $policy=sps_storage_json_read(sps_module_data('file_manager').'/config.json',[]);
        $quota=$policy['max_partial_bytes'] ?? max(1073741824,$limit*2);
        if (!is_int($quota) || $quota<$limit) throw new RuntimeException('Проверьте квоту дозагрузки.');
        if (file_exists($target) || is_link($target)) {
            if (!is_link($target) && is_file($target) && filesize($target)===$size && hash_equals($signature,sps_resume_digest($target,$block))) {
                // A previous request may have published successfully but lost
                // the response before removing its temporary copy.
                if (is_file($part) && !@unlink($part)) error_log('SPS: completed upload cleanup deferred');
                return ['offset'=>$size,'done'=>true];
            }
            throw new DomainException('В этой папке уже есть файл с таким именем.');
        }
        $offset=is_file($part)?filesize($part):0;
        // A stopped PHP worker can leave the last block only partly written.
        if ($offset<$size && $offset%$block!==0) {
            $tail=$offset%$block;$offset-=$tail;
            $out=fopen($part,'r+b');
            if (!$out) throw new RuntimeException('Не удалось возобновить загрузку.');
            try {if (!ftruncate($out,$offset)) throw new RuntimeException('Не удалось возобновить загрузку.');}
            finally {fclose($out);}
            $bytes-=$tail;clearstatcache(true,$part);
        }
        if ($offset<$size && $action==='status') return ['offset'=>$offset,'done'=>false];
        if ($action==='append' && $offset<$size) {
            $start=filter_var($form['offset'] ?? null,FILTER_VALIDATE_INT);
            if ($start!==$offset) return ['offset'=>$offset,'done'=>false];
            if ((!is_file($part) && $parts>=128) || $bytes+min($block,$size-$offset)>$quota)
                throw new RuntimeException('Квота временных загрузок исчерпана.');
            $tmp=$upload['tmp_name'] ?? '';
            if (($upload['error'] ?? null)!==UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)
                || filesize($tmp)!==min($block,$size-$offset)) throw new InvalidArgumentException('Неполный фрагмент файла.');
            if (($free=disk_free_space($dir))!==false && $free<filesize($tmp)+min($size,16777216))
                throw new RuntimeException('Недостаточно свободного места.');
            $data=file_get_contents($tmp);$out=fopen($part,'c+b');
            if (!$out) throw new RuntimeException('Не удалось сохранить фрагмент.');
            try {
                if ($data===false || fseek($out,$offset)!==0 || fwrite($out,$data)!==strlen($data) || !fflush($out)) {
                    ftruncate($out,$offset);throw new RuntimeException('Недостаточно места для загрузки.');
                }
                $offset+=strlen($data);
            } finally {fclose($out);}
        }
        if ($offset<$size) return ['offset'=>$offset,'done'=>false];
        if ($offset!==$size || !hash_equals($signature,sps_resume_digest($part,$block))
            || !sps_media_type_matches(strtolower(pathinfo($name,PATHINFO_EXTENSION)),$part)) {
            unlink($part);throw new InvalidArgumentException('Содержимое файла не прошло проверку.');
        }
        // Staging and downloads may be on different filesystems.
        if (!sps_media_publish($destination,$name,$part,false)) throw new RuntimeException('Не удалось опубликовать файл.');
        if (!@unlink($part)) error_log('SPS: completed upload cleanup deferred');
        return ['offset'=>$size,'done'=>true];
    } finally {fclose($gate);}
}
