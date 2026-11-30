<?php
require_once __DIR__.'/core/locale.php';
require_once __DIR__.'/storage/paths.php';
function sps_media_denied() { http_response_code(403); exit(cms_t('request_rejected')); }
function sps_media_listable($relative) {
    return !preg_match('~/(?:\.|[^/]*[\x00-\x1f\x7f<>"\x27&\\\\?#%])~',$relative);
}
// One root-relative reference for all administrative file operations.
function sps_media_relative($path): string {
    $root=sps_media_root();
    if (!is_string($path)||!preg_match('//u',$path)||($path!==$root&&(!str_starts_with($path,$root.'/')||$path===$root.'/')))
        throw new InvalidArgumentException(cms_mt('file_manager','outside_root'));
    return substr($path,strlen($root)+1);
}
function sps_media_resolve_ref($ref,string $type='any',bool $allowRoot=true): string {
    if (!is_string($ref)||!preg_match('//u',$ref)||(!$allowRoot&&$ref==='')||
        !sps_media_listable('/'.$ref)||str_contains('/'.$ref,'//')||str_ends_with($ref,'/')||
        preg_match('~(?:^|/)[^/]+\.lock(?:/|$)~i',$ref))
        throw new InvalidArgumentException(cms_mt('file_manager','bad_path'));
    $path=sps_data_path('media'.($ref===''?'':'/'.$ref));
    if (realpath($path)!==$path||is_link($path)||
        ($type==='dir'?!is_dir($path):($type==='file'?!is_file($path):!is_file($path)&&!is_dir($path))))
        throw new RuntimeException(cms_mt('file_manager','item_unavailable'));
    return $path;
}
function sps_media_resolve_path($path,string $type='any',bool $allowRoot=true): string {
    return sps_media_resolve_ref(sps_media_relative($path),$type,$allowRoot);
}
function sps_media_folder(array $args,bool $required=false): string {
    // Never interpret a retired request key as an implicit write to the root.
    if (array_key_exists('dir',$args)||($required&&!array_key_exists('folder',$args))) throw new InvalidArgumentException(cms_mt('file_manager','bad_path'));
    return sps_media_resolve_ref(array_key_exists('folder',$args)?$args['folder']:'','dir');
}
function sps_media_public_url(string $path): string {
    return '/files/'.implode('/',array_map('rawurlencode',explode('/',sps_media_relative($path))));
}
