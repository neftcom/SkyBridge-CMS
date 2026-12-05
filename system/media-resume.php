<?php
require_once __DIR__.'/core/locale.php';
require_once __DIR__.'/media-upload.php';
require_once __DIR__.'/private-storage.php';
require_once __DIR__.'/storage-atomic.php';

// The client identifies a file by the SHA-256 of its ordered binary block digests.
function sps_resume_block_size() {
    [, $batch]=sps_media_limits();
    $php=sps_media_ini_bytes('upload_max_filesize');
    return max(0,min(CMS_FILE_BLOCK_BYTES,$batch?max(0,$batch-8192):PHP_INT_MAX,$php?:PHP_INT_MAX));
}
function sps_resume_stream_digest($input,int $blockSize): string {
    if ($blockSize<1) throw new InvalidArgumentException(cms_mt('file_manager','bad_chunk'));
    $hash=hash_init('sha256');
    foreach(cms_file_stream_blocks($input,$blockSize) as $block) hash_update($hash,hash('sha256',$block,true));
    return hash_final($hash);
}
function sps_resume_digest($path,$blockSize) {
    if (!is_int($blockSize) || $blockSize<1) throw new InvalidArgumentException(cms_mt('file_manager','bad_chunk'));
    $input=cms_file_open_regular($path);
    if ($input===null) throw new RuntimeException(cms_mt('file_manager','open_upload_failed'));
    try {return sps_resume_stream_digest($input,$blockSize);}
    finally {fclose($input);}
}
function sps_resume_receive($form,$upload) {
    if (!cms_file_policy()['uploads_enabled']) throw new CmsUploadForbidden(cms_t('upload_disabled'));
    $action=$form['resume'] ?? '';
    $name=$form['name'] ?? null;
    $folder=$form['folder'] ?? null;
    $signature=$form['signature'] ?? null;
    $size=filter_var($form['size'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $block=sps_resume_block_size();
    $limit=sps_media_total_limit();
    if (!in_array($action,['status','append'],true) || !$size || !$block || ($limit && $size>$limit)
        || !is_string($signature) || !preg_match('/^[a-f0-9]{64}$/D',$signature) || !is_string($folder)
        || !sps_media_upload_name($name)) throw new InvalidArgumentException(cms_mt('file_manager','check_upload'));
    try {$destination=sps_media_folder($form);}
    catch (InvalidArgumentException|RuntimeException $error) {
        throw new InvalidArgumentException(cms_mt('file_manager','folder_unavailable'));
    }
    $dir=sps_private_area('partial-uploads');
    $id=hash('sha256',json_encode([$folder,$name,$size,$block,$signature],JSON_THROW_ON_ERROR));
    $part=$dir.'/'.$id.'.part';$target=$destination.'/'.$name;
    $gate=sps_storage_lock($dir.'/write.lock',true);
    try {
        $parts=0;$bytes=0;
        foreach (glob($dir.'/*.part') ?: [] as $old) {
            if (is_link($old) || !is_file($old)) throw new RuntimeException(cms_mt('file_manager','bad_temp'));
            $stat=stat($old);
            if (!$stat) throw new RuntimeException(cms_mt('file_manager','temp_unavailable'));
            if ($stat['mtime']<time()-172800 && @unlink($old)) continue;
            // Count expired files that could not be removed as occupied space.
            ++$parts;$bytes+=$stat['size'];
        }
        if (is_link($part)) throw new RuntimeException(cms_mt('file_manager','bad_temp'));
        $policy=sps_storage_json_read(sps_data_path('config/file-policy.json'),[]);
        $quota=$policy['max_partial_bytes'] ?? max(1073741824,$limit*2);
        if (!is_int($quota) || $quota<$limit) throw new RuntimeException(cms_mt('file_manager','check_quota'));
        // Compare the exact existing version in one read snapshot, not an
        // independently resolved address or a named temporary original.
        $existing=cms_media_snapshot(null,static function(PDO $db) use($target,$size,$signature,$block): ?bool {
            $row=cms_media_record_by_path($db,cms_media_relative_path($target));
            if ($row===null) return null;
            if ($row['kind']!=='file'||(int)$row['bytes']!==$size) return false;
            $file=cms_file_record_open($db,$row+['version'=>(int)$row['head_version']]);
            try {return hash_equals($signature,sps_resume_stream_digest($file['stream'],$block));}
            finally {fclose($file['stream']);}
        });
        if ($existing!==null) {
            if ($existing) {
                if (is_file($part)&&!@unlink($part)) error_log('SPS: completed upload cleanup deferred');
                return ['offset'=>$size,'done'=>true];
            }
            throw new DomainException(cms_mt('file_manager','file_exists'));
        }
        $offset=is_file($part)?filesize($part):0;
        // A stopped PHP worker can leave the last block only partly written.
        if ($offset<$size && $offset%$block!==0) {
            $tail=$offset%$block;$offset-=$tail;
            $out=fopen($part,'r+b');
            if (!$out) throw new RuntimeException(cms_mt('file_manager','resume_failed'));
            try {if (!ftruncate($out,$offset)) throw new RuntimeException(cms_mt('file_manager','resume_failed'));}
            finally {fclose($out);}
            $bytes-=$tail;clearstatcache(true,$part);
        }
        if ($offset<$size && $action==='status') return ['offset'=>$offset,'done'=>false];
        if ($action==='append' && $offset<$size) {
            $start=filter_var($form['offset'] ?? null,FILTER_VALIDATE_INT);
            if ($start!==$offset) return ['offset'=>$offset,'done'=>false];
            if ((!is_file($part) && $parts>=128) || $bytes+min($block,$size-$offset)>$quota)
                throw new RuntimeException(cms_mt('file_manager','quota_exhausted'));
            $expected=min($block,$size-$offset);
            try {$in=cms_file_http_upload_source($upload,$expected,$expected,false);}
            catch(InvalidArgumentException|LengthException $e) {throw new InvalidArgumentException(cms_mt('file_manager','chunk_incomplete'),0,$e);}
            try {
                if (($free=disk_free_space($dir))!==false && $free<$expected+min($size,16777216))
                    throw new RuntimeException(cms_mt('file_manager','disk_full'));
                $out=fopen($part,'c+b');
                if (!$out) throw new RuntimeException(cms_mt('file_manager','chunk_save_failed'));
                try {$offset=cms_file_stream_append_exact($out,$in,$offset,$expected);}
                finally {fclose($out);}
            } finally {fclose($in);}
        }
        if ($offset<$size) return ['offset'=>$offset,'done'=>false];
        if ($offset!==$size || !hash_equals($signature,sps_resume_digest($part,$block))
            || !sps_media_type_matches(strtolower(pathinfo($name,PATHINFO_EXTENSION)),$part)) {
            unlink($part);throw new InvalidArgumentException(cms_mt('file_manager','content_invalid'));
        }
        // Staging and downloads may be on different filesystems.
        if (!sps_media_publish($destination,$name,$part,false)) throw new RuntimeException(cms_mt('file_manager','publish_failed'));
        if (!@unlink($part)) error_log('SPS: completed upload cleanup deferred');
        return ['offset'=>$size,'done'=>true];
    } finally {fclose($gate);}
}
