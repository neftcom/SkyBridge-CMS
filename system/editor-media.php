<?php
require_once __DIR__.'/media-upload.php';
function sps_editor_media_scope($scope): bool {
    return is_string($scope) && in_array($scope,['page','jobs','scientific','events'],true);
}
function sps_editor_media_name(string $digest,string $ext): string {
    if (!preg_match('/^[a-f0-9]{64}$/D',$digest) || !in_array($ext,['jpg','png','webp','gif','pdf','txt','zip'],true))
        throw new InvalidArgumentException('Некорректные параметры файла.');
    return 'asset_'.$digest.'.'.$ext;
}
// Derive the extension from inspected bytes. Never use a supplied name as a path.
function sps_editor_media_type(string $path,string $kind): ?array {
    if (!in_array($kind,['image','file'],true) || !is_file($path) || is_link($path)) return null;
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
    $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif',
        'application/pdf'=>'pdf','text/plain'=>'txt','application/zip'=>'zip'];
    if (!isset($types[$mime])) return null;
    $image=str_starts_with($mime,'image/');
    if ($kind==='image' && !$image) return null;
    if ($image) {
        $info=@getimagesize($path);
        if (!$info || $info['mime']!==$mime || min($info[0],$info[1])<1) return null;
    }
    return ['mime'=>$mime,'ext'=>$types[$mime]];
}
function sps_editor_media_directory(string $scope): string {
    if (!sps_editor_media_scope($scope)) throw new InvalidArgumentException('Неизвестный раздел редактора.');
    $root=sps_media_root();
    if (!is_dir($root) || realpath($root)!==$root) throw new RuntimeException('Недоступно хранилище файлов.');
    foreach (['editor','editor/'.$scope] as $part) {
        $path=sps_data_path('media/'.$part);
        if (!is_dir($path) && !@mkdir($path,0755) && !is_dir($path)) throw new RuntimeException('Не удалось создать каталог.');
        if (realpath($path)!==$path || !sps_media_upload_directory($path)) throw new RuntimeException('Недоступен каталог редактора.');
    }
    return $path;
}
// Deduplication only inside an editor scope. The original is never overwritten.
function sps_editor_media_existing(string $path,string $digest): bool {
    if (is_link($path)) throw new RuntimeException('Недопустимая ссылка в хранилище.');
    if (!file_exists($path)) return false;
    if (!is_file($path) || !hash_equals($digest,(string)hash_file('sha256',$path)))
        throw new RuntimeException('Конфликт содержимого файла.');
    return true;
}
