<?php
// The same decoded relative name is used by the HTTP route, HTML parser,
// reference index and usage audit. URL spellings are not separate identities.
function cms_media_relative_valid(string $relative): bool {
    return $relative!=='' && preg_match('//u',$relative)===1
        && !preg_match('~(?:^|/)\.|//|^/|/$|[\x00-\x1f\x7f\\\\:%?#<>"]~D',$relative);
}
function cms_media_url(string $relative): string {
    if (!cms_media_relative_valid($relative)) throw new InvalidArgumentException('Invalid media path.');
    return '/files/'.implode('/',array_map('rawurlencode',explode('/',$relative)));
}
function cms_media_reference_key($path): string {
    if (!is_string($path)||!str_starts_with($path,'/files/')||strpbrk($path,'?#')!==false
        ||preg_match('/%(?![0-9a-f]{2})/i',$path))
        throw new InvalidArgumentException('Invalid library reference.');
    return cms_media_url(rawurldecode(substr($path,7)));
}
function cms_media_owner_key($key): bool {
    return is_string($key)&&$key!==''&&preg_match('//u',$key)===1&&!preg_match('/[\x00-\x1f\x7f]/',$key);
}
