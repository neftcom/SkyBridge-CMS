<?php
// The deployment account creates this private directory outside the site.
function sps_maintenance_dir(?string $site=null): ?string {
    $dir=getenv('SKYBRIDGE_MAINTENANCE_DIR');
    $site??=dirname(__DIR__);
    if ($dir===false) {
        $dir=dirname($site).'/.skybridge-'.basename($site);
        if (!is_file($dir.'/deployment.json')) {
            $dir=$site.'/data/private/folder-deployment';
            if (!is_file($dir.'/deployment.json')) return null;
        }
    }
    if ($dir==='') return null;
    if (realpath($dir)!==$dir||!is_dir($dir)||($dir===$site||($dir!==$site.'/data/private/folder-deployment'&&str_starts_with($dir,$site.'/'))||str_starts_with($site,$dir.'/'))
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
// Only the removable installer can hold the exclusive traffic lock in a web request.
function sps_folder_offline(): bool {
    $lock=$GLOBALS['sps_folder_traffic']??null;
    $site=defined('SPS_FOLDER_LIVE_SITE')?SPS_FOLDER_LIVE_SITE:dirname(__DIR__);
    if (!is_resource($lock)||realpath($_SERVER['SCRIPT_FILENAME']??'')!==$site.'/install/index.php') return false;
    $dir=sps_maintenance_dir($site);
    $entry=$dir?stat($dir.'/traffic.lock'):false;
    $held=fstat($lock);
    return $entry&&$held&&$held['dev']===$entry['dev']&&$held['ino']===$entry['ino']&&flock($lock,LOCK_EX|LOCK_NB);
}
function sps_maintenance_gate(?callable $unavailable=null): void {
    // Persistent, deployment-owner fence; the service guard prevents startup
    // before code and SQLite are consistent. The direct FPM probe is read-only.
    $site=dirname(__DIR__);
    if (file_exists($site.'/.cms-update-fence')||is_link($site.'/.cms-update-fence')) {
        $offline=PHP_SAPI==='cli'&&getenv('SKYBRIDGE_UPDATE_AGENT_OFFLINE')==='1';
        $probe=PHP_SAPI==='fpm-fcgi'&&defined('SPS_UPDATE_AGENT_PROBE')&&SPS_UPDATE_AGENT_PROBE===true
            &&realpath($_SERVER['SCRIPT_FILENAME']??'')===$site.'/system/update-agent-probe.php';
        if (!$offline&&!$probe) {
            if (PHP_SAPI==='cli') throw new RuntimeException('Protected update in progress.');
            http_response_code(503);header('Cache-Control: no-store');header('Retry-After: 5');
            if($unavailable!==null) {$unavailable();exit;}
            header('Content-Type: text/plain; charset=UTF-8');exit('Site maintenance in progress.');
        }
    }
    if (sps_folder_offline()) return;
    static $traffic=null;
    if ($traffic!==null) return;
    $dir=sps_maintenance_dir();
    if ($dir===null) return;
    $path=$dir.'/traffic.lock';
    $traffic=realpath($path)===$path?fopen($path,'rb'):false;
    $install=PHP_SAPI!=='cli'&&realpath($_SERVER['SCRIPT_FILENAME']??'')===dirname(__DIR__).'/install/index.php';
    if ($traffic&&flock($traffic,LOCK_SH|LOCK_NB)
        &&($install||!in_array(sps_maintenance_read($dir,'update')['phase']??'', ['switching','trial','reverting','accepting'],true))) return;
    if (PHP_SAPI==='cli') throw new RuntimeException('Site maintenance in progress.');
    http_response_code(503);header('Retry-After: 5');header('Cache-Control: no-store');
    if($unavailable!==null) {$unavailable();exit;}
    $panel=realpath($_SERVER['SCRIPT_FILENAME']??'')===dirname(__DIR__).'/vid/update.php';
    if ($panel&&in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true)) {
        $job=sps_maintenance_read($dir,'folder-job');$secret=$_COOKIE['__Host-cms_folder_job']??null;
        if (is_string($secret)&&isset($job['secret'])&&hash_equals($job['secret'],hash('sha256',$secret))) {
            require_once __DIR__.'/core/dictionary.php';
            $lang=$_COOKIE['cms_lang']??'ru';$lang=cms_locale_code($lang)?$lang:'ru';
            $label=htmlspecialchars(cms_core_text('mt_update',$lang),ENT_QUOTES,'UTF-8');
            $back=htmlspecialchars(cms_core_text('overview',$lang),ENT_QUOTES,'UTF-8');
            header('X-Frame-Options: SAMEORIGIN');header('Content-Type: text/html; charset=utf-8');http_response_code(200);
            require dirname(__DIR__).'/templates/admin/maintenance-wait.php';
            exit;
        }
    }
    require_once __DIR__.'/core/dictionary.php';
    $locale=$_COOKIE['cms_lang']??'ru';
    $message=cms_core_text('mt_wait',cms_locale_code($locale)?$locale:'ru');
    header('Content-Type: text/html; charset=utf-8');
    require dirname(__DIR__).'/templates/admin/maintenance-wait.php';exit;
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
        $now=time();
        if ($action==='accept'&&$now>=($record['deadline']??0)) return false;
        $dest=$dir.'/'.$channel.'-request.json';
        if (is_file($dest)) return false;
        $temp=tempnam($dir,'.request-');
        try {
            if (!$temp||dirname($temp)!==$dir||file_put_contents($temp,json_encode(['action'=>$action,'ticket'=>$ticket,'submitted_at'=>$now],JSON_THROW_ON_ERROR))===false)
                throw new RuntimeException('Cannot write request.');
            return rename($temp,$dest);
        } finally {if ($temp&&is_file($temp)) unlink($temp);}
    } finally {fclose($lock);}
}
