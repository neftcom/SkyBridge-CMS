<?php
require_once __DIR__.'/access.php';
require_once __DIR__.'/files.php';
require_once dirname(__DIR__).'/user-session.php';
require_once dirname(__DIR__).'/content-backup.php';

// File identities are opaque. A module or a visitor cannot supply a disk path.
function cms_personal_id($id): string {
    if (!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new DomainException('File unavailable.');
    return $id;
}
function cms_personal_path(string $id): string {
    return sps_data_path('private/user-files/'.cms_personal_id($id));
}
function cms_personal_actor(PDO $db,string $permission): int {
    $user=sps_user_session_user($_COOKIE['__Host-cms_user']??null);
    if (!defined('HTTPS')||!HTTPS||!$user->authorized||!is_int($user->id)||!cms_access_allowed($db,$user->id,$permission))
        throw new DomainException(cms_t('access_denied'));
    return $user->id;
}
function cms_personal_usage(PDO $db,int $id): int {
    return (int)cms_query($db,'SELECT coalesce(sum(bytes),0) FROM core_user_files WHERE account_id=?',[$id])->fetchColumn();
}
function cms_personal_row(PDO $db,int $owner,string $id): array {
    $row=cms_query($db,'SELECT * FROM core_user_files WHERE file_id=? AND account_id=?',[cms_personal_id($id),$owner])->fetch();
    if (!$row) throw new DomainException(cms_t('access_denied'));
    return $row;
}
function cms_personal_model(?object $user,int $number=1): ?array {
    if (!cms_user_can($user,'files.private')) return null;
    $db=cms_db();$id=$user->id;$size=30;
    $count=(int)cms_query($db,'SELECT count(*) FROM core_user_files WHERE account_id=?',[$id])->fetchColumn();
    $pages=max(1,(int)ceil($count/$size));$number=min(max($number,1),$pages);
    $rows=cms_query($db,'SELECT file_id,name,bytes FROM core_user_files WHERE account_id=? ORDER BY created_at DESC,file_id LIMIT ? OFFSET ?',[$id,$size,($number-1)*$size])->fetchAll();
    foreach($rows as &$row) $row['href']=cms_local_path('/account.php?download='.$row['file_id']);
    unset($row);
    return ['items'=>$rows,'number'=>$number,'pages'=>$pages,'used'=>cms_personal_usage($db,$id),'quota'=>cms_access_quota($db,$id),
        'upload'=>cms_file_upload_model('user','personal-file',false,'file')];
}
function cms_personal_upload(array $file): void {
    cms_user_require_post();
    cms_file_require_upload('user');
    $v=cms_file_upload_validate($file,'file');
    if ($v['bytes']>cms_file_policy()['max_file_bytes']) throw new LengthException('File exceeds the upload policy.');
    $name=$v['name'];
    if ($name===''||$name==='.'||$name==='..'||preg_match('/[\x00-\x1f\x7f]/',$name)) throw new InvalidArgumentException('Invalid file name.');
    $db=cms_db();$owner=cms_personal_actor($db,'files.upload');
    // The bootstrap may already hold a backup gate for an owner session;
    // the visitor path never shares the public-library upload identity.
    $gate=sps_backup_lock(false);$lock=null;$path=null;$created=false;
    try {
        $lock=sps_storage_lock(sps_private_area('file-locks').'/user-'.$owner.'.lock',true);
        cms_transaction($db,static function(PDO $db) use($owner,$name,$v,&$path,&$created) {
            if (cms_personal_actor($db,'files.upload')!==$owner||!cms_access_allowed($db,$owner,'files.private')) throw new DomainException(cms_t('access_denied'));
            cms_file_require_upload('user');
            $quota=cms_access_quota($db,$owner);$used=cms_personal_usage($db,$owner);
            if ($quota===0||$used>$quota||$v['bytes']>$quota-$used) throw new DomainException(cms_t('quota_exceeded'));
            sps_private_area('user-files');$id=bin2hex(random_bytes(16));$path=cms_personal_path($id);
            if (file_exists($path)||is_link($path)) throw new RuntimeException('File identity collision.');
            $mask=umask(0077);
            try {
                if (!move_uploaded_file($v['tmp'],$path)) throw new RuntimeException('File could not be stored.');
                $created=true;
                if (!chmod($path,0600)||filesize($path)!==$v['bytes']||hash_file('sha256',$path)!==$v['digest']) throw new RuntimeException('File verification failed.');
            } finally {umask($mask);}
            cms_query($db,'INSERT INTO core_user_files(file_id,account_id,name,mime,bytes,sha256,created_at) VALUES(?,?,?,?,?,?,?)',
                [$id,$owner,$name,$v['mime'],$v['bytes'],$v['digest'],time()]);
        });
    } catch(Throwable $e) {
        if ($created&&is_string($path)&&is_file($path)&&!unlink($path)) error_log('CMS: private upload cleanup required');
        throw $e;
    } finally {if(is_resource($lock)) fclose($lock);fclose($gate);}
}
function cms_personal_delete($id): void {
    cms_user_require_post();$id=cms_personal_id($id);$db=cms_db();
    $owner=cms_personal_actor($db,'files.private');
    $gate=sps_backup_lock(false);$lock=null;
    try {
        $lock=sps_storage_lock(sps_private_area('file-locks').'/user-'.$owner.'.lock',true);
        cms_transaction($db,static function(PDO $db) use($owner,$id) {
            if (cms_personal_actor($db,'files.private')!==$owner) throw new DomainException(cms_t('access_denied'));
            cms_personal_row($db,$owner,$id);
            cms_query($db,'DELETE FROM core_user_files WHERE file_id=? AND account_id=?',[$id,$owner]);
        });
        // The metadata revocation is committed before removing bytes.
        // On interruption an orphan is private, not accessible or billable.
        $path=cms_personal_path($id);
        if (is_file($path)&&!unlink($path)) error_log('CMS: private file cleanup required');
    } finally {if(is_resource($lock)) fclose($lock);fclose($gate);}
}
function cms_personal_download($id): never {
    if (!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true)) throw new DomainException(cms_t('access_denied'));
    $db=cms_db();$owner=cms_personal_actor($db,'files.private');$id=cms_personal_id($id);
    $lock=sps_storage_lock(sps_private_area('file-locks').'/user-'.$owner.'.lock',false);
    try {
        $row=cms_personal_row($db,$owner,$id);
        $path=cms_personal_path($id);
        if (realpath($path)!==$path||!is_file($path)||(fileperms($path)&0077)!==0||filesize($path)!==(int)$row['bytes']||!($in=fopen($path,'rb'))) throw new DomainException(cms_t('access_denied'));
        header('Content-Type: application/octet-stream');
        header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($row['name']));
        header('Content-Length: '.$row['bytes']);header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
        try {
            if (($_SERVER['REQUEST_METHOD']??'')==='GET') {
                while(ob_get_level()>0) ob_end_clean();
                fpassthru($in);
            }
        } finally {fclose($in);}
    } finally {fclose($lock);}
    exit;
}
