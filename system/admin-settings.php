<?php
require_once __DIR__.'/core/login-policy.php';
require_once __DIR__.'/core/password-policy.php';
// The revision covers only the editable form, not passwords or other services.
function sps_admin_settings_fields(): array {
    return ['template','header','slogan','timeZone','slashRule','gzip','adminEmail','timeAuth','ticketSalt',
        'uriRule','protocol','httpsRule','wwwRule','errorReporting','idToLowerCase','spaceCharacter','indexPage',
        'publicAccounts','registration','userNewPassword','adminLoginMode','adminLoginSlug','userAvatarUpload','userPasswordMin','userPasswordComplexity'];
}
function sps_admin_settings_scope(string $scope): array {
    $access=['adminEmail','publicAccounts','registration','userNewPassword','adminLoginMode','adminLoginSlug','timeAuth','ticketSalt','userAvatarUpload','userPasswordMin','userPasswordComplexity'];
    return match($scope) {
        'access'=>$access,
        'index'=>array_values(array_diff(sps_admin_settings_fields(),$access,['template'])),
        default=>throw new InvalidArgumentException('Unknown settings section.')
    };
}
// Accept only fields owned by this form, preserve other current settings.
function sps_admin_settings_input(object $config,array $post,string $scope): array {
    $owned=sps_admin_settings_scope($scope);$input=[];$defaults=cms_password_policy($config)+['userAvatarUpload'=>0];
    foreach(sps_admin_settings_fields() as $key) {
        if (in_array($key,$owned,true)) {
            if (!array_key_exists($key,$post)) throw new InvalidArgumentException('Incomplete settings form.');
            if ($key==='adminEmail'&&$post[$key]!==($config->adminEmail??null))
                throw new InvalidArgumentException('Use account security to verify the new email address.');
            $input[$key]=$post[$key];
        } else {
            if (array_key_exists($key,$post)) throw new InvalidArgumentException('Setting belongs to another section.');
            $value=(string)($config->$key??($defaults[$key]??''));
            $input[$key]=in_array($key,['header','slogan','ticketSalt'],true)?html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'):$value;
        }
    }
    return $input;
}
function sps_admin_settings_revision(object $config): string {
    $values=[];$defaults=cms_password_policy($config)+['userAvatarUpload'=>0];
    foreach (sps_admin_settings_fields() as $key) $values[$key]=$config->$key ?? ($defaults[$key]??null);
    return hash('sha256',json_encode($values,JSON_THROW_ON_ERROR));
}
function sps_admin_settings_validate(array $post,array $timezones,callable $template,callable $page): array {
    $values=[];
    foreach (sps_admin_settings_fields() as $key) {
        $value=$post[$key] ?? null;
        if (!is_string($value) || strlen($value)>4096 || preg_match('/[\x00-\x1f\x7f]/',$value) || !preg_match('//u',$value))
            throw new InvalidArgumentException('Неверный формат настроек.');
        $values[$key]=$value;
    }
    foreach (['header','adminEmail','indexPage'] as $key)
        if (trim($values[$key])==='') throw new InvalidArgumentException('Заполните обязательные поля.');
    foreach (['slashRule'=>['1','2'],'uriRule'=>['1','2'],'gzip'=>['0','1'],'httpsRule'=>['0','1'],
        'wwwRule'=>['0','1'],'errorReporting'=>['0','1'],'idToLowerCase'=>['0','1'],
        'timeAuth'=>['1800','10800','86400'],'publicAccounts'=>['0','1'],'userAvatarUpload'=>['0','1'],'registration'=>['0','1'],'userNewPassword'=>['0','1'],'protocol'=>['http','https']] as $key=>$allowed) {
        if (!in_array($values[$key],$allowed,true)) throw new InvalidArgumentException('Недопустимое значение настройки.');
        if ($key!=='protocol') $values[$key]=(int)$values[$key];
    }
    $values=array_replace($values,cms_password_policy($values));
    if (!$template($values['template']))
        throw new InvalidArgumentException('Выберите установленный шаблон.');
    if (!in_array($values['adminLoginMode'],['auto','hidden'],true)) throw new InvalidArgumentException('Invalid login mode.');
    $values['adminLoginSlug']=cms_login_slug($values['adminLoginSlug']);
    if (!cms_login_owner_public((object)$values)&&$values['adminLoginSlug']==='') {
        do {$values['adminLoginSlug']='login-'.bin2hex(random_bytes(16));} while ($page($values['adminLoginSlug']));
    }
    if ($values['adminLoginSlug']!==''&&$page($values['adminLoginSlug'])) throw new InvalidArgumentException('Login address overlaps an existing page.');
    if ($values['timeZone']!=='default') {
        if (!in_array($values['timeZone'],$timezones,true)) throw new InvalidArgumentException('Выберите часовой пояс.');
        try {new DateTimeZone($values['timeZone']);} catch (Exception $e) {throw new InvalidArgumentException('Выберите часовой пояс.');}
    }
    if (!filter_var($values['adminEmail'],FILTER_VALIDATE_EMAIL) || !$page($values['indexPage']) || !in_array($values['spaceCharacter'],['_','-','.'],true))
        throw new InvalidArgumentException('Проверьте email, главную страницу и символ идентификатора.');
    // Preserve the existing storage contract: free text is HTML-escaped on write.
    foreach (['header','slogan','ticketSalt'] as $key) $values[$key]=htmlspecialchars($values[$key],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    return $values;
}
