<?php
require_once dirname(__DIR__).'/core/locale.php';
require_once __DIR__.'/profiles.php';
require_once __DIR__.'/policy-format.php';
require_once dirname(__DIR__).'/core/module-catalog.php';
require_once dirname(__DIR__).'/network/profiles.php';
function cms_ai_requests(): array {
    $out=[];
    foreach(cms_module_capability_registry('ai') as $id=>$cap) $out[$id]=$cap['tasks'];
    return $out;
}
function cms_ai_connections(array $saved): array {
    $state=sps_ai_profile_state($saved);
    return $state['profiles'];
}
function cms_ai_module_active(string $id): bool {
    require_once dirname(__DIR__).'/core/db.php';
    $state=sps_storage_json_read(sps_data_path('config/module-state.dat'));
    // Do not use the request-cached Module::state after a network call.
    foreach($state as $enabled) if (!is_bool($enabled)) throw new RuntimeException(cms_t('form_invalid'));
    return cms_module_runtime_enabled($id,cms_module_raw_registry(),$state,cms_db_exists()?cms_db():null);
}
function cms_ai_resolve(string $module,string $task): ?array {
    $decl=cms_ai_requests()[$module][$task]??null;
    if ($decl===null||!cms_ai_module_active($module)) return null;
    $saved=sps_ai_saved();$grant=cms_ai_grants($saved)[$module][$task]??null;
    $binding=cms_ai_binding($module,$task,$decl,$grant,cms_ai_connections($saved),cms_ai_master_enabled($saved));
    if ($binding!==null) {
        $package=cms_module_package($module);
        $contracts=cms_ai_task_operation_contracts($decl,$package['api_operations']??[],cms_ai_task_definitions($package),$module);
        $binding['stamp']=hash('sha256',$binding['stamp'].':'.cms_ai_epoch($saved).':'.cms_ai_contract_revision($contracts));
        $network=cms_network_ai_snapshot($binding['connection']);
        if($network!==null) {
            $binding['connection']['network']=$network;
            // Do not change the stamp of existing default-environment
            // deployments merely because this feature has been added.
            if($network['stamp']!==null) $binding['stamp']=hash('sha256',$binding['stamp'].':network:'.$network['stamp']);
        }
    }
    return $binding;
}
function cms_ai_allowed(string $module,string $task): bool {
    try {return cms_ai_resolve($module,$task)!==null;}catch(Throwable $e){return false;}
}
function cms_ai_permission_stamp(string $module,string $task): string {
    return (cms_ai_resolve($module,$task)??throw new DomainException(cms_t('ai_not_approved')))['stamp'];
}
function cms_ai_assert_stamp(string $module,string $task,string $stamp): void {
    if (!hash_equals($stamp,cms_ai_permission_stamp($module,$task))) throw new DomainException(cms_t('ai_permission_changed'));
}
// Called only by the centralized admin controller following its POST/CSRF
// and secure transport checks. Each edit has an optimistic revision.
function cms_ai_permission_save(array $post): void {
    $module=$post['module_id']??null;$task=$post['ai_task']??null;$profile=$post['ai_profile']??null;$revision=$post['permission_revision']??null;$choices=$post['choice_revision']??null;
    if (!cms_module_id_valid($module)||!cms_ai_task_key($task)||!is_string($profile)||!cms_ai_hex($revision,64))
        throw new InvalidArgumentException(cms_t('ai_request_invalid'));
    sps_ai_write(static function(array $saved) use($module,$task,$profile,$revision,$choices): array {
        $grants=cms_ai_grants($saved);$old=$grants[$module][$task]??null;
        if (!hash_equals(cms_ai_permission_revision($old),$revision)) throw new DomainException(cms_t('ai_permission_changed'));
        if ($profile==='deny') {
            unset($grants[$module][$task]);if (empty($grants[$module])) unset($grants[$module]);
        } else {
            $decl=cms_ai_requests()[$module][$task]??throw new DomainException(cms_t('ai_request_removed'));
            $connections=cms_ai_connections($saved);
            if (!cms_ai_hex($choices,64)||!hash_equals(cms_ai_choice_revision($decl,$connections),$choices))
                throw new DomainException(cms_t('ai_permission_changed'));
            $c=$connections[$profile]??null;
            if (!cms_ai_profile_id($profile)||!is_array($c)||empty($c['ready'])||!cms_ai_task_supported($c,$task,$decl))
                throw new DomainException(cms_t('ai_select_enabled'));
            $grants[$module][$task]=['profile'=>$profile,'declaration'=>cms_ai_declaration_hash($module,$task,$decl),
                'destination'=>sps_ai_fingerprint($c),'generation'=>bin2hex(random_bytes(16))];
        }
        $saved['grants']=$grants;return $saved;
    });
}
// This is an application boundary for reviewed in-process PHP modules,
// not a sandbox against malicious deployment-owned PHP code.
function cms_ai_check_caller(string $module,string $file): void {
    $root=cms_package_directory($module);
    $fileReal=realpath($file);
    if ($fileReal===false||$fileReal!==$file||!str_starts_with($file,$root.'/'))
        throw new DomainException(cms_t('access_denied'));
}

function cms_ai_master_save(array $post): void {
    $enabled=$post['master_enabled']??null;$expected=$post['execution_epoch']??null;
    if (!in_array($enabled,['0','1'],true)||!is_string($expected)) throw new InvalidArgumentException(cms_t('form_invalid'));
    sps_ai_write(static function(array $saved) use($enabled,$expected): array {
        if (!hash_equals(cms_ai_epoch($saved),$expected)) throw new DomainException(cms_t('ai_settings_changed'));
        $saved['master_enabled']=$enabled==='1';return $saved;
    });
}

// One explicit owner action assigns the reviewed current catalog to the
// primary connection. Individual grants remain the only execution authority.
function cms_ai_primary_save(array $post): void {
    $expected=$post['primary_revision']??null;
    if (($post['confirm_primary']??null)!=='1'||!cms_ai_hex($expected,64))
        throw new InvalidArgumentException(cms_t('ai_confirm_tasks'));
    sps_ai_write(static function(array $saved) use($expected): array {
        $state=sps_ai_profile_state($saved);
        $profile=$state['active'];$connections=$state['profiles'];
        $requests=cms_ai_requests();
        if (!hash_equals(cms_ai_primary_revision($requests,$connections,$profile,cms_ai_epoch($saved)),$expected))
            throw new DomainException(cms_t('ai_settings_changed'));
        cms_ai_grants($saved); // Fail closed on damaged saved permissions.
        $saved['grants']=cms_ai_primary_grants($requests,$connections,$profile);
        return $saved;
    });
}
