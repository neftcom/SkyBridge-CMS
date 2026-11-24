<?php
require dirname(__DIR__,2).'/system/global.dat';
Module::guardHttp(__FILE__,$status);
if ($status !== 'admin') { http_response_code(404); exit; }
$target = 'browse';
require __DIR__.'/picker.php';
