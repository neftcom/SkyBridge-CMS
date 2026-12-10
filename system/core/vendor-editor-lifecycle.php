<?php
// SPDX-License-Identifier: MIT
// Core-owned, non-activating editor configuration transition. The protected
// updater must bind this handler to a verified vendor offer and run it in a
// disposable database first. No route, package PHP or SQL is executed here.
require_once __DIR__.'/wysiwyg.php';
require_once __DIR__.'/module-store.php';

function cms_vendor_editor_plan(string $id,array $plan): void {
    $spec=cms_vendor_registry()['vendors'][$id]??null;
    $keys=['format','handler','activate'];
    if(!$spec||$spec['kind']!=='editor'||$spec['consumers']!==['core:wysiwyg']||
        count($plan)!==count($keys)||array_diff(array_keys($plan),$keys)||
        ($plan['format']??null)!=='skybridge.cms.native-vendor-editor/1'||
        ($plan['handler']??null)!=='revoke-approval'||($plan['activate']??null)!==false)
        throw new DomainException('Unadmitted editor vendor lifecycle.');
}

// Reuse the native consumer's asset checks; never load editor JS or PHP.
// The roots are protected host-provided disposable trees, not request paths.
function cms_vendor_editor_review(string $id,?string $source,string $target,
    ?string $sourceVersion,string $targetVersion,array $plan): array {
    cms_vendor_editor_plan($id,$plan);
    $read=static function(string $root,string $version) use($id): array {
        if(realpath($root)!==$root||!is_dir($root)) throw new DomainException('Invalid editor review root.');
        $asset=cms_wysiwyg_assets($id,$root);
        if(!$asset['ready']||$asset['version']!==$version||
            !cms_wysiwyg_fingerprint_matches($asset,$asset['fingerprint']))
            throw new DomainException('Editor asset receipt differs.');
        return ['version'=>$asset['version'],'fingerprint'=>$asset['fingerprint']];
    };
    if(($source===null)!==($sourceVersion===null)) throw new DomainException('Editor source identity differs.');
    $before=$source===null?null:$read($source,$sourceVersion);
    $after=$read($target,$targetVersion);
    if($before!==null&&version_compare($after['version'],$before['version'],'<='))
        throw new DomainException('Editor version must increase.');
    return ['id'=>$id,'handler'=>'revoke-approval','source'=>$before,'target'=>$after,
        'state'=>'REVIEWED_NOT_ACTIVATED','activate'=>false];
}

function cms_vendor_editor_address(): array {
    return cms_store_address(sps_data_path('config/editors.json'))??
        throw new LogicException('Missing editor configuration address.');
}

// Strictly preserve the whole user selection and all other approvals.
// A malformed or unknown future settings contract must not be rewritten.
function cms_vendor_editor_settings(?string $raw): array {
    if($raw===null) return ['enabled'=>[],'fingerprints'=>[]];
    $value=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($value)||count($value)!==2||
        array_diff(array_keys($value),['enabled','fingerprints'])||
        !is_array($value['enabled']??null)||!array_is_list($value['enabled'])||
        !is_array($value['fingerprints']??null))
        throw new DomainException('Unknown editor settings contract.');
    $allowed=cms_wysiwyg_catalog();$seen=[];
    foreach($value['enabled'] as $name) {
        if(!is_string($name)||!isset($allowed[$name])||isset($seen[$name]))
            throw new DomainException('Invalid enabled editor.');
        $seen[$name]=true;
    }
    foreach($value['fingerprints'] as $name=>$hash)
        if(!isset($seen[$name])||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))
            throw new DomainException('Invalid editor approval.');
    return $value;
}

function cms_vendor_editor_observe_inside(PDO $db,string $id,array $plan): array {
    cms_vendor_editor_plan($id,$plan);
    $snapshot=cms_store_record_snapshot($db,cms_vendor_editor_address());
    $settings=cms_vendor_editor_settings($snapshot['payload']);
    return ['id'=>$id,'revision'=>$snapshot['revision'],
        'settings_sha256'=>$snapshot['payload']===null?null:hash('sha256',$snapshot['payload']),
        'approval_present'=>array_key_exists($id,$settings['fingerprints'])];
}

// Caller owns the transaction; reserve the existing common writer barrier
// before checking the reviewed snapshot. SQLite and the registered PostgreSQL
// adapter use the same logical records, not backend-specific package SQL.
function cms_vendor_editor_revoke_inside(PDO $db,string $id,array $plan,array $expected): array {
    cms_vendor_editor_plan($id,$plan);
    if(!$db->inTransaction()) throw new LogicException('Editor lifecycle transaction required.');
    cms_store_reserve_inside($db);
    $before=cms_vendor_editor_observe_inside($db,$id,$plan);
    if($before!==$expected) throw new DomainException('Editor approval snapshot changed.');
    if($before['approval_present']) {
        $address=cms_vendor_editor_address();
        $snapshot=cms_store_record_snapshot($db,$address);
        $settings=cms_vendor_editor_settings($snapshot['payload']);
        unset($settings['fingerprints'][$id]);
        cms_store_write_inside($db,$address,json_encode($settings,JSON_THROW_ON_ERROR));
    }
    $after=cms_vendor_editor_observe_inside($db,$id,$plan);
    if($after['approval_present']||$after['revision']!==$before['revision']+($before['approval_present']?1:0)||
        (!$before['approval_present']&&$after!==$before))
        throw new RuntimeException('Editor approval transition differs.');
    return ['id'=>$id,'handler'=>'revoke-approval','before'=>$before,'after'=>$after,
        'changed'=>$before['approval_present'],'activation_requested'=>false,
        'state'=>'CONFIGURATION_REHEARSED_NOT_ACTIVATED'];
}
