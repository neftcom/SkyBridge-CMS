<?php
require_once __DIR__.'/paths.php';
require_once __DIR__.'/media-location.php';
require_once dirname(__DIR__).'/storage-atomic.php';
require_once dirname(__DIR__).'/core/media-identity.php';

// A processor chooses a policy, not a second cache implementation. Original
// file access must be checked by the caller before a derivative is read.
function sps_derived_cache_policy(string $processor): array {
    return match($processor) {
        'image'=>['namespace'=>'sps-image-v1','directory'=>'image-variants','lock'=>'build.lock','result'=>'/^(?<key>[a-f0-9]{64})-(?:thumb|card|large)\\.webp$/D','extension'=>'~\.(?:jpe?g|png|webp)$~iD','max_bytes'=>20*1024*1024],
        'pdf'=>['namespace'=>'sps.pdf-text.v1','directory'=>'pdf-text','lock'=>'write.lock','result'=>'/^(?<key>[a-f0-9]{64})\\.txt$/D','extension'=>'/\.pdf$/iD','max_bytes'=>64*1024*1024],
        'pdf-document'=>['namespace'=>'cms.pdf-layout.v1','directory'=>'pdf-documents','lock'=>'write.lock','result'=>'/^(?<key>[a-f0-9]{64})\\.json$/D','extension'=>'/\.pdf$/iD','max_bytes'=>64*1024*1024],
        'pdf-raster'=>['namespace'=>'cms.pdf-raster.v1','directory'=>'pdf-rasters','lock'=>'write.lock','result'=>'/^(?<key>[a-f0-9]{64})-p[1-9][0-9]{0,9}\\.png$/D','extension'=>'/\.pdf$/iD','max_bytes'=>64*1024*1024],
        default=>throw new InvalidArgumentException('Unknown derivative processor.')
    };
}
// Compute the cache key directly from an already resolved current version.
// This descriptor is not an authorization grant. Only generators need the
// verified original byte stream; a cache hit must not copy the whole payload.
function sps_derived_cache_descriptor(array $row,string $relative,string $processor): ?array {
    $policy=sps_derived_cache_policy($processor);
    if (!cms_media_relative_valid($relative)||!preg_match($policy['extension'],$relative)||
        (int)$row['bytes']<1||(int)$row['bytes']>$policy['max_bytes']) return null;
    return ['key'=>hash('sha256',json_encode([$policy['namespace'],$relative,$row['sha256'],(int)$row['head_version']],JSON_THROW_ON_ERROR)),
        'size'=>(int)$row['bytes']];
}
function sps_derived_cache_source(string $site,string $relative,string $processor,bool $materialize=false): ?array {
    $policy=sps_derived_cache_policy($processor);
    if (!cms_media_relative_valid($relative)||!preg_match($policy['extension'],$relative)) return null;
    return cms_media_snapshot($site,static function(PDO $db)use($site,$relative,$processor,$materialize){
        $row=cms_media_record_by_address($db,$relative);
        $source=$row?sps_derived_cache_descriptor($row,$relative,$processor):null;
        if ($source!==null&&$materialize) $source['path']=cms_media_materialize($db,$row,$site);
        return $source;
    });
}
function sps_derived_cache_current(string $site,string $relative,string $processor,array $source): bool {
    $live=sps_derived_cache_source($site,$relative,$processor);
    return $live!==null&&$live['key']===$source['key']&&$live['size']===$source['size'];
}
function sps_derived_cache_dir(string $site,string $processor,bool $create=false): string {
    $dir=sps_data_path('cache/'.sps_derived_cache_policy($processor)['directory'],$site);
    if ($create&&!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir)) throw new RuntimeException('Derived cache unavailable.');
    if (is_link($dir)||(file_exists($dir)&&(!is_dir($dir)||realpath($dir)!==$dir))) throw new RuntimeException('Invalid derived cache.');
    return $dir;
}
function sps_derived_cache_file(string $site,string $processor,array $source,string $variant=''): string {
    if (!is_string($source['key']??null)||!preg_match('/^[a-f0-9]{64}$/D',$source['key'])) throw new InvalidArgumentException('Invalid derived cache identity.');
    $suffix=match($processor) {
        'image'=>in_array($variant,['thumb','card','large'],true)?'-'.$variant.'.webp':throw new InvalidArgumentException('Invalid image variant.'),
        'pdf'=>$variant===''?'.txt':throw new InvalidArgumentException('Invalid text variant.'),
        'pdf-document'=>$variant===''?'.json':throw new InvalidArgumentException('Invalid document variant.'),
        'pdf-raster'=>preg_match('/^[1-9][0-9]{0,9}$/D',$variant)&&(int)$variant<=2147483647?'-p'.$variant.'.png':throw new InvalidArgumentException('Invalid PDF page.'),
        default=>throw new InvalidArgumentException('Unknown derivative processor.')
    };
    return sps_derived_cache_dir($site,$processor).'/'.$source['key'].$suffix;
}
function sps_derived_cache_regular(string $path): bool {
    return cms_file_regular_stat($path)!==null;
}

// Generators and maintenance use the same processor lock. No lock is taken
// by read-only consumers; a missing derivative is always a safe fallback.
function sps_derived_cache_lock(string $site,string $processor) {
    $dir=sps_derived_cache_dir($site,$processor,true);
    return sps_storage_lock($dir.'/'.sps_derived_cache_policy($processor)['lock'],true,false,true,true);
}
function sps_derived_cache_entries(string $dir,string $processor): Generator {
    $pattern=sps_derived_cache_policy($processor)['result'];
    if (!is_dir($dir)) return;
    if (is_link($dir)||realpath($dir)!==$dir) throw new RuntimeException('Invalid derived cache.');
    foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $entry) {
        $path=$entry->getPathname();
        if (!preg_match($pattern,$entry->getFilename(),$match)||!sps_derived_cache_regular($path)) continue;
        yield $path=>$match['key'];
    }
}
// Remove only recognized, regular derived artifacts. Never touch originals,
// unknown files, links or the lock. A missing database must fail closed.
function sps_derived_cache_clean(string $site,string $processor,bool $all=false): array {
    $dir=sps_derived_cache_dir($site,$processor);
    $report=['removed'=>0,'bytes'=>0,'kept'=>0];
    if (!is_dir($dir)) return $report;
    $lock=sps_derived_cache_lock($site,$processor);
    if ($lock===null) throw new RuntimeException('Derived cache is busy.');
    try {
        $live=[];
        if (!$all) {
            $inventory=cms_media_snapshot($site,static fn(PDO $db)=>cms_media_record_inventory($db,true));
            if ($inventory===null) throw new RuntimeException('Media inventory unavailable; cache not changed.');
            foreach($inventory as $relative=>$row) {
                $source=sps_derived_cache_descriptor($row,$relative,$processor);
                if ($source!==null) $live[$source['key']]=true;
            }
            unset($inventory);
        }
        foreach(sps_derived_cache_entries($dir,$processor) as $path=>$key) {
            if (isset($live[$key])) {++$report['kept'];continue;}
            $stat=cms_file_regular_stat($path);
            if ($stat===null) continue;
            if (!unlink($path)) throw new RuntimeException('Could not remove derivative.');
            ++$report['removed'];$report['bytes']+=(int)$stat['size'];
        }
        return $report;
    } finally {fclose($lock);}
}
