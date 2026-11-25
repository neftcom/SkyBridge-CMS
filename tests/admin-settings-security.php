<?php
require __DIR__.'/../system/admin-settings.php';
require __DIR__.'/../system/admin-credentials.php';
function cipherPass($pass,$salt=''){return md5(md5($pass).$pass.$salt);}
$n=0;function check($ok,$name){global $n;if(!$ok) throw new RuntimeException($name);++$n;}
$p=['template'=>'sps-expert','header'=>'A & B','slogan'=>'Text','wysiwyg'=>'site-editor','timeZone'=>'UTC','slashRule'=>'1','gzip'=>'0','adminEmail'=>'a@example.org','timeAuth'=>'1800','ticketSalt'=>'secret','uriRule'=>'1','protocol'=>'https','httpsRule'=>'1','wwwRule'=>'0','errorReporting'=>'0','idToLowerCase'=>'1','spaceCharacter'=>'-','indexPage'=>'index'];
function validate($p){return sps_admin_settings_validate($p,['UTC'],fn($v)=>$v==='sps-expert',fn($v)=>$v==='site-editor',fn($v)=>$v==='index');}
$v=validate($p);check($v['header']==='A &amp; B' && $v['timeAuth']===1800,'normal');
check(validate(array_replace($p,['wysiwyg'=>'0','timeZone'=>'default']))['wysiwyg']==='0','defaults');
foreach (['timeAuth'=>'0','protocol'=>'javascript','timeZone'=>'Bad','gzip'=>'2','adminEmail'=>'bad','spaceCharacter'=>'/','indexPage'=>'missing','template'=>'missing','wysiwyg'=>'missing','header'=>[],'slogan'=>"x\n",'ticketSalt'=>str_repeat('x',4097)] as $k=>$bad){try{validate(array_replace($p,[$k=>$bad]));throw new RuntimeException('accepted '.$k);}catch(InvalidArgumentException $e){check(true,$k);}}
$q=(object)$v;$a=sps_admin_settings_revision($q);$q->adminPassword='new';check($a===sps_admin_settings_revision($q),'unrelated');$q->header='new';check($a!==sps_admin_settings_revision($q),'stale');
$pass=str_repeat('x',72);$hash=password_hash($pass,PASSWORD_DEFAULT);check(sps_admin_password_valid($pass) && sps_admin_password_verify($pass,$hash),'72');check(!sps_admin_password_valid($pass.'x') && !sps_admin_password_verify($pass.'x',$hash),'no truncation');check(!sps_admin_password_valid("a\0b") && !sps_admin_password_verify("a\0b",$hash),'nul');check(!sps_admin_password_valid([]) && !sps_admin_password_verify([],$hash),'array');$legacy=cipherPass(cipherPass('old','salt'),'salt');check(sps_admin_password_verify('old',$legacy,'salt') && !sps_admin_password_verify('wrong',$legacy,'salt'),'legacy');
$loop=['REMOTE_ADDR'=>'127.0.0.1','SERVER_NAME'=>'localhost'];check(sps_admin_transport_allowed(false,$loop,'cli-server'),'local');check(!sps_admin_transport_allowed(false,$loop,'apache2handler'),'not proxy');check(!sps_admin_transport_allowed(false,array_replace($loop,['REMOTE_ADDR'=>'1.2.3.4']),'cli-server'),'remote');check(sps_admin_transport_allowed(true,[],'apache2handler'),'https');echo "PASS: $n checks\n";
