<?php
require_once __DIR__.'/blocks.php';
require_once __DIR__.'/accounts.php';
require_once __DIR__.'/account-directory.php';
require_once __DIR__.'/access-admin.php';
require_once __DIR__.'/hosts.php';
function cms_admin_pages(): array {
    require_once __DIR__.'/pages.php';
    $db=cms_page_db();$out=[];$used=[];
    // Only list metadata, never fetch the body of every page. Typed pages
    // have the same escaped name projection as cms_page_get().
    $rows=$db?$db->query('SELECT p.uid,p.slug,p.name,p.access,p.published,e.entry_id,e.title AS object_title,
        s.route_path,s.host_origin, a.type_key AS section_access
        FROM core_pages p LEFT JOIN core_content_pages cp ON cp.page_uid=p.uid
        LEFT JOIN core_content_entries e ON e.entry_id=cp.entry_id
        LEFT JOIN core_site_sections s ON s.page_uid=p.uid
        LEFT JOIN core_content_access a ON a.type_key=s.type_key ORDER BY p.position,p.uid'):[cms_page_seed()];
    $index=$GLOBALS['Config']->indexPage??'index';
    foreach($rows as $m) {
        $id=$m['slug'];
        if (!sps_page_slug_valid($id)||isset($used[$id])) throw new RuntimeException('Invalid or duplicate page address.');
        $used[$id]=true;
        $name=isset($m['entry_id'])?htmlspecialchars($m['object_title'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'):$m['name'];
        $address=$m['route_path']??('/'.($id===$index?'':rawurlencode($id)));
        if (isset($m['section_access'])) $address=($m['host_origin']??'').$address;
        $out[$m['uid']]=['id'=>$id,'label'=>html_entity_decode(strip_tags($name),ENT_QUOTES|ENT_HTML5,'UTF-8').' · '.$address,
            'public'=>(int)$m['access']===1&&(int)$m['published']===1];
    }
    return $out;
}
function cms_admin_account_save(array $post): int {
    $old=$post['old_login']??'';$login=cms_account_login($post['login']??null);$email=cms_account_email($post['email']??null);
    $password=$post['password']??null;if(!is_string($old)||!is_string($password))throw new InvalidArgumentException('Invalid account.');
    $birthday=$post['birthday']??'';
    if ($birthday!==''&&(!is_string($birthday)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$birthday,$parts)
        ||!checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])||$birthday>gmdate('Y-m-d')))
        throw new InvalidArgumentException(cms_t('account_birthday_invalid'));
    if ($old==='') {
        $hash=cms_account_password($password);
        return cms_transaction(cms_db(),static function(PDO $db) use($login,$email,$hash,$post,$birthday) {
            $id=cms_account_create_inside($db,$login,$email,$hash,isset($post['verified']));
            if ($birthday!=='') cms_query($db,"UPDATE core_accounts SET profile_json=json_set(profile_json,'$.birthday',?) WHERE id=?",[$birthday,$id]);
            return $id;
        });
    }
    $account=cms_account_get($old);
    if (!$account || $account->revision!==cms_block_int($post['revision']??0,1)) throw new DomainException('Account changed.');
    if (isset($post['birthday'])) $account->birthday=$birthday;
    $account->login=$login;$account->email=$email;
    if($password!=='')$account->password=cms_account_password($password);
    $account->emailChecked=isset($post['verified'])?1:0;
    $account->timeBan=isset($post['blocked'])?253402300799:0;
    if (!cms_account_save($old,$account)) throw new DomainException('Account changed.');
    return $account->id;
}
function cms_admin_account_delete(array $post): void {
    $login=cms_account_login($post['old_login']??null);$revision=cms_block_int($post['revision']??0,1);
    require_once __DIR__.'/personal-files.php';
    $db=cms_db();$row=cms_query($db,'SELECT id FROM core_accounts WHERE login=? AND revision=? AND id NOT IN (SELECT account_id FROM core_site_owner)',[$login,$revision])->fetch();
    if (!$row) throw new DomainException('Account changed.');
    $id=(int)$row['id'];$lock=sps_storage_lock(sps_private_area('file-locks').'/user-'.$id.'.lock',true);
    try {
        $files=cms_transaction($db,static function(PDO $db) use($id,$revision,$post) {
            $files=cms_query($db,'SELECT file_id FROM core_user_files WHERE account_id=?',[$id])->fetchAll(PDO::FETCH_COLUMN);
            if ($files&&($post['confirm_files']??null)!=='1') throw new DomainException(cms_t('j0533'));
            cms_query($db,'DELETE FROM core_user_files WHERE account_id=?',[$id]);
            if (cms_query($db,'DELETE FROM core_accounts WHERE id=? AND revision=? AND id NOT IN (SELECT account_id FROM core_site_owner)',[$id,$revision])->rowCount()!==1) throw new DomainException('Account changed.');
            return $files;
        });
        foreach($files as $file) {
            $path=cms_personal_path($file);
            if (is_file($path)&&!unlink($path)) error_log('CMS: private file cleanup required');
        }
    } finally {fclose($lock);}
}
function cms_admin_hosts(): array {
    return cms_db_exists()?cms_db()->query('SELECT h.* FROM core_site_hosts h WHERE NOT EXISTS(SELECT 1 FROM core_site_sections s WHERE s.host_origin=h.origin) ORDER BY h.origin')->fetchAll():[];
}
function cms_admin_snapshots(): array {
    $dir=sps_data_path('private/core-backups');
    if(!is_dir($dir))return [];
    $out=[];
    foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f) if(!$f->isLink()&&$f->isFile()&&preg_match('/^core-\d{8}-\d{6}-[a-f0-9]{12}\.sqlite3$/D',$f->getFilename()))
        $out[]=['name'=>$f->getFilename(),'bytes'=>$f->getSize()];
    usort($out,static fn($a,$b)=>strcmp($b['name'],$a['name']));return $out;
}
function cms_admin_snapshot_download($name): never {
    if (!is_string($name)||!preg_match('/^core-\d{8}-\d{6}-[a-f0-9]{12}\.sqlite3$/D',$name)) {http_response_code(404);exit;}
    $path=sps_data_path('private/core-backups/'.$name);
    if(!is_file($path)||realpath($path)!==$path){http_response_code(404);exit;}
    header('Content-Type: application/vnd.sqlite3');
    header('Content-Disposition: attachment; filename="'.$name.'"');
    header('Content-Length: '.filesize($path));header('Cache-Control: no-store');
    readfile($path);exit;
}

function cms_admin_content_block_fields(array $fields,array $config,array $policy): array {
    foreach ($fields as &$field) {
        if ($field['key']==='feed_format') {
            $field['feed_controls']=cms_content_feed_controls($config,$policy);
        } elseif ($field['type']==='select'&&isset($field['options'])) {
            $options=cms_function_local_options($field['key'],(string)$field['value'],$field['options'],$policy);
            if ($options!==$field['options']) $field['empty']=false;
            $field['options']=$options;
        }
    }
    unset($field);return $fields;
}
function cms_admin_block_forms(array $blocks,array $types,array $policy=[]): array {
    $next=0;
    foreach($blocks as $b) $next=max($next,(int)$b['position']+1);
    $forms=$blocks;
    foreach($types as $id=>$type) $forms[]=['id'=>0,'module_id'=>$id,'revision'=>0,'position'=>$next,'enabled'=>1,'config'=>[]];
    foreach($forms as &$b) {
        $type=$types[$b['module_id']]??null;
        $b['editable']=$type!==null;$b['label']=$type['label']??$b['module_id'];
        $b['fields']=$type===null?[]:cms_block_field_models($type,$b['config']);
        if ($b['module_id']==='@content') $b['fields']=cms_admin_content_block_fields($b['fields'],$b['config'],$policy);
        $b['functions']=$type['functions']??[];
    }
    unset($b);return $forms;
}
