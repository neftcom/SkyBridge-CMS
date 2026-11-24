<?php
require dirname(__DIR__,2).'/system/global.dat';
Module::guardHttp(__FILE__,$status);
require_once __DIR__.'/catalog.php';
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','HEAD'],true)) { header('Allow: GET, HEAD'); http_response_code(405); exit; }
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if ($path==='/sitemap.xml') {
    $content=sps_sitemap_xml(); $type='application/xml';
} elseif (preg_match('~^/(news|jobs|scientific|events)-(rss\.xml|feed\.json)$~D',$path,$m)) {
    $json=$m[2]==='feed.json'; $content=sps_feed($m[1],$json?'json':'rss');
    $type=$json?'application/feed+json':'application/rss+xml';
} else { http_response_code(404); exit; }
if ($content===null) { http_response_code(404); exit; }
header('Content-Type: '.$type.'; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD']!=='HEAD') echo $content;
