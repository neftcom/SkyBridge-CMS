<?php
require __DIR__.'/../system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
if (!in_array($_SERVER['REQUEST_METHOD'] ?? '',['GET','HEAD'],true)) {http_response_code(405);exit;}
if (!sps_admin_transport_allowed(HTTPS,$_SERVER)) {http_response_code(403);exit;}
$path=$_GET['path'] ?? null;
if (!is_string($path) || !str_starts_with($path,'/files/')) {http_response_code(404);exit;}
session_write_close();
require_once DR.'/system/storage/media-http.php';
sps_serve_media(DR,$path,true);
