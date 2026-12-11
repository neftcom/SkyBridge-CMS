<?php
// SPDX-License-Identifier: MIT
// Operator-only conversion of reviewed prepared inputs into an immutable
// Position dataset candidate. Reuse the native vertical-normalization
// operation; no second geoid sampler or implicit height-system assumption.
require_once __DIR__.'/block-datasets.php';
require_once __DIR__.'/calculation-format.php';
require_once dirname(__DIR__).'/storage/file-stream.php';

function cms_geodata_observer_prepared_bytes(string $path,string $digest): string {
    cms_file_private_json_path($path);
    $stat=cms_file_regular_stat($path);
    if(!$stat||($stat['mode']&0077)!==0)throw new DomainException('Private prepared JSON required.');
    return cms_file_read_private_json($path,$stat['size'],$digest,CMS_BLOCK_DATASET_MAX_BYTES);
}
function cms_geodata_observer_prepared_review(string $raw,string $digest,string $key,string $field): array {
    if(strlen($raw)>CMS_BLOCK_DATASET_MAX_BYTES||!hash_equals(cms_block_dataset_digest($digest),hash('sha256',$raw)))
        throw new InvalidArgumentException('Prepared source digest mismatch.');
    $obj=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($obj)||!cms_block_dataset_keys($obj,['receipt',$key])||
        !is_array($obj['receipt'])||!is_array($obj[$key]))
        throw new InvalidArgumentException('Prepared source envelope required.');
    $r=$obj['receipt'];
    if(!is_string($r['source_sha256']??null)||!is_string($r[$field]??null)||
        !hash_equals($r[$field],cms_calculation_digest($obj[$key])))
        throw new InvalidArgumentException('Prepared source identity mismatch.');
    cms_block_dataset_digest($r['source_sha256']);
    return $obj;
}

function cms_geodata_observer_normalize(PDO $db,string $demRaw,string $demDigest,
    string $geoidRaw,string $geoidDigest): array {
    if(PHP_SAPI!=='cli')throw new DomainException('Operator vertical normalization required.');
    $dem=cms_geodata_observer_prepared_review($demRaw,$demDigest,'terrain','terrain_sha256');
    $geoid=cms_geodata_observer_prepared_review($geoidRaw,$geoidDigest,'input','tile_sha256');
    $tile=$dem['terrain'];$r=$dem['receipt'];$g=$geoid['receipt'];
    if(($tile['source_sha256']??null)!==$r['source_sha256']||
        ($tile['source_kind']??null)!=='dtm'||!is_string($r['terrain_tide_system']??null)||
        ($geoid['input']['revision']??null)!=='sha256:'.$g['source_sha256'])
        throw new InvalidArgumentException('Incompatible prepared DEM/geoid identity.');
    return cms_transaction($db,static function(PDO $db)use($tile,$r,$geoid,$g,$demDigest,$geoidDigest):array {
        $normalized=cms_core_api_call('block.position.terrain_normalize',[
            'terrain'=>$tile,'geoid'=>$geoid['input'],'terrain_tide_system'=>$r['terrain_tide_system'],
            'geoid_source_sha256'=>$g['source_sha256']],CmsCoreApiContext::session($db),1);
        if($normalized['state']==='unavailable'||$normalized['counts']['converted']<1)
            throw new DomainException('No DEM nodes could be normalized.');
        $terrain=$normalized['terrain'];$grid=$terrain['grid'];$point=null;
        foreach($grid['values_m'] as $i=>$line)foreach($line as $j=>$h)if($h!==null) {
            $lat=(float)$grid['latitude_south']+$i*(float)$grid['latitude_step'];
            $lon=(float)$grid['longitude_west']+$j*(float)$grid['longitude_step'];
            // A bounded grid spans less than a turn. Preserve an in-range
            // western edge exactly so rounding cannot move its probe outside.
            if($lon>=180.0)$lon-=360.0;
            $point=['latitude'=>sprintf('%.17H',$lat),'longitude'=>sprintf('%.17H',$lon)];
            break 2;
        }
        if($point===null)throw new LogicException('Normalized probe unavailable.');
        $record=['format'=>1,'operation'=>'block.position.terrain_heights','version'=>1,
            'provenance'=>['source'=>'normalized-dem:'.$r['source_sha256'].':'.$g['source_sha256'],
                'sha256'=>$terrain['source_sha256']],
            'data'=>['terrain'=>$terrain],'probe'=>['points'=>[$point]]];
        $raw=cms_calculation_json($record);$digest=hash('sha256',$raw);
        $review=cms_block_dataset_review($raw,$digest);
        $probe=cms_block_dataset_execute($db,$review['record'],$record['probe']);
        if($probe['samples'][0]['state']!=='ok')throw new LogicException('Normalized dataset probe failed.');
        return ['envelope_bytes'=>$raw,'receipt'=>[
            'format'=>1,'state'=>'prepared-not-installed','dem_prepared_sha256'=>$demDigest,
            'geoid_prepared_sha256'=>$geoidDigest,'dem_source_sha256'=>$r['source_sha256'],
            'geoid_source_sha256'=>$g['source_sha256'],'normalization_state'=>$normalized['state'],
            'normalization_sha256'=>$normalized['input_sha256'],'counts'=>$normalized['counts'],
            'dataset'=>$review['receipt']]];
    });
}
function cms_geodata_observer_normalize_publish(PDO $db,string $demPath,string $demDigest,
    string $geoidPath,string $geoidDigest,string $output): array {
    cms_file_private_json_path($output);
    $r=cms_geodata_observer_normalize($db,cms_geodata_observer_prepared_bytes($demPath,$demDigest),$demDigest,
        cms_geodata_observer_prepared_bytes($geoidPath,$geoidDigest),$geoidDigest);
    $published=cms_file_publish_private_json($output,$r['envelope_bytes']);
    if($published!==['bytes'=>$r['receipt']['dataset']['bytes'],'sha256'=>$r['receipt']['dataset']['sha256']])
        throw new RuntimeException('Normalized dataset publication mismatch.');
    return $r['receipt']+['file'=>basename($output)];
}
