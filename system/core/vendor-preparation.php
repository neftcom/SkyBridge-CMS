<?php
// SPDX-License-Identifier: MIT
// Private package preparation is deliberately not installation, registration,
// an execution grant or a write to the deployed vendor directory.
require_once __DIR__.'/vendor-package.php';
require_once __DIR__.'/vendor-registry.php';

function cms_vendor_preparation_offer(array $review): ?array {
    $id=$review['id']??null;
    if(!cms_package_id($id)||!isset(cms_vendor_registry()['vendors'][$id])||
        !cms_package_version($review['version']??null)||strlen($review['version'])>128||
        !cms_package_text($review['upstream_version']??null)||strlen($review['upstream_version'])>128||
        !cms_package_digest($review['sha256']??null)||!is_int($review['bytes']??null)||
        $review['bytes']<1||$review['bytes']>CMS_VENDOR_ARCHIVE_LIMIT||
        ($review['status']??null)!=='REVIEWED_NOT_QUALIFIED')return null;
    return ['id'=>$id,'version'=>$review['version'],'upstream_version'=>$review['upstream_version'],
        'sha256'=>$review['sha256'],'bytes'=>$review['bytes'],
        'registry'=>hash('sha256',json_encode(cms_vendor_registry()['vendors'][$id],JSON_THROW_ON_ERROR))];
}
function cms_vendor_preparation_pinned(array $offer,?string $raw=null): bool {
    $raw??=getenv('SKYBRIDGE_VENDOR_PINS')?:'{}';
    try {$pins=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}
    catch(Throwable $e){return false;}
    if(!is_array($pins)||count($pins)>256)return false;
    foreach($pins as $id=>$pin)if(!cms_package_id($id)||!cms_package_digest($pin))return false;
    $id=$offer['id']??null;
    return cms_package_id($id)&&isset(cms_vendor_registry()['vendors'][$id])&&
        cms_package_digest($offer['sha256']??null)&&isset($pins[$id])&&hash_equals($pins[$id],$offer['sha256']);
}
function cms_vendor_preparation_area(string $area): void {
    if(realpath($area)!==$area||!is_dir($area)||(fileperms($area)&0077)!==0)
        throw new RuntimeException('Invalid private vendor preparation area.');
}
function cms_vendor_preparation_read(string $area,string $id): ?array {
    if(!cms_package_id($id))throw new InvalidArgumentException('Invalid vendor ID.');
    $dir=$area.'/'.$id;
    if(!file_exists($dir)&&!is_link($dir))return null;
    cms_vendor_preparation_area($area);cms_vendor_preparation_area($dir);
    $receipt=cms_vendor_read_json($dir.'/prepared.json',16384);
    if(count($receipt)!==7||($receipt['id']??null)!==$id||
        !cms_package_version($receipt['version']??null)||!cms_package_text($receipt['upstream_version']??null)||
        !cms_package_digest($receipt['sha256']??null)||!cms_package_digest($receipt['registry']??null)||
        !is_int($receipt['bytes']??null)||($receipt['status']??null)!=='PREPARED_NOT_INSTALLED'||
        cms_vendor_archive_size($dir.'/package.zip')!==$receipt['bytes'])
        throw new RuntimeException('Invalid prepared vendor receipt.');
    return $receipt;
}
function cms_vendor_preparation_list(string $area): array {
    if(!file_exists($area)&&!is_link($area))return ['rows'=>[],'issues'=>[]];
    cms_vendor_preparation_area($area);
    $rows=[];$issues=[];
    foreach(cms_vendor_registry()['vendors'] as $id=>$_) {
        try {$row=cms_vendor_preparation_read($area,$id);if($row!==null)$rows[$id]=$row;}
        catch(Throwable $e){$issues[]=$id;}
    }
    return ['rows'=>$rows,'issues'=>$issues];
}
// The caller owns an exclusive private-area lock. Copy exactly the reviewed
// archive and check its digest again before publishing the private receipt.
function cms_vendor_preparation_copy(string $source,string $dest,array $offer): void {
    $input=fopen($source,'rb');
    if($input===false)throw new RuntimeException('Cannot open reviewed vendor archive.');
    $out=fopen($dest,'xb');
    if($out===false){fclose($input);throw new RuntimeException('Cannot create private vendor archive.');}
    try {
        if(!chmod($dest,0600))throw new RuntimeException('Cannot protect vendor archive.');
        $hash=hash_init('sha256');$count=0;
        while(!feof($input)) {
            $chunk=fread($input,65536);
            if($chunk===false||($chunk===''&&!feof($input)))throw new RuntimeException('Vendor read failed.');
            $count+=strlen($chunk);
            if($count>$offer['bytes']||fwrite($out,$chunk)!==strlen($chunk))
                throw new RuntimeException('Vendor copy differs.');
            hash_update($hash,$chunk);
        }
        if($count!==$offer['bytes']||!hash_equals($offer['sha256'],hash_final($hash))||!fflush($out)||!fsync($out))
            throw new RuntimeException('Vendor copy differs.');
    } finally {fclose($input);fclose($out);}
}
function cms_vendor_preparation_clean(string $dir): void {
    cms_vendor_preparation_area($dir);
    foreach(scandir($dir)?:[] as $name) {
        if($name==='.'||$name==='..')continue;
        if(!in_array($name,['package.zip','prepared.json'],true)||is_link($dir.'/'.$name)||!is_file($dir.'/'.$name))
            throw new RuntimeException('Unexpected file in private vendor preparation.');
    }
    foreach(['package.zip','prepared.json'] as $name)
        if(is_file($dir.'/'.$name)&&!unlink($dir.'/'.$name))throw new RuntimeException('Private vendor cleanup failed.');
    if(!rmdir($dir))throw new RuntimeException('Private vendor cleanup failed.');
}
function cms_vendor_prepare_archive(string $area,string $path,array $offer): array {
    cms_vendor_preparation_area($area);
    if(!cms_vendor_preparation_pinned($offer)||cms_vendor_archive_size($path)!==($offer['bytes']??null))
        throw new DomainException('mt_wrong_sha');
    $hash=hash_file('sha256',$path);
    if(!is_string($hash)||!hash_equals($offer['sha256'],$hash))throw new DomainException('mt_wrong_sha');
    $review=cms_vendor_preparation_offer(cms_vendor_zip_review($path));
    if($review===null||$review!==$offer)throw new DomainException('mt_stale');
    require_once dirname(__DIR__).'/storage-atomic.php';
    $lock=sps_storage_lock($area.'/control.lock',true,false,true);$stage=null;
    try {
        if(!cms_vendor_preparation_pinned($offer))throw new DomainException('mt_stale');
        $id=$offer['id'];$target=$area.'/'.$id;$receipt=$offer+['status'=>'PREPARED_NOT_INSTALLED'];
        $old=cms_vendor_preparation_read($area,$id);
        if($old!==null) {
            $current=hash_file('sha256',$target.'/package.zip');
            if($old===$receipt&&is_string($current)&&hash_equals($offer['sha256'],$current))return $old;
            throw new DomainException('up_existing');
        }
        $stage=$area.'/.prepare-'.bin2hex(random_bytes(16));
        if(!mkdir($stage,0700))throw new RuntimeException('Cannot create private vendor stage.');
        cms_vendor_preparation_copy($path,$stage.'/package.zip',$offer);
        $raw=json_encode($receipt,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $out=fopen($stage.'/prepared.json','xb');
        if($out===false)throw new RuntimeException('Cannot create vendor receipt.');
        try {
            if(!chmod($stage.'/prepared.json',0600)||fwrite($out,$raw)!==strlen($raw)||!fflush($out)||!fsync($out))
                throw new RuntimeException('Cannot persist vendor receipt.');
        } finally {fclose($out);}
        if(file_exists($target)||is_link($target)||!rename($stage,$target))throw new DomainException('up_existing');
        $stage=null;
        return $receipt;
    } finally {
        try {if($stage!==null&&is_dir($stage))cms_vendor_preparation_clean($stage);}
        finally {fclose($lock);}
    }
}
function cms_vendor_prepare_discard(string $area,string $id,string $sha): void {
    cms_vendor_preparation_area($area);
    if(!cms_package_id($id)||!cms_package_digest($sha)||!isset(cms_vendor_registry()['vendors'][$id]))
        throw new DomainException('mt_stale');
    require_once dirname(__DIR__).'/storage-atomic.php';
    $lock=sps_storage_lock($area.'/control.lock',true,false,true);
    try {
        $row=cms_vendor_preparation_read($area,$id);
        if($row===null||!hash_equals($row['sha256'],$sha))throw new DomainException('mt_stale');
        $target=$area.'/'.$id;$trash=$area.'/.discard-'.bin2hex(random_bytes(16));
        if(!rename($target,$trash))throw new RuntimeException('Cannot detach private vendor archive.');
        cms_vendor_preparation_clean($trash);
    } finally {fclose($lock);}
}
