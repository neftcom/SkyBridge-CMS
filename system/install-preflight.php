<?php
// The normal bootstrap opens the site database. A clean host must be able to
// explain missing PDO or SQLite support before reaching that bootstrap.
function sps_install_preflight(string $site): void {
    $parts=['data','private','core','site.sqlite3'];
    $path=$site;
    foreach ($parts as $part) {
        $path.='/'.$part;
        if (is_link($path)) return;
    }
    if (file_exists($path)) return;
    if (PHP_VERSION_ID<80400) {
        header('Cache-Control: no-store');
        header('Content-Type: text/plain; charset=utf-8');
        http_response_code(503);exit('SkyBridge CMS · PHP 8.4+');
    }
    require_once __DIR__.'/runtime-check.php';
    require_once __DIR__.'/install-database.php';
    if(cms_database_site_receipt()!==null) return;
    $options=sps_install_database_options();
    $database=!isset($options['sqlite'])&&isset($options['postgresql'])?sps_install_pg_requirement():null;
    $caps=sps_runtime_capabilities($database===null);$report=sps_runtime_report($caps,database:$database);
    $directories=[];
    foreach (['data/config','data/private','data/private/core','data/temp'] as $name) {
        $dir=$site.'/'.$name;
        while (!file_exists($dir)&&!is_link($dir)) $dir=dirname($dir);
        if (is_link($dir)||!is_dir($dir)||!is_readable($dir)||!is_writable($dir)||!is_executable($dir)) $directories[]=$name;
    }
    if ($report['ready']&&!$directories) return;
    $requirements=[
        'extensions'=>['PHP',implode(', ',array_diff(sps_runtime_required_extensions($database['driver']??'pdo_sqlite'),$caps['extensions']))],
        'sqlite'=>['PDO_SQLITE',($caps['sqlite_version']??'—').' → SQLite ≥ '.CMS_SQLITE_TARGET],
        'sessions'=>['PHP session','session.save_handler=files · session.use_cookies=1 · session.use_only_cookies=1 · session.use_trans_sid=0 · session.auto_start=0'],
    ];
    $lang=$_COOKIE['cms_lang']??'ru';
    require_once __DIR__.'/core/dictionary.php';
    $lang=is_string($lang)&&in_array($lang,CMS_LOCALE_IDS,true)?$lang:'ru';
    $escape=static fn($value)=>htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    // Keep diagnostics readable even when the packed dictionaries cannot open.
    try {
        $heading=cms_core_text('setup_runtime',$lang);
        $retry=cms_core_text('mt_refresh',$lang);
        $permission=cms_core_text('setup_data_writable',$lang);
    } catch (Throwable $failure) {
        $heading='SkyBridge CMS · System requirements';$retry='Reload';$permission='PHP needs write access';
    }
    header('Cache-Control: no-store');
    header('Content-Type: text/html; charset=utf-8');
    http_response_code(503);
    require $site.'/templates/admin/install-preflight.php';
    exit;
}
