<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));$_GET=['lang'=>'en'];
require DR.'/system/core/content-block.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$catalog=cms_presentation_catalog();$keys=array_keys($catalog['material_types']);
ck($keys===cms_content_field_types(),'constructor field types');
ck(array_keys($catalog['collections'])===array_keys(cms_content_view_labels()),'collection registry');
ck(cms_content_system_fields()===$catalog['system_input'],'system fields');
foreach($catalog['material_types'] as $key=>$spec) {
    ck(cms_material_field_types()===array_keys(cms_presentation_material_types('scalar')),'scalar registry');
    ck(cms_form_input_kind($key)===in_array($spec[0],['scalar','choice'],true),'intake '.$key);
    ck(cms_content_media_type($key)===($spec[0]==='media')&&cms_content_reference_type($key)===($spec[0]==='reference')&&cms_content_choice_type($key)===($spec[0]==='choice'),'validators '.$key);
    foreach(CMS_LOCALE_IDS as $lang) ck(cms_t('material_type_'.$key,$lang)!=='material_type_'.$key,'localized type '.$key.'/'.$lang);
}
$fields=array_column(cms_content_block_contract()['fields'](['types'=>[],'sets'=>[],'fieldOptions'=>[]]),null,'key');
foreach($catalog['fields'] as $key=>$spec) {
    ck($spec[1]===null||isset($fields[$spec[1]]),'constructor flag '.$key);
    if ($key!=='fields') token_get_all(cms_presentation_example('field',$key),TOKEN_PARSE);
    foreach(CMS_LOCALE_IDS as $lang) ck(cms_t($spec[0],$lang)!==$spec[0],'localized slot '.$key.'/'.$lang);
}
foreach($catalog['output'] as $key=>$spec) {
    ck($spec[0]===null||isset($fields[$spec[0]]),'constructor function '.$key);
    ck(isset(cms_theme_contract()[$spec[3]]),'required fragment '.$key);
    token_get_all(cms_presentation_example('output',$key),TOKEN_PARSE);
    foreach([false,true] as $detail) ck(cms_content_output_context($key,$detail)===($spec[2]==='both'||$spec[2]===($detail?'detail':'collection')),'same scope '.$key);
    foreach(array_keys($catalog['collections']) as $mode) {
        ck(cms_content_output_enabled([],$mode,$key)===cms_presentation_default($spec[4],$mode),'auto '.$key.'/'.$mode);
        if ($spec[0]!==null) ck(!cms_content_output_enabled([$spec[0]=>'0'],$mode,$key),'off '.$key.'/'.$mode);
    }
}
foreach($catalog['examples'] as $path=>$examples) foreach(cms_theme_general_snippets($path,static fn()=>true) as $label=>$source) {
    ck(isset(cms_theme_contract()[$path]),'declared file '.$path);token_get_all($source,TOKEN_PARSE);
    foreach(CMS_LOCALE_IDS as $lang) ck(cms_t($label,$lang)!==$label,'localized example '.$label.'/'.$lang);
}
foreach(cms_theme_components() as $file=>$spec) {
    ck(is_file(DR.'/templates/components/'.$file),'component exists');
    token_get_all($spec[3],TOKEN_PARSE);
    foreach(CMS_LOCALE_IDS as $lang) ck(cms_mt('site-editor',$spec[0],'',$lang)!==$spec[0],'component description '.$file.'/'.$lang);
}
$registry=require DR.'/system/module-registry.php';
foreach($catalog['module_views'] as $file=>$module) {
    ck(isset($registry[$module]['block'])&&isset(cms_theme_contract()[$file]),'module block declaration '.$module);
    $root='blocks/'.$registry[$module]['block']['view'].'.php';
    ck(($catalog['module_views'][$root]??null)===$module,'same root as constructor '.$module);
}
echo "PASS: $n shared presentation registry, localization, constructor and context checks.\n";
