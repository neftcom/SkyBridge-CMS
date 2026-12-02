<?php
// The protected site owner has a separate sign-in and is excluded from all user views.
const CMS_DIRECTORY_USERS='id NOT IN (SELECT account_id FROM core_site_owner)';

function cms_directory_account(PDO $db,int $id): ?array {
    $row=cms_query($db,"SELECT id,login,email,email_checked,banned_until,revision,
        json_extract(profile_json,'$.birthday') AS birthday FROM core_accounts WHERE ".CMS_DIRECTORY_USERS.' AND id=?',[$id])->fetch();
    if (!$row) return null;
    $row['blocked']=$row['banned_until']>time();
    $row['individual']=cms_access_individual_enabled($db,$id);
    $row['roles']=cms_query($db,'SELECT role_id FROM core_account_roles WHERE account_id=?',[$id])->fetchAll(PDO::FETCH_COLUMN);
    $row['groups']=cms_query($db,'SELECT group_id FROM core_account_groups WHERE account_id=?',[$id])->fetchAll(PDO::FETCH_COLUMN);
    return $row;
}

function cms_directory_list(PDO $db,array $input,bool $search): array {
    $columns=['login'=>'login','email'=>'email','created'=>'created_at'];
    $order=is_string($input['order']??null)&&isset($columns[$input['order']])?$input['order']:'login';
    $direction=($input['dir']??'')==='desc'?'desc':'asc';
    $q=$search&&is_string($input['q']??null)?trim($input['q']):'';
    $where=CMS_DIRECTORY_USERS;$args=[];
    if ($search) {
        $where.=' AND (instr(lower(login),lower(?))>0 OR instr(lower(email),lower(?))>0)';
        $args=[$q,$q];
    }
    $total=$search&&$q===''?0:(int)cms_query($db,'SELECT count(*) FROM core_accounts WHERE '.$where,$args)->fetchColumn();
    $size=20;$pages=max(1,(int)ceil($total/$size));
    $page=max(1,min($pages,filter_var($input['p']??1,FILTER_VALIDATE_INT)?:1));
    $items=$total?cms_query($db,'SELECT id,login,email,email_checked,banned_until,created_at FROM core_accounts WHERE '.$where
        .' ORDER BY '.$columns[$order].' '.$direction.', id LIMIT ? OFFSET ?',[...$args,$size,($page-1)*$size])->fetchAll():[];
    return compact('items','total','order','direction','q','page','pages');
}

function cms_directory_statistics(PDO $db,int $days,int $now): array {
    $days=in_array($days,[1,7,30],true)?$days:7;
    $totals=cms_query($db,'SELECT count(*) AS total,
        count(*) FILTER (WHERE email_checked=1 AND banned_until<=? AND id IN
        (SELECT account_id FROM core_user_sessions WHERE expires_at>?)) AS active,
        count(*) FILTER (WHERE created_at>=?) AS recent
        FROM core_accounts WHERE '.CMS_DIRECTORY_USERS,[$now,$now,$now-$days*86400])->fetch();
    $dates=[];
    for ($i=0;$i<$days;$i++) $dates[gmdate('m-d',$now+$i*86400)]=$i;
    $slots=implode(',',array_fill(0,$days,'?'));
    $rows=cms_query($db,"SELECT id,login,substr(json_extract(profile_json,'$.birthday'),6) AS day FROM core_accounts
        WHERE ".CMS_DIRECTORY_USERS." AND substr(json_extract(profile_json,'$.birthday'),6) IN ($slots) ORDER BY login",array_keys($dates))->fetchAll();
    usort($rows,static fn($a,$b)=>$dates[$a['day']]<=>$dates[$b['day']]);
    return ['days'=>$days,'birthdays'=>$rows]+$totals;
}
