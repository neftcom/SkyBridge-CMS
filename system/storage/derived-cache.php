<?php
require_once __DIR__.'/paths.php';
require_once __DIR__.'/media-location.php';
require_once dirname(__DIR__).'/core/media-identity.php';

// A processor chooses a policy, not a second cache implementation. Original
// file access must be checked by the caller before a derivative is read.
function sps_derived_cache_policy(string $processor): array {
    return match($processor) {
        'image'=>['namespace'=>'sps-image-v1','directory'=>'image-variants','extension'=>'~\.(?:jpe?g|png|webp)$~iD','max_bytes'=>20*1024*1024],
        'pdf'=>['namespace'=>'sps.pdf-text.v1','directory'=>'pdf-text','extension'=>'/\.pdf$/iD','max_bytes'=>64*1024*1024],
        default=>throw new InvalidArgumentException('Unknown derivative processor.')
    };
}
function sps_derived_cache_source(string $site,string $relative,string $processor): ?array {
    $policy=sps_derived_cache_policy($processor);
    if (!cms_media_relative_valid($relative)||!preg_match($policy['extension'],$relative)) return null;
    return cms_media_snapshot($site,static function(PDO $db)use($site,$relative,$policy){
        $row=cms_media_record_by_address($db,$relative);
        if (!$row||(int)$row['bytes']<1||(int)$row['bytes']>$policy['max_bytes']) return null;
        $key=hash('sha256',json_encode([$policy['namespace'],$relative,$row['sha256'],(int)$row['head_version']],JSON_THROW_ON_ERROR));
        static $projections=[];$slot=$site.':'.$key;
        $path=$projections[$slot]??=cms_media_materialize($db,$row,$site);
        return ['path'=>$path,'key'=>$key,'size'=>(int)$row['bytes']];
    });
}
function sps_derived_cache_dir(string $site,string $processor,bool $create=false): string {
    $dir=sps_data_path('cache/'.sps_derived_cache_policy($processor)['directory'],$site);
    if ($create&&!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir)) throw new RuntimeException('Derived cache unavailable.');
    if (file_exists($dir)&&(!is_dir($dir)||realpath($dir)!==$dir)) throw new RuntimeException('Invalid derived cache.');
    return $dir;
}
function sps_derived_cache_file(string $site,string $processor,array $source,string $variant=''): string {
    if (!is_string($source['key']??null)||!preg_match('/^[a-f0-9]{64}$/D',$source['key'])) throw new InvalidArgumentException('Invalid derived cache identity.');
    $suffix=match($processor) {
        'image'=>in_array($variant,['thumb','card','large'],true)?'-'.$variant.'.webp':throw new InvalidArgumentException('Invalid image variant.'),
        'pdf'=>$variant===''?'.txt':throw new InvalidArgumentException('Invalid text variant.'),
        default=>throw new InvalidArgumentException('Unknown derivative processor.')
    };
    return sps_derived_cache_dir($site,$processor).'/'.$source['key'].$suffix;
}
function sps_derived_cache_regular(string $path): bool {
    return cms_file_regular_stat($path)!==null;
}
