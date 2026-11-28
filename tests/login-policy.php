<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/login-policy.php';
$n=0;
function ck(bool $ok): void {global $n;if (!$ok) throw new LogicException('Login policy check '.($n+1));++$n;}
$slug='login-'.str_repeat('a',32);
$public=(object)['publicAccounts'=>1,'adminLoginMode'=>'auto','adminLoginSlug'=>$slug,'adminEmail'=>'owner@example.test'];
ck(cms_login_public_accounts($public)&&cms_login_owner_public($public));
ck(cms_login_owner_entry_allowed('public',$public)&&!cms_login_owner_entry_allowed('private',$public)&&!cms_login_owner_entry_allowed('direct',$public));
ck(cms_login_owner_identity('OWNER',$public)&&cms_login_owner_identity('Owner@Example.test',$public)&&!cms_login_owner_identity('other',$public));
ck(cms_login_private_kind('/'.$slug,$public)===null);
$hidden=clone $public;$hidden->adminLoginMode='hidden';
ck(cms_login_public_accounts($hidden)&&!cms_login_owner_public($hidden));
ck(cms_login_owner_entry_allowed('private',$hidden)&&!cms_login_owner_entry_allowed('public',$hidden)&&!cms_login_owner_entry_allowed('direct',$hidden));
ck(cms_login_private_kind('/'.$slug,$hidden)==='login'&&cms_login_private_kind('/'.$slug.'/recover',$hidden)==='recover');
ck(cms_login_private_kind('/login-'.str_repeat('b',32),$hidden)===null);
$noUsers=clone $public;$noUsers->publicAccounts=0;
ck(!cms_login_public_accounts($noUsers)&&!cms_login_owner_public($noUsers)&&cms_login_owner_entry_allowed('private',$noUsers));
$noUsers->adminLoginSlug='';
ck(cms_login_owner_entry_allowed('direct',$noUsers)&&!cms_login_owner_entry_allowed('private',$noUsers));
ck(cms_login_owner_return($noUsers)==='/vid/'&&cms_login_owner_return($public)==='/account.php');
foreach(['../vid/','/login-a','login-'.str_repeat('A',32),['login-a']] as $bad) {
    try {cms_login_slug($bad);throw new LogicException('Bad address accepted');} catch(InvalidArgumentException) {ck(true);}
}
echo "PASS: $n login policy checks.\n";
