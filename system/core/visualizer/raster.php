<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__,2).'/storage/raster-format.php';
// A scene carries bounded canonical binary raster data, not a URL or path.
// SVG serialization constructs the only possible href from validated bytes.
function cms_visualizer_raster(array $image): array {
    cms_visualizer_keys($image,['mime','sha256','base64']);
    if(!is_string($image['mime'])||!is_string($image['sha256'])||
        !preg_match('/^[a-f0-9]{64}$/D',$image['sha256'])||
        !is_string($image['base64'])||strlen($image['base64'])>349528)
        throw new InvalidArgumentException('visualizer_raster_budget');
    $raw=base64_decode($image['base64'],true);
    if($raw===false||$raw===''||strlen($raw)>262144||base64_encode($raw)!==$image['base64']||
        !hash_equals($image['sha256'],hash('sha256',$raw)))
        throw new InvalidArgumentException('visualizer_raster_digest');
    cms_raster_header($raw,$image['mime'],1024);
    return ['mime'=>$image['mime'],'sha256'=>$image['sha256'],'base64'=>$image['base64']];
}
