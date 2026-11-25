<?php
require_once __DIR__.'/media-scope.php';
require_once __DIR__.'/storage/image-variants.php';
function sps_media_ini_bytes($name) {
    $raw = trim((string)ini_get($name));
    if (!preg_match('/^(\d+)\s*([KMG]?)$/iD', $raw, $m)) return 0;
    $power = [''=>0, 'K'=>1, 'M'=>2, 'G'=>3][strtoupper($m[2])];
    return (int)$m[1] * (1024 ** $power);
}
function sps_media_total_limit() {
    $dir=sps_module_data('file_manager');
    $policy=sps_storage_json_read(is_file($dir.'/config.json')?$dir.'/config.json':$dir.'/defaults.json',['max_file_bytes'=>268435456]);
    $limit=$policy['max_file_bytes'] ?? null;
    if (!is_int($limit) || $limit<1) throw new RuntimeException('Некорректный предел размера файла.');
    return $limit;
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
        http_response_code(413); exit('Размер запроса превышает предел сервера.');
    }
}
function sps_media_type_matches($ext,$tmp) {
    $types = ['pdf'=>'application/pdf','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','gif'=>'image/gif',
        'png'=>'image/png','webp'=>'image/webp','txt'=>'text/plain','zip'=>'application/zip'];
    return isset($types[$ext]) && (new finfo(FILEINFO_MIME_TYPE))->file($tmp)===$types[$ext];
}
function sps_media_upload_directory($dir) {
    $root=sps_media_root();
    return is_string($dir) && realpath($dir)===$dir && is_dir($dir) && sps_media_listable(substr($dir,strlen($root))) &&
        ($dir===$root || str_starts_with($dir,$root.'/'));
}
function sps_media_upload_name($name) {
    return is_string($name) && strlen($name)<=255
        && preg_match('/^[\pL\pN _()-]+\.(?:pdf|jpe?g|png|webp|gif|zip|txt)$/iuD',$name);
}
function sps_media_publish($dest,$name,$tmp,$httpUpload) {
    $stage=tempnam($dest,'.upload-');
    if (!$stage) return false;
    try {
        if (dirname($stage)!==$dest) return false;
        $copied=$httpUpload?move_uploaded_file($tmp,$stage):copy($tmp,$stage);
        if (!$copied || !chmod($stage,0644) || !@link($stage,$dest.'/'.$name)) return false;
        // The upload receipt is independent of optional cache generation.
        sps_image_prepare_uploaded($dest,$name);
        return true;
    } finally {if (is_file($stage)) unlink($stage);}
}
function sps_store_upload($directory,$name,$tmp) {
    $dest=realpath($directory);
    [$limit]=sps_media_limits();
    if (!sps_media_upload_directory($dest) || !sps_media_upload_name($name) || !is_string($tmp) || !is_uploaded_file($tmp)
        || ($limit && filesize($tmp)>$limit) || !sps_media_type_matches(strtolower(pathinfo($name,PATHINFO_EXTENSION)),$tmp)) return false;
    return sps_media_publish($dest,$name,$tmp,true);
}
