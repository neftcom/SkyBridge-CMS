<?php
// SPDX-License-Identifier: MIT
// Operator-only composition change on a verified staged/live site. No web
// route, automatic activation, schema migration or direct SQL record writes.
if(PHP_SAPI!=='cli') exit(2);

function cms_managed_profile_equal(array $a,array $b): bool {
    return ($a['revision']??null)===($b['revision']??null)
        &&($a['payload']??null)===($b['payload']??null);
}
function cms_managed_profile_next(PDO $db,array $before,array $enable): ?string {
    if(!array_is_list($enable)||!$enable||count($enable)!==count(array_unique($enable,SORT_REGULAR)))
        throw new InvalidArgumentException('Explicit unique thematic block IDs required.');
    foreach($enable as $id)
        if(!is_string($id)||!preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D',$id))
            throw new InvalidArgumentException('Invalid thematic block ID.');
    if(($before['revision']??0)<1||!is_string($before['payload']??null))
        throw new RuntimeException('An explicit installed site profile is required.');
    $profile=json_decode($before['payload'],false,32,JSON_THROW_ON_ERROR);
    if(!is_object($profile)||($profile->schema??null)!=='cms.site-profile'
        ||($profile->version??null)!==1||($profile->profile??null)!=='generic'
        ||!isset($profile->core_blocks))
        throw new RuntimeException('Invalid installed site profile.');
    $selected=cms_core_site_block_selection($db);
    $add=array_values(array_diff($enable,$selected));
    if(!$add) return null;
    // Explicitly list newly required blocks. Core validates the full closure.
    $next=cms_core_service_block_require_selection(array_merge($selected,$add),cms_core_service_block_selection());
    $profile->core_blocks=$next;
    return json_encode($profile,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}
function cms_managed_profile_change(PDO $db,string $mode,array $request): ?array {
    return cms_transaction($db,static function(PDO $db) use($mode,$request): ?array {
        cms_store_reserve_inside($db);
        $address=cms_store_address(sps_data_path('config/site-profile.json'));
        $current=cms_store_record_snapshot($db,$address);
        if($mode==='plan') {
            $enable=$request['enable']??[];
            $next=cms_managed_profile_next($db,$current,$enable);
            if($next===null) return null;
            cms_store_write_inside($db,$address,$next);
            $after=cms_store_record_snapshot($db,$address);
            if(!cms_managed_profile_equal($after,['revision'=>$current['revision']+1,'payload'=>$next]))
                throw new RuntimeException('Site profile write differs from the plan.');
            return ['before'=>$current,'after'=>$after,'enable'=>$enable];
        }
        $before=$request['before']??null;$after=$request['after']??null;
        if(!is_array($before)||!is_array($after)||!is_int($before['revision']??null)
            ||$before['revision']<1||($after['revision']??null)!==$before['revision']+1
            ||!is_string($before['payload']??null)||!is_string($after['payload']??null))
            throw new InvalidArgumentException('Invalid reviewed profile transition.');
        if($mode==='verify-before') {
            if(!cms_managed_profile_equal($current,$before))
                throw new DomainException('Site profile changed after rehearsal; review again.');
            return null;
        }
        if($mode==='apply') {
            if(!cms_managed_profile_equal($current,$before)
                ||cms_managed_profile_next($db,$current,$request['enable']??[])!==$after['payload'])
                throw new DomainException('Site profile changed after rehearsal; review again.');
            cms_store_write_inside($db,$address,$after['payload']);
            $expected=$after;
        } elseif($mode==='rollback') {
            // Recover only our one record before reopening the site. Never
            // restore a database over unrelated writes or overwrite a changed
            // profile. The ordinary writer keeps revision identity monotonic.
            $expected=['revision'=>$after['revision']+1,'payload'=>$before['payload']];
            if(cms_managed_profile_equal($current,$before)||cms_managed_profile_equal($current,$expected))
                return null;
            if(!cms_managed_profile_equal($current,$after))
                throw new DomainException('Site profile changed during recovery; keep site offline and review.');
            cms_store_write_inside($db,$address,$before['payload']);
        } else throw new InvalidArgumentException('Unknown operator profile action.');
        if(!cms_managed_profile_equal(cms_store_record_snapshot($db,$address),$expected))
            throw new RuntimeException('Site profile write differs from the journal.');
        return null;
    });
}
function cms_managed_profile_cli(array $argv): void {
    try {
        if(count($argv)!==3||realpath($argv[1])!==$argv[1])
            throw new InvalidArgumentException('Canonical site root and action required.');
        define('DR',$argv[1]);
        require_once DR.'/system/core/db-update.php';
        sps_storage_assert_layout();
        $request=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
        if(!is_array($request)) throw new InvalidArgumentException('Invalid operator request.');
        $result=cms_managed_profile_change(cms_db_open_existing(),$argv[2],$request);
        echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),PHP_EOL;
    } catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
}
