<?php
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/core/files.php';
// Workspace bytes use the common upload entrypoint, but not the media
// extension allowlist, public library, or an administrative actor.
if (($_POST['scope']??null)==='workspace') {
    require_once DR.'/system/core/workspace-http.php';
    try {
        if ($status==='admin') throw new DomainException('Account session required.');
        $result=cms_workspace_http_upload($_POST,$_FILES['file']??[],CmsCoreApiContext::session(cms_db(),cms_current_origin()));
        header('Location: '.cms_local_path('/account.php?'.http_build_query(['tab'=>'files','space'=>$result['workspace_id'],'parent'=>$result['parent_id'],'saved'=>1])),true,303);exit;
    } catch(Throwable $e) {
        header('Content-Type: text/plain; charset=utf-8');header('Cache-Control: no-store');
        http_response_code($e instanceof LengthException?413:($e instanceof DomainException?403:($e instanceof InvalidArgumentException?422:503)));
        echo cms_t($e instanceof DomainException?'access_denied':'block_error');exit;
    }
}
// Personal uploads use the same core endpoint, but a separate identity and
// private storage contract. Never route a visitor into public library code.
if (($_POST['scope']??null)==='personal') {
    require_once DR.'/system/core/personal-files.php';
    try {
        cms_personal_upload($_FILES['file']??[]);
        header('Location: '.cms_local_path('/account.php?tab=files'),true,303);exit;
    } catch(Throwable $e) {
        http_response_code($e instanceof DomainException?403:($e instanceof LengthException?413:($e instanceof InvalidArgumentException?422:503)));
        header('Content-Type: text/plain; charset=utf-8');header('Cache-Control: no-store');
        echo cms_t($e instanceof DomainException?'access_denied':'block_error');exit;
    }
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($status!=='admin' || $_SERVER['REQUEST_METHOD']!=='POST' || !sps_same_origin()) {
    http_response_code(403);echo json_encode(['error'=>cms_t('access_denied')],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);return;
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
    } else throw new InvalidArgumentException(cms_mt('file_manager','unknown_upload'));
    http_response_code($code);
    echo json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch(Throwable $e) {
    $known=$e instanceof DomainException || $e instanceof InvalidArgumentException || $e instanceof LengthException;
    http_response_code($e instanceof CmsUploadForbidden?403:($e instanceof DomainException?409:($e instanceof LengthException?413:($known?422:500))));
    echo json_encode(['error'=>$known?$e->getMessage():cms_t('unavailable')],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
}
