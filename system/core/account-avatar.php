<?php
// One small private derivative per account; no original upload, public media
// URL or executable content is retained. The account's DB backup includes it.
require_once __DIR__.'/account-lifecycle.php';
require_once __DIR__.'/files.php';

const CMS_ACCOUNT_AVATAR_EDGE=160;
function cms_account_avatar_decode($encoded): ?string {
    if (!is_string($encoded)||$encoded===''||strlen($encoded)>180000) return null;
    $raw=base64_decode($encoded,true);
    if (!is_string($raw)||strlen($raw)>135000) return null;
    $info=@getimagesizefromstring($raw);
    return $info&&$info['mime']==='image/png'&&$info[0]===CMS_ACCOUNT_AVATAR_EDGE&&$info[1]===CMS_ACCOUNT_AVATAR_EDGE?$raw:null;
}
function cms_account_avatar_normalize(string $path): string {
    if (!function_exists('imagecreatefromstring')||!function_exists('imagepng')||!function_exists('imagecreatetruecolor'))
        throw new RuntimeException('Avatar image processing unavailable.');
    $info=@getimagesize($path);$size=filesize($path);
    if (!$info||!in_array($info['mime'],['image/png','image/jpeg','image/webp','image/gif'],true)||
        !$size||$size>cms_file_policy()['max_file_bytes']||min($info[0],$info[1])<1||
        8.0*$info[0]*$info[1]+2.0*$size+16*1024*1024>sps_image_memory_budget())
        throw new InvalidArgumentException('Invalid avatar image or image exceeds the decoder memory budget.');
    $bytes=file_get_contents($path);$src=is_string($bytes)?@imagecreatefromstring($bytes):false;unset($bytes);
    if (!$src||imagesx($src)!==$info[0]||imagesy($src)!==$info[1])
        throw new InvalidArgumentException('Invalid avatar image.');
    $edge=CMS_ACCOUNT_AVATAR_EDGE;$dst=imagecreatetruecolor($edge,$edge);
    if (!$dst) throw new RuntimeException('Avatar image processing unavailable.');
    imagealphablending($dst,false);imagesavealpha($dst,true);
    $side=min($info[0],$info[1]);
    if (!imagecopyresampled($dst,$src,0,0,intdiv($info[0]-$side,2),intdiv($info[1]-$side,2),$edge,$edge,$side,$side))
        throw new RuntimeException('Avatar image processing failed.');
    ob_start();
    try {
        if (!imagepng($dst,null,6)) throw new RuntimeException('Avatar image encoding failed.');
        $png=ob_get_contents();
    } finally {ob_end_clean();}
    $encoded=base64_encode($png);
    if (cms_account_avatar_decode($encoded)!==$png) throw new RuntimeException('Invalid avatar derivative.');
    return $encoded;
}
function cms_account_avatar_upload(array $file,bool $owner): string {
    cms_file_require_upload($owner?'admin':'user');
    $v=cms_file_upload_validate($file,'image');
    return cms_account_avatar_normalize($v['tmp']);
}
function cms_account_avatar_write_inside(PDO $db,int $id,bool $owner,array $post,?string $encoded): void {
    if (!$db->inTransaction()) throw new LogicException('Account transaction required.');
    $row=cms_account_self_row($db,$id,$owner);cms_account_self_revision($row,$post);
    $profile=cms_account_self_profile($row);$profile['data']??=[];
    if ($encoded===null) unset($profile['data']['avatar_png']);
    else {
        cms_file_require_upload($owner?'admin':'user');
        if (cms_account_avatar_decode($encoded)===null) throw new InvalidArgumentException('Invalid avatar derivative.');
        $profile['data']['avatar_png']=$encoded;
    }
    if (cms_query($db,'UPDATE core_accounts SET profile_json=?,revision=revision+1 WHERE id=? AND revision=?',
        [json_encode((object)$profile,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id,(int)$row['revision']])->rowCount()!==1)
        throw new DomainException(cms_t('settings_conflict'));
}
function cms_account_avatar_read(PDO $db,int $id,bool $owner): ?string {
    $profile=cms_account_self_profile(cms_account_self_row($db,$id,$owner));
    return cms_account_avatar_decode($profile['data']['avatar_png']??null);
}
