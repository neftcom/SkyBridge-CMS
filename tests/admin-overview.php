<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
define('VERSION','0.1b.14-dev');
function cms_h($x): string {return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function cms_t($x): string {return (string)$x;}
function cms_admin_icon_control($icon,$label): string {return ' aria-label="'.cms_h($label).'"';}
function cms_admin_icon($icon): string {return cms_h($icon);}
function sps_admin_csrf_input(): string {return '<input type="hidden" name="csrf" value="fixture">';}
function sps_admin_module_url($id,$act='index'): string {return 'module.php?module='.$id.'&act='.$act;}
$n=0;function ck($ok,$msg): void {global $n;if(!$ok)throw new LogicException($msg);++$n;}
$sections=[
    ['id'=>str_repeat('a',32),'title'=>'Forum','address'=>'https://forum.example.test/','token'=>'a','active'=>true,'available'=>true,'settings'=>'core.php?view=site_builder&section_uid='.str_repeat('a',32)],
    ['id'=>str_repeat('b',32),'title'=>'News <B>','address'=>'https://example.test/news','token'=>'b','active'=>false,'available'=>true,'settings'=>'core.php?view=site_builder&section_uid='.str_repeat('b',32)]
];
$status='admin';$dashboardAlerts=[];$hasDigest=false;
ob_start();require DR.'/templates/admin/dashboard.php';$html=ob_get_clean();
ck(substr_count($html,'class="dash-structure-address"')===2,'each structure has its own address');
ck(preg_match('~<strong>Forum</strong>\s*<small class="dash-structure-address">https://forum\.example\.test/</small>~',$html)===1,'forum address belongs to forum');
ck(preg_match('~<strong>News &lt;B&gt;</strong>\s*<small class="dash-structure-address">https://example\.test/news</small>~',$html)===1,'other address and title escaped');
ck(!str_contains($html,'dash_maintenance')&&!str_contains($html,'update-installed')&&!str_contains($html,'dash-grid-with-side'),'no duplicate metadata or maintenance block');
ck(substr_count($html,'name="section_uid"')===2&&substr_count($html,'name="act" value="toggle_structure"')===2,'settings and toggle actions retained');
ck(!str_contains($html,'fixture-dashboard-link'),'No optional theme fragment without a registered theme contract');
$dashboardThemeLinks=null;ob_start();require DR.'/templates/admin/dashboard.php';$withoutTheme=ob_get_clean();
ck($withoutTheme===$html,'Absent optional fragment leaves common dashboard unchanged');
$hasDigest=true;ob_start();require DR.'/templates/admin/dashboard.php';$html=ob_get_clean();
ck(str_contains($html,'dash-grid-with-side')&&str_contains($html,'dashboard_ready_news'),'publication links retained');
$header=file_get_contents(DR.'/templates/admin/start.php');
ck(str_contains($header,'class="panel-identity-name"')&&str_contains($header,'</a><small>SkyBridge CMS <?=cms_h(VERSION)?>'),'release metadata outside the identity link');
ck(str_contains($header,'cms_h(BUILD_ID)')&&!str_contains($header,'build-id.txt'),'one bootstrap identity supplies installed build');
$css=file_get_contents(DR.'/templates/admin/assets/panel.css');
ck(str_contains($css,'.panel-title-redundant')&&str_contains($css,'clip-path:inset(50%)'),'redundant title not restored by collapsed drawer');
echo "PASS: $n overview presentation checks.\n";
