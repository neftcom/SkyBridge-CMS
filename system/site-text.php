<?php
require_once __DIR__.'/core/module-store.php';
require_once __DIR__.'/storage/paths.php';
require_once __DIR__.'/storage-atomic.php';
// Keys are public routes. Storage names are deployment-owned constants.
function sps_site_text_files() {
    return ['/robots.txt'=>'robots.txt','/ads.txt'=>'ads.txt','/.well-known/security.txt'=>'security.txt'];
}
function sps_site_text_read($root,$route) {
    $name=sps_site_text_files()[$route];
    $dir=sps_data_path('config/site-files',$root);
    $path=$dir.'/'.$name;
    if (is_link($dir) || is_link($path)) throw new RuntimeException('Недоступен каталог служебных файлов.');
    if (!cms_record_is_file($path)) return null;
    if (realpath($path)!==$path || ($value=cms_record_contents($path))===false) throw new RuntimeException('Не удалось прочитать файл.');
    return $value;
}
function sps_site_text_revision($value) {
    return hash('sha256',$value===null?'absent':"file\0".$value);
}
function sps_site_text_save($root,$route,$value,$revision) {
    if (!isset(sps_site_text_files()[$route]) || !is_string($value) || strlen($value)>512000
        || !preg_match('//u',$value) || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$value))
        throw new InvalidArgumentException('Требуется текст UTF-8 размером до 500 КиБ.');
    $dir=sps_data_path('config/site-files',$root);
    if ((!is_dir($dir) && !@mkdir($dir,0750) && !is_dir($dir)) || realpath($dir)!==$dir)
        throw new RuntimeException('Каталог служебных файлов недоступен.');
    $lock=sps_storage_lock($dir.'/edit.lock',true);
    try {
        if (!is_string($revision) || !hash_equals(sps_site_text_revision(sps_site_text_read($root,$route)),$revision))
            throw new DomainException('Файл уже изменен. Откройте его заново перед сохранением.');
        require_once __DIR__.'/storage-atomic.php';
        sps_storage_atomic($dir.'/'.sps_site_text_files()[$route],str_replace(["\r\n","\r"],"\n",$value));
    } finally {fclose($lock);}
}
function sps_site_text_serve($root,$route) {
    header('Content-Type: text/plain; charset=utf-8');header('X-Content-Type-Options: nosniff');
    if (!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);return;}
    $value=sps_site_text_read($root,$route);
    if ($value===null) {http_response_code(404);return;}
    header('Cache-Control: no-cache');
    if ($_SERVER['REQUEST_METHOD']==='GET') echo $value;
}
