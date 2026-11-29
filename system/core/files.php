<?php
require_once __DIR__.'/locale.php';
require_once __DIR__.'/file-policy.php';
require_once dirname(__DIR__).'/editor-media.php';
require_once dirname(__DIR__).'/media-resume.php';

// The only HTTP upload controller delegates here. Request scope selects a
// registered storage contract, not an arbitrary filesystem path.
function cms_file_upload_validate(array $file,string $kind): array {
    if (!in_array($kind,['image','file'],true) || ($file['error'] ?? null)!==UPLOAD_ERR_OK ||
        !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name']) ||
        !is_string($file['name'] ?? null) || !preg_match('//u',$file['name']))
        throw new InvalidArgumentException(cms_mt('file_manager','bad_file'));
    $tmp=$file['tmp_name'];$bytes=filesize($tmp);[$limit]=sps_media_limits();
    if ($bytes===false || ($limit && $bytes>$limit)) throw new LengthException(cms_mt('file_manager','upload_file_limit'));
    $type=sps_editor_media_type($tmp,$kind);
    if (!$type) throw new InvalidArgumentException(cms_mt('file_manager','unsupported_file'));
    $digest=hash_file('sha256',$tmp);
    if (!is_string($digest)) throw new RuntimeException(cms_mt('file_manager','read_failed'));
    return ['tmp'=>$tmp,'bytes'=>$bytes,'name'=>basename(str_replace('\\','/',$file['name'])),'digest'=>$digest]+$type;
}
function cms_file_store_context(string $actor,array $post,array $file): array {
    cms_file_require_upload($actor);
    $scope=$post['scope'] ?? null;$kind=$post['kind'] ?? null;
    if (!is_string($scope) || !is_string($kind) || !sps_editor_media_scope($scope))
        throw new InvalidArgumentException(cms_mt('file_manager','unknown_upload'));
    $v=cms_file_upload_validate($file,$kind);
    $lockDir=sps_private_area('file-locks');
    $lock=sps_storage_lock($lockDir.'/'.$scope.'.lock',true);
    try {
        $dir=sps_editor_media_directory($scope);$name=sps_editor_media_name($v['digest'],$v['ext']);
        $exists=sps_editor_media_existing($dir.'/'.$name,$v['digest']);$relative='editor/'.$scope.'/'.$name;
        // Recheck policy after acquiring the lock: disabling uploads affects
        // new writes, including requests queued before the setting changed.
        cms_file_require_upload($actor);
        if (!$exists && !sps_store_upload($dir,$name,$v['tmp'])) throw new RuntimeException(cms_mt('file_manager','save_failed'));
        $data=['path'=>'/files/'.implode('/',array_map('rawurlencode',explode('/',$relative))),
            'name'=>$v['name'],'mime'=>$v['mime'],'bytes'=>$v['bytes']];
        return ['status'=>$exists?200:201,'data'=>$data];
    } finally {fclose($lock);}
}
function cms_file_upload_model(string $actor,string $id,bool $multiple=true,string $kind='file'): array {
    if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*$/D',$id) || !in_array($kind,['file','image'],true))
        throw new InvalidArgumentException(cms_t('form_invalid'));
    $accept=$kind==='image'?'.png,.jpg,.jpeg,.webp,.gif':'.pdf,.zip,.txt,.png,.jpg,.jpeg,.gif,.webp';
    return ['id'=>$id,'allowed'=>cms_file_upload_allowed($actor),'multiple'=>$multiple,'accept'=>$accept,'kind'=>$kind];
}
