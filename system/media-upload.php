<?php
require_once __DIR__.'/core/locale.php';
require_once __DIR__.'/media-scope.php';
require_once __DIR__.'/core/file-policy.php';
require_once __DIR__.'/storage/image-variants.php';
require_once __DIR__.'/storage/file-transport.php';
require_once __DIR__.'/private-storage.php';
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
    $dir=sps_private_area('partial-uploads');$stage=tempnam($dir,'.upload-');
    if (!$stage) return false;
    try {
        if (dirname($stage)!==$dir) return false;
        $input=$httpUpload?cms_file_http_upload_open($tmp,sps_media_limits()[0]?:null):cms_file_open_regular($tmp);
        if (!$input) return false;
        $out=fopen($stage,'wb');if (!$out) {fclose($input);return false;}
        try {$receipt=cms_file_measure_open_regular($tmp,$input,$policy['max_file_bytes'],$out);if (!fflush($out)) return false;}
        finally {fclose($out);fclose($input);}
        if ($expectedDigest!==null&&!hash_equals($expectedDigest,$receipt['sha256'])) return false;
        $type=sps_media_inspect($stage);
        if (!$type||(cms_media_record_extensions()[strtolower(pathinfo($name,PATHINFO_EXTENSION))]??null)!==$type['mime']) return false;
        $input=cms_file_open_regular($stage);if (!$input) return false;
        try {$prepared=CmsFilePreparedSource::prepare($input,$policy['max_file_bytes'],$type['mime']==='text/plain');}finally{fclose($input);}
        if (!hash_equals($receipt['sha256'],$prepared->sha256)) return false;
        $row=cms_media_admin_write(static function(PDO $db,int $actor)use($dest,$name,$prepared,$type){
            $live=cms_file_policy(sps_storage_json_read(sps_data_path('config/file-policy.json'),[],$db));
            if (!$live['uploads_enabled']) throw new DomainException('Upload disabled.');
            return cms_media_record_create_inside($db,sps_media_relative($dest),$name,$actor,$prepared,$type['mime'],$live['max_file_bytes']);
        });
    } catch(RuntimeException|InvalidArgumentException|LengthException|DomainException $e) {return false;}
    finally {if (is_file($stage)) unlink($stage);}
    try {sps_image_prepare(DR,$row['address']);}catch(Throwable $e){error_log('CMS image variant deferred');}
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
            default=>sps_media_upload_name($name) && (cms_media_admin_node($directory.'/'.$name)!==null)
                ?cms_mt('file_manager','name_taken'):cms_mt('file_manager','check_upload')
        };
        $results[]=['name'=>$name,'saved'=>$saved,'message'=>$message];
    }
    return $results;
}
