<?php
require dirname(__DIR__).'/system/global.dat';
if ($status !== 'admin') { http_response_code(403); exit; }
$field = $_GET['id'] ?? $_POST['id'] ?? '';
$target = $_GET['pick'] ?? 'field';
if (!in_array($target,['image','file','field'],true) ||
    ($target === 'field' && (!is_string($field) || !preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D',$field)))) {
    http_response_code(400); exit;
}
require DR.'/modules/file_manager/picker.php';
