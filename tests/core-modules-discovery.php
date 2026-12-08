<?php
// Include-only continuation of the native core-module fixture.
if(PHP_SAPI!=='cli'||!function_exists('mod_check')||!isset($source,$db)) exit(2);
// Exercise two actual independent structures through the existing matrix writer.
require_once $source.'/system/core/site-builder-admin.php';
require_once $source.'/system/core/public-addresses.php';
$primary='https://example.test';$discovery=[];
foreach(['a','b'] as $side) {
    $section=cms_structure_create($db,['preset'=>'news','title'=>'Discovery '.$side,'address'=>'/discovery-'.$side],$primary);
    cms_structure_toggle($db,['section_uid'=>$section,'token'=>cms_function_policy_token(cms_site_builder_rows($db,$section)[$section]),'active'=>'1']);
    $id=cms_block_save(['page_uid'=>$section,'module_id'=>'content-blocks','position'=>2,'enabled'=>1,
        'config'=>['title'=>'Module '.$side,'body'=>'Discoveryword '.$side]]);
    $discovery[$side]=[$section,$id];
}
$apply=static function(string $section,array $changes) use($db,$primary): void {
    $m=cms_structure_catalog($db,$primary,'@functions',$section);
    cms_structure_save_functions($db,['section_uid'=>$section,'catalog'=>$m['catalog_token'],'token'=>$m['selected']['token'],'features'=>$changes,'complete'=>'1']);
};
$find=static function(int $id): ?array {
    foreach(cms_search_block_items('page') as $item) if (str_ends_with($item['url'],'#block-'.$id)) return $item;
    return null;
};
[$left,$leftBlock]=$discovery['a'];[$right,$rightBlock]=$discovery['b'];
$bodyKey=cms_module_output_key('content-blocks','body');$titleKey=cms_module_output_key('content-blocks','title');
mod_check($find($leftBlock)['text']==='Discoveryword a'&&$find($rightBlock)['text']==='Discoveryword b','both text blocks searchable');
$apply($left,[$bodyKey=>'0']);
mod_check($find($leftBlock)['text']===''&&$find($rightBlock)['text']==='Discoveryword b','matrix body restriction scoped to one structure');
$apply($right,[$titleKey=>'0']);
mod_check($find($rightBlock)['title']==='Discovery b'&&$find($rightBlock)['text']==='Discoveryword b','disabled title uses public page label');
$apply($left,[$titleKey=>'0']);
mod_check($find($leftBlock)===null,'no permitted fields means no module result');
$apply($left,[$titleKey=>'1',$bodyKey=>'1']);
$m=cms_structure_catalog($db,$primary,'@functions');
cms_structure_save_site_policy($db,['catalog'=>$m['catalog_token'],'complete'=>'1','policy'=>[$bodyKey=>'deny']]);
mod_check($find($leftBlock)['text']===''&&$find($rightBlock)===null,'site prohibition wins over both local preferences');
$m=cms_structure_catalog($db,$primary,'@functions');
cms_structure_save_site_policy($db,['catalog'=>$m['catalog_token'],'complete'=>'1','policy'=>[$bodyKey=>'auto']]);
mod_check($find($leftBlock)['text']==='Discoveryword a'&&$find($rightBlock)['text']==='Discoveryword b','removing site prohibition restores saved preferences');
$apply($left,['search_index'=>'0','sitemap'=>'1']);
mod_check($find($leftBlock)===null&&$find($rightBlock)!==null&&!in_array($left,array_column(iterator_to_array(cms_search_page_rows(),false),'uid'),true),'structure discovery off');
mod_check(in_array($left,array_column(iterator_to_array(cms_public_address_page_rows(),false),'uid'),true),'sitemap independent of search');
$apply($left,['search_index'=>'1','sitemap'=>'0']);
mod_check($find($leftBlock)!==null&&!in_array($left,array_column(iterator_to_array(cms_public_address_page_rows(),false),'uid'),true),'search independent of sitemap');
$stored=json_decode(cms_query($db,'SELECT config_json FROM core_page_blocks WHERE id=?',[$leftBlock])->fetchColumn(),true,32,JSON_THROW_ON_ERROR);
mod_check($stored['body']==='Discoveryword a'&&$stored['title']==='Module a','matrix visibility does not erase module content');
echo "PASS: clean modules, gallery visibility, forum moderation, private AI history and independent discovery.\n";
