<?php
// SPDX-License-Identifier: MIT
// Shared bounded raster header inspection. Not full decoding or permission.
function cms_raster_header(string $bytes,string $mime,int $maxEdge=4096): array {
    $expected=match($mime) {'image/png'=>IMAGETYPE_PNG,'image/jpeg'=>IMAGETYPE_JPEG,
        'image/webp'=>IMAGETYPE_WEBP,default=>throw new InvalidArgumentException('Unsupported raster MIME.')};
    $size=@getimagesizefromstring($bytes);
    if(!$size||$size[2]!==$expected||$size[0]<1||$size[1]<1||$size[0]>$maxEdge||$size[1]>$maxEdge)
        throw new InvalidArgumentException('Invalid raster header or dimensions.');
    return ['width'=>$size[0],'height'=>$size[1]];
}
