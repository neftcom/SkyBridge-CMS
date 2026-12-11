<?php
// Internal companion of module-catalog.php; loaded by its existing entry.
function cms_module_manifest_validate(array $m,string $id): array {
    if (!cms_module_id_valid($id)||($m['id']??null)!==$id||($m['api']??null)!==CMS_MODULE_API
        ||!is_int($m['schema_version']??null)||$m['schema_version']<1
        ||!in_array($m['storage']??null,['records','sql','none','core'],true))
        throw new InvalidArgumentException('Invalid module manifest or core API version.');
    $base=$m['schema_base']??1;
    if (!is_int($base)||$base<1||$base>$m['schema_version']||($m['storage']!=='sql'&&$base!==1))
        throw new InvalidArgumentException('Invalid module installation schema.');
    $steps=$m['schema_steps']??[];$equivalent=$m['schema_equivalent']??[];
    if (!is_array($steps)||!is_array($equivalent)||!array_is_list($equivalent)||
        count($steps)!==$m['schema_version']-$base||($equivalent&&($m['storage']!=='sql'||$base===1)))
        throw new InvalidArgumentException('Invalid module schema receipt catalog.');
    for($v=$base+1;$v<=$m['schema_version'];++$v)
        if (!cms_ai_hex($steps[$v]??null,64)) throw new InvalidArgumentException('Missing module migration digest.');
    foreach($equivalent as $sha) if (!cms_ai_hex($sha,64)) throw new InvalidArgumentException('Invalid equivalent baseline receipt.');
    if (array_key_exists('version',$m)&&(!is_string($m['version'])||
        !preg_match('/^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?$/D',$m['version'])))
        throw new InvalidArgumentException('Invalid package version.');
    if (array_key_exists('purpose',$m)&&!in_array($m['purpose'],CMS_MODULE_PURPOSES,true))
        throw new InvalidArgumentException('Unknown module purpose.');
    if (array_key_exists('group',$m)) cms_module_group_key($m['group']);
    if (array_key_exists('requires',$m)&&$m['requires']!==[]) throw new InvalidArgumentException('Modules may depend only on core services.');
    $m['requires']=[];
    $keys=['id','api','version','schema_version','schema_base','schema_steps','schema_equivalent','database_candidates','storage','requires','permissions','public_permissions','title','description','group','purpose','function_actions','function_settings','setup_localized_fields','settings','admin','block','views','writes','capabilities','uses','core_blocks','api_operations','data_requests','event_subscriptions','provides_operations','public_routes','package_files','feed_formats','template_files','delivery_provider','profile_sections','ui_surfaces','intake_provider','diagnostic_exports','admin_download','account_tab'];
    if (array_diff(array_keys($m),$keys)) throw new DomainException('Unsupported manifest fields; role, group and grant assignments belong exclusively to the core.');
    if(array_key_exists('setup_localized_fields',$m)) {
        $fields=$m['setup_localized_fields'];
        if(($m['block']??null)!==true||!is_array($fields)||!$fields||array_is_list($fields))
            throw new InvalidArgumentException('Localized setup fields require a module block.');
        foreach($fields as $field=>$kind)
            if(!is_string($field)||!preg_match('/^[a-z][a-z0-9_]*$/D',$field)||
                !isset($m['function_settings'][$field])||!in_array($kind,['text','keyed_labels'],true))
                throw new InvalidArgumentException('Invalid localized setup field.');
    }
    if (array_key_exists('settings',$m)) {
        require_once __DIR__.'/component-settings-format.php';
        if($m['storage']==='core') throw new InvalidArgumentException('Core settings belong to core services.');
        $m['settings']=cms_component_settings_contract($m['settings']);
    }
    if (array_key_exists('package_files',$m)) {
        if (!is_array($m['package_files'])||!array_is_list($m['package_files'])) throw new InvalidArgumentException('Invalid package file list.');
        $members=[];
        foreach($m['package_files'] as $member) {
            if (!is_string($member)||!preg_match('~^[A-Za-z0-9_-][A-Za-z0-9._-]*(?:/[A-Za-z0-9_-][A-Za-z0-9._-]*)*$~D',$member)||
                (str_starts_with(strtolower($member),'migrations/')||str_starts_with(strtolower($member),'update/'))||
                isset($members[strtolower($member)])) throw new InvalidArgumentException('Invalid or duplicate package file.');
            $members[strtolower($member)]=true;
        }
    }
    // A package can declare reviewed physical development candidates. This
    // metadata is not readiness: the runtime lifecycle remains SQLite-only.
    if (array_key_exists('database_candidates',$m)) {
        $c=$m['database_candidates'];
        if ($m['storage']!=='sql'||!is_array($c)||array_keys($c)!==['postgresql'])
            throw new InvalidArgumentException('Invalid database candidate catalogue.');
        $p=$c['postgresql'];
        if (!is_array($p)||array_diff(array_keys($p),['schema_version','logical_git_blob_sha1','tables'])||
            ($p['schema_version']??null)!==$m['schema_version']||
            !is_string($p['logical_git_blob_sha1']??null)||!preg_match('/^[a-f0-9]{40}$/D',$p['logical_git_blob_sha1'])||
            !is_array($p['tables']??null)||!array_is_list($p['tables'])||!$p['tables']||
            !in_array('schema-postgresql.sql',$m['package_files']??[],true))
            throw new InvalidArgumentException('Invalid physical schema candidate.');
        $prefix=cms_module_prefix($id);$seen=[];
        foreach($p['tables'] as $name) {
            if (!is_string($name)||strlen($name)>63||!preg_match('/^[a-z][a-z0-9_]*$/D',$name)||
                !str_starts_with($name,$prefix)||strlen($name)<=strlen($prefix)||isset($seen[$name]))
                throw new InvalidArgumentException('Invalid candidate table ownership.');
            $seen[$name]=true;
        }
    }
    if (array_key_exists('template_files',$m)) cms_module_template_files($m);
    $m['permissions']=cms_module_action_names($m['permissions']??[]);
    // Eligibility for public feature access, never a grant or an API
    // transport change. Only declared names can be selected by the owner.
    $m['public_permissions']=cms_module_action_names($m['public_permissions']??[]);
    if(array_diff($m['public_permissions'],$m['permissions']))
        throw new InvalidArgumentException('Unknown public feature permission.');
    $m['capabilities']=cms_module_capabilities_validate($m['capabilities']??[],$id);
    if (array_key_exists('function_actions',$m)) {
        require_once __DIR__.'/presentation-functions.php';
        $slots=$m['capabilities']['presentation']['functions']??cms_presentation_catalog()['module_blocks'][$id][2]??[];
        if (!is_array($m['function_actions'])||!$slots) throw new InvalidArgumentException('Action bindings require registered output functions.');
        foreach ($m['function_actions'] as $action=>$slot) {
            if (!is_string($action)||!preg_match('/^[a-z][a-z0-9_-]*$/D',$action)||!is_string($slot)||!isset($slots[$slot]))
                throw new InvalidArgumentException('Unknown module action binding.');
        }
    }
    if (array_key_exists('function_settings',$m)) {
        require_once __DIR__.'/presentation-functions.php';
        $slots=$m['capabilities']['presentation']['functions']??cms_presentation_catalog()['module_blocks'][$id][2]??[];
        $bindings=$m['function_settings'];
        if (!is_array($bindings)||!$bindings||!$slots) throw new InvalidArgumentException('Settings bindings require registered output functions.');
        foreach ($bindings as $field=>$required) {
            if (!is_string($field)||!preg_match('/^[a-z][a-z0-9_]*$/D',$field)||in_array($field,['title','display_variant','pagination_variant'],true)||
                !is_array($required)) throw new InvalidArgumentException('Invalid function settings binding.');
            cms_presentation_dependency_list($required,$slots);
        }
    }
    require_once __DIR__.'/services.php';
    if (cms_core_package($id)&&!empty($m['template_files'])) throw new InvalidArgumentException('Core template files belong to the CMS distribution.');
    if (!empty($m['capabilities']['presentation']['bundled'])) {
        $base='templates/base-minimal/modules/'.$id.'/';
        $required=[$base.'block.php',...array_map(static fn($part)=>$base.$part.'.php',$m['capabilities']['presentation']['partials'])];
        if (array_diff($required,cms_module_template_files($m))) throw new InvalidArgumentException('Bundled presentation requires owned template files.');
    }
    if (isset($m['capabilities']['presentation'])&&(($m['block']??null)!==true||cms_core_package($id)))
        throw new InvalidArgumentException('Presentation requires an extension block.');
    $uses=cms_module_action_names($m['uses']??[]);
    // Earlier standalone placement modules supplied one presentation slot and their own navigation.
    if(isset($m['capabilities']['presentation']['account_tab'])) {
        if(array_key_exists('account_tab',$m)) throw new InvalidArgumentException('Duplicate account tab.');
        $old=$m['capabilities']['presentation']['account_tab'];
        $m['account_tab']=['api'=>1,'permission'=>$old['permission'],'layout'=>'tabs',
            'sections'=>['workspace'=>['label'=>'title','function'=>$old['function']]]];
    }
    if(array_key_exists('account_tab',$m)) {
        require_once __DIR__.'/account-module-tabs.php';
        cms_account_tab_validate($m);
    }
    if (array_diff($uses,array_keys(cms_core_services()))) throw new DomainException('Unknown core service.');
    $m['uses']=$uses;
    $pins=cms_core_module_block_pins($uses,array_key_exists('core_blocks',$m)?$m['core_blocks']:[]);
    if($pins||array_key_exists('core_blocks',$m)) $m['core_blocks']=$pins;
    if (isset($m['capabilities']['public_addresses'])&&!in_array('public_addresses',$uses,true))
        throw new InvalidArgumentException('Public address providers must declare the common service.');
    if (array_key_exists('public_routes',$m)) {
        if (cms_core_package($id)||!in_array('modules',$uses,true)) throw new InvalidArgumentException('Public routes require a module service.');
        $m['public_routes']=cms_module_public_routes_validate($m['public_routes']);
    }
    if (array_key_exists('feed_formats',$m)) {
        if (cms_core_package($id)||$m['storage']!=='none'||!in_array('modules',$uses,true)||!in_array('output_format',$uses,true)||
            $m['feed_formats']!==['rss','json']||array_diff(['rss.php','json.php'],$m['package_files']??[]))
            throw new InvalidArgumentException('Invalid feed document provider.');
        if (($m['public_routes']??[])!==['/feeds/block-{id}/rss.xml','/feeds/block-{id}/feed.json'])
            throw new InvalidArgumentException('Missing matching feed routes.');
    }
    foreach($m['public_routes']??[] as $route)
        if (str_contains($route,'{id}')&&!isset($m['feed_formats'])) throw new InvalidArgumentException('Typed feed route requires a feed provider.');
    if (array_key_exists('delivery_provider',$m)) {
        if (cms_core_package($id)||$m['delivery_provider']!==1||!in_array('delivery',$uses,true)||!in_array('scheduler',$uses,true))
            throw new InvalidArgumentException('Invalid delivery provider contract.');
    }
    if (in_array('delivery',$m['capabilities']['backup']['shared']??[],true)&&!isset($m['delivery_provider']))
        throw new InvalidArgumentException('Delivery receipt backup requires a registered provider.');
    if (array_key_exists('provides_operations',$m)) $m['provides_operations']=cms_module_api_exports($m,$m['provides_operations']);
    if (array_key_exists('diagnostic_exports',$m)) {
        require_once __DIR__.'/diagnostics/module-sources.php';
        $m['diagnostic_exports']=cms_diag_exports_validate($m,$m['diagnostic_exports']);
    }
    if (array_key_exists('admin_download',$m)) {require_once __DIR__.'/module-admin-download.php';cms_module_admin_download_validate($m);}
    if (array_key_exists('profile_sections',$m)) {
        require_once __DIR__.'/profile-sections.php';
        $m['profile_sections']=cms_profile_module_sections_validate($m,$m['profile_sections']);
    }
    if (array_key_exists('ui_surfaces',$m)) {
        require_once __DIR__.'/ui-surface-contract.php';
        $m['ui_surfaces']=cms_ui_surface_manifest($m,$m['ui_surfaces']);
    }
    if (array_key_exists('api_operations',$m)) $m['api_operations']=cms_core_api_requirements($uses,$m['api_operations'],$m);
    if (array_key_exists('intake_provider',$m)&&($m['intake_provider']!==1||cms_core_package($id)||$m['storage']!=='records'||array_diff(['forms','messaging'],$uses)))
        throw new InvalidArgumentException('Intake provider requires the core forms and messaging services and owned records.');
    cms_module_api_validate_links($m);
    if (array_key_exists('event_subscriptions',$m)) {
        require_once __DIR__.'/operation-events.php';
        $m['event_subscriptions']=cms_core_event_subscriptions($uses,$m['event_subscriptions']);
    }
    if (array_key_exists('data_requests',$m)) {
        require_once __DIR__.'/presentation-functions.php';
        if (($m['block']??null)!==true&&!isset(cms_presentation_catalog()['module_blocks'][$id]))
            throw new InvalidArgumentException('Page requests require a block.');
        $m['data_requests']=cms_core_api_data_requests($m['api_operations']??[],$m['data_requests'],!cms_core_package($id)&&in_array('modules',$uses,true),$m);
    }
    if (in_array('ai',$uses,true)!==isset($m['capabilities']['ai']))
        throw new InvalidArgumentException('AI use requires an explicit task request.');
    foreach($m['capabilities']['ai']['tasks']??[] as $task)
        if (isset($task['operations'])) cms_ai_task_operation_contracts($task,$m['api_operations']??[],cms_ai_task_definitions($m),$id);
    if (isset($m['capabilities']['media'])&&(!in_array('files',$uses,true)||!in_array($m['storage'],['sql','records'],true)
        ||($m['capabilities']['media']['source']==='catalog'&&$m['storage']!=='records')))
        throw new InvalidArgumentException('Media references require the common file service and matching module storage.');
    if (!empty($m['capabilities']['backup']['groups'])&&($m['storage']!=='sql'||!in_array('backups',$uses,true)))
        throw new InvalidArgumentException('Grouped backup requires owned SQL storage and the backup service.');
    // Only deployment-owned core components may claim core storage.
    if ($m['storage']==='core'&&!cms_core_package($id)) throw new InvalidArgumentException('Core storage is reserved.');
    if (cms_core_package($id)&&$m['storage']!=='core') throw new InvalidArgumentException('Invalid core component storage.');
    if ($m['storage']!=='sql'&&$m['schema_version']!==1)
        throw new InvalidArgumentException('This storage contract has only one schema version.');
    return $m;
}
