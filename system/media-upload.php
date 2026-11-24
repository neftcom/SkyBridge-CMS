<?php
function sps_store_upload($directory, $name, $tmp) {
    $root = realpath(DR.'/files');
    $dest = realpath($directory);
    if (!$root || !$dest || ($dest !== $root && !str_starts_with($dest, $root.DIRECTORY_SEPARATOR))
        || !is_string($name) || !preg_match('/^[\pL\pN _()-][\pL\pN _()-]*\.[a-z0-9]+$/iuD', $name)
        || !is_uploaded_file($tmp)) return false;
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $types = ['pdf'=>'application/pdf','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','gif'=>'image/gif',
        'png'=>'image/png','webp'=>'image/webp','txt'=>'text/plain','zip'=>'application/zip'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!isset($types[$ext]) || $types[$ext] !== $mime) return false;
    // Publish only a complete file, and never overwrite an existing name.
    $stage = tempnam($dest, '.upload-');
    if (!$stage) return false;
    try {
        return move_uploaded_file($tmp, $stage) && chmod($stage, 0644) && link($stage, $dest.'/'.$name);
    } finally {
        if (is_file($stage)) unlink($stage);
    }
}
