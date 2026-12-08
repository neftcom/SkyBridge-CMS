<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/core/geodata-catalog.php';
function cms_geodata_site_stage_directory(): string {
    require_once DR.'/system/private-storage.php';
    return sps_private_area('geodata-tiles');
}
function cms_geodata_catalog_cli_json(string $path,int $limit): string {
    $in=cms_file_open_regular($path);
    if($in===null) throw new InvalidArgumentException('Local regular JSON file required.');
    try {$bytes=stream_get_contents($in,$limit+1);} finally {fclose($in);}
    if(!is_string($bytes)||strlen($bytes)>$limit) throw new InvalidArgumentException('JSON size budget.');
    return $bytes;
}
try {
    $cmd=$argv[1]??'';
    if($cmd==='review'&&$argc===4) {
        $bytes=cms_geodata_catalog_cli_json($argv[2],CMS_GEODATA_CATALOG_MAX_BYTES);
        $result=['sha256'=>$argv[3],'sources'=>array_keys(cms_geodata_catalog_review($bytes,$argv[3]))];
    } else {
        sps_storage_assert_layout();
        if(!cms_db_exists()) throw new RuntimeException('Initialize the site first.');
        $db=cms_db();
        if($cmd==='install'&&$argc===5)
            $result=cms_geodata_catalog_replace($db,cms_geodata_catalog_cli_json($argv[2],CMS_GEODATA_CATALOG_MAX_BYTES),$argv[3],$argv[4]);
        elseif($cmd==='inspect'&&$argc===2) $result=cms_transaction($db,'cms_geodata_catalog_snapshot');
        elseif(($cmd==='plan-region'&&$argc===3)||($cmd==='prepare-planned-window'&&$argc===4)) {
            require_once DR.'/system/core/geodata-terrain-routing.php';
            $request=json_decode(cms_geodata_catalog_cli_json($argv[2],131072),true,32,JSON_THROW_ON_ERROR);
            if(!is_array($request)) throw new InvalidArgumentException('Region plan request required.');
            $result=$cmd==='plan-region'?cms_geodata_region_plan($db,$request,time()):
                cms_geodata_region_publish_planned($db,$request,$argv[3]);
        }
        elseif($cmd==='normalize-observer-dem'&&$argc===7) {
            require_once DR.'/system/core/geodata-observer-normalize.php';
            $result=cms_geodata_observer_normalize_publish($db,$argv[2],$argv[3],$argv[4],$argv[5],$argv[6]);
        }
        elseif(($cmd==='plan-observer-dem'&&$argc===5)||($cmd==='stage-observer-dem'&&$argc===7)) {
            require_once DR.'/system/core/geodata-observer-acquisition.php';
            $request=json_decode(cms_geodata_catalog_cli_json($argv[2],4096),true,16,JSON_THROW_ON_ERROR);
            if(!is_array($request))throw new InvalidArgumentException('Observation plan request required.');
            $review=cms_geodata_catalog_cli_json($argv[3],CMS_OBSERVER_DEM_REVIEW_BYTES);
            $result=$cmd==='plan-observer-dem'?cms_geodata_observer_dem_request($db,$request,$review,$argv[4],time()):
                cms_geodata_observer_dem_stage($db,$request,$review,$argv[4],$argv[5],$argv[6]);
        }
        elseif($cmd==='plan-observer'&&$argc===3) {
            require_once DR.'/system/core/geodata-observer-terrain.php';
            $request=json_decode(cms_geodata_catalog_cli_json($argv[2],4096),true,16,JSON_THROW_ON_ERROR);
            if(!is_array($request))throw new InvalidArgumentException('Observation plan request required.');
            $result=cms_geodata_observer_terrain_plan($db,$request,time());
        }
        elseif($cmd==='prepare-region'&&$argc===4) {
            require_once DR.'/system/core/geodata-terrain-region.php';
            $request=json_decode(cms_geodata_catalog_cli_json($argv[2],131072),true,32,JSON_THROW_ON_ERROR);
            if(!is_array($request)) throw new InvalidArgumentException('Region request required.');
            $result=cms_geodata_region_publish($db,$request,$argv[3]);
        }
        elseif(in_array($cmd,['plan-map','plan-terrain','stage-map','stage-site-map'],true)&&($cmd==='stage-map'?$argc===5:($cmd==='stage-site-map'?$argc===4:$argc===3||$argc===4))) {
            $input=json_decode(cms_geodata_catalog_cli_json($argv[2],131072),true,32,JSON_THROW_ON_ERROR);
            if(!is_array($input)) throw new InvalidArgumentException('Selection request required.');
            $result=match($cmd) {
                'plan-map'=>cms_geodata_catalog_map_plan($db,$input,$argv[3]??null,time(),true),
                'plan-terrain'=>cms_geodata_catalog_terrain_plan($db,$input,$argv[3]??null,time()),
                'stage-map'=>cms_geodata_catalog_stage_map($db,$input,$argv[3],$argv[4]),
                'stage-site-map'=>cms_geodata_catalog_stage_map($db,$input,$argv[3],cms_geodata_site_stage_directory())
            };
        } else throw new InvalidArgumentException('review FILE SHA256 | install FILE SHA256 CURRENT_SHA256 | inspect | plan-map EXTENT_JSON [SOURCE] | plan-terrain POINTS_JSON [SOURCE] | stage-map EXTENT_JSON SOURCE PRIVATE_DIRECTORY | stage-site-map EXTENT_JSON SOURCE | prepare-region REQUEST_JSON PRIVATE_OUTPUT_JSON | plan-observer OBSERVER_JSON | plan-observer-dem OBSERVER_JSON REVIEW_JSON REVIEW_SHA256 | stage-observer-dem OBSERVER_JSON REVIEW_JSON REVIEW_SHA256 PLAN_SHA256 PRIVATE_DIRECTORY | normalize-observer-dem PREPARED_JSON PREPARED_SHA256 GEOID_JSON GEOID_SHA256 PRIVATE_OUTPUT_JSON | plan-region REQUEST_JSON | prepare-planned-window REQUEST_JSON PRIVATE_OUTPUT_JSON');
    }
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT),PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
