<?php
require_once __DIR__.'/core/locale.php';
require_once __DIR__.'/storage/paths.php';
function sps_media_denied() { http_response_code(403); exit(cms_t('request_rejected')); }
function sps_media_listable($relative) {
    return !preg_match('~/(?:\.|[^/]*[\x00-\x1f\x7f<>"\x27&\\\\?#%])~',$relative);
}
