<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require DR.'/system/core/locale.php';
require DR.'/system/ai/language.php';
function loc_check($ok,$label): void {if (!$ok) throw new LogicException($label);}
foreach (cms_languages() as $id=>$name) {
    loc_check(cms_language($id)===$id,'known language');
    loc_check(cms_t('search',$id)!=='search','core translation '.$id);
    $registry=require DR.'/system/module-registry.php';
    loc_check(cms_language($id)===$id&&cms_languages()[$id]===$name,'registry preserves language iterator');
    foreach ($registry as $module=>$entry) {
        $dict=cms_module_dictionary($module);
        loc_check(isset($dict['title'][$id],$dict['description'][$id]),'module catalog '.$module.'/'.$id);
        foreach ($entry['technical'] ?? [] as $tab=>$label)
            loc_check(isset($dict['technical.'.$tab][$id]),'module tab '.$module.'/'.$tab.'/'.$id);
    }
    $instruction=cms_ai_language_instruction('chat',$id);
    loc_check(str_contains($instruction,CMS_AI_LANGUAGES[$id].' ('.$id.')'),'AI language '.$id);
    loc_check(str_contains($instruction,'evidence verbatim'),'source evidence retained');
}
// Repeat require in both modes with variable names used by the registry builder.
foreach([false,true] as $raw) {
    $scoped=(static function(bool $cmsRegistryRaw): array {
        $id='sentinel-id';$definition=['sentinel-definition'];$package=['sentinel-package'];
        $registry=['sentinel-registry'];$key='sentinel-key';$label='sentinel-label';
        $expected=[$id,$definition,$package,$registry,$key,$label,$cmsRegistryRaw];
        $result=require DR.'/system/module-registry.php';
        loc_check([$id,$definition,$package,$registry,$key,$label,$cmsRegistryRaw]===$expected,'registry include scope isolation');
        return $result;
    })($raw);
    loc_check(isset($scoped['ai-chat'],$scoped['content-blocks'])&&!isset($scoped['base-minimal']),'registry return contract');
}
loc_check(cms_language_tag('de-DE')==='de'&&cms_language_tag('xx-XX')===null,'language tag');
loc_check(cms_language_resolve('fr','en','it','ru')==='fr','explicit wins');
loc_check(cms_language_resolve([], 'en','it','ru')==='en','bad input ignored');
loc_check(cms_language_resolve(null,null,'it','ru')==='it','host default');
loc_check(cms_ai_language('article')==='auto','source language default');
$_GET=['lang'=>'de'];$_COOKIE=['cms_lang'=>'fr'];
loc_check(cms_locale()==='de'&&cms_content_locale()==='de','explicit selection');
loc_check(cms_ai_language('digest')===cms_language_settings()['digest'],'digest independent of UI');
loc_check(cms_ai_language('chat')==='de','chat follows user');
unset($_GET['lang']);
loc_check(cms_locale()==='fr'&&cms_content_locale()===cms_language_settings()['default'],'preference not indexed content');
$preferred=cms_language_settings()['default']==='en'?'fr':'en';
$_COOKIE=['cms_lang'=>$preferred];
loc_check(cms_preferred_public_language_query('GET',[])==='?lang='.$preferred,'clean HTML preference becomes explicit URL');
loc_check(cms_preferred_public_language_query('HEAD',[])==='?lang='.$preferred,'HEAD follows GET');
loc_check(cms_preferred_public_language_query('POST',[])===null,'no write redirect');
loc_check(cms_preferred_public_language_query('GET',['lang'=>'ru'])===null,'explicit URL preserved');
loc_check(cms_preferred_public_language_query('GET',['q'=>'a'])===null,'other query preserved');
$_COOKIE=['cms_lang'=>'../en'];
loc_check(cms_preferred_public_language_query('GET',[])===null,'invalid cookie ignored');
loc_check(!str_contains(cms_language_query(['token'=>'secret','q'=>'test'],'en'),'secret'),'no secret copied');
foreach (['../en','EN','en-a','en--us',[],null] as $value) {
    try {cms_language($value);throw new LogicException('invalid locale accepted');}
    catch (InvalidArgumentException $expected) {}
}
loc_check(cms_language('pt-br')==='pt-br','valid stored code independent of installed catalog');
try {cms_ui_language('xx');throw new LogicException('uninstalled UI accepted');} catch(InvalidArgumentException $expected) {}
echo "PASS: core, module dictionaries, language selection and AI policy.\n";
