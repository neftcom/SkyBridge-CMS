<?php
require_once dirname(__DIR__).'/core/module-store.php';
require_once __DIR__.'/policy-format.php';
function sps_ai_settings_dir($forWrite=true) {
    require_once dirname(__DIR__).'/private-storage.php';
    return $forWrite?sps_private_area('ai'):sps_data_path('private/ai');
}
function sps_ai_saved(): array {
    $path=sps_ai_settings_dir(false).'/connection.json';
    $saved=sps_storage_json_read($path,['schema'=>'sps.ai.connections','profiles'=>[],'active'=>'none']);
    sps_ai_record_validate($saved);
    return $saved;
}
function sps_ai_record_validate(array $saved): void {
    if (($saved['schema']??null)!=='sps.ai.connections'||array_diff(array_keys($saved),['schema','profiles','active','grants','master_enabled','execution_epoch'])||
        !is_array($saved['profiles']??null)||($saved['profiles']&&array_is_list($saved['profiles']))||!is_string($saved['active']??null)) throw new RuntimeException(cms_t('ai_read_connection'));
    cms_ai_grants($saved);cms_ai_epoch($saved);cms_ai_master_enabled($saved);
}
function sps_ai_write(callable $change): void {
    $dir=sps_ai_settings_dir();
    require_once dirname(__DIR__).'/storage-atomic.php';
    $lock=sps_storage_lock($dir.'/write.lock',true);
    try {
        $saved=$change(sps_ai_saved());
        $saved['execution_epoch']=bin2hex(random_bytes(16));
        sps_ai_record_validate($saved);sps_ai_profile_state($saved);
        sps_storage_json_write($dir.'/connection.json',$saved);
    } finally {flock($lock,LOCK_UN);fclose($lock);}
}
