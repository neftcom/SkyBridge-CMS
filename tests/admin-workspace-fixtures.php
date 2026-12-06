<?php
if(PHP_SAPI!=='cli')exit;
define('DR',dirname(__DIR__));
require_once DR.'/system/core/locale.php';
require_once DR.'/templates/admin/components/icons.php';
require_once DR.'/system/admin-settings.php';
require_once DR.'/system/core/login-policy.php';
require_once DR.'/system/core/content-presets.php';
require_once DR.'/system/core/content-input.php';
function sps_admin_csrf_input(): string {return '<input type="hidden" name="csrf" value="fixture">';}
class System {public static function getTimeZones(): array {return ['UTC','Europe/Amsterdam'];}}
$Config=(object)['template'=>'base-minimal','header'=>'Fixture','slogan'=>'Example','timeZone'=>'UTC','indexPage'=>'index','adminEmail'=>'owner@example.test','publicAccounts'=>1,'registration'=>0,'userNewPassword'=>0,'adminLoginMode'=>'auto','adminLoginSlug'=>'','timeAuth'=>1800,'ticketSalt'=>'fixture','spaceCharacter'=>'-','idToLowerCase'=>1,'slashRule'=>1,'uriRule'=>1,'gzip'=>0,'protocol'=>'https','httpsRule'=>1,'wwwRule'=>0,'errorReporting'=>0];
$status='admin';$h='cms_h';$tr='cms_t';$out=[];
$_GET=['lang'=>'en'];
foreach(['index','access'] as $act){ob_start();require DR.'/vid/include/settings-main.php';$out['settings-'.$act]=ob_get_clean();}
$roles=[];$groups=[];$assignments=[];for($i=0;$i<19;++$i){$roles[]=['role_key'=>'role-'.$i,'title'=>'Role '.$i,'label'=>'Role '.$i,'grants'=>['view']];$groups[]=['group_id'=>'group-'.$i,'title'=>'Group '.$i];$assignments[]=['login'=>'account-'.$i,'role_key'=>'role-'.$i];}
$a=['local'=>false,'placement'=>0,'placements'=>[],'key'=>'forum','types'=>['forum'=>['title'=>'Forum','title_i18n'=>'{}']],'policy'=>['revision'=>17,'visibility'=>'assigned','default_role'=>'member'],'options'=>array_column($roles,'label','role_key')+['reader'=>'Reader','member'=>'Member','blocked'=>'Blocked'],'roles'=>$roles,'labels'=>['view'=>'View','comment'=>'Comment','submit'=>'Submit','manage'=>'Manage'],'assignments'=>$assignments,'groups'=>$groups,'groupAssignments'=>[]];
$vm=['scoped_access'=>$a,'panel_section'=>['id'=>'fixture']];$base='core.php?view=section_access';ob_start();require DR.'/templates/admin/components/content-access.php';$out['scope']=ob_get_clean();
$base='core.php?view=content_types';$v='content_types';$type=['type_key'=>'forum','title'=>'Forum','title_i18n'=>'{}','revision'=>2,'enabled'=>1,'comments'=>1,'moderated'=>1,'allow_create'=>1,'submit_moderated'=>0,'author_profile'=>CMS_CONTENT_AUTHOR_PROFILE,'catalog_required'=>0];$fields=[];
for($i=0;$i<19;++$i)$fields['field-'.$i]=['field_key'=>'field-'.$i,'title'=>'Field '.$i,'field_type'=>'text','position'=>$i,'required'=>0,'public'=>1,'searchable'=>1,'archived'=>0,'author_input'=>1,'reply_input'=>0,'target_type'=>null,'title_i18n'=>'{}','options'=>[]];
$vm=['languages'=>cms_languages(),'content_model'=>['type'=>$type,'key'=>'forum','types'=>['forum'=>$type],'fields'=>$fields,'parameters'=>[],'field_types'=>['text','choice','number'],'sets'=>[]]];
ob_start();require DR.'/templates/admin/components/content-admin.php';$out['type']=ob_get_clean();
$base='core.php?view=content_records';$v='content_records';$cmodel=$vm['content_model'];$cmodel['entries']=['items'=>[],'number'=>1,'pages'=>2];for($i=0;$i<12;++$i)$cmodel['entries']['items'][]=['entry_id'=>'c-'.str_pad((string)$i,32,'0',STR_PAD_LEFT),'title'=>'Material '.$i,'state'=>'draft'];
$cmodel+=['group'=>'','entry'=>null,'values'=>[],'members'=>[],'page'=>['enabled'=>false,'revision'=>0,'slug'=>'','presentation'=>'standard','access'=>1,'published'=>false,'sitemap'=>false,'menu'=>false]];
$vm['content_model']=$cmodel;ob_start();require DR.'/templates/admin/components/content-admin.php';$out['records']=ob_get_clean();
echo json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
