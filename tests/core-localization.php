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
loc_check(!str_contains(cms_language_query(['token'=>'secret','q'=>'test'],'en'),'secret'),'no secret copied');
foreach (['../en','EN','xx',[],null] as $value) {
    try {cms_language($value);throw new LogicException('invalid locale accepted');}
    catch (InvalidArgumentException $expected) {}
}
echo "PASS: core, module dictionaries, language selection and AI policy.\n";
