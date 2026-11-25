<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/admin-recovery.php';
function recovery_check($ok,$msg) {if (!$ok) throw new LogicException($msg);}
$stored=(object)['adminPassword'=>password_hash('fixture-old',PASSWORD_DEFAULT),'salt'=>''];
$save=function($next) use (&$stored) {$stored=clone $next;return true;};
$code=sps_admin_recovery_issue($stored,'fixture-old',$save);
recovery_check(strlen($stored->adminRecoveryHash)===64 && !str_contains($stored->adminRecoveryHash,$code),'digest only');
$first=clone $stored;$next=sps_admin_recovery_issue($stored,'fixture-old',$save);
recovery_check(!sps_admin_recovery_reset($stored,$code,'new-password','new-password',$save),'old code revoked');
recovery_check(!sps_admin_recovery_reset($stored,$next,'new-password','other',$save),'confirmation');
recovery_check(!sps_admin_recovery_reset($stored,[],'new-password','new-password',$save),'reject malformed code');
recovery_check(sps_admin_recovery_reset($stored,strtolower($next),'new-password','new-password',$save),'valid reset');
recovery_check(password_verify('new-password',$stored->adminPassword) && $stored->adminRecoveryHash==='','updated and consumed');
recovery_check(!sps_admin_recovery_reset($stored,$next,'new-password2','new-password2',$save),'cannot reuse');
try {sps_admin_recovery_issue($stored,'bad',$save);throw new LogicException('wrong password accepted');}catch(RuntimeException $e){}
echo "PASS: password recovery binding, rotation, confirmation and single use.\n";
