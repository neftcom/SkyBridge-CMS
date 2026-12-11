<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));$_GET=['lang'=>'ru'];$_COOKIE=[];
require DR.'/system/core/theme-contract.php';
require DR.'/system/core/site-editor/translate-label.php';
require DR.'/system/core/content-admin.php';
require DR.'/system/editor-drafts.php';
require DR.'/templates/base-minimal/components/field-control.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();} catch(InvalidArgumentException|RuntimeException|JsonException $e){ck(true,'rejected');return;}throw new LogicException('Expected rejection');}
$dir=cms_theme_locale_dir('base-minimal');$index=cms_locale_index($dir);$sources=[];
parse_str(substr(cms_language_query(['view'=>'theme_editor','file'=>'blocks/common/detail.php','placement'=>'17:article-detail','token'=>'secret'],'de'),1),$route);
ck($route===['view'=>'theme_editor','file'=>'blocks/common/detail.php','placement'=>'17:article-detail','lang'=>'de'],'language preserves reviewed editor context only');
parse_str(substr(cms_language_query(['view'=>'theme_editor','file'=>'../secret','placement'=>'17:../x'],'de'),1),$route);
ck($route===['view'=>'theme_editor','lang'=>'de'],'unsafe editor context excluded');
$ctx=sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>'base-minimal/site/page.php','base'=>str_repeat('a',64)]);
$rev=str_repeat('b',64);$path=sps_editor_template_history_path($ctx,$rev);$addr=cms_store_address($path);
ck($addr['space']==='history'&&$addr['key']==='template/'.sps_editor_draft_key($ctx).'/'.$rev.'.dat','version uses current shared record storage');
ck(cms_store_relative($addr['space'],$addr['key'])===$addr['relative'],'backup path roundtrip');
reject(fn()=>sps_editor_template_history_path($ctx,'../secret'));
$other=$ctx;$other['id']='base-minimal/site/search.php';
ck(sps_editor_template_history_path($other,$rev)!==$path,'version scoped to exact source file');

foreach(cms_theme_locale_files(true) as $path) {
    ck(cms_theme_editor_id($path)==='base-minimal/'.$path,'locale draft identity');
    ck(cms_theme_editor_source(DR.'/templates',$path)===DR.'/templates/base-minimal/'.$path,'declared source');
    ck(cms_theme_source_file(DR.'/templates/base-minimal',$path)===null,'locale not executable');
    $context=sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>'base-minimal/'.$path,'base'=>str_repeat('a',64)]);
    ck($context['id']==='base-minimal/'.$path,'draft accepted');
    $sources[$path]=cms_locale_read(DR.'/templates/base-minimal/'.$path);
}
cms_theme_locale_validate_bundle($sources,$index);ck(true,'shipped bundle');
foreach(array_keys(cms_ui_languages()) as $lang) {
    ck(cms_tt('base-minimal','skip_to_content',$lang)===cms_locale_rows($dir,$lang)[0],'theme-local label');
    ck(cms_tt('base-minimal','menu',$lang)===cms_t('menu',$lang),'explicit core reference');
    foreach(['title','description'] as $label) ck(cms_tt('base-minimal',$label,$lang)===cms_locale_rows($dir,$lang)[$index['ids'][$label]-1],'theme owns '.$label.'/'.$lang);
}
foreach(cms_theme_editor_files() as $file=>$spec) foreach(array_keys(cms_ui_languages()) as $lang) {
    $caption=cms_mt('site-editor',$spec[0],'',$lang);
    ck($caption!==''&&$caption!==$spec[0],'localized editor file description '.$file.'/'.$lang);
}
ck(cms_tt('base-minimal','skip_to_content','de-de')===cms_tt('base-minimal','skip_to_content','de'),'regional fallback');
foreach(['../system','base-minimal/../admin','admin','missing'] as $theme) ck(cms_theme_locale_dir($theme)===null,'unsafe or absent theme');
$next=$sources;$next['locales/ids.json']=json_encode($index['ids']+['custom.caption'=>$index['count']+1]);
foreach(array_keys(cms_ui_languages()) as $lang) $next['locales/'.$lang.'.txt'].="New label\n";
cms_theme_locale_validate_bundle($next,$index);ck(true,'append complete set');
reject(fn()=>cms_theme_locale_validate_bundle(array_replace($next,['locales/en.txt'=>$sources['locales/en.txt']]),$index));
reject(fn()=>cms_theme_locale_validate_bundle(array_replace($sources,['locales/ids.json'=>json_encode(['skip_to_content'=>2,'menu'=>$index['ids']['menu']])]),$index));
reject(fn()=>cms_theme_locale_validate_bundle(array_replace($sources,['locales/ids.json'=>json_encode($index['ids']+['collision'=>1])]),$index));
reject(fn()=>cms_theme_locale_validate_bundle(array_replace($sources,['locales/ru.txt'=>"Bad\r\n"]),$index));
$targets=array_diff_key(CMS_AI_LANGUAGES,['ru'=>true]);$reply=array_map(static fn($v)=>'Translated '.$v,$targets);
$call=static function($messages) use($targets,$reply){
    $request=json_decode($messages[1]['content'],true,32,JSON_THROW_ON_ERROR);
    ck($request===['source_language'=>'ru','text'=>'Новый параметр','target_languages'=>$targets],'only selected label and languages sent');
    return json_encode($reply,JSON_THROW_ON_ERROR);
};
$out=cms_label_translation('Новый параметр','ru',$call);
ck($out['ru']==='Новый параметр'&&count($out)===count(cms_languages()),'all supported languages and preserved original');
foreach([[],array_slice($reply,1,true),$reply+['xx'=>'extra'],array_replace($reply,['en'=>'']),array_replace($reply,['en'=>[]]),array_replace($reply,['en'=>"a\nb"]),array_replace($reply,['en'=>'<script>x</script>'])] as $bad)
    reject(fn()=>cms_label_translation('Test','ru',static fn()=>json_encode($bad,JSON_THROW_ON_ERROR)));
foreach(['xx','../ru',null] as $bad) reject(fn()=>cms_label_translation('Test',$bad,static fn()=>throw new LogicException('unexpected inference')));
reject(fn()=>cms_label_translation('', 'ru',static fn()=>throw new LogicException('unexpected inference')));
ck(cms_content_locale_label(['title'=>'Source','title_i18n'=>'{"de":"Deutsch"}'],'de')===['text'=>'Deutsch','translated'=>true],'exact translated label');
ck(cms_content_locale_label(['title'=>'Source','title_i18n'=>'{}'],'de')===['text'=>'Source','translated'=>false],'fallback is marked');
$enabled=cms_field_translations(cms_languages(),['en'=>'Existing'],true);$disabled=cms_field_translations(cms_languages(),[],false);
ck(str_contains($enabled,'data-label-translate>')&&str_contains($disabled,'data-label-translate disabled>'),'button follows explicit availability');
ck(str_contains($enabled,'name="translations[en]" value="Existing"')&&str_contains($enabled,'data-label-overwrite'),'existing translations preserved by default');
if (($argv[1]??'')==='--fixture') {echo '<form id="one"><input name="title" value="Source"><input name="csrf" value="fixture">'.$enabled.'</form><form id="two"><input name="title" value="Other"><input name="csrf" value="other">'.$enabled.'</form><form id="off"><input name="title" value="Disabled">'.$disabled.'</form>';exit;}
echo "PASS: $n template dictionaries, stable positions, translation response and field checks (mock AI).\n";
