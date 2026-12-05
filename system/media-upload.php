<?php
require_once __DIR__.'/core/locale.php';
require_once __DIR__.'/media-scope.php';
require_once __DIR__.'/core/file-policy.php';
require_once __DIR__.'/storage/image-variants.php';
require_once __DIR__.'/storage/file-transport.php';
function sps_media_ini_bytes($name) {
    $raw = trim((string)ini_get($name));
    if (!preg_match('/^(\d+)\s*([KMG]?)$/iD', $raw, $m)) return 0;
    $power = [''=>0, 'K'=>1, 'M'=>2, 'G'=>3][strtoupper($m[2])];
    return (int)$m[1] * (1024 ** $power);
}
function sps_media_total_limit() {
    return cms_file_policy()['max_file_bytes'];
}
function sps_media_limits() {
    $site = sps_media_total_limit();
    $limits = array_filter([$site,sps_media_ini_bytes('post_max_size')], static fn($n)=>$n>0);
    $batch = $limits ? min($limits) : 0;
    $limits = array_filter([$batch,sps_media_ini_bytes('upload_max_filesize')], static fn($n)=>$n>0);
    return [$limits ? min($limits) : 0, $batch];
}
function sps_media_check_request_size() {
    $limit=sps_media_ini_bytes('post_max_size');
    if ($limit && (int)($_SERVER['CONTENT_LENGTH'] ?? 0)>$limit) {
        http_response_code(413); exit(cms_mt('file_manager','request_limit_exceeded'));
    }
}
// Shared by ordinary, resumed, editor and personal uploads.
function sps_media_inspect(string $path): ?array {
    if (cms_file_regular_stat($path)===null) return null;
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
    $ext=match($mime) {
        'image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif',
        'application/pdf'=>'pdf','text/plain'=>'txt','application/zip'=>'zip',default=>null
    };
    if ($ext===null) return null;
    if (str_starts_with($mime,'image/')) {
        $info=@getimagesize($path);
        if (!$info||$info['mime']!==$mime||min($info[0],$info[1])<1) return null;
        // Check the decoder when safe. Do not reject large originals solely
        // because the host cannot generate a reduced representation.
        $decoder='imagecreatefrom'.($ext==='jpg'?'jpeg':$ext);
        if (filesize($path)<=20*1024*1024&&max($info[0],$info[1])<=8192&&$info[0]*$info[1]<=16000000&&
            8*$info[0]*$info[1]+16*1024*1024<=sps_image_memory_budget()&&
            function_exists($decoder)&&($ext!=='webp'||sps_image_is_static($path,$mime))) {
            $image=@$decoder($path);
            if (!$image||($ext!=='gif'&&(imagesx($image)!==$info[0]||imagesy($image)!==$info[1]))) return null;
        }
    }
    return ['mime'=>$mime,'ext'=>$ext];
}
function sps_media_type_matches($ext,$tmp) {
    return is_string($tmp)&&($type=sps_media_inspect($tmp))!==null&&
        $type['ext']===($ext==='jpeg'?'jpg':$ext);
}
function sps_media_upload_directory($dir) {
    try {sps_media_resolve_path($dir,'dir');return true;}
    catch (InvalidArgumentException|RuntimeException $error) {return false;}
}
function sps_media_upload_name($name) {
    return is_string($name) && strlen($name)<=255
        && preg_match('/^[\pL\pN _()-]+\.(?:pdf|jpe?g|png|webp|gif|zip|txt)$/iuD',$name);
}
function sps_media_publish($dest,$name,$tmp,$httpUpload,?string $expectedDigest=null) {
    $policy=cms_file_policy();
    if (!$policy['uploads_enabled']||!sps_media_upload_directory($dest)||!sps_media_upload_name($name)) return false;
    $stage=tempnam($dest,'.upload-');
    if (!$stage) return false;
    try {
        if (dirname($stage)!==$dest) return false;
        if ($httpUpload) {
            [$limit]=sps_media_limits();
            $input=cms_file_http_upload_open($tmp,$limit?:null);
            fclose($input);
            if (!move_uploaded_file($tmp,$stage)) return false;
            $stat=cms_file_regular_stat($stage);
            if ($stat===null||$stat['size']>$policy['max_file_bytes']) return false;
            if ($expectedDigest!==null&&!hash_equals($expectedDigest,cms_file_measure_regular($stage,$policy['max_file_bytes'])['sha256'])) return false;
        } else {
            $out=fopen($stage,'wb');
            if (!$out) return false;
            try {$receipt=cms_file_measure_regular($tmp,$policy['max_file_bytes'],$out);if (!fflush($out)) return false;}
            finally {fclose($out);}
            if ($expectedDigest!==null&&!hash_equals($expectedDigest,$receipt['sha256'])) return false;
        }
        // Content validation belongs to the final staged bytes, not a
        // caller-controlled MIME or a previously inspected path.
        if (!sps_media_type_matches(strtolower(pathinfo($name,PATHINFO_EXTENSION)),$stage)) return false;
        if (!chmod($stage,0644)) return false;
        cms_file_disk_link($stage,$dest.'/'.$name);
        // Release the staging hardlink before calculating the final ctime.
    } catch(RuntimeException|InvalidArgumentException|LengthException $e) {return false;}
    finally {if (is_file($stage)) unlink($stage);}
    sps_image_prepare_uploaded($dest,$name);
    return true;
}
function sps_store_upload($directory,$name,$tmp,?string $expectedDigest=null) {
    return sps_media_publish($directory,$name,$tmp,true,$expectedDigest);
}

// Normalize PHP's single-file and multiple-file upload shapes. Do not accept
// nested arrays, mismatched columns, or unverified lengths as scalar values.
function sps_media_upload_rows(array $batch): array {
    $columns=['name','size','error','tmp_name'];
    foreach ($columns as $key) if (!array_key_exists($key,$batch))
        throw new InvalidArgumentException(cms_mt('file_manager','check_files'));
    $multiple=is_array($batch['name']);
    $rows=[];
    if ($multiple) {
        $keys=array_keys($batch['name']);
        foreach ($columns as $key) if (!is_array($batch[$key]) || array_keys($batch[$key])!==$keys)
            throw new InvalidArgumentException(cms_mt('file_manager','upload_structure'));
        foreach ($keys as $index) {
            $row=[];
            foreach ($columns as $key) $row[$key]=$batch[$key][$index];
            $rows[]=$row;
        }
    } else $rows[]=$batch;
    if (!$rows) throw new InvalidArgumentException(cms_mt('file_manager','choose_files'));
    foreach ($rows as $row) {
        if (!is_string($row['name']) || !preg_match('//u',$row['name']) || !is_int($row['size']) || $row['size']<0
            || !is_int($row['error']) || !is_string($row['tmp_name']))
            throw new InvalidArgumentException(cms_mt('file_manager','upload_params'));
    }
    return $rows;
}
function sps_media_store_batch(string $directory,array $batch): array {
    if (!cms_file_policy()['uploads_enabled']) throw new CmsUploadForbidden(cms_t('upload_disabled'));
    $rows=sps_media_upload_rows($batch);
    if (!sps_media_upload_directory($directory)) throw new InvalidArgumentException(cms_mt('file_manager','folder_unavailable'));
    [, $limit]=sps_media_limits();
    $total=0;
    foreach ($rows as $row) {
        $total+=$row['size'];
        if ($limit && $total>$limit) throw new InvalidArgumentException(cms_mt('file_manager','batch_limit'));
    }
    $results=[];
    foreach ($rows as $row) {
        $name=$row['name'];$error=$row['error'];$saved=false;
        if ($error===UPLOAD_ERR_OK) $saved=sps_store_upload($directory,$name,$row['tmp_name']);
        $message=$saved?cms_mt('file_manager','uploaded'):match($error) {
            UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE=>cms_mt('file_manager','server_file_limit'),
            UPLOAD_ERR_PARTIAL=>cms_mt('file_manager','partial_file'),
            UPLOAD_ERR_NO_FILE=>cms_mt('file_manager','no_file'),
            default=>sps_media_upload_name($name) && (file_exists($directory.'/'.$name)||is_link($directory.'/'.$name))
                ?cms_mt('file_manager','name_taken'):cms_mt('file_manager','check_upload')
        };
        $results[]=['name'=>$name,'saved'=>$saved,'message'=>$message];
    }
    return $results;
}
