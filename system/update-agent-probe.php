<?php
// Direct FastCGI probe; the web server denies /system/ and all HTTP probes.
if (PHP_SAPI!=='fpm-fcgi'||($_SERVER['SKYBRIDGE_UPDATE_PROBE']??null)!=='1'||($_SERVER['REMOTE_ADDR']??null)!=='127.0.0.1') {http_response_code(404);exit;}
$site=dirname(__DIR__);
if (!is_file($site.'/.cms-update-fence')||realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__) {http_response_code(404);exit;}
define('DR',$site);define('SPS_UPDATE_AGENT_PROBE',true);putenv('SKYBRIDGE_MAINTENANCE_DIR=');
header('Content-Type: application/json');header('Cache-Control: no-store');
try {
    require_once __DIR__.'/core/db-update.php';
    require_once __DIR__.'/core/release-identity.php';
    $release=cms_release_identity($site);
    sps_storage_assert_layout();$plan=cms_db_update_preflight();
    if ($plan['changed']||$plan['from']!==$plan['target']) throw new RuntimeException('Incomplete update');
    echo json_encode(['ready'=>true,'build'=>$release['build'],'schema'=>$plan['target'],'php'=>PHP_VERSION,'sqlite'=>cms_sqlite_version()],JSON_THROW_ON_ERROR);
} catch(Throwable $e) {error_log('CMS updater FPM probe failed: '.get_class($e));http_response_code(503);echo '{"ready":false}';}
