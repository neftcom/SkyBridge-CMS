<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/templates/admin/components/icons.php';
define('DR',dirname(__DIR__));$_GET['lang']='en';
require_once DR.'/system/core/locale.php';
require_once DR.'/templates/base-minimal/components/field-control.php';
function sps_admin_csrf_input(): string {return '<input type="hidden" name="csrf" value="fixture">';}
function cms_structure_url(string $tab,array $extra=[]): string {return 'core.php?'.http_build_query(['view'=>'site_builder','structure'=>$tab]+$extra);}
$n=0;function icon_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$names=array_keys(cms_admin_icon_catalog());
icon_check(count($names)>=30,'complete shared icon catalog');
icon_check(cms_admin_icon('delete')===cms_admin_icon('trash')&&cms_admin_icon('left')===cms_admin_icon('back'),'aliases share the same drawing');
$rendered=array_map('cms_admin_icon',$names);
icon_check(count(array_unique($rendered))===count($names),'unique symbols');
foreach($rendered as $svg) icon_check(str_contains($svg,'viewBox="0 0 24 24"')&&str_contains($svg,'stroke="currentColor"')&&str_contains($svg,'stroke-width="1.8"')&&str_contains($svg,'aria-hidden="true"')&&!preg_match('/<script|onload=|href=/i',$svg),'fixed outline SVG');
try {cms_admin_icon('../file');throw new LogicException('Arbitrary icon accepted');}
catch(InvalidArgumentException $expected) {icon_check(true,'unknown icon rejected');}
$attrs=cms_admin_icon_control('trash','<"test">');
icon_check(str_contains($attrs,'aria-label="&lt;&quot;test&quot;&gt;"')&&str_contains($attrs,'title="&lt;&quot;test&quot;&gt;"'),'labels escaped');
function icon_table(array $data): string {
    $vm=['structures'=>$data+['sources'=>['types'=>[],'catalogs'=>[]]]];ob_start();
    require dirname(__DIR__).'/templates/admin/components/structures.php';return ob_get_clean();
}
$one=['id'=>str_repeat('a',32),'block_id'=>7,'title'=>'<Forum One>','location'=>'Site','address'=>'https://example.test/one','active'=>1,'type_enabled'=>1,'page_access'=>1,'records_url'=>'core.php?view=content_records&ctype=fixture','visibility'=>'public','token'=>'token-one'];
$two=array_replace($one,['id'=>str_repeat('b',32),'block_id'=>8,'title'=>'Forum Two','address'=>'https://example.test/two','active'=>0,'token'=>'token-two']);
$html=icon_table(['tabs'=>['@blocks'=>'Blocks','forum'=>'Forums'],'tab'=>'forum','rows'=>[$one,$two],'draft'=>['address'=>'/community/forum-3','type_options'=>[],'set_options'=>[]],'selected'=>null]);
icon_check(str_contains($html,cms_h(cms_t('structure_location')))&&str_contains($html,'<td>Site</td>'),'placement column');
icon_check(str_contains($html,'&lt;Forum One&gt;')&&!str_contains($html,'<Forum One>'),'title escaped');
icon_check(substr_count($html,'data-icon="setting"')===2&&substr_count($html,'data-icon="trash"')===2,'one settings and delete icon per row');
icon_check(substr_count($html,'data-icon="eye-off"')===1&&substr_count($html,'data-icon="eye"')===1,'different display actions');
icon_check(substr_count($html,'data-icon="plus"')===1&&substr_count($html,'data-icon="save"')===1&&substr_count($html,'data-icon="check"')===2,'separate add, save and confirmed deletion');
icon_check(str_contains($html,'type="button" data-structure-add')&&str_contains($html,'type="submit" data-structure-save'),'add cannot submit; save is native POST');
icon_check(strpos($html,'data-structure-add')<strpos($html,'data-structure-save'),'add before save');
icon_check(str_contains($html,'aria-label="'.cms_h(cms_t('settings')).' — &lt;Forum One&gt;"')&&str_contains($html,'aria-label="'.cms_h(cms_t('settings')).' — Forum Two"'),'unique accessible labels');
icon_check(substr_count($html,'name="confirm" value="1" required')===2,'destructive action confirmation retained');
icon_check(substr_count($html,'name="act" value="toggle_structure"')===2&&substr_count($html,'name="csrf"')===5,'native POST and CSRF');
icon_check(str_contains($html,'section_uid='.$one['id'])&&str_contains($html,'section_uid='.$two['id']),'individual settings links');
icon_check(!str_contains($html,'href="https://example.test/two"'),'unpublished address not linked');
icon_check(substr_count($html,'name="address"')===1&&str_contains($html,'value="/community/forum-3"'),'single address input');
foreach(['name="mode"','name="slug"','name="host"'] as $retired) icon_check(!str_contains($html,$retired),'retired address input absent');
$restricted=array_replace($one,['page_access'=>2]);
$h=icon_table(['tabs'=>['forum'=>'Forum'],'tab'=>'forum','rows'=>[$restricted],'draft'=>null,'selected'=>null]);
icon_check(!str_contains($h,'href="https://example.test/one"')&&str_contains($h,'view=site_builder&amp;structure=forum&amp;section_uid='),'restricted page has a structural settings link');
echo "PASS: $n administration icon and structure rendering checks.\n";
