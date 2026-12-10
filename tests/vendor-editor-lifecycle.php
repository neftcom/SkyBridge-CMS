<?php
// SPDX-License-Identifier: MIT
// Native consumer review and common logical configuration transaction.
// PostgreSQL's existing split-role fixture imports the DB checks below.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/vendor-editor-lifecycle.php';
require_once dirname(__DIR__).'/system/database/adapter.php';

function editor_lifecycle_check(bool $ok,string $label): void {
    if(!$ok) throw new LogicException('Editor vendor lifecycle: '.$label);
}
function editor_lifecycle_refuse(callable $fn): void {
    try {$fn();}
    catch(DomainException|InvalidArgumentException|RuntimeException|LogicException|JsonException $error) {return;}
    throw new LogicException('Expected editor lifecycle refusal.');
}
function editor_lifecycle_plan(): array {
    return ['format'=>'skybridge.cms.native-vendor-editor/1','handler'=>'revoke-approval','activate'=>false];
}
function editor_lifecycle_db_checks(PDO $db): void {
    $plan=editor_lifecycle_plan();$address=cms_vendor_editor_address();
    $original=cms_rollback_snapshot($db,static fn(PDO $db)=>cms_store_record_snapshot($db,$address));
    editor_lifecycle_refuse(static fn()=>cms_vendor_editor_revoke_inside($db,'jodit',$plan,[]));
    cms_rollback_snapshot($db,static function(PDO $db) use($plan,$address): void {
        // Dedicated test DB; the whole fixture rolls back, including guard
        // counters and both the selected and unrelated configuration records.
        cms_store_reserve_inside($db);
        cms_query($db,"DELETE FROM core_records WHERE space='core' AND record_key IN ('editors.json','vendor-lifecycle-fixture')");
        $empty=cms_vendor_editor_observe_inside($db,'jodit',$plan);
        editor_lifecycle_check($empty['revision']===0&&!$empty['approval_present'],'absent record');
        $noop=cms_vendor_editor_revoke_inside($db,'jodit',$plan,$empty);
        editor_lifecycle_check(!$noop['changed']&&$noop['after']===$empty,'fresh install does not create approval record');
        $settings=['enabled'=>['suneditor','jodit'],
            'fingerprints'=>['suneditor'=>str_repeat('b',64),'jodit'=>str_repeat('a',64)]];
        cms_store_write_inside($db,$address,json_encode($settings,JSON_THROW_ON_ERROR));
        cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at)
            VALUES('core','vendor-lifecycle-fixture','json','{\"keep\":true}',1)");
        $unrelated=cms_query($db,"SELECT * FROM core_records WHERE space='core' AND record_key='vendor-lifecycle-fixture'")->fetch();
        $before=cms_vendor_editor_observe_inside($db,'jodit',$plan);
        editor_lifecycle_check($before['approval_present']&&$before['revision']===1,'existing approval observed');
        editor_lifecycle_refuse(static fn()=>cms_vendor_editor_revoke_inside($db,'jodit',$plan,array_replace($before,['revision'=>0])));
        editor_lifecycle_check(cms_vendor_editor_observe_inside($db,'jodit',$plan)===$before,'stale review did not mutate record');
        $receipt=cms_vendor_editor_revoke_inside($db,'jodit',$plan,$before);
        editor_lifecycle_check($receipt['changed']&&$receipt['after']['revision']===2&&
            !$receipt['after']['approval_present']&&!$receipt['activation_requested'],'selected approval revoked once');
        $actual=json_decode(cms_store_record_snapshot($db,$address)['payload'],true,32,JSON_THROW_ON_ERROR);
        editor_lifecycle_check($actual===['enabled'=>$settings['enabled'],
            'fingerprints'=>['suneditor'=>$settings['fingerprints']['suneditor']]],'user choices and other approvals preserved');
        editor_lifecycle_refuse(static fn()=>cms_vendor_editor_revoke_inside($db,'jodit',$plan,$before));
        $noop=cms_vendor_editor_revoke_inside($db,'jodit',$plan,$receipt['after']);
        editor_lifecycle_check(!$noop['changed']&&$noop['after']===$receipt['after'],'idempotent no-op after revocation');
        editor_lifecycle_check(cms_query($db,"SELECT * FROM core_records WHERE space='core' AND record_key='vendor-lifecycle-fixture'")->fetch()===$unrelated,
            'unrelated record unchanged');
        $other=cms_vendor_editor_observe_inside($db,'suneditor',$plan);
        editor_lifecycle_check($other['approval_present'],'other approval still present');
        cms_store_write_inside($db,$address,json_encode($actual+['unknown'=>'preserve'],JSON_THROW_ON_ERROR));
        editor_lifecycle_refuse(static fn()=>cms_vendor_editor_observe_inside($db,'suneditor',$plan));
    });
    editor_lifecycle_check(cms_rollback_snapshot($db,static fn(PDO $db)=>cms_store_record_snapshot($db,$address))===$original,
        'rollback restored exact logical record and revision');
    echo 'VENDOR_EDITOR_CONFIGURATION_DB=PASS backend='.$db->getAttribute(PDO::ATTR_DRIVER_NAME).PHP_EOL;
}

function editor_lifecycle_asset_checks(): void {
    $root=sys_get_temp_dir().'/cms-editor-lifecycle-'.bin2hex(random_bytes(12));
    mkdir($root,0700);$plan=editor_lifecycle_plan();
    try {
        foreach(['jodit'=>['4.21.0','4.21.1'],'suneditor'=>['3.4.3','3.4.4']] as $id=>$versions) {
            $spec=cms_wysiwyg_catalog()[$id];
            foreach(['old'=>$versions[0],'new'=>$versions[1]] as $side=>$version) {
                $dir=$root.'/'.$side.'/vendor/'.$id;
                if(!is_dir($dir)) mkdir($dir,0700,true);
                file_put_contents($dir.'/package.json',json_encode(['name'=>$id,'version'=>$version,'license'=>'MIT'],JSON_THROW_ON_ERROR));
                file_put_contents($dir.'/LICENSE','fixture license');
                foreach([$spec['js'],$spec['css']] as $asset) {
                    if(!is_dir(dirname($dir.'/'.$asset))) mkdir(dirname($dir.'/'.$asset),0700,true);
                    file_put_contents($dir.'/'.$asset,'fixture '.$version);
                }
            }
            $review=cms_vendor_editor_review($id,$root.'/old',$root.'/new',$versions[0],$versions[1],$plan);
            editor_lifecycle_check($review['source']['fingerprint']!==$review['target']['fingerprint']&&
                !$review['activate']&&$review['state']==='REVIEWED_NOT_ACTIVATED','native asset review');
            editor_lifecycle_check(cms_vendor_editor_review($id,null,$root.'/new',null,$versions[1],$plan)['source']===null,'fresh vendor review');
            editor_lifecycle_refuse(static fn()=>cms_vendor_editor_review($id,$root.'/new',$root.'/old',$versions[1],$versions[0],$plan));
            editor_lifecycle_refuse(static fn()=>cms_vendor_editor_review($id,$root.'/old',$root.'/new',$versions[0],'9.9.9',$plan));
        }
        foreach([array_replace($plan,['activate'=>true]),array_replace($plan,['activate'=>0]),
                array_replace($plan,['handler'=>'execute-sql']),$plan+['sql'=>'DROP TABLE core_accounts']] as $bad)
            editor_lifecycle_refuse(static fn()=>cms_vendor_editor_plan('jodit',$bad));
        editor_lifecycle_refuse(static fn()=>cms_vendor_editor_plan('phpmailer',$plan));
    } finally {
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
        rmdir($root);
    }
    echo "VENDOR_EDITOR_NATIVE_REVIEW=PASS\n";
}

if(!defined('CMS_VENDOR_EDITOR_TEST_LIBRARY')) {
    editor_lifecycle_asset_checks();
    $db=new PDO('sqlite::memory:',null,null,cms_database_pdo_options());
    $db->exec('PRAGMA foreign_keys=ON');
    $db->exec(file_get_contents(dirname(__DIR__).'/system/core/module-store.sql'));
    editor_lifecycle_db_checks($db);
}
