<?php
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/core/files.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($status!=='admin' || $_SERVER['REQUEST_METHOD']!=='POST' || !sps_same_origin()) {
    http_response_code(403);echo '{"error":"Upload forbidden."}';return;
}
sps_media_check_request_size();
sps_admin_post();
session_write_close();
try {
    cms_file_require_upload('admin');
    if (isset($_POST['resume'])) {
        $data=sps_resume_receive($_POST,$_FILES['chunk'] ?? []);
        $code=200;
    } elseif (isset($_POST['scope'])) {
        $result=cms_file_store_context('admin',$_POST,$_FILES['file'] ?? []);
        $data=$result['data'];$code=$result['status'];
    } else throw new InvalidArgumentException('Unknown upload operation.');
    http_response_code($code);
    echo json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch(Throwable $e) {
    $known=$e instanceof DomainException || $e instanceof InvalidArgumentException || $e instanceof LengthException;
    http_response_code($e instanceof CmsUploadForbidden?403:($e instanceof DomainException?409:($e instanceof LengthException?413:($known?422:500))));
    echo json_encode(['error'=>$known?$e->getMessage():'Загрузка временно недоступна.'],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
}
