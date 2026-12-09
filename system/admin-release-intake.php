<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/admin-release.php';
require_once __DIR__.'/update-agent.php';
const SPS_FOLDER_UPLOAD_LIMIT=268435456;
// A deployment-owned digest, not a value accepted from the browser or a ZIP.
function sps_release_folder_pin(): ?string {
    $pin=getenv('SKYBRIDGE_FOLDER_PACKAGE_SHA256');
    return is_string($pin)&&preg_match('/^[a-f0-9]{64}$/D',$pin)?$pin:null;
}
function sps_release_candidate_offer(string $raw): array {
    $offer=sps_release_offer($raw);
    if(array_key_exists('transition',$offer)||($offer['status']??null)!=='candidate'||$offer['bytes']>SPS_FOLDER_UPLOAD_LIMIT||
        !is_string($offer['source_commit']??null)||!preg_match('/^[a-f0-9]{40}$/D',$offer['source_commit']))
        throw new RuntimeException('up_offline');
    return array_intersect_key($offer,array_flip(['build','version','file','bytes','sha256','changes','status','source_commit']));
}
function sps_release_folder_authorized(string $site,$sha): bool {
    $pin=sps_release_folder_pin();
    foreach(['.cms-update-agent','.cms-update-fence'] as $name)
        if(file_exists($site.'/'.$name)||is_link($site.'/'.$name)) return false;
    return $pin!==null&&is_string($sha)&&hash_equals($pin,$sha);
}
// Check the manually selected modern folder package in private staging before
// making any launcher executable through the web server. The trusted pin is
// still the authorization, not a signature supplied by the archive itself.
function sps_release_folder_identity(string $stage,int|string $current,?array $offer=null): void {
    $meta=$stage.'/release.json';$payload=$stage.'/release.zip';
    if(filesize($meta)>4194304) throw new RuntimeException('up_offline');
    $m=json_decode(file_get_contents($meta),true,64,JSON_THROW_ON_ERROR);
    if(!is_array($m)||!is_string($m['zip']??null)||!hash_equals($m['zip'],hash_file('sha256',$payload))||
        !is_int($m['base']??null)||!is_int($m['target']??null)||$m['base']>$m['target']) throw new RuntimeException('up_offline');
    $zip=new ZipArchive();
    if($zip->open($payload,ZipArchive::RDONLY|ZipArchive::CHECKCONS)!==true) throw new RuntimeException('up_offline');
    try {
        $raw=$zip->getFromName('VERSION',257);
        if(!is_string($raw)) throw new RuntimeException('up_offline');
        $id=cms_release_identity_parse($raw);
        if(cms_build_compare($id['build'],$current)<=0||($m['version']??null)!==$id['version']||
            ($offer!==null&&($id['build']!==$offer['build']||$id['version']!==$offer['version']))) throw new RuntimeException('mt_stale');
    } finally {$zip->close();}
}
function sps_release_receive_folder(string $site,array $file,int|string $current): void {
    if(($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))
        throw new RuntimeException('mt_upload_error');
    $path=$file['tmp_name'];$bytes=filesize($path);$sha=hash_file('sha256',$path);
    if(!is_int($bytes)||$bytes<1||$bytes>SPS_FOLDER_UPLOAD_LIMIT||!sps_release_folder_authorized($site,$sha))
        throw new RuntimeException('mt_wrong_sha');
    sps_release_stage_folder($site,static function($archive)use($path,$sha,$bytes){
        $in=fopen($path,'rb');if(!$in) throw new RuntimeException('mt_upload_error');
        try {
            sps_release_save_archive($archive,['file'=>'upload.zip','sha256'=>$sha,'bytes'=>$bytes],
                static function($name,$limit,$write)use($in){
                    while(!feof($in)) {$chunk=fread($in,65536);if($chunk===false||($chunk===''&&!feof($in))) throw new RuntimeException('mt_upload_error');$write($chunk);}
                });
        } finally {fclose($in);}
        if(!sps_release_folder_authorized($site,$sha)) throw new RuntimeException('mt_stale');
    },static function($stage)use($site,$current,$sha){
        if(!sps_release_folder_authorized($site,$sha)) throw new RuntimeException('mt_stale');
        sps_release_folder_identity($stage,$current);
    });
}
function sps_release_download_candidate(string $site,array $offer,int|string $current): void {
    if(!sps_release_folder_authorized($site,$offer['sha256'])||cms_build_compare($offer['build'],$current)<=0)
        throw new RuntimeException('mt_stale');
    sps_release_stage_folder($site,static fn($archive)=>sps_release_save_archive($archive,$offer),
        static function($stage)use($site,$current,$offer){
            if(!sps_release_folder_authorized($site,$offer['sha256'])) throw new RuntimeException('mt_stale');
            sps_release_folder_identity($stage,$current,$offer);
        });
}
