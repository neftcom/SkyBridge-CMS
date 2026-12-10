<?php
// SPDX-License-Identifier: MIT
// Fixed command inside the disposable updater namespace. Only core
// lifecycle code is loaded; the candidate vendor tree is an asset input.
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/core/db-maintenance.php';
require_once DR.'/system/core/vendor-editor-lifecycle.php';
try {
    if($argc!==4||DR!=='/site'||getenv('SKYBRIDGE_UPDATE_AGENT_OFFLINE')!=='1'||
        !in_array($argv[1],['jodit','suneditor'],true)||
        ($argv[2]!=='-'&&!preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D',$argv[2]))||
        !preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D',$argv[3]))
        throw new DomainException('Protected editor rehearsal arguments required.');
    $id=$argv[1];$source=$argv[2]==='-'?null:$argv[2];
    $plan=['format'=>'skybridge.cms.native-vendor-editor/1','handler'=>'revoke-approval','activate'=>false];
    $review=cms_vendor_editor_review($id,$source===null?null:DR,'/update/candidate',$source,$argv[3],$plan);
    sps_storage_assert_layout();$db=cms_db_open_existing();
    $configuration=cms_transaction($db,static function(PDO $db) use($id,$plan): array {
        cms_core_verify_schema($db,CMS_DB_SCHEMA);cms_db_integrity($db,true);
        $before=cms_vendor_editor_observe_inside($db,$id,$plan);
        $result=cms_vendor_editor_revoke_inside($db,$id,$plan,$before);
        cms_core_verify_schema($db,CMS_DB_SCHEMA);cms_db_integrity($db,true);
        return $result;
    });
    echo json_encode(['review'=>$review,'configuration'=>$configuration],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
