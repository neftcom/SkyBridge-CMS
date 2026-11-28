<?php
require_once __DIR__.'/media-identity.php';

// Only files owned by the site library; no remote image loads or active SVG.
function cms_branding_path($value,string $kind): string {
    if (!in_array($kind,['logo','icon'],true)) throw new InvalidArgumentException('Invalid site image kind.');
    if ($value==='') return '';
    $path=cms_media_reference_key($value);
    $ext=strtolower(pathinfo(rawurldecode($path),PATHINFO_EXTENSION));
    if (!in_array($ext,$kind==='icon'?['png','webp']:['png','webp','jpg','jpeg','gif'],true))
        throw new InvalidArgumentException('Invalid site image format.');
    return $path;
}
function cms_branding_input(array $post): array {
    if (($post['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete branding form.');
    $logo=cms_branding_path($post['logo_path']??null,'logo');
    $icon=cms_branding_path($post['icon_path']??null,'icon');
    $rev=filter_var($post['revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($rev===false) throw new InvalidArgumentException('Invalid branding revision.');
    if (($logo!==''||$icon!=='')&&($post['confirm_public']??null)!=='1')
        throw new InvalidArgumentException('Confirm public use of the selected images.');
    return ['logo_path'=>$logo,'icon_path'=>$icon,'revision'=>$rev];
}
