<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/admin-settings.php';
$n=0;function scope_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$raw=['template'=>'base-minimal','header'=>'A & B','slogan'=>'','timeZone'=>'UTC','slashRule'=>'1','gzip'=>'0','adminEmail'=>'owner@example.test','timeAuth'=>'1800','ticketSalt'=>'fixture&salt','uriRule'=>'1','protocol'=>'https','httpsRule'=>'1','wwwRule'=>'0','errorReporting'=>'0','idToLowerCase'=>'1','spaceCharacter'=>'-','indexPage'=>'index','publicAccounts'=>'1','registration'=>'0','userNewPassword'=>'0','adminLoginMode'=>'auto','adminLoginSlug'=>'','userAvatarUpload'=>'0','userPasswordMin'=>'12','userPasswordComplexity'=>'length'];
function scope_validate(array $p): array {return sps_admin_settings_validate($p,['UTC'],static fn($v)=>$v==='base-minimal',static fn($v)=>$v==='index');}
$config=(object)scope_validate($raw);
$site=sps_admin_settings_scope('index');$access=sps_admin_settings_scope('access');
scope_check(!array_intersect($site,$access),'disjoint scopes');
$all=[...$site,...$access,'template'];sort($all);$required=sps_admin_settings_fields();sort($required);
scope_check($all===$required,'complete ownership');
foreach(['index'=>$site,'access'=>$access] as $scope=>$keys) {
    $post=array_intersect_key($raw,array_fill_keys($keys,true));
    scope_check(scope_validate(sps_admin_settings_input($config,$post,$scope))===(array)$config,'roundtrip '.$scope);
    foreach(['missing','foreign'] as $case) {
        $bad=$post;
        if ($case==='missing') unset($bad[array_key_first($bad)]);
        else $bad['template']='other';
        try {sps_admin_settings_input($config,$bad,$scope);throw new LogicException('invalid form accepted');}
        catch(InvalidArgumentException $expected) {scope_check(true,$case.' '.$scope);}
    }
}
$post=array_intersect_key($raw,array_fill_keys($access,true));$post['adminLoginMode']='hidden';
try {sps_admin_settings_input($config,array_replace($post,['adminEmail'=>'unverified@example.test']),'access');throw new LogicException('Unverified email accepted');}
catch(InvalidArgumentException $expected) {scope_check(true,'owner email must be verified');}
$post['userAvatarUpload']='1';$post['userPasswordMin']='20';$post['userPasswordComplexity']='mixed';
$changed=scope_validate(sps_admin_settings_input($config,$post,'access'));
scope_check($changed['userAvatarUpload']===1,'avatar permission saved independently');
scope_check($changed['userPasswordMin']===20&&$changed['userPasswordComplexity']==='mixed','password policy saved in access scope');
try {scope_validate(sps_admin_settings_input($config,array_replace($post,['userAvatarUpload'=>'2']),'access'));throw new LogicException('Invalid avatar permission accepted');}
catch(InvalidArgumentException $expected) {scope_check(true,'invalid avatar permission rejected');}
scope_check(preg_match('/^login-[a-f0-9]{32}$/D',$changed['adminLoginSlug'])===1,'hidden route generated');
scope_check($changed['header']===$config->header&&$changed['template']===$config->template,'site settings preserved');
require_once dirname(__DIR__).'/system/core/release-identity.php';
$identity=cms_release_identity(dirname(__DIR__));
scope_check(preg_match('/^[0-9]+\.[0-9]+[ab]\.[0-9]+-dev$/D',$identity['version'])===1,'development version');
scope_check(preg_match('/^[0-9]{11}$/D',(string)$identity['build'])===1,'numbered development build');
echo "PASS: $n scoped settings and version checks.\n";
