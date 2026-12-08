<?php
// Native PDO, deployed core ACL, live session-cookie lookup in a fixture DB,
// real module lifecycle and API dispatcher. This is not a browser or HTTPS
// acceptance receipt. No real accounts, cookies or birth data are used.
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require DR.'/modules/astro-calculations/account.php';
require_once DR.'/system/core/api.php';
require_once DR.'/system/core/locale.php';
require_once DR.'/system/core/access.php';
ob_start();
require __DIR__.'/astro-calculations-model.php';
ob_end_clean();
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_STRINGIFY_FETCHES=>false]);
$db->exec('PRAGMA foreign_keys=ON');
foreach(cms_core_base_sql() as $sql) $db->exec($sql);
$tx=static fn(callable $fn)=>cms_transaction($db,$fn);
for($i=1;$i<=4;++$i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,?,?)',
    [$i,'fixture'.$i,'fixture'.$i.'@example.test','fixture-password-hash',$i===3?0:1,time()]);
cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,4)');
foreach([1,2,3] as $i) {
    cms_query($db,'INSERT INTO core_account_individual(account_id) VALUES(?)',[$i]);
    cms_query($db,'INSERT INTO core_account_individual_permissions(account_id,permission) VALUES(?,?)',[$i,'module.astro-calculations.interact']);
}
foreach([1,3] as $i) cms_query($db,'INSERT INTO core_account_individual_permissions(account_id,permission) VALUES(?,?)',[$i,'module.astro-calculations.candidate_calculate']);
$tx(static function(PDO $db): void {
    cms_module_prepare_inside($db,'astro-calculations');
    cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('core','module-state.dat','json',?,?)",
        [json_encode(['astro-calculations'=>true],JSON_THROW_ON_ERROR),time()]);
});
$off=mod_astro_calculations__account_config([]);
$test=mod_astro_calculations__account_config(['candidate_mode'=>'test','profile_mode'=>'jyotish-natal','size'=>'1']);
astro_check($off['candidate_mode']==='off'&&$off['size']===20,'Archive-only default');
astro_check(!mod_astro_calculations__candidate_granted($db,1,$off),'Setting off denies even granted tester');
astro_check(mod_astro_calculations__candidate_granted($db,1,$test),'Actual core grant for tester');
astro_check(!mod_astro_calculations__candidate_granted($db,2,$test),'Ordinary archive user cannot calculate');
astro_check(!mod_astro_calculations__candidate_granted($db,3,$test),'Unverified account denied');
astro_check(!mod_astro_calculations__candidate_granted($db,4,$test),'Owner is not a public account');
astro_check(mod_astro_calculations__account_input($input,$test)===$input,'Placement-selected natal profile');
astro_reject(fn()=>mod_astro_calculations__account_input(array_replace($input,['profile'=>'prashna']),$test),'invalid_profile');
astro_reject(fn()=>mod_astro_calculations__account_input(array_replace($input,['latitude'=>['52']]),$test),'invalid_time');
$one=$tx(fn($db)=>mod_astro_calculations__archive_save($db,1,$a,'Fixture <script>','1'))['record'];
$two=$tx(fn($db)=>mod_astro_calculations__archive_save($db,2,$a,'Other private label','1'))['record'];
$laterInput=array_replace($input,['local_time'=>'2024-10-28T02:30:00','offset'=>'+01:00']);
$later=mod_astro_calculations__chart($laterInput,$provider);
$third=$tx(fn($db)=>mod_astro_calculations__archive_save($db,1,$later,'Later fixture','1'))['record'];
$origin='https://veda.example.test';$GLOBALS['cms_host']=['origin'=>$origin];
$tokens=[];
foreach([1,2,3,4] as $i) {
    $tokens[$i]=str_repeat((string)$i,64);
    cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',
        [hash('sha256',$tokens[$i]),$i,$origin,time()+3600]);
}
$context=CmsCoreApiContext::session($db,$origin);
$summary=static fn()=>cms_core_api_call('module.astro-calculations.profile_archive',[],$context,1);
$deny=static function(callable $fn): void {try {$fn();}catch(DomainException $e){return;}throw new LogicException('Expected denied operation');};
$_COOKIE['__Host-cms_user']=$tokens[1];
astro_check(cms_account_session_actor($db)===1,'Real core session lookup');
$result=$summary();
astro_check($result['items'][0]['value']==='2'&&$result['items'][0]['href']==='','Own private count via dispatcher');
astro_check(!str_contains(json_encode($result,JSON_THROW_ON_ERROR),'Fixture'),'Profile summary excludes labels and coordinates');
$solar=static fn(array $row,int $revision)=>cms_core_api_call('module.astro-calculations.solar_strength',[
    'chart_id'=>$row['id'],'revision'=>$revision,'sunrise_convention'=>'geometric-centre'],$context,1);
$deny(fn()=>$solar($two,$two['revision']));
$deny(fn()=>$solar($one,$one['revision']+1));
$_COOKIE['__Host-cms_user']=$tokens[2];astro_check($summary()['items'][0]['value']==='1','Different account gets only own count');
$deny(fn()=>$solar($two,$two['revision'])); // interact without candidate calculation
foreach([3,4] as $i) {$_COOKIE['__Host-cms_user']=$tokens[$i];$deny($summary);}
unset($_COOKIE['__Host-cms_user']);$deny($summary);
$_COOKIE['__Host-cms_user']=$tokens[1];
cms_query($db,'DELETE FROM core_account_individual_permissions WHERE account_id=1 AND permission=?',['module.astro-calculations.candidate_calculate']);
astro_check(!mod_astro_calculations__candidate_granted($db,1,$test),'Immediate calculation grant revocation');
$deny(fn()=>$solar($one,$one['revision']));
cms_query($db,'DELETE FROM core_account_individual_permissions WHERE account_id=1 AND permission=?',['module.astro-calculations.interact']);
$deny($summary);
cms_query($db,'INSERT INTO core_account_individual_permissions(account_id,permission) VALUES(1,?)',['module.astro-calculations.interact']);
cms_query($db,'UPDATE core_user_sessions SET expires_at=0 WHERE account_id=1');
$deny($summary);
$compare=$tx(fn($db)=>mod_astro_calculations__compare_owned($db,1,$one['id'],$third['id'],'synastry'));
astro_check($compare['mode']==='synastry'&&count($compare['overlay'])===12&&count($compare['aspects'])>0,'Owned comparison');
foreach($compare['aspects'] as $r) astro_check($r['phase']==='static','No synastry phase across different epochs');
astro_check($compare['ashtakuta']['state']==='candidate'&&count($compare['ashtakuta']['reference_as_a']['components'])===8,'Kuta uses authorized natal snapshots');
$transit=$tx(fn($db)=>mod_astro_calculations__compare_owned($db,1,$one['id'],$third['id'],'transits'));
astro_check($transit['reference_sha256']===$a['sha256']&&$transit['other_sha256']===$later['sha256'],'Transit receipt identifies both snapshots');
astro_check($transit['ashtakuta']===null,'No relationship score on transit');
$deny(fn()=>$tx(fn($db)=>mod_astro_calculations__compare_owned($db,1,$one['id'],$two['id'],'synastry')));
$deny(fn()=>$tx(fn($db)=>mod_astro_calculations__compare_owned($db,2,$two['id'],$third['id'],'synastry')));
$deny(fn()=>$tx(fn($db)=>mod_astro_calculations__compare_owned($db,1,$one['id'],str_repeat('f',32),'synastry')));
astro_reject(fn()=>mod_astro_calculations__compare($later,$a,'transits'),'comparison_incompatible');
astro_reject(fn()=>mod_astro_calculations__compare($a,$b,'synastry'),'comparison_incompatible');
astro_reject(fn()=>mod_astro_calculations__compare($a,$a,'synastry'),'comparison_incompatible');
astro_reject(fn()=>mod_astro_calculations__compare($a,$later,'invalid'),'comparison_unavailable');
astro_check(astro_test_aspect_pair(0,59,1)['phase']==='applying','Frozen-reference sextile approaching');
astro_check(astro_test_aspect_pair(0,61,1)['phase']==='separating','Frozen-reference sextile separating');
astro_check($tx(fn($db)=>mod_astro_calculations__archive_read($db,1,$one['id']))['chart']===$a,'Comparison never mutates snapshot');
astro_check($tx(fn($db)=>mod_astro_calculations__archive_count($db,1))===2,'Count before projection');
cms_query($db,"UPDATE core_records SET payload=? WHERE space='core' AND record_key='module-state.dat'",[json_encode(['astro-calculations'=>false],JSON_THROW_ON_ERROR)]);
cms_query($db,'UPDATE core_user_sessions SET expires_at=? WHERE account_id=1',[time()+3600]);
$deny($summary);
echo "ASTRO_ACCOUNT_ACL_AND_COMPARISON=PASS\n";
