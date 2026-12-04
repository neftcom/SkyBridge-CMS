<?php
require_once dirname(__DIR__).'/storage/file-identity.php';
// The same decoded relative name is used by the HTTP route, HTML parser,
// reference index and usage audit. URL spellings are not separate identities.
function cms_media_relative_valid(string $relative): bool {
    return cms_file_relative_valid($relative,'media-public');
}
function cms_media_url(string $relative): string {
    return cms_file_url_path('/files/',$relative,'media-public');
}
function cms_media_reference_key($path): string {
    return cms_media_url(cms_file_url_relative($path,'/files/','media-public'));
}
function cms_media_owner_key($key): bool {
    return is_string($key)&&$key!==''&&preg_match('//u',$key)===1&&!preg_match('/[\x00-\x1f\x7f]/',$key);
}
