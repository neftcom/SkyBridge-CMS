<?php
require dirname(__DIR__,2).'/system/global.dat';
Module::guardHttp(__FILE__,$status);
require_once __DIR__.'/catalog.php';
require_once dirname(__DIR__,2).'/system/page-routes.php';
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
try {
    // The normal page route takes the same read lock. A page rename or
    // visibility change must not be observed halfway through its batch.
    $locks=sps_public_content_read_locks();
    try {
        if ($path==='/sitemap.xml') {
            $content=sps_sitemap_xml(); $type='application/xml';
        } elseif (preg_match('~^/(news|jobs|scientific|events)-(rss\.xml|feed\.json)$~D',$path,$m)) {
            $json=$m[2]==='feed.json'; $content=sps_feed($m[1],$json?'json':'rss');
            $type=$json?'application/feed+json':'application/rss+xml';
        } else { http_response_code(404); return; }
    } finally {foreach (array_reverse($locks) as $lock) fclose($lock);}
} catch (Throwable $error) {
    error_log('SPS: public feed or sitemap unavailable');
    http_response_code(503);
    header('Cache-Control: no-store');
    header('Content-Type: text/plain; charset=UTF-8');
    if ($_SERVER['REQUEST_METHOD']!=='HEAD') echo 'Материалы временно недоступны.';
    return;
}
if ($content===null) { http_response_code(404); header('Cache-Control: no-store'); return; }
if ($status!=='admin' && !isset($_COOKIE['sps_user']) && !isset($_COOKIE['sps_admin'])) header('Cache-Control: no-cache');
header('Content-Type: '.$type.'; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD']!=='HEAD') echo $content;
