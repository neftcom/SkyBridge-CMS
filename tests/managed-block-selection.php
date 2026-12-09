<?php
// Run against the complete development tree, only with in-memory SQLite.
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require DR.'/system/core/db-update.php';
require DR.'/docs/tools/managed-block-selection.php';
$n=0;
function profile_check(bool $ok,string $label): void {
    global $n;if(!$ok) throw new LogicException($label);++$n;
}
function profile_reject(callable $fn,string $label): void {
    try {$fn();} catch(InvalidArgumentException|DomainException|RuntimeException $e) {profile_check(true,$label);return;}
    throw new LogicException('Expected refusal: '.$label);
}
function profile_fixture(array $blocks): PDO {
    $db=cms_db_connect(':memory:');
    cms_transaction($db,static function(PDO $db) use($blocks): void {
        cms_core_install_inside($db);
        $profile=['schema'=>'cms.site-profile','version'=>1,'profile'=>'generic',
            'origin'=>'https://fixture.example','core_blocks'=>$blocks,'extra'=>(object)[]];
        cms_store_write_inside($db,cms_store_address(sps_data_path('config/site-profile.json')),json_encode($profile,JSON_THROW_ON_ERROR));
        cms_store_write_inside($db,cms_store_address(sps_data_path('config/module-state.dat')),'{}');
    });
    return $db;
}
function profile_snapshot(PDO $db): array {
    return cms_transaction($db,static fn(PDO $db)=>cms_store_record_snapshot($db,cms_store_address(sps_data_path('config/site-profile.json'))));
}
$original=['geometry','position','astronomy'];$stage=profile_fixture($original);$live=profile_fixture($original);
$before=profile_snapshot($live);
$plan=cms_managed_profile_change($stage,'plan',['enable'=>['astrology']]);
profile_check($plan['before']===$before,'Staged and live baseline identity');
profile_check(in_array('astrology',cms_core_site_block_selection($stage),true),'Explicit block staged');
profile_check(cms_core_site_block_selection($live)===$original,'Rehearsal does not modify live');
$old=json_decode($before['payload']);$next=json_decode($plan['after']['payload']);unset($old->core_blocks,$next->core_blocks);
profile_check(json_encode($old)===json_encode($next),'All unrelated profile fields preserved');
cms_managed_profile_change($live,'verify-before',$plan);
cms_managed_profile_change($live,'apply',$plan);
profile_check(profile_snapshot($live)===$plan['after'],'CAS applies the exact reviewed profile');
profile_check(cms_query($live,"SELECT payload FROM core_records WHERE space='core' AND record_key='module-state.dat'")->fetchColumn()==='{}','Module requests unchanged');
profile_check(cms_managed_profile_change($live,'plan',['enable'=>['astrology']])===null,'Already enabled no-op');
cms_managed_profile_change($live,'rollback',$plan);
$restored=profile_snapshot($live);
profile_check($restored['payload']===$before['payload']&&$restored['revision']===$plan['after']['revision']+1,'Rollback restores prior bytes with monotonic revision');
cms_managed_profile_change($live,'rollback',$plan);
profile_check(profile_snapshot($live)===$restored,'Rollback recovery idempotent');
profile_reject(fn()=>cms_managed_profile_change($live,'apply',$plan),'Stale revision rejected');
$neutral=profile_fixture([]);$zero=profile_snapshot($neutral);
profile_reject(fn()=>cms_managed_profile_change($neutral,'plan',['enable'=>['astrology']]),'Dependencies not activated implicitly');
profile_reject(fn()=>cms_managed_profile_change($neutral,'plan',['enable'=>['unknown']]),'Unknown block rejected');
profile_reject(fn()=>cms_managed_profile_change($neutral,'plan',['enable'=>['geometry','geometry']]),'Duplicate block rejected');
profile_check(profile_snapshot($neutral)===$zero,'Neutral site unchanged on refusal');
$other=profile_fixture($original);
cms_managed_profile_change($other,'apply',$plan);
cms_transaction($other,static function(PDO $db): void {
    $a=cms_store_address(sps_data_path('config/site-profile.json'));
    $p=json_decode(cms_store_record_snapshot($db,$a)['payload']);$p->extra='concurrent';
    cms_store_write_inside($db,$a,json_encode($p,JSON_THROW_ON_ERROR));
});
$changed=profile_snapshot($other);
profile_reject(fn()=>cms_managed_profile_change($other,'rollback',$plan),'Concurrent profile edit never overwritten');
profile_check(profile_snapshot($other)===$changed,'Conflicting profile remains untouched');
echo "MANAGED_BLOCK_SELECTION=PASS checks=$n\n";
