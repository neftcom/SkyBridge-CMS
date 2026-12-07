<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/storage/file-stream.php';
require_once DR.'/system/core/visualizer/sky-preview.php';
function cms_astro_visualization_input(string $path,string $digest,int $limit): array {
    $stat=cms_file_regular_stat($path);
    if(!$stat) throw new InvalidArgumentException('Reviewed local JSON required.');
    $raw=cms_file_read_private_json($path,$stat['size'],$digest,$limit);
    $r=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($r)) throw new InvalidArgumentException('Invalid reviewed visualization request.');
    return $r;
}
try {
    $cmd=$argv[1]??'';
    if($cmd==='sky'&&$argc===4) {
        $request=cms_astro_visualization_input($argv[2],$argv[3],2097152);
        cms_visualizer_keys($request,['track','terrain_horizon','options']);
        $track=cms_core_api_call('block.astronomy.observer_track',$request['track'],null,1);$horizon=null;
        if($request['terrain_horizon']!==null) {
            cms_visualizer_keys($request['terrain_horizon'],['terrain','azimuths_degrees','distances_m']);
            $horizon=cms_core_api_call('block.position.terrain_horizon',$request['terrain_horizon']+['observer'=>$track['observer']],null,1);
        }
        $view=cms_visualizer_sky_preview($track,$horizon,$request['options']);
        $result=cms_visualizer_svg($view['scene'])+$view+['request_sha256'=>$argv[3]];
    } elseif($cmd==='cartography'&&$argc===7) {
        require_once DR.'/system/core/visualizer/astrocartography-preview.php';
        $review=cms_astro_visualization_input($argv[2],$argv[3],131072);
        $request=cms_astro_visualization_input($argv[5],$argv[6],262144);
        cms_visualizer_keys($request,['sample','styles']);
        $sample=cms_core_api_call('block.astronomy.astrocartography',$request['sample'],null,2);
        $result=cms_geodata_astrocartography_preview($review,$argv[4],$sample,$request['styles'])+
            ['request_sha256'=>$argv[6],'review_file_sha256'=>$argv[3]];
    } else throw new InvalidArgumentException('sky REQUEST_JSON SHA256 | cartography REVIEW_JSON SHA256 PRIVATE_DIRECTORY REQUEST_JSON SHA256');
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
