<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/password-policy.php';
$n=0;function pp_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Password policy test failed.');++$n;}
function pp_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException $e){pp_check(true);return;}throw new LogicException('Invalid password accepted.');}
pp_check(cms_password_policy()===['userPasswordMin'=>12,'userPasswordComplexity'=>'length']);
foreach([0,11,4097,'1e2',true,1.5,[]] as $v) pp_reject(fn()=>cms_password_policy(['userPasswordMin'=>$v]));
pp_reject(fn()=>cms_password_policy(['userPasswordComplexity'=>'unknown']));
$length=cms_password_policy(['userPasswordMin'=>16]);
$alnum=cms_password_policy(['userPasswordComplexity'=>'alnum']);
$mixed=cms_password_policy(['userPasswordComplexity'=>'mixed']);
foreach([['a long passphrase',$length],['abcdef012345',$alnum],['Абвгдежзий1!',$mixed],['Ångström123!',$mixed],[str_repeat('a',4096),cms_password_policy()]] as [$pass,$p]) {cms_password_policy_validate($pass,$p);pp_check(true);}
foreach([['short',$length],['abcdefghijkl',$alnum],['123456789012',$alnum],['alllower123!',$mixed],['ALLUPPER123!',$mixed],['MixedCase123',$mixed],['MixedCase!!!',$mixed],[str_repeat('a',4097),$length],["abcdefghijkl\0",$length],["bad\xffbytes123456",$length],[str_repeat('я',11),cms_password_policy()]] as [$pass,$p]) pp_reject(fn()=>cms_password_policy_validate($pass,$p));
echo "PASS: $n password policy validation checks.\n";
