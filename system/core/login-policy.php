<?php
// SPDX-License-Identifier: MIT
// Entry discovery is not authentication. The owner is a protected account role.
function cms_login_config(?object $config=null): object {
    return $config??($GLOBALS['Config']??(object)[]);
}
function cms_login_public_accounts(?object $config=null): bool {
    return in_array(cms_login_config($config)->publicAccounts??1,[1,'1'],true);
}
function cms_account_challenge_allowed(string $purpose,?object $config=null): bool {
    $config=cms_login_config($config);
    if (!cms_login_public_accounts($config)) return false;
    return match($purpose) {
        'register'=>in_array($config->registration??0,[1,'1'],true),
        'reset'=>in_array($config->userNewPassword??0,[1,'1'],true),
        default=>false
    };
}
function cms_login_owner_public(?object $config=null): bool {
    $config=cms_login_config($config);
    return cms_login_public_accounts($config)&&($config->adminLoginMode??'auto')==='auto';
}
function cms_login_slug($value): string {
    if (!is_string($value)||($value!==''&&!preg_match('/^login-[a-f0-9]{32}$/D',$value)))
        throw new InvalidArgumentException('Invalid private login address.');
    return $value;
}
function cms_login_private_path(?object $config=null): string {
    $slug=cms_login_slug(cms_login_config($config)->adminLoginSlug??'');
    return $slug===''?'/vid/':'/'.$slug;
}
function cms_login_owner_entry_allowed(string $entry,?object $config=null): bool {
    $config=cms_login_config($config);
    $public=cms_login_owner_public($config);
    $direct=cms_login_private_path($config)==='/vid/';
    return match($entry) {
        'public'=>$public,
        'direct'=>!$public&&$direct,
        'private'=>!$public&&!$direct,
        default=>false
    };
}
function cms_login_reserved_path(string $path): bool {
    return preg_match('~^/login-[a-f0-9]{32}(?:/recover)?$~D',$path)===1;
}
function cms_login_private_kind(string $path,?object $config=null): ?string {
    if (!cms_login_owner_entry_allowed('private',$config)) return null;
    $base=cms_login_private_path($config);
    return match($path) {$base=>'login',$base.'/recover'=>'recover',default=>null};
}
function cms_login_owner_identity($login,?object $config=null): bool {
    if (!is_string($login)) return false;
    $email=cms_login_config($config)->adminEmail??'';
    return strcasecmp($login,'owner')===0||(is_string($email)&&$email!==''&&strcasecmp($login,$email)===0);
}
function cms_login_owner_return(?object $config=null): string {
    return cms_login_owner_public($config)?'/account.php':cms_login_private_path($config);
}
