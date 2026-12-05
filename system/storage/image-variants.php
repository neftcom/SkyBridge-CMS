<?php
require_once __DIR__.'/derived-cache.php';
// Cache is outside the media tree. The original remains the only authority for access.
function sps_image_presets(): array {return ['thumb'=>320,'card'=>720,'large'=>1440];}
function sps_image_variant_url(string $url,string $preset): string {
    if (!isset(sps_image_presets()[$preset])) throw new InvalidArgumentException('Unknown image preset');
    if (!preg_match('~^/files/[^?#]+\.(?:jpe?g|png|webp)$~iD',$url)) return $url;
    return $url.'?variant='.$preset;
}
function sps_image_variant_path(string $site,string $relative,$preset): ?string {
    if (!is_string($preset) || !isset(sps_image_presets()[$preset])) return null;
    $source=sps_derived_cache_source($site,$relative,'image');
    return $source===null?null:sps_image_variant_cached_path($site,$source,$preset);
}
function sps_image_variant_cached_path(string $site,array $source,string $preset): ?string {
    if (!isset(sps_image_presets()[$preset])) return null;
    $file=sps_derived_cache_file($site,'image',$source,$preset);
    if (!sps_derived_cache_regular($file)) return null;
    $bytes=@filesize($file);$info=@getimagesize($file);$edge=sps_image_presets()[$preset];
    if (!$bytes || $bytes>=$source['size'] || !$info || ($info['mime'] ?? '')!=='image/webp'
        || min($info[0],$info[1])<1 || max($info[0],$info[1])>$edge) return null;
    return $file;
}
function sps_image_fit(int $width,int $height,int $edge): array {
    if ($width<1 || $height<1 || $edge<1) throw new InvalidArgumentException('Invalid image dimensions');
    $scale=min(1,$edge/max($width,$height));
    return [max(1,(int)round($width*$scale)),max(1,(int)round($height*$scale))];
}
// Skip animated sources: GIF is not eligible; APNG and animated WebP must
// never be flattened into a still. Scan PNG chunk headers, not decompressed data.
function sps_image_is_static(string $path,string $mime): bool {
    if ($mime==='image/jpeg') {
        if (!function_exists('exif_read_data')) return false;
        $exif=@exif_read_data($path,'IFD0',true);
        // Preserve original orientation unless the decoder can reproduce it.
        return (int)($exif['IFD0']['Orientation'] ?? 1)===1;
    }
    $in=cms_file_open_regular($path);if ($in===null) return false;
    try {
        if ($mime==='image/webp') {
            $head=fread($in,30);
            if (strlen($head)<21 || substr($head,0,4)!=='RIFF' || substr($head,8,4)!=='WEBP') return false;
            $chunk=substr($head,12,4);
            if ($chunk==='VP8X') return strlen($head)>=30 && (ord($head[20])&2)===0;
            return in_array($chunk,['VP8 ','VP8L'],true);
        }
        if ($mime!=='image/png' || fread($in,8)!=="\x89PNG\r\n\x1a\n") return false;
        $stat=fstat($in);if (!$stat) return false;$size=$stat['size'];
        for ($i=0;$i<100000;$i++) {
            $head=fread($in,8);if (strlen($head)!==8) return false;
            $len=unpack('N',substr($head,0,4))[1];$type=substr($head,4,4);
            if ($len>$size-ftell($in)-4) return false;
            if ($type==='acTL') return false;
            if ($type==='IEND') return $len===0;
            if (fseek($in,$len+4,SEEK_CUR)!==0) return false;
        }
        return false;
    } finally {fclose($in);}
}
function sps_image_memory_budget(): int {
    $raw=trim((string)ini_get('memory_limit'));
    if ($raw==='-1') return 128*1024*1024;
    if (!preg_match('/^(\d+)\s*([KMG]?)$/iD',$raw,$m)) return 0;
    $limit=(int)$m[1]*(1024**([''=>0,'K'=>1,'M'=>2,'G'=>3][strtoupper($m[2])]));
    return max(0,min(128*1024*1024,$limit-memory_get_usage(true)-16*1024*1024));
}
function sps_image_cache_used(string $dir): int {
    $sum=0;
    foreach(sps_derived_cache_entries($dir,'image') as $path=>$key) $sum+=(int)filesize($path);
    return $sum;
}
// Only authenticated uploads or the CLI call this function. Public reads never
// decode images. A busy cache or unsupported/oversized source is a safe fallback.
function sps_image_prepare(string $site,string $relative): array {
    if (!function_exists('imagewebp') || !function_exists('imagecreatetruecolor')) return ['state'=>'no-gd','created'=>0];
    $descriptor=sps_derived_cache_source($site,$relative,'image');
    if (!$descriptor) return ['state'=>'unsupported','created'=>0];
    $complete=true;
    foreach(sps_image_presets() as $name=>$edge)
        if (!sps_image_variant_cached_path($site,$descriptor,$name)) {$complete=false;break;}
    if ($complete&&sps_derived_cache_current($site,$relative,'image',$descriptor)) return ['state'=>'ready','created'=>0];
    $source=sps_derived_cache_source($site,$relative,'image',true);
    if (!$source) return ['state'=>'unsupported','created'=>0];
    $path=$source['path'];
    try {
    $info=@getimagesize($path);
    if (!$info || !in_array($info['mime'] ?? '',['image/jpeg','image/png','image/webp'],true)
        || $info[0]<1 || $info[1]<1 || max($info[0],$info[1])>8192 || $info[0]*$info[1]>16000000
        || (new finfo(FILEINFO_MIME_TYPE))->file($path)!==$info['mime']
        || !sps_image_is_static($path,$info['mime']))
        return ['state'=>'unsupported','created'=>0];
    if (8*$info[0]*$info[1]+16*1024*1024>sps_image_memory_budget()) return ['state'=>'memory','created'=>0];
    $pending=[];
    foreach(sps_image_presets() as $name=>$edge)
        if (max($info[0],$info[1])>$edge && !sps_image_variant_cached_path($site,$source,$name)) $pending[$name]=$edge;
    if (!$pending) return ['state'=>'ready','created'=>0];
    $dir=sps_derived_cache_dir($site,'image',true);$lock=sps_derived_cache_lock($site,'image');
    if ($lock===null) return ['state'=>'busy','created'=>0];
    $created=0;$image=null;
    try {
        $used=sps_image_cache_used($dir);$quota=256*1024*1024;
        if ($used>=$quota) return ['state'=>'quota','created'=>0];
        $decoder=match($info['mime']) {'image/jpeg'=>'imagecreatefromjpeg','image/png'=>'imagecreatefrompng','image/webp'=>'imagecreatefromwebp'};
        if (!function_exists($decoder) || !($image=@$decoder($path))) return ['state'=>'decode','created'=>0];
        foreach ($pending as $name=>$edge) {
            if (sps_image_variant_cached_path($site,$source,$name)) continue;
            [$w,$h]=sps_image_fit($info[0],$info[1],$edge);
            $canvas=imagecreatetruecolor($w,$h);
            if (!$canvas) break;
            $tmp=null;
            try {
                imagealphablending($canvas,false);imagesavealpha($canvas,true);
                imagefill($canvas,0,0,imagecolorallocatealpha($canvas,0,0,0,127));
                if (!imagecopyresampled($canvas,$image,0,0,0,0,$w,$h,$info[0],$info[1])) continue;
                $tmp=tempnam($dir,'.image-');
                if (!$tmp || dirname($tmp)!==$dir || !@imagewebp($canvas,$tmp,82)) continue;
                clearstatcache(true,$tmp);$bytes=filesize($tmp);$check=@getimagesize($tmp);
                if (!$bytes || !$check || $check[0]!==$w || $check[1]!==$h || $check['mime']!=='image/webp'
                    || $bytes>=$source['size'] || $used+$bytes>$quota) continue;
                if (!sps_derived_cache_current($site,$relative,'image',$source)) return ['state'=>'source-changed','created'=>$created];
                $dest=sps_derived_cache_file($site,'image',$source,$name);
                if (is_link($dest)) continue;
                if (@rename($tmp,$dest)) {$tmp=null;$used+=$bytes;++$created;}
            } finally {if ($tmp && is_file($tmp)) @unlink($tmp);imagedestroy($canvas);}
        }
        return ['state'=>'ready','created'=>$created];
    } finally {if ($image) imagedestroy($image);fclose($lock);}
    } finally {CmsMediaProjections::release($path);}
}
