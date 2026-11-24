<?php
function sps_media_ini_bytes($name) {
    $raw = trim((string)ini_get($name));
    if (!preg_match('/^(\d+)\s*([KMG]?)$/iD', $raw, $m)) return 0;
    $power = [''=>0, 'K'=>1, 'M'=>2, 'G'=>3][strtoupper($m[2])];
    return (int)$m[1] * (1024 ** $power);
}
function sps_media_limits() {
    $site = (int)(Module::info('file_manager')['file_size'] ?? 0) * 1000000;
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
function sps_store_upload($directory, $name, $tmp) {
    $root = realpath(DR.'/files');
    $dest = realpath($directory);
    if (!$root || !$dest || ($dest !== $root && !str_starts_with($dest, $root.DIRECTORY_SEPARATOR))
        || !is_string($name) || !preg_match('/^[\pL\pN _()-][\pL\pN _()-]*\.[a-z0-9]+$/iuD', $name)
        || !is_uploaded_file($tmp)) return false;
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!sps_media_type_matches($ext,$tmp)) return false;
    // Publish only a complete file, and never overwrite an existing name.
    $stage = tempnam($dest, '.upload-');
    if (!$stage) return false;
    try {
        return move_uploaded_file($tmp, $stage) && chmod($stage, 0644) && link($stage, $dest.'/'.$name);
    } finally {
        if (is_file($stage)) unlink($stage);
    }
}
