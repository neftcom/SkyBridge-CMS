<?php
// SPDX-License-Identifier: MIT
// New ordinary-account credentials only; never apply to login or rehash.
function cms_password_policy(array|object|null $config=null): array {
    $values=(array)($config??[]);
    $min=$values['userPasswordMin']??12;$mode=$values['userPasswordComplexity']??'length';
    if ((!is_int($min)&&!is_string($min))||!preg_match('/^[1-9][0-9]*$/D',(string)$min)||
        (int)$min<12||(int)$min>4096||!in_array($mode,['length','alnum','mixed'],true))
        throw new InvalidArgumentException('Invalid user password policy.');
    return ['userPasswordMin'=>(int)$min,'userPasswordComplexity'=>$mode];
}
function cms_password_policy_modes(): array {
    return ['length'=>'password_policy_length','alnum'=>'password_policy_alnum','mixed'=>'password_policy_mixed'];
}
function cms_password_policy_validate(string $password,array $policy): void {
    $p=cms_password_policy($policy);
    if (strlen($password)>4096||str_contains($password,"\0")||!preg_match('//u',$password)||
        preg_match_all('/./us',$password)<$p['userPasswordMin'])
        throw new InvalidArgumentException('Password does not meet the configured length.');
    if ($p['userPasswordComplexity']==='alnum'&&(!preg_match('/\p{L}/u',$password)||!preg_match('/\p{Nd}/u',$password)))
        throw new InvalidArgumentException('Password requires letters and digits.');
    if ($p['userPasswordComplexity']==='mixed'&&(!preg_match('/\p{Lu}/u',$password)||!preg_match('/\p{Ll}/u',$password)||
        !preg_match('/\p{Nd}/u',$password)||!preg_match('/[\p{P}\p{S}]/u',$password)))
        throw new InvalidArgumentException('Password requires upper and lower case, digits and symbols.');
}
function cms_password_policy_hint(array $policy,?string $locale=null): string {
    $p=cms_password_policy($policy);
    return sprintf(cms_t('password_policy_hint',$locale),$p['userPasswordMin'],cms_t(cms_password_policy_modes()[$p['userPasswordComplexity']],$locale));
}
