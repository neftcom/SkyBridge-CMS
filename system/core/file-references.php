<?php
require_once dirname(__DIR__).'/public-media.php';
require_once __DIR__.'/media-references.php';
// A module requests a validated library reference, never a filesystem path.
function cms_file_reference($value,string $kind='file',bool $checkType=true): string {
    if (!in_array($kind,['file','image'],true)||!is_string($value)||!str_starts_with($value,'/files/'))
        throw new InvalidArgumentException('Choose a file in the common library.');
    $allowed=['jpg','jpeg','png','gif','webp'];
    if ($kind==='file') $allowed=[...$allowed,'pdf','txt','zip'];
    $url=sps_public_media_file($value,$allowed,$checkType);
    if ($url==='') throw new InvalidArgumentException('File not found or unsupported.');
    return $url;
}
