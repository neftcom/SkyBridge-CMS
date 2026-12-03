<?php
// Presentation preferences never alter the site's content, ACL or theme files.
function cms_account_appearance_values(): array {
    return ['ui_theme'=>['light','dark','system'],'ui_density'=>array_map('strval',range(0,100,5)),
        'ui_scale'=>['90','100','110','125','150','175','200']];
}
function cms_account_appearance(array $data=[]): array {
    $defaults=['ui_theme'=>'light','ui_density'=>'50','ui_scale'=>'100'];
    foreach(cms_account_appearance_values() as $key=>$values) {
        $value=$data[$key]??null;
        if (is_string($value)&&in_array($value,$values,true)) $defaults[$key]=$value;
    }
    return $defaults;
}
function cms_account_appearance_write(array $data,array $post): array {
    foreach(cms_account_appearance_values() as $key=>$values) if (array_key_exists($key,$post)) {
        if (!is_string($post[$key])||!in_array($post[$key],$values,true))
            throw new DomainException(cms_t('request_rejected'));
        $data[$key]=$post[$key];
    }
    return $data;
}
// The public session already supplies an authenticated projection. The owner
// has a separate session: select only its profile, not credential columns.
function cms_account_appearance_current(): array {
    $user=$GLOBALS['User']??null;
    if (($GLOBALS['status']??'')==='admin') {
        $id=$_SESSION['account_id']??null;
        if (!is_int($id)||$id<1||!function_exists('cms_db_exists')) return cms_account_appearance();
        try {
            if (!cms_db_exists()) return cms_account_appearance();
            $raw=cms_query(cms_db(),'SELECT a.profile_json FROM core_accounts a JOIN core_site_owner o ON o.account_id=a.id WHERE a.id=? AND a.email_checked=1 AND a.banned_until<=?',[$id,time()])->fetchColumn();
            $profile=is_string($raw)?json_decode($raw,true,32,JSON_THROW_ON_ERROR):[];
            return cms_account_appearance(is_array($profile['data']??null)?$profile['data']:[]);
        } catch(Throwable $e) {error_log('CMS: owner appearance unavailable');return cms_account_appearance();}
    }
    return cms_account_appearance(($user->authorized??false)&&is_array($user->data??null)?$user->data:[]);
}
