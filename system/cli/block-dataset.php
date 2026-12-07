<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/core/block-datasets.php';
function cms_block_dataset_cli_bytes(string $name): string {
    $path=realpath($name);
    if($path===false||!is_file($path)) throw new InvalidArgumentException('Local JSON file required.');
    $file=fopen($path,'rb');if(!$file) throw new RuntimeException('Cannot open input.');
    try {
        $bytes=stream_get_contents($file,CMS_BLOCK_DATASET_MAX_BYTES+1);
        if(!is_string($bytes)||strlen($bytes)>CMS_BLOCK_DATASET_MAX_BYTES)
            throw new InvalidArgumentException('Input exceeds size limit.');
        return $bytes;
    } finally {fclose($file);}
}
try {
    $cmd=$argv[1]??'';
    if($cmd==='review'&&$argc===4) {
        $result=cms_block_dataset_review(cms_block_dataset_cli_bytes($argv[2]),$argv[3])['receipt'];
    } else {
        if(!in_array($cmd,['install','inspect','run'],true)||($cmd==='run'?$argc!==5:$argc!==4))
            throw new InvalidArgumentException('review FILE SHA256 | install FILE SHA256 | inspect OPERATION SHA256 | run OPERATION SHA256 INPUT_JSON');
        sps_storage_assert_layout();
        if(!cms_db_exists()) throw new RuntimeException('Initialize the site first.');
        $db=cms_db();
        $result=match($cmd) {
            'install'=>cms_block_dataset_install($db,cms_block_dataset_cli_bytes($argv[2]),$argv[3]),
            'inspect'=>cms_block_dataset_inspect($db,$argv[2],$argv[3]),
            'run'=>cms_block_dataset_run($db,$argv[2],$argv[3],json_decode(cms_block_dataset_cli_bytes($argv[4]),true,32,JSON_THROW_ON_ERROR))
        };
    }
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
