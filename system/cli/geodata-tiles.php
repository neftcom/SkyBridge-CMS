<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/core/geodata-tiles.php';
try {
    $command=$argv[1]??'';
    if(!(($argc===4&&in_array($command,['plan','stage','preview'],true))||($argc===6&&$command==='terrain-preview')))
        throw new InvalidArgumentException('Usage: geodata-tiles.php plan|stage|preview REVIEW_JSON PRIVATE_DIRECTORY | terrain-preview REVIEW_JSON PRIVATE_DIRECTORY REQUEST_JSON SHA256');
    $in=cms_file_open_regular($argv[2]);
    if($in===null) throw new InvalidArgumentException('Reviewed local tile JSON required.');
    try {$raw=stream_get_contents($in,131073);} finally {fclose($in);}
    if(!is_string($raw)||strlen($raw)>131072) throw new InvalidArgumentException('Review descriptor too large.');
    $review=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($review)) throw new InvalidArgumentException('Review descriptor required.');
    if($command==='terrain-preview') {
        require_once dirname(__DIR__).'/core/visualizer/terrain-map-preview.php';
        $stat=cms_file_regular_stat($argv[4]);
        if(!$stat) throw new InvalidArgumentException('Reviewed terrain request file required.');
        $bytes=cms_file_read_private_json($argv[4],$stat['size'],$argv[5],2097152);
        $request=json_decode($bytes,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($request)) throw new InvalidArgumentException('Terrain request required.');
        $result=cms_geodata_terrain_preview($review,$argv[3],$request)+['request_sha256'=>$argv[5]];
        echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),PHP_EOL;
    } elseif($command==='preview') {
        require_once dirname(__DIR__).'/core/visualizer/tile-preview.php';
        echo cms_geodata_tile_preview($review,$argv[3])['svg'],PHP_EOL;
    } else {
        $result=$argv[1]==='plan'?cms_geodata_tile_plan($review):cms_geodata_tile_stage($review,$argv[3]);
        echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),PHP_EOL;
    }
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
