<?php
// The revision covers only the editable form, not passwords or other services.
function sps_admin_settings_fields(): array {
    return ['template','header','slogan','wysiwyg','timeZone','slashRule','gzip','adminEmail','timeAuth','ticketSalt',
        'uriRule','protocol','httpsRule','wwwRule','errorReporting','idToLowerCase','spaceCharacter','indexPage'];
}
function sps_admin_settings_revision(object $config): string {
    $values=[];
    foreach (sps_admin_settings_fields() as $key) $values[$key]=$config->$key ?? null;
    return hash('sha256',json_encode($values,JSON_THROW_ON_ERROR));
}
function sps_admin_settings_validate(array $post,array $timezones,callable $template,callable $editor,callable $page): array {
    $values=[];
    foreach (sps_admin_settings_fields() as $key) {
        $value=$post[$key] ?? null;
        if (!is_string($value) || strlen($value)>4096 || preg_match('/[\x00-\x1f\x7f]/',$value) || !preg_match('//u',$value))
            throw new InvalidArgumentException('Неверный формат настроек.');
        $values[$key]=$value;
    }
    foreach (['header','slogan','adminEmail','indexPage'] as $key)
        if (trim($values[$key])==='') throw new InvalidArgumentException('Заполните обязательные поля.');
    foreach (['slashRule'=>['1','2'],'uriRule'=>['1','2'],'gzip'=>['0','1'],'httpsRule'=>['0','1'],
        'wwwRule'=>['0','1'],'errorReporting'=>['0','1'],'idToLowerCase'=>['0','1'],
        'timeAuth'=>['1800','10800','86400','259200','32000000'],'protocol'=>['http','https']] as $key=>$allowed) {
        if (!in_array($values[$key],$allowed,true)) throw new InvalidArgumentException('Недопустимое значение настройки.');
        if ($key!=='protocol') $values[$key]=(int)$values[$key];
    }
    if (!$template($values['template']) || ($values['wysiwyg']!=='0' && !$editor($values['wysiwyg'])))
        throw new InvalidArgumentException('Выберите установленный шаблон и редактор.');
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
