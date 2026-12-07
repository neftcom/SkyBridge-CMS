<?php
// SPDX-License-Identifier: MIT
// Production DDL and real component settings writer; no live data or network.
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require DR.'/system/install-site.php';
require_once DR.'/modules/avatars/model.php';
require_once DR.'/system/core/component-settings.php';
$n=0;
function ck(bool $ok,string $label): void {global $n;if(!$ok) throw new LogicException($label);++$n;}
function rejected(callable $fn): void {
    try {$fn();}catch(InvalidArgumentException|DomainException|LogicException $e) {ck(true,'refused');return;}
    throw new RuntimeException('Unexpected avatar settings acceptance.');
}
$make=static function(): PDO {$db=cms_db_connect(':memory:');cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));return $db;};
$db=$make();$origin='https://avatar.example.test';
$choice=['mode'=>'manual','modules'=>['avatars'],'component_settings'=>['module:avatars'=>['version'=>1,'values'=>['mode'=>'planet']]]];
$plan=sps_install_choice($choice);
ck(count($plan['settings_plan'])===1,'declared selected settings preflight');
rejected(fn()=>sps_install_choice(array_replace($choice,['modules'=>[]])));
foreach(['wrong',true,1,[]] as $bad) rejected(fn()=>sps_install_choice(array_replace($choice,['component_settings'=>['module:avatars'=>['version'=>1,'values'=>['mode'=>$bad]]]])));
cms_transaction($db,static fn(PDO $db)=>sps_install_components_inside($db,$plan,$origin));
ck(cms_avatars_settings($db)===['mode'=>'planet','revision'=>1],'installation writes existing settings record');
$entry=$plan['settings_plan']['module:avatars'];$read=static fn()=>cms_transaction($db,static fn(PDO $db)=>cms_component_settings_read($db,'module:avatars',$entry));
$initial=$read();ck($initial===['revision'=>1,'values'=>['mode'=>'planet']],'adapter reads same record');
$write=static fn($mode,$rev)=>cms_transaction($db,static fn(PDO $db)=>cms_avatars_settings_write_inside($db,$mode,$rev));
$write('planet','1');ck($read()===$initial,'no-op retains revision');
$write('gender','1');$write('planet','2');
ck($read()===['revision'=>3,'values'=>['mode'=>'planet']],'ordinary writer shares revision and catches ABA');
rejected(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_component_settings_write_inside($db,'module:avatars',$entry,$initial,['mode'=>'neutral'])));
rejected(fn()=> $write('neutral','1'));
$before=$read();
try {
    cms_transaction($db,static function(PDO $db)use($entry,$before):void {
        cms_component_settings_write_inside($db,'module:avatars',$entry,$before,['mode'=>'zodiac']);
        throw new RuntimeException('fixture rollback');
    });
    throw new LogicException('Expected rollback');
} catch(RuntimeException $e) {ck($e->getMessage()==='fixture rollback','transaction rollback');}
ck($read()===$before,'rollback preserves settings');
cms_transaction($db,static fn(PDO $db)=>cms_component_settings_write_inside($db,'module:avatars',$entry,$before,['mode'=>'neutral']));
ck(cms_avatars_settings($db)===['mode'=>'neutral','revision'=>4],'recipe uses same writer');
$empty=$make();$manual=sps_install_choice(['mode'=>'manual']);
cms_transaction($empty,static fn(PDO $db)=>sps_install_components_inside($db,$manual,$origin));
ck(cms_avatars_settings($empty)===['mode'=>'neutral','revision'=>0],'optional module has neutral unset default');
rejected(fn()=>cms_transaction($empty,static fn(PDO $db)=>cms_avatars_settings_write_inside($db,'planet','0')));
ck(cms_avatars_settings($empty)===['mode'=>'neutral','revision'=>0],'inactive component unchanged');
echo "PASS: $n avatar settings declaration, common writer, CAS and rollback checks.\n";
