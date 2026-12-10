<?php
// SPDX-License-Identifier: MIT
// Veda's derived-result policy over CMS private paths, regular-file reads,
// atomic replacement and nonblocking storage locks. No new database,
// dataset, authorization grant, public endpoint or persistent user profile.
require_once dirname(__DIR__,2).'/system/storage/paths.php';
require_once dirname(__DIR__,2).'/system/storage-atomic.php';
require_once dirname(__DIR__,2).'/system/storage/file-stream.php';

const VEDA_SOLAR_CACHE_BYTES=262144;
const VEDA_SOLAR_CACHE_TTL=21600;
// 64 buckets, four fixed slots each: at most 64 MiB retained result bytes.
function veda_solar_cache_dir(bool $create): ?string {
    $dir=sps_data_path('cache/veda-solar');
    if($create&&!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir))return null;
    clearstatcache(true,$dir);$mode=@fileperms($dir);
    return is_dir($dir)&&!is_link($dir)&&realpath($dir)===$dir&&is_int($mode)&&($mode&0077)===0?$dir:null;
}
function veda_solar_cache_digest(mixed $v): bool {
    return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;
}
function veda_solar_cache_slots(string $dir,string $key): array {
    if(!veda_solar_cache_digest($key))throw new InvalidArgumentException('Solar cache identity.');
    $prefix=sprintf('%02x',hexdec(substr($key,0,2))%64);
    return array_map(static fn(int $i):string=>$dir.'/'.$prefix.'-'.$i.'.json',range(0,3));
}
// Preserve actual numerical executable identity, including in an
// unpackaged development revision whose VERSION has not yet changed.
function veda_solar_cache_runtime(): string {
    static $digest=null;if($digest!==null)return $digest;
    $root=dirname(__DIR__,2);$blocks=cms_core_service_blocks();
    $paths=['VERSION','system/core/service-blocks.json','system/core/visualizer/sky-section-solar.php',
        'modules/veda/solar-cache.php','modules/veda/terrain-solar.php','modules/veda/terrain-solar-windows.php',
        'modules/veda/section-solar-timeline.php'];
    $versions=[];
    foreach(['geometry','position','astronomy'] as $id){
        $versions[$id]=$blocks[$id]['version'];
        $paths=array_merge($paths,cms_core_service_block_files($id));
    }
    $hashes=[];
    foreach(array_unique($paths) as $relative){
        $path=$root.'/'.$relative;
        if(!is_file($path)||is_link($path)||realpath($path)!==$path||!is_readable($path))
            throw new RuntimeException('Solar cache executable identity unavailable.');
        $hash=hash_file('sha256',$path);
        if(!is_string($hash))throw new RuntimeException('Solar cache executable digest unavailable.');
        $hashes[$relative]=$hash;
    }
    return $digest=cms_calculation_digest(['files'=>$hashes,'blocks'=>$versions,'php'=>PHP_VERSION,
        'os'=>PHP_OS_FAMILY,'architecture'=>php_uname('m'),'integer_bytes'=>PHP_INT_SIZE]);
}
// Construct ONLY after the original owner/session path has admitted the
// current exact catalogue plan, checked installed bytes and calculated the
// current observation/provider. Cache state cannot make a source eligible.
function veda_solar_cache_scope(PDO $db,array $base,array $plan,array $spec,array $references,int $now): ?array {
    if(!$db->inTransaction())throw new LogicException('Solar cache needs a live review snapshot.');
    $source=$plan['source']??null;
    if(!is_array($source)||!is_int($source['valid_until']??null)||$source['valid_until']<=$now||
        $now<1||($plan['plan_sha256']??null)!==$base['plan_sha256']||
        ($source['region_sha256']??$source['dataset_sha256']??null)!==$base['dataset_sha256']||
        !veda_solar_cache_digest($plan['catalogue_sha256']??null)||
        cms_core_service_block_state('astronomy',$db)!=='ready')
        throw new DomainException('Solar cache source no longer admitted.');
    try{
        return ['identity'=>cms_calculation_digest(['format'=>1,'runtime'=>veda_solar_cache_runtime(),
            'catalogue'=>$plan['catalogue_sha256'],'plan'=>$base['plan_sha256'],'dataset'=>$base['dataset_sha256'],
            'region'=>cms_calculation_digest($spec),'references'=>cms_calculation_digest($references),
            'engine'=>$base['engine']]),'now'=>$now,'valid_until'=>$source['valid_until']];
    }catch(Throwable $e){return null;} // missing storage/fingerprint never blocks fresh calculation
}
function veda_solar_cache_now(array $scope): int {
    $now=PHP_SAPI==='cli'?$scope['now']:time();
    if($now>=$scope['valid_until'])throw new DomainException('Terrain source review expired.');
    return $now;
}
function veda_solar_cache_key(array $scope,array $query): string {
    if(!veda_solar_cache_digest($scope['identity']??null))throw new LogicException('Solar cache scope.');
    // Query contains only the operation/version, native window or section
    // digest, exact UTC/period and ordered radial distances. No camera,
    // display mesh, account identifier or submitted coordinates.
    return cms_calculation_digest(['format'=>1,'scope'=>$scope['identity'],'query'=>$query]);
}
function veda_solar_cache_entry(string $path): ?array {
    try{
        $stat=cms_file_regular_stat($path);
        if(!$stat||($stat['mode']&0077)!==0||$stat['size']>VEDA_SOLAR_CACHE_BYTES)return null;
        $raw=sps_record_read_bytes($path,true,null,VEDA_SOLAR_CACHE_BYTES);
        if($raw===null)return null;
        $entry=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($entry)||!cms_block_dataset_keys($entry,['format','key','created','expires','sha256','value'])||
            $entry['format']!==1||!veda_solar_cache_digest($entry['key'])||!veda_solar_cache_digest($entry['sha256'])||
            !is_int($entry['created'])||$entry['created']<1||!is_int($entry['expires'])||
            $entry['expires']<=$entry['created']||$entry['expires']-$entry['created']>VEDA_SOLAR_CACHE_TTL||
            !is_array($entry['value'])||
            !hash_equals($entry['sha256'],cms_calculation_digest([$entry['key'],$entry['created'],$entry['expires'],$entry['value']])))return null;
        return $entry;
    }catch(Throwable $e){return null;}
}
function veda_solar_cache_read(array $scope,string $key): ?array {
    $now=veda_solar_cache_now($scope);
    try{
        $dir=veda_solar_cache_dir(false);if($dir===null)return null;
        foreach(veda_solar_cache_slots($dir,$key) as $path){
            $entry=veda_solar_cache_entry($path);
            if($entry!==null&&$entry['key']===$key&&$entry['created']<=$now&&
                $entry['expires']>$now&&$entry['expires']<=$scope['valid_until'])return $entry['value'];
        }
    }catch(Throwable $e){}
    return null;
}
function veda_solar_cache_write(array $scope,string $key,array $value): bool {
    $now=veda_solar_cache_now($scope);$expires=min($scope['valid_until'],$now+VEDA_SOLAR_CACHE_TTL);
    try{
        $raw=json_encode(['format'=>1,'key'=>$key,'created'=>$now,'expires'=>$expires,
            'sha256'=>cms_calculation_digest([$key,$now,$expires,$value]),'value'=>$value],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if(strlen($raw)>VEDA_SOLAR_CACHE_BYTES)return false;
        $dir=veda_solar_cache_dir(true);if($dir===null)return false;
        $mask=umask(0077);
        try{$lock=sps_storage_lock($dir.'/write.lock',true,false,true,true);}
        finally{umask($mask);}
        if($lock===null)return false;
        try{
            $target=null;$vacant=null;$oldest=null;$oldestTime=PHP_INT_MAX;
            foreach(veda_solar_cache_slots($dir,$key) as $path){
                if(is_link($path)||(file_exists($path)&&cms_file_regular_stat($path)===null))continue;
                $entry=veda_solar_cache_entry($path);
                if($entry!==null&&$entry['key']===$key){$target=$path;break;}
                if($entry===null||$entry['expires']<=$now||$entry['created']>$now){$vacant??=$path;continue;}
                if($entry['created']<$oldestTime){$oldestTime=$entry['created'];$oldest=$path;}
            }
            $target??=$vacant??$oldest;if($target===null)return false;
            veda_solar_cache_now($scope);
            sps_storage_atomic($target,$raw);
            $stat=cms_file_regular_stat($target);
            return $stat!==null&&($stat['mode']&0077)===0&&$stat['size']===strlen($raw);
        }finally{fclose($lock);}
    }catch(Throwable $e){return false;}
}
function veda_solar_cache_stats(): array {return ['hits'=>0,'computed'=>0,'stored'=>0];}
// Both cold and warm paths pass the identical caller's typed and
// source/epoch/geometry validation before any value is presented. A damaged
// entry is a miss; an invalid freshly computed value is a real failure.
// Optional codecs let a section retain only derived rows, never raw locations.
function veda_solar_cache_resolve(?array $scope,array $query,callable $produce,callable $validate,
    array &$stats,?callable $encode=null,?callable $decode=null): array {
    $key=$scope===null?null:veda_solar_cache_key($scope,$query);
    if($key!==null){
        $cached=veda_solar_cache_read($scope,$key);
        if($cached!==null){
            try{$result=$validate($decode===null?$cached:$decode($cached));}
            catch(Throwable $e){$result=null;}
            if($result!==null){veda_solar_cache_now($scope);++$stats['hits'];return $result;}
        }
    }
    ++$stats['computed'];$reply=$produce();$result=$validate($reply);
    if($key!==null&&veda_solar_cache_write($scope,$key,$encode===null?$reply:$encode($result)))++$stats['stored'];
    return $result;
}
