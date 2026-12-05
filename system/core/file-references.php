<?php
require_once dirname(__DIR__).'/public-media.php';
require_once __DIR__.'/media-references.php';
// The same field policy is used by the editor and authorized author picker.
function cms_file_reference_extensions(string $kind): array {
    $images=['jpg','jpeg','png','gif','webp'];
    return match($kind) {
        'image'=>$images,'file'=>[...$images,'pdf','txt','zip'],
        default=>throw new InvalidArgumentException('Choose a file in the common library.')
    };
}
// A module requests a validated library reference, never a filesystem path.
function cms_file_reference($value,string $kind='file',bool $checkType=true): string {
    if (!is_string($value)||!str_starts_with($value,'/files/'))
        throw new InvalidArgumentException('Choose a file in the common library.');
    $url=sps_public_media_file($value,cms_file_reference_extensions($kind),$checkType);
    if ($url==='') throw new InvalidArgumentException('File not found or unsupported.');
    return $url;
}
