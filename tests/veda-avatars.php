<?php
// The Veda theme owns its additional artwork; the shared module remains identical to CMS.
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require DR.'/modules/avatars/model.php';
require_once DR.'/system/core/theme-contract.php';
require_once DR.'/system/site-templates.php';
require_once DR.'/system/core/account-avatar.php';
function veda_avatar_check(bool $ok,string $why): void {if(!$ok) throw new LogicException($why);}
$Config=(object)['template'=>'veda'];
$root=sps_site_template_root('veda');
veda_avatar_check(cms_active_theme_root()===$root,'Active Veda theme');
$base=DR.'/templates/base-minimal';
$seen=[];$expected=[];
foreach(cms_avatars_collections() as $collection=>$items) foreach($items as $key=>$label) {
    $relative='modules/avatars/'.$collection.'/'.$key.'.svg';
    $path=$root.'/'.$relative;
    $svg=cms_avatars_svg((string)$key);
    veda_avatar_check(is_file($path)&&$svg===file_get_contents($path),'Veda owns '.$relative);
    veda_avatar_check($svg!==file_get_contents($base.'/'.$relative),'Veda artwork differs from base');
    veda_avatar_check(str_contains($svg,'#f3e7d5')&&str_contains($svg,'#865321')&&
        str_contains($svg,'viewBox="0 0 32 32"')&&!preg_match('/<(?:script|image|foreignObject)|\bhref=|\bon[a-z]+=/i',$svg),'Veda palette and static artwork');
    veda_avatar_check(!isset($seen[$svg]),'Distinct image '.$key);
    $seen[$svg]=true;$expected[]=$relative;
}
$actual=[];
foreach(glob($root.'/modules/avatars/*/*.svg') as $path) $actual[]=substr($path,strlen($root)+1);
sort($actual,SORT_STRING);sort($expected,SORT_STRING);
veda_avatar_check(count($seen)===41&&$actual===$expected,'Five complete collections');
$dynamic=cms_avatars_svg('decade-1890');
veda_avatar_check(is_string($dynamic)&&str_contains($dynamic,'>1890</text>')&&str_contains($dynamic,'#865321'),'Veda dynamic decade');
veda_avatar_check(cms_avatars_svg('../profile')===null&&cms_avatars_svg('decade-1891')===null,'Unknown key rejected');
veda_avatar_check(cms_avatars_image('neutral','male','1980-03-21')===null&&
    cms_account_avatar_neutral()===file_get_contents($root.'/components/icons/avatar-neutral.svg'),'Independent neutral theme resource');
$Config=(object)['template'=>'base-minimal'];
veda_avatar_check(cms_avatars_svg('male')===file_get_contents($base.'/modules/avatars/gender/male.svg'),'Theme switch restores base artwork');
echo "VEDA_AVATAR_THEME=PASS images=".count($seen).PHP_EOL;
