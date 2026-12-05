<?php
require_once __DIR__.'/core/locale.php';
require_once __DIR__.'/storage/media-location.php';
function sps_media_denied() { http_response_code(403); exit(cms_t('request_rejected')); }
// One root-relative reference for all administrative file operations.
function sps_media_relative($path): string {
    try {return cms_media_relative_path($path,null,true);}
    catch(InvalidArgumentException $e) {throw new InvalidArgumentException(cms_mt('file_manager','outside_root'),0,$e);}
}
function sps_media_resolve_ref($ref,string $type='any',bool $allowRoot=true): string {
    if (!is_string($ref)) throw new InvalidArgumentException(cms_mt('file_manager','bad_path'));
    try {$path=cms_media_location($ref,null,'media-admin',$allowRoot);$row=cms_media_admin_node($path);}
    catch(InvalidArgumentException $e) {throw new InvalidArgumentException(cms_mt('file_manager','bad_path'),0,$e);}
    if (!$row||!in_array($type,['any','dir','file'],true)||($type!=='any'&&$row['kind']!==($type==='dir'?'folder':'file')))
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
    return cms_media_url(cms_media_record_address(cms_media_admin_node($path)??throw new DomainException('Media file unavailable.')));
}
