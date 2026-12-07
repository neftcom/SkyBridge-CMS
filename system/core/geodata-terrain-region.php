<?php
// SPDX-License-Identifier: MIT
// Operator-only preparation of a bounded regional DEM window from
// explicitly selected immutable installed datasets. Numerical alignment,
// overlap checks and sampling belong to Position, not this adapter.
require_once __DIR__.'/geodata-catalog.php';
require_once dirname(__DIR__).'/storage-atomic.php';
require_once dirname(__DIR__).'/storage/file-stream.php';

const CMS_GEODATA_REGION_SOURCE_BYTES=8388608;
const CMS_GEODATA_REGION_OPERATIONS=['terrain_heights','terrain_horizon','terrain_section',
    'terrain_route_section','terrain_cross_sections','terrain_local_mesh','terrain_contours'];

function cms_geodata_region_request(array $r): array {
    cms_geodata_tile_keys($r,['catalogue_sha256','sources','anchor_longitude','window','operation','probe']);
    if(!is_string($r['catalogue_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$r['catalogue_sha256'])||
        !is_array($r['sources'])||!array_is_list($r['sources'])||!$r['sources']||count($r['sources'])>32||
        !is_string($r['operation'])||!in_array($r['operation'],CMS_GEODATA_REGION_OPERATIONS,true)||
        !is_array($r['probe'])||array_is_list($r['probe']))
        throw new InvalidArgumentException('Invalid reviewed region request.');
    $ids=[];foreach($r['sources'] as $id) {
        cms_geodata_catalog_id($id);
        if(isset($ids[$id])) throw new InvalidArgumentException('Duplicate region source.');
        $ids[$id]=true;
    }
    $r['sources']=array_keys($ids);sort($r['sources'],SORT_STRING);
    $d=cms_core_block_api_definitions()['block.position.terrain_mosaic']??null;
    if(!$d||!cms_core_api_type($r['anchor_longitude'],$d['fields']['anchor_longitude'])||
        !cms_core_api_type($r['window'],$d['fields']['window']))
        throw new InvalidArgumentException('Invalid Position region window.');
    $r['window']=cms_calculation_canonical($r['window']);
    $r['probe']=cms_calculation_canonical($r['probe']);
    return $r;
}
// Derived, site-local cache of prepared windows. It is not a dataset
// registry, an authorization receipt, or an installed source. All source
// permissions, expiry and immutable dataset bytes are checked before use.
// Sixteen fixed slots bound retained payloads to 32 MiB; replacement is
// atomic and never changes the logical database or the reviewed envelope.
const CMS_GEODATA_REGION_CACHE_BYTES=2097152;
function cms_geodata_region_cache_key(array $request,array $sources): string {
    $blocks=cms_core_service_blocks();
    return cms_calculation_digest(['format'=>1,'position'=>$blocks['position']['version'],
        'geometry'=>$blocks['geometry']['version'],'build'=>hash_file('sha256',dirname(__DIR__,2).'/VERSION'),
        'php'=>PHP_VERSION,'os'=>PHP_OS_FAMILY,
        'catalogue'=>$request['catalogue_sha256'],'sources'=>array_column($sources,'dataset_sha256'),
        'anchor'=>$request['anchor_longitude'],'window'=>$request['window']]);
}
function cms_geodata_region_cache_dir(bool $create): ?string {
    $dir=sps_data_path('cache/geodata-region');
    if($create&&!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir)) return null;
    clearstatcache(true,$dir);$mode=@fileperms($dir);
    if(!is_dir($dir)||is_link($dir)||realpath($dir)!==$dir||!is_int($mode)||($mode&0077)!==0) return null;
    return $dir;
}
function cms_geodata_region_cache_read(string $key): ?array {
    if(!preg_match('/^[a-f0-9]{64}$/D',$key)) return null;
    try {
        $dir=cms_geodata_region_cache_dir(false);
        if($dir===null) return null;
        $path=$dir.'/'.substr($key,0,1).'.json';
        $stat=cms_file_regular_stat($path);
        if(!$stat||($stat['mode']&0077)!==0||$stat['size']>CMS_GEODATA_REGION_CACHE_BYTES) return null;
        $raw=sps_record_read_bytes($path,true,null,CMS_GEODATA_REGION_CACHE_BYTES);
        if($raw===null) return null;
        $entry=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($entry)||!cms_block_dataset_keys($entry,['format','key','sha256','mosaic'])||
            $entry['format']!==1||$entry['key']!==$key||!is_string($entry['sha256'])||
            !hash_equals($entry['sha256'],cms_calculation_digest($entry['mosaic']))) return null;
        $m=$entry['mosaic'];$def=cms_core_block_api_definitions()['block.position.terrain_mosaic'];
        if(!cms_core_api_type($m,$def['result'])||$m['algorithm']!=='aligned-ellipsoidal-point-window-v1'||
            !in_array($m['state'],['complete','partial'],true)||
            $m['available_nodes']<1||$m['available_nodes']>$m['total_nodes']||
            !preg_match('/^[a-f0-9]{64}$/D',$m['input_sha256'])||
            $m['terrain']['source_sha256']!==$m['input_sha256']||
            $m['terrain']['revision']!=='mosaic-sha256:'.$m['input_sha256']) return null;
        return $m;
    } catch(Throwable $e) {return null;}
}
function cms_geodata_region_cache_write(string $key,array $mosaic): bool {
    if(!preg_match('/^[a-f0-9]{64}$/D',$key)||$mosaic['state']==='unavailable') return false;
    try {
        // Preserve the provider's field order on both cold and warm paths.
        $raw=json_encode(['format'=>1,'key'=>$key,'sha256'=>cms_calculation_digest($mosaic),
            'mosaic'=>$mosaic],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        if(strlen($raw)>CMS_GEODATA_REGION_CACHE_BYTES) return false;
        $dir=cms_geodata_region_cache_dir(true);
        if($dir===null) return false;
        $mask=umask(0077);
        try {$lock=sps_storage_lock($dir.'/write.lock',true,false,true,true);}
        finally {umask($mask);}
        if($lock===null) return false;
        try {
            $path=$dir.'/'.substr($key,0,1).'.json';
            if(is_link($path)) return false;
            sps_storage_atomic($path,$raw);
            $stat=cms_file_regular_stat($path);
            return $stat!==null&&($stat['mode']&0077)===0&&$stat['size']===strlen($raw);
        } finally {fclose($lock);}
    } catch(Throwable $e) {return false;}
}
function cms_geodata_region_cached_mosaic(PDO $db,array $r,array $sources,array $tiles): array {
    $key=cms_geodata_region_cache_key($r,$sources);
    $cached=cms_geodata_region_cache_read($key);
    if($cached!==null) return ['mosaic'=>$cached,'cache_state'=>'hit'];
    $mosaic=cms_core_api_call('block.position.terrain_mosaic',['tiles'=>$tiles,
        'anchor_longitude'=>$r['anchor_longitude'],'window'=>$r['window']],CmsCoreApiContext::session($db),1);
    return ['mosaic'=>$mosaic,'cache_state'=>cms_geodata_region_cache_write($key,$mosaic)?'stored':'bypass'];
}
function cms_geodata_region_prepare(PDO $db,array $request,int $now,bool $diagnostics=false): array {
    if(PHP_SAPI!=='cli'||$now<1) throw new DomainException('Operator region preparation required.');
    $r=cms_geodata_region_request($request);
    return cms_transaction($db,static function(PDO $db)use($r,$now,$diagnostics):array {
        $snapshot=cms_geodata_catalog_snapshot($db);
        if(!hash_equals($r['catalogue_sha256'],$snapshot['sha256'])||
            cms_core_service_block_state('position',$db)!=='ready')
            throw new DomainException('Reviewed catalogue changed or Position unavailable.');
        $tiles=[];$sources=[];$seen=[];$bytes=0;$validUntil=PHP_INT_MAX;
        foreach($r['sources'] as $id) {
            $s=$snapshot['sources'][$id]??null;
            if(!$s||$s['kind']!=='terrain-heights'||!$s['allow_display']||$now>=$s['valid_until'])
                throw new DomainException('Reviewed region source unavailable: '.$id);
            if(isset($seen[$s['dataset_sha256']])) throw new InvalidArgumentException('Duplicate installed region dataset.');
            $seen[$s['dataset_sha256']]=true;
            $review=cms_geodata_catalog_terrain($db,$s);$receipt=$review['receipt'];
            if(($bytes+=$receipt['bytes'])>CMS_GEODATA_REGION_SOURCE_BYTES)
                throw new LengthException('Region source byte budget exceeded.');
            $tiles[]=$review['record']['data']['terrain'];
            $sources[]=['id'=>$id,'dataset_sha256'=>$receipt['sha256'],'bytes'=>$receipt['bytes'],
                'provenance'=>$receipt['provenance'],'valid_until'=>$s['valid_until'],
                'license'=>$s['license'],'attribution'=>$s['attribution']];
            $validUntil=min($validUntil,$s['valid_until']);
            unset($review,$receipt);
        }
        $prepared=cms_geodata_region_cached_mosaic($db,$r,$sources,$tiles);
        $mosaic=$prepared['mosaic'];
        unset($tiles);
        if($mosaic['state']==='unavailable') throw new DomainException('No reviewed elevation nodes in the selected window.');
        $operation='block.position.'.$r['operation'];$def=cms_block_dataset_contract($operation);
        // Keep the existing envelope and install path. The output is a
        // review candidate, not an installed dataset or an inherited licence.
        $record=['format'=>1,'operation'=>$operation,'version'=>$def['version'],
            'provenance'=>['source'=>'reviewed-region:'.$snapshot['sha256'],'sha256'=>$mosaic['input_sha256']],
            'data'=>['terrain'=>$mosaic['terrain']],'probe'=>$r['probe']];
        $raw=cms_calculation_json($record);$digest=hash('sha256',$raw);
        $review=cms_block_dataset_review($raw,$digest);
        $probe=cms_block_dataset_execute($db,$review['record'],$r['probe']);
        $receipt=['format'=>1,'state'=>'prepared-not-installed','catalogue_sha256'=>$snapshot['sha256'],
            'sources'=>$sources,'source_bytes'=>$bytes,'valid_until'=>$validUntil,'window'=>$r['window'],
            'anchor_longitude'=>$r['anchor_longitude'],'algorithm'=>$mosaic['algorithm'],
            'mosaic_state'=>$mosaic['state'],'mosaic_input_sha256'=>$mosaic['input_sha256'],
            'source_tiles'=>$mosaic['source_tiles'],'total_nodes'=>$mosaic['total_nodes'],
            'available_nodes'=>$mosaic['available_nodes'],'dataset'=>$review['receipt'],
            'probe_result_sha256'=>cms_calculation_digest($probe)];
        return ['receipt'=>$receipt,'envelope_bytes'=>$raw]+($diagnostics?['cache_state'=>$prepared['cache_state']]:[]);
    });
}
// Publish once through the common protected evidence file mechanism.
// Recheck the source revision and expiry after preparation. The operator
// must separately review source rights, retain the receipt and install.
function cms_geodata_region_publish(PDO $db,array $request,string $path,?callable $clock=null): array {
    if(PHP_SAPI!=='cli') throw new DomainException('Operator region publication required.');
    $clock??='time';$candidate=cms_geodata_region_prepare($db,$request,$clock());
    $r=$candidate['receipt'];
    return cms_transaction($db,static function(PDO $db)use($candidate,$r,$path,$clock):array {
        if($clock()>=$r['valid_until']||!hash_equals($r['catalogue_sha256'],
            cms_geodata_catalog_snapshot($db)['sha256'])||cms_core_service_block_state('position',$db)!=='ready')
            throw new DomainException('Reviewed region source changed before publication.');
        $published=cms_file_publish_private_json($path,$candidate['envelope_bytes']);
        if($published!==['bytes'=>$r['dataset']['bytes'],'sha256'=>$r['dataset']['sha256']])
            throw new RuntimeException('Region candidate publication mismatch.');
        return $r+['file'=>basename($path)];
    });
}
