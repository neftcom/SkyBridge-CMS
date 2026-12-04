<?php
require_once __DIR__.'/record-io.php';
// All persistent and transient data belongs to the root-level data directory.
function sps_data_root(?string $site=null): string {
    $site=$site ?? (defined('DR')?DR:dirname(__DIR__,2));
    $root=rtrim($site,'/').'/data';
    if (is_link($root) || (file_exists($root) && realpath($root)!==$root))
        throw new RuntimeException('Недоступный каталог данных.');
    return $root;
}
function sps_data_path(string $relative='',?string $site=null): string {
    if ($relative!=='' && preg_match('~(^|/)(?:\.{1,2})(?:/|$)|^/|//|[\x00-\x1f\\\\]~D',$relative))
        throw new InvalidArgumentException('Недопустимый путь данных.');
    $root=sps_data_root($site);
    $path=$root;
    foreach (explode('/',$relative) as $part) {
        if ($part==='') continue;
        $path.='/'.$part;
        if (is_link($path)) throw new RuntimeException('Символическая ссылка в хранилище запрещена.');
    }
    return $path;
}
function sps_module_data(string $id): string {
    if (!preg_match('/^[a-z0-9][a-z0-9._-]*$/D',$id) || str_contains($id,'..'))
        throw new InvalidArgumentException('Недопустимый идентификатор модуля.');
    return sps_data_path('modules/'.$id);
}
function sps_media_root(): string {return sps_data_path('media');}
function sps_storage_json_read(string $path, array $default=[],?PDO $snapshot=null): array {
    $bytes=sps_record_read_bytes($path,true,$snapshot);
    if ($bytes===null) return $default;
    $value=json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
    if (!is_array($value)) throw new RuntimeException('Некорректный формат данных JSON.');
    return $value;
}
function sps_storage_json_write(string $path,array $value): void {
    require_once dirname(__DIR__).'/storage-atomic.php';
    sps_storage_atomic($path,json_encode($value,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
}
function sps_storage_assert_layout(): void {
    $root=sps_data_root();
    $layout=sps_storage_json_read($root.'/layout.json');
    if (($layout['schema'] ?? '')!=='sps.storage' || ($layout['version'] ?? 0)!==2)
        throw new RuntimeException('Неизвестная структура хранилища. Разверните чистый комплект в отдельном корне.');
}
