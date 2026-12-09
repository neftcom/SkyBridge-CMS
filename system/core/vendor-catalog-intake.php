<?php
// SPDX-License-Identifier: MIT
// The published catalogue is discovery metadata. Download only a registered,
// independently pinned generic archive; never install or activate it here.
require_once __DIR__.'/vendor-preparation.php';
require_once __DIR__.'/package-catalog.php';

function cms_vendor_catalog_state(array $row): string {
    $id=$row['id']??null;$version=$row['version']??null;
    if(!cms_package_id($id)||strlen($id)>128||!cms_vendor_generic_package_supported($id)||
        !cms_package_version($version)||strlen($version)>128||
        ($row['file']??null)!==$id.'-'.$version.'.zip'||
        ($row['core_api']??null)!==CMS_VENDOR_API||!is_int($row['bytes']??null)||
        $row['bytes']<1||$row['bytes']>CMS_VENDOR_ARCHIVE_LIMIT||
        !cms_package_digest($row['sha256']??null)||!cms_package_text($row['upstream_version']??null)||
        strlen($row['upstream_version'])>128||!cms_package_text($row['license']??null))return 'unsupported';
    return cms_vendor_preparation_pinned($row)?'ready':'unpinned';
}
function cms_vendor_catalog_selection($id,$version,$sha,?callable $read=null): array {
    if(!cms_package_id($id)||strlen($id)>128||!cms_package_version($version)||strlen($version)>128||
        !cms_package_digest($sha)||!cms_vendor_generic_package_supported($id))throw new DomainException('mt_stale');
    foreach(cms_package_catalog_read('vendor',$read) as $row) {
        if($row['id']===$id&&$row['version']===$version&&hash_equals($row['sha256'],$sha)) {
            if(cms_vendor_catalog_state($row)!=='ready')throw new DomainException('mt_stale');
            return $row;
        }
    }
    throw new DomainException('mt_stale');
}
function cms_vendor_catalog_match(array $row,array $review): array {
    // These are all the catalogue fields that bind the actual archive.
    foreach(['id','version','upstream_version','core_api','license','bytes','sha256'] as $key)
        if(!array_key_exists($key,$review)||$row[$key]!==$review[$key])throw new DomainException('mt_stale');
    $offer=cms_vendor_preparation_offer($review);
    if($offer===null||!cms_vendor_preparation_pinned($offer))throw new DomainException('mt_stale');
    return $offer;
}
function cms_vendor_prepare_catalog_archive(string $area,array $row,?callable $fetch=null): array {
    cms_vendor_preparation_area($area);
    if(cms_vendor_catalog_state($row)!=='ready')throw new DomainException('mt_stale');
    require_once dirname(__DIR__).'/admin-release.php';
    require_once dirname(__DIR__).'/storage-atomic.php';
    $lock=sps_storage_lock($area.'/catalog-download.lock',true,false,true);$stage=null;
    try {
        // Serialize downloads, but retain the existing preparation lock for
        // publication, discard and idempotent retry of the exact archive.
        if(cms_vendor_catalog_state($row)!=='ready')throw new DomainException('mt_stale');
        $stage=$area.'/.download-'.bin2hex(random_bytes(16));
        if(!mkdir($stage,0700))throw new RuntimeException('up_storage');
        $path=$stage.'/package.zip';
        sps_release_save_archive($path,['file'=>'vendor/'.$row['file'],'bytes'=>$row['bytes'],'sha256'=>$row['sha256']],$fetch);
        if(!chmod($path,0600))throw new RuntimeException('up_storage');
        $offer=cms_vendor_catalog_match($row,cms_vendor_zip_review($path));
        return cms_vendor_prepare_archive($area,$path,$offer);
    } finally {
        try {if($stage!==null&&is_dir($stage))cms_vendor_preparation_clean($stage);}
        finally {fclose($lock);}
    }
}
