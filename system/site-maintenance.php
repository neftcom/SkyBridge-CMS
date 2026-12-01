<?php
// The deployment account creates this private directory outside the site.
function sps_maintenance_dir(): ?string {
    $dir=getenv('SKYBRIDGE_MAINTENANCE_DIR');
    $site=dirname(__DIR__);
    if ($dir===false) {
        $dir=dirname($site).'/.skybridge-'.basename($site);
        if (!is_file($dir.'/deployment.json')) return null;
    }
    if ($dir==='') return null;
    if (realpath($dir)!==$dir||!is_dir($dir)||($dir===$site||str_starts_with($dir,$site.'/')||str_starts_with($site,$dir.'/'))
        ||(fileperms($dir)&0077)!==0) throw new RuntimeException('Invalid maintenance directory.');
    if ((sps_maintenance_read($dir,'deployment')['site']??null)!==$site) throw new RuntimeException('Maintenance directory belongs to another site.');
    return $dir;
}
function sps_maintenance_read(string $dir,string $name): array {
    $path=$dir.'/'.$name.'.json';
    if (!file_exists($path)) return [];
    if (!is_file($path)||realpath($path)!==$path) throw new RuntimeException('Invalid maintenance record.');
    return json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
}
function sps_maintenance_gate(): void {
    static $traffic=null;
    if ($traffic!==null) return;
    $dir=sps_maintenance_dir();
    if ($dir===null) return;
    $path=$dir.'/traffic.lock';
    $traffic=realpath($path)===$path?fopen($path,'rb'):false;
    $install=PHP_SAPI!=='cli'&&($_SERVER['SCRIPT_FILENAME']??'')===dirname(__DIR__).'/install/index.php';
    if ($traffic&&flock($traffic,LOCK_SH|LOCK_NB)
        &&($install||!in_array(sps_maintenance_read($dir,'update')['phase']??'', ['switching','trial','reverting','accepting'],true))) return;
    if (PHP_SAPI==='cli') throw new RuntimeException('Site maintenance in progress.');
    http_response_code(503);header('Retry-After: 5');header('Cache-Control: no-store');
    exit('Site maintenance / Обновление сайта');
}
function sps_maintenance_request(string $dir,string $channel,string $action,string $ticket): bool {
    $path=$dir.'/control.lock';
    $lock=realpath($path)===$path?fopen($path,'rb'):false;
    if (!$lock) return false;
    try {
        if (!flock($lock,LOCK_EX|LOCK_NB)) return false;
        $record=sps_maintenance_read($dir,$channel);
        $phase=$record['phase']??'';
        $allowed=$channel==='tls'?['ready'=>['certificate']]:['ready'=>['apply'],'trial'=>['accept','rollback']];
        if (!in_array($action,$allowed[$phase]??[],true)||$ticket===''||!hash_equals($record['ticket']??'',$ticket)) return false;
        $dest=$dir.'/'.$channel.'-request.json';
        if (is_file($dest)) return false;
        $temp=tempnam($dir,'.request-');
        try {
            if (!$temp||dirname($temp)!==$dir||file_put_contents($temp,json_encode(['action'=>$action,'ticket'=>$ticket],JSON_THROW_ON_ERROR))===false)
                throw new RuntimeException('Cannot write request.');
            return rename($temp,$dest);
        } finally {if ($temp&&is_file($temp)) unlink($temp);}
    } finally {fclose($lock);}
}
