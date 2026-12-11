<?php
// Read-only capabilities of the current PHP SAPI. Never expose phpinfo(), paths,
// environment variables, stored settings or credentials to the public.
// This list is the minimum for the unpacked core, not the complete release gate.
function sps_runtime_required_extensions(string $driver='pdo_sqlite'): array {
    return ['ctype','fileinfo','filter','hash','iconv','json','pdo',$driver,'session','zlib'];
}
// All shipped functionality remains part of full/release acceptance. Feature
// availability never changes stored configuration, ACLs or module activation.
function sps_runtime_features(): array {
    return [
        'editor'=>['extensions'=>['dom','libxml'],'flags'=>[],'label'=>'Проверка HTML / XML'],
        'archives'=>['extensions'=>['zip'],'flags'=>[],'label'=>'ZIP: архивы, копии, пакеты'],
        'webp'=>['extensions'=>['gd','exif'],'flags'=>['webp'],'label'=>'GD / WebP / EXIF: варианты изображений'],
        'transport'=>['extensions'=>['curl'],'flags'=>['curl_https'],'label'=>'HTTPS: внешние API и обновления'],
        'unicode'=>['extensions'=>['mbstring','intl'],'flags'=>[],'label'=>'Unicode: расширенная обработка строк'],
        'migration-recovery'=>['extensions'=>['sqlite3'],'flags'=>['sqlite3_backup'],'label'=>'SQLite3: восстановление при миграции'],
    ];
}
function sps_runtime_feature_extensions(array $ids): array {
    $features=sps_runtime_features();$extensions=[];
    foreach($ids as $id) {
        if (!isset($features[$id])) throw new InvalidArgumentException('Unknown runtime feature.');
        $extensions=[...$extensions,...$features[$id]['extensions']];
    }
    return array_values(array_unique($extensions));
}
function sps_runtime_feature_capabilities(): array {
    $gd=function_exists('gd_info')?gd_info():[];
    $curl=function_exists('curl_version')?curl_version():[];
    $sqlite3=class_exists('SQLite3',false)&&method_exists('SQLite3','backup');
    return [
        'extensions'=>array_map('strtolower',get_loaded_extensions()),
        'webp'=>!empty($gd['WebP Support']) && function_exists('imagewebp') && function_exists('imagecreatefromwebp'),
        'curl_https'=>in_array('https',$curl['protocols']??[],true),
        'sqlite3_backup'=>$sqlite3,
    ];
}
function sps_runtime_feature_missing(string $id,?array $caps=null): array {
    $feature=sps_runtime_features()[$id]??throw new InvalidArgumentException('Unknown runtime feature.');
    $caps??=sps_runtime_feature_capabilities();
    $missing=array_values(array_diff($feature['extensions'],array_map('strtolower',$caps['extensions'])));
    foreach($feature['flags'] as $flag) if (empty($caps[$flag])) $missing[]=$flag;
    return $missing;
}
function sps_runtime_require_feature(string $id): void {
    $missing=sps_runtime_feature_missing($id);
    if ($missing) throw new RuntimeException('PHP feature unavailable: '.$id.' ('.implode(', ',$missing).').');
}
function sps_runtime_ini_enabled(string $name): bool {
    return filter_var(ini_get($name),FILTER_VALIDATE_BOOLEAN);
}
function sps_runtime_capabilities(bool $probeSqlite=true): array {
    require_once __DIR__.'/core/db.php';
    $sqliteVersion=$probeSqlite?cms_sqlite_version():null;
    $pdf=false;
    foreach (['/usr/bin/pdftotext','/usr/local/bin/pdftotext'] as $path)
        if (is_file($path) && is_executable($path)) {$pdf=true;break;}
    return sps_runtime_feature_capabilities()+[
        'version'=>PHP_VERSION,'version_id'=>PHP_VERSION_ID,'sapi'=>PHP_SAPI,
        'sqlite'=>$sqliteVersion!==null,'sqlite_version'=>$sqliteVersion,
        'proc_open'=>function_exists('proc_open'),'pdftotext'=>$pdf,
        'mail'=>function_exists('mail'),
        'expose_php'=>sps_runtime_ini_enabled('expose_php'),
        'display_errors'=>sps_runtime_ini_enabled('display_errors') || ini_get('display_errors')==='stderr',
        'session_cookies'=>sps_runtime_ini_enabled('session.use_cookies') && sps_runtime_ini_enabled('session.use_only_cookies'),
        'session_trans_sid'=>sps_runtime_ini_enabled('session.use_trans_sid'),
        'session_auto_start'=>sps_runtime_ini_enabled('session.auto_start'),
        'session_files'=>ini_get('session.save_handler')==='files',
    ];
}
function sps_runtime_report(?array $caps=null,bool $release=false,bool $full=false,?array $database=null): array {
    $caps ??= sps_runtime_capabilities(($database['driver']??'pdo_sqlite')==='pdo_sqlite');
    $full=$full||$release;
    $checks=[];
    $add=static function(string $id,string $status,string $label,string $detail,string $scope) use (&$checks): void {
        $checks[]=['id'=>$id,'status'=>$status,'label'=>$label,'detail'=>$detail,'scope'=>$scope];
    };
    $version=(int)$caps['version_id'];
    $versionStatus=$version<80400?'error':($version<80428?($release?'error':'warn'):($version>=80500?'warn':'ok'));
    $add('php',$versionStatus,'Версия PHP',(string)$caps['version'].'; целевая ветка 8.4, рекомендуемая версия не ниже 8.4.28','core');
    $loaded=array_map('strtolower',$caps['extensions']);
    $missing=array_values(array_diff(sps_runtime_required_extensions($database['driver']??'pdo_sqlite'),$loaded));
    $add('extensions',$missing?'error':'ok','Расширения ядра PHP',$missing?'Отсутствуют: '.implode(', ',$missing):'Все необходимые расширения ядра доступны.','core');
    require_once __DIR__.'/core/db.php';
    $sqlite=($caps['sqlite'] ?? false) && is_string($caps['sqlite_version'] ?? null) && cms_sqlite_supported($caps['sqlite_version']);
    $databaseReady=$database['ready']??$sqlite;
    if(($database['driver']??'pdo_sqlite')==='pdo_pgsql') {
        $add('postgresql',$databaseReady?'ok':'error','PostgreSQL '.$database['target'],$database['version'],'core');
    } else $add('sqlite',$sqlite?'ok':'error','SQLite '.CMS_SQLITE_TARGET,($caps['sqlite_version'] ?? 'PDO_SQLITE отсутствует').'; требуется '.CMS_SQLITE_TARGET.' или новее.','core');
    $sessions=$caps['session_cookies'] && !$caps['session_trans_sid'] && !$caps['session_auto_start'] && $caps['session_files'];
    $add('sessions',$sessions?'ok':'error','Сеансы администратора',$sessions?'Файловые сеансы, только cookie, без автоматического старта.':'Нужны session.save_handler=files, session.use_cookies=1, session.use_only_cookies=1, session.use_trans_sid=0, session.auto_start=0.','core');
    $unavailable=[];
    foreach(sps_runtime_features() as $id=>$feature) {
        $absent=sps_runtime_feature_missing($id,$caps);
        if ($absent) $unavailable[]=$id;
        $add($id,$absent?($full?'error':'warn'):'ok',$feature['label'],$absent?'Отсутствуют: '.implode(', ',$absent):'Доступно.','feature');
    }
    $pdf=$caps['proc_open'] && $caps['pdftotext'];
    if (!$pdf) $unavailable[]='pdf';
    $add('pdf',$pdf?'ok':($full?'error':'warn'),'Индексация PDF (CLI)',$pdf?'Инструменты обнаружены в этой среде.':'Для построения индекса нужны CLI proc_open и pdftotext; проверьте отдельно в CLI хостинга.','feature');
    $add('mail',$caps['mail']?'ok':'warn','Почта PHP',$caps['mail']?'Функция mail доступна; доставка не проверялась.':'Проверьте почтовый канал, если он используется.','advisory');
    $add('expose',$caps['expose_php']?'warn':'ok','expose_php',$caps['expose_php']?'Рекомендуется Off в настройках PHP хостинга.':'Off','advisory');
    $add('display',$caps['display_errors']?'warn':'ok','display_errors',$caps['display_errors']?'Вывод ошибок должен быть выключен на рабочем сайте.':'Off','advisory');
    $core=$version>=80400&&!$missing&&$databaseReady&&$sessions;
    $complete=$core&&!$unavailable;
    return ['version'=>$caps['version'],'sapi'=>$caps['sapi'],'profile'=>$release?'release':($full?'full':'core'),
        'core_ready'=>$core,'full_ready'=>$complete,'release_ready'=>$complete&&$version>=80428,
        'ready'=>!in_array('error',array_column($checks,'status'),true),'unavailable_features'=>$unavailable,'checks'=>$checks];
}
