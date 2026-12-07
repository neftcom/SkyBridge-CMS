<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/core/geodata-acquisition.php';
try {
    if($argc!==3) throw new InvalidArgumentException('Usage: geodata-fetch.php REVIEW_JSON PRIVATE_DIRECTORY');
    $in=cms_file_open_regular($argv[1]);
    if($in===null) throw new InvalidArgumentException('Reviewed local JSON descriptor required.');
    try {$raw=stream_get_contents($in,16385);} finally {fclose($in);}
    if(!is_string($raw)||strlen($raw)>16384) throw new InvalidArgumentException('Review descriptor too large.');
    $spec=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    if(!is_array($spec)) throw new InvalidArgumentException('Review descriptor required.');
    echo json_encode(cms_geodata_fetch_private($spec,$argv[2]),
        JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
