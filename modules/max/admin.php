<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

if (($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once __DIR__.'/client.php';
require dirname(__DIR__).'/telegram/admin.php';
