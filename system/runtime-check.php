<?php
// Read-only capabilities of the current PHP SAPI. Never expose phpinfo(), paths,
// environment variables, stored settings or credentials to the public.
function sps_runtime_required_extensions(): array {
    return ['ctype','curl','dom','exif','fileinfo','filter','gd','hash','iconv','json',
        'libxml','mbstring','openssl','pdo','pdo_sqlite','session','simplexml','zip','zlib'];
}
function sps_runtime_ini_enabled(string $name): bool {
    return filter_var(ini_get($name),FILTER_VALIDATE_BOOLEAN);
}
function sps_runtime_capabilities(): array {
    require_once __DIR__.'/core/db.php';
    $sqliteVersion=cms_sqlite_version();
    $gd=function_exists('gd_info')?gd_info():[];
    $pdf=false;
    foreach (['/usr/bin/pdftotext','/usr/local/bin/pdftotext'] as $path)
        if (is_file($path) && is_executable($path)) {$pdf=true;break;}
    return [
        'version'=>PHP_VERSION,'version_id'=>PHP_VERSION_ID,'sapi'=>PHP_SAPI,
        'extensions'=>array_map('strtolower',get_loaded_extensions()),
        'sqlite'=>$sqliteVersion!==null,'sqlite_version'=>$sqliteVersion,
        'webp'=>!empty($gd['WebP Support']) && function_exists('imagewebp') && function_exists('imagecreatefromwebp'),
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
function sps_runtime_report(?array $caps=null,bool $release=false): array {
    $caps ??= sps_runtime_capabilities();
    $checks=[];
    $add=static function(string $id,string $status,string $label,string $detail='') use (&$checks): void {
        $checks[]=['id'=>$id,'status'=>$status,'label'=>$label,'detail'=>$detail];
    };
    $version=(int)$caps['version_id'];
    $versionStatus=$version<80400?'error':($version<80428?($release?'error':'warn'):($version>=80500?'warn':'ok'));
    $add('php',$versionStatus,'Версия PHP',(string)$caps['version'].'; целевая ветка 8.4, рекомендуемая версия не ниже 8.4.28');
    $loaded=array_map('strtolower',$caps['extensions']);
    $missing=array_values(array_diff(sps_runtime_required_extensions(),$loaded));
    $add('extensions',$missing?'error':'ok','Расширения PHP',$missing?'Отсутствуют: '.implode(', ',$missing):'Все необходимые расширения доступны.');
    require_once __DIR__.'/core/db.php';
    $sqlite=($caps['sqlite'] ?? false) && is_string($caps['sqlite_version'] ?? null) && cms_sqlite_supported($caps['sqlite_version']);
    $add('sqlite',$sqlite?'ok':'error','SQLite '.CMS_SQLITE_TARGET,($caps['sqlite_version'] ?? 'PDO_SQLITE отсутствует').'; требуется '.CMS_SQLITE_TARGET.' или новее.');
    $add('webp',$caps['webp']?'ok':'error','GD / WebP',$caps['webp']?'Чтение и запись WebP доступны.':'Включите GD с поддержкой WebP.');
    $sessions=$caps['session_cookies'] && !$caps['session_trans_sid'] && !$caps['session_auto_start'] && $caps['session_files'];
    $add('sessions',$sessions?'ok':'error','Сеансы администратора',$sessions?'Файловые сеансы, только cookie, без автоматического старта.':'Нужны session.save_handler=files, session.use_cookies=1, session.use_only_cookies=1, session.use_trans_sid=0, session.auto_start=0.');
    $pdf=$caps['proc_open'] && $caps['pdftotext'];
    $add('pdf',$pdf?'ok':($release?'error':'warn'),'Индексация PDF (CLI)',$pdf?'Инструменты обнаружены в этой среде.':'Для построения индекса нужны CLI proc_open и pdftotext; проверьте отдельно в CLI хостинга.');
    $add('mail',$caps['mail']?'ok':'warn','Почта PHP',$caps['mail']?'Функция mail доступна; доставка не проверялась.':'Проверьте почтовый канал, если он используется.');
    $add('expose',$caps['expose_php']?'warn':'ok','expose_php',$caps['expose_php']?'Рекомендуется Off в настройках PHP хостинга.':'Off');
    $add('display',$caps['display_errors']?'warn':'ok','display_errors',$caps['display_errors']?'Вывод ошибок должен быть выключен на рабочем сайте.':'Off');
    return ['version'=>$caps['version'],'sapi'=>$caps['sapi'],
        'ready'=>!in_array('error',array_column($checks,'status'),true),'checks'=>$checks];
}
