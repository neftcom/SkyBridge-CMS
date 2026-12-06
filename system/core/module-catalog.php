<?php
require_once dirname(__DIR__).'/ai/policy-format.php';
require_once __DIR__.'/module-api.php';
require_once __DIR__.'/module-groups.php';
require_once __DIR__.'/module-public-routes.php';
require_once __DIR__.'/module-package-layout.php';
// Deployed manifests are descriptive JSON, never executable installer code.
// Executable packages are deployment-owned. The admin installer can attach
// only a reviewed archive pinned independently by the deployment owner.
const CMS_MODULE_API=1;
const CMS_MODULE_CAPABILITIES=['search','public_addresses','media','backup','ai','presentation'];
function cms_module_id_valid($id): bool {
    return is_string($id)&&preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D',$id)===1;
}
// Built-in extensions keep their initial state; discovered packages start disabled.
function cms_module_requested_state(array $definition,array $state,string $id): bool {
    return empty($definition['optional'])||($state[$id]??($definition['default_enabled']??false))===true;
}
// Check the same package-removal policy for the owner view and the locked operation.
// Keep declared dependents and shared code references intact; never remove data.
function cms_module_removal_state(string $id,array $registry,array $row,?string $root=null,array $state=[]): string {
    $def=$registry[$id]??[];
    if(!cms_module_id_valid($id)||empty($def['optional'])||!empty($def['core'])||!empty($def['internal'])||empty($row['installed']))return 'module_remove_unavailable';
    if(($row['requested']??null)!==false)return 'module_remove_off';
    $root??=cms_module_code_root();$path=$root.'/'.$id;
    if(realpath($root)!==$root||realpath($path)!==$path||!is_dir($path))return 'module_remove_unavailable';
    foreach($registry as $other=>$entry) {
        if($other===$id)continue;
        if(cms_module_requested_state($entry,$state,$other)&&in_array($id,$entry['requires']??[],true))return 'module_remove_blocked';
        if(empty($entry['core'])&&!is_dir($root.'/'.$other))continue;
        foreach([...($entry['health_files']??[]),...array_values($entry['hook_files']??[])] as $file)
            if(str_starts_with($file,'modules/'.$id.'/'))return 'module_remove_blocked';
    }
    return is_writable($root)?'ready':'module_remove_host';
}
function cms_module_prefix(string $id): string {
    if (!cms_module_id_valid($id)) throw new InvalidArgumentException('Invalid module ID.');
    return 'mod_'.str_replace(['.','-'],'_',$id).'__';
}
const CMS_MODULE_PURPOSES=['output','input','library','component','standalone'];
function cms_module_code_root(): string {return dirname(__DIR__,2).'/modules';}
function cms_package_relative(string $id): string {
    if (!cms_module_id_valid($id)) throw new InvalidArgumentException('Invalid package ID.');
    require_once __DIR__.'/services.php';
    return (cms_core_package($id)?'system/core/':'modules/').$id;
}
function cms_package_directory(string $id): string {return dirname(__DIR__,2).'/'.cms_package_relative($id);}
function cms_module_action_names($value): array {
    if (!is_array($value)||!array_is_list($value)) throw new InvalidArgumentException('Invalid module actions.');
    foreach($value as $v) if (!is_string($v)||!preg_match('/^[a-z][a-z0-9_-]*$/D',$v)) throw new InvalidArgumentException('Invalid action name.');
    return array_values(array_unique($value));
}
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
    $keys=['id','api','version','schema_version','schema_base','schema_steps','schema_equivalent','storage','requires','permissions','title','description','group','purpose','function_actions','function_settings','settings','admin','block','views','writes','capabilities','uses','core_blocks','api_operations','data_requests','event_subscriptions','provides_operations','public_routes','package_files','feed_formats','template_files','delivery_provider','profile_sections','ui_surfaces','intake_provider','diagnostic_exports','admin_download'];
    if (array_diff(array_keys($m),$keys)) throw new DomainException('Unsupported manifest fields; role, group and grant assignments belong exclusively to the core.');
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
    if (array_key_exists('template_files',$m)) cms_module_template_files($m);
    $m['permissions']=cms_module_action_names($m['permissions']??[]);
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
// Capability types are versioned core contracts, never executable names,
// SQL fragments or permission grants. Absence means no participation.
function cms_module_capabilities_validate($value,string $id): array {
    if (!is_array($value)||array_diff(array_keys($value),CMS_MODULE_CAPABILITIES))
        throw new InvalidArgumentException('Unknown module capability.');
    $out=[];
    if (array_key_exists('search',$value)) {
        $s=$value['search'];
        if (!is_array($s)||array_diff(array_keys($s),['api','source','deduplicate','types','files'])||
            ($s['api']??null)!==1||($s['source']??null)!=='block'||
            !in_array($s['deduplicate']??null,['placement','scope'],true)||
            !is_bool($s['files']??false)||!is_array($s['types']??null)||!$s['types'])
            throw new InvalidArgumentException('Invalid search capability.');
        $shared=['page'];
        foreach($s['types'] as $kind=>$type) {
            if (!cms_module_id_valid($kind)||$kind==='all'||
                (!in_array($kind,$shared,true)&&$kind!==$id&&!str_starts_with($kind,$id.'.'))||
                !is_array($type)||array_diff(array_keys($type),['fields','label','function_fields'])||
                !is_array($type['fields']??null)||!array_is_list($type['fields'])||
                array_filter($type['fields'],static fn($field)=>!is_string($field))||
                !in_array('title',$type['fields'],true)||
                array_diff($type['fields'],['title','summary','text'])||
                count(array_unique($type['fields']))!==count($type['fields'])||
                !is_string($type['label']??null)||!preg_match('/^[a-z][a-z0-9_.-]*$/D',$type['label']))
                throw new InvalidArgumentException('Invalid search type or criteria.');
        }
        $out['search']=$s+['files'=>false];
    }
    if (array_key_exists('public_addresses',$value)) {
        $s=$value['public_addresses'];
        if (!is_array($s)||array_diff(array_keys($s),['api','types'])||
            ($s['api']??null)!==1||!is_array($s['types']??null)||!array_is_list($s['types'])||!$s['types']||
            array_filter($s['types'],static fn($type)=>!is_string($type))||
            array_diff($s['types'],array_keys($out['search']['types']??[]))||
            count(array_unique($s['types']))!==count($s['types']))
            throw new InvalidArgumentException('Invalid public address capability.');
        $out['public_addresses']=$s;
    }
    if (array_key_exists('media',$value)) {
        $media=$value['media'];
        if (!is_array($media)||array_diff(array_keys($media),['api','source','records'])||
            ($media['api']??null)!==1||!in_array($media['source']??null,['scope','catalog'],true))
            throw new InvalidArgumentException('Invalid media reference capability.');
        if ($media['source']==='scope') {
            if (array_key_exists('records',$media)) throw new InvalidArgumentException('Scoped media has no record patterns.');
        } else {
            if (!is_array($media['records']??null)||!array_is_list($media['records']))
                throw new InvalidArgumentException('Invalid media record patterns.');
            foreach($media['records'] as $pattern)
                if (!is_string($pattern)||!preg_match('/^[a-z][a-z0-9_-]*\{id\}\.dat$/D',$pattern))
                    throw new InvalidArgumentException('Invalid media record pattern.');
            if (count($media['records'])!==count(array_unique($media['records'])))
                throw new InvalidArgumentException('Duplicate media record pattern.');
        }
        $out['media']=$media;
    }
    if (array_key_exists('backup',$value)) {
        $b=$value['backup'];
        if (!is_array($b)||array_diff(array_keys($b),['api','shared','groups'])||($b['api']??null)!==1||
            !is_array($b['shared']??null)||!array_is_list($b['shared'])||
            array_filter($b['shared'],static fn($v)=>!is_string($v))||
            array_diff($b['shared'],['imports','delivery'])||count(array_unique($b['shared']))!==count($b['shared']))
            throw new InvalidArgumentException('Invalid backup ownership capability.');
        $groups=$b['groups']??[];
        if (!is_array($groups)||($groups&&array_is_list($groups))) throw new InvalidArgumentException('Invalid backup group declarations.');
        foreach($groups as $key=>$g) {
            if (!cms_ai_task_key($key)||!is_array($g)||array_diff(array_keys($g),['root','key','label','tables'])||
                !is_array($g['tables']??null)||!array_is_list($g['tables'])||!$g['tables'])
                throw new InvalidArgumentException('Invalid backup group.');
            foreach([$g['root']??null,$g['key']??null,$g['label']??null,...$g['tables']] as $name)
                if (!is_string($name)||!preg_match('/^[a-z][a-z0-9_]*$/D',$name)) throw new InvalidArgumentException('Invalid backup group identifier.');
            if (!in_array($g['root'],$g['tables'],true)||count(array_unique($g['tables']))!==count($g['tables']))
                throw new InvalidArgumentException('Incomplete group table declaration.');
        }
        $out['backup']=$b+['groups'=>[]];
    }
    if (array_key_exists('ai',$value)) $out['ai']=cms_ai_declaration($value['ai']);
    if (array_key_exists('presentation',$value)) {
        require_once __DIR__.'/presentation-functions.php';
        $out['presentation']=cms_presentation_extension_validate($value['presentation']);
    }
    // Search fields and attachment references may depend on the same output
    // slots as settings and actions. Validate after parsing presentation.
    foreach($out['search']['types']??[] as $type) if (array_key_exists('function_fields',$type)) {
        require_once __DIR__.'/presentation-functions.php';
        $slots=$out['presentation']['functions']??cms_presentation_catalog()['module_blocks'][$id][2]??[];
        $bindings=$type['function_fields'];
        $keys=array_fill_keys($type['fields'],true);
        if ($out['search']['files']) $keys['files']=true;
        if (!is_array($bindings)||!$bindings||!$slots||array_diff_key($bindings,$keys))
            throw new InvalidArgumentException('Invalid discovery function binding.');
        foreach($bindings as $required) cms_presentation_dependency_list($required,$slots);
    }
    return $out;
}
function cms_module_capabilities(string $id): array {return cms_module_package($id)['capabilities'];}
function cms_module_capability_registry(string $tool): array {
    if (!in_array($tool,CMS_MODULE_CAPABILITIES,true)) throw new InvalidArgumentException('Unknown core tool.');
    $out=[];
    foreach(cms_module_discovery()['packages'] as $id=>$p)
        if (isset($p['capabilities'][$tool])) $out[$id]=$p['capabilities'][$tool];
    return $out;
}
// Core providers are not installed modules. The reserved @ prefix is
// impossible in deployment-owned module identifiers.
function cms_tool_capabilities(string $id): array {
    if ($id!=='@content') return cms_module_capabilities($id);
    return [
        'search'=>['api'=>1,'source'=>'block','deduplicate'=>'placement','files'=>true,
            'types'=>['core-content'=>['fields'=>['title','summary','text'],'label'=>'content_records'],
                'core-comment'=>['fields'=>['title','text'],'label'=>'content_comments']]],
        'public_addresses'=>['api'=>1,'types'=>['core-content']],
        'backup'=>['api'=>1,'source'=>'content']
    ];
}
function cms_tool_registry(string $tool): array {
    $registry=cms_module_capability_registry($tool);
    $core=cms_tool_capabilities('@content');
    if (isset($core[$tool])) $registry=['@content'=>$core[$tool]]+$registry;
    return $registry;
}
function cms_tool_label(string $id,string $key,string $fallback='',?string $locale=null): string {
    return $id==='@content'?cms_t($key==='title'?'content_records':$key,$locale):cms_mt($id,$key,$fallback,$locale);
}
// Runtime dispatch retains one request snapshot. Offline schema maintenance
// uses the very same manifest scanner against the current deployed tree;
// it must not confuse a newly attached package with an invalid/detached one.
function cms_module_discovery(): array {
    static $result=null;
    return $result??=cms_module_scan_packages();
}
function cms_module_scan_packages(): array {
    clearstatcache(true);
    $root=cms_module_code_root();$packages=[];$errors=[];$prefixes=[];
    require_once __DIR__.'/services.php';
    $paths=array_map(static fn(string $id)=>cms_package_directory($id).'/module.json',cms_core_packages());
    foreach(glob($root.'/*/module.json')?:[] as $path) {
        $id=basename(dirname($path));
        if (cms_core_package($id)) {$errors[$id]='Reserved core package in extension directory';continue;}
        $paths[]=$path;
    }
    foreach($paths as $path) {
        $id=basename(dirname($path));
        try {
            if (!cms_module_id_valid($id)||$path!==cms_package_directory($id).'/module.json'||realpath($path)!==$path||!is_file($path)||!is_readable($path))
                throw new RuntimeException('Invalid manifest location.');
            $raw=file_get_contents($path);
            if ($raw===false) throw new RuntimeException('Cannot read manifest.');
            $m=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if (!is_array($m)) throw new InvalidArgumentException('Invalid manifest.');
            $m=cms_module_manifest_validate($m,$id);
            foreach(cms_module_required_members($m) as $member) {
                $file=cms_package_directory($id).'/'.$member;
                if (!is_file($file)||realpath($file)!==$file||!is_readable($file)) throw new RuntimeException('Module provider unavailable.');
            }
            foreach(cms_module_template_files($m) as $member) {
                $file=dirname(__DIR__,2).'/'.$member;
                if (!is_file($file)||realpath($file)!==$file||!is_readable($file)) throw new RuntimeException('Module template unavailable.');
            }
            $prefix=cms_module_prefix($id);
            if (isset($prefixes[$prefix])) {
                $other=$prefixes[$prefix];unset($packages[$other]);
                $errors[$other]='Table prefix conflicts with '.$id;
                throw new RuntimeException('Table prefix conflicts with '.$other);
            }
            $prefixes[$prefix]=$id;
            $packages[$id]=$m;
        } catch(Throwable $e) {$errors[$id]=$e->getMessage();}
    }
    foreach(cms_module_public_route_owners($packages)['conflicts'] as $id) {
        unset($packages[$id]);$errors[$id]='Conflicting public module route.';
    }
    return ['packages'=>$packages,'errors'=>$errors];
}
// The normal scanner is tolerant for administration/discovery; installation
// and full deployment must not silently omit an invalid candidate manifest.
function cms_module_installation_packages(): array {
    $scan=cms_module_scan_packages();
    if($scan['errors']) {
        $id=array_key_first($scan['errors']);
        throw new DomainException('Installation manifest invalid: '.$id.'; '.$scan['errors'][$id]);
    }
    return $scan['packages'];
}
function cms_module_schema_base(array $package): int {return $package['schema_base']??1;}
function cms_module_schema_member(array $package,int $version): string {
    $base=cms_module_schema_base($package);
    if ($version<$base||$version>$package['schema_version']) throw new InvalidArgumentException('Unsupported module schema.');
    return $version===$base?'schema.sql':'update/modules/'.$package['id'].'/'.sprintf('%06d',$version).'.sql';
}
function cms_module_package(string $id): array {
    return cms_module_discovery()['packages'][$id]??throw new InvalidArgumentException('Module package unavailable: '.$id);
}
// Extension registration is limited to the public block contract and a
// protected administration controller. No arbitrary HTTP path or hook mapping.
function cms_module_required_members(array $m): array {
    $files=$m['package_files']??[];
    if (($m['admin']??false)===true) $files[]='admin.php';
    if (($m['block']??false)===true) $files[]='block.php';
    if (isset($m['provides_operations'])) $files[]='api.php';
    if (isset($m['settings'])) $files[]='settings.php';
    if (isset($m['public_routes'])) $files[]='routes.php';
    if (isset($m['delivery_provider'])) $files[]='delivery.php';
    if (isset($m['intake_provider'])) $files[]='intake.php';
    if (isset($m['admin_download'])) $files[]='download.php';
    return array_values(array_unique($files));
}
function cms_module_extension_definition(array $m): array {
    $id=$m['id'];
    foreach(['title','description'] as $field)
        if (!is_string($m[$field]??null)||trim($m[$field])===''||!preg_match('//u',$m[$field]))
            throw new InvalidArgumentException('Missing extension '.$field.'.');
    $group=cms_module_group_key($m['group']??null);
    $admin=$m['admin']??false;$block=$m['block']??false;
    $purpose=$m['purpose']??($block?'output':'standalone');
    if (!is_bool($admin)||!is_bool($block)||(!$admin&&!$block&&!isset($m['feed_formats'])&&!isset($m['delivery_provider'])&&!in_array($purpose,['library','component'],true))) throw new InvalidArgumentException('Missing module entrypoint.');
    if ((isset($m['capabilities']['search'])||isset($m['capabilities']['media']))&&!$block)
        throw new InvalidArgumentException('Public provider requires a block.');
    $def=['title'=>$m['title'],'description'=>$m['description'],'group'=>$group,'purpose'=>$purpose,'hooks'=>$admin?['admin']:[],
        'views'=>cms_module_action_names($m['views']??[]),'writes'=>cms_module_action_names($m['writes']??[]),
        'optional'=>true,'relations'=>[],'health_files'=>[],'extensions'=>['pdo_sqlite'],
        'technical'=>[],'requires'=>$m['requires'],'schema_version'=>$m['schema_version'],'storage'=>$m['storage'],
        'uses'=>$m['uses']??[],'core_blocks'=>$m['core_blocks']??[],'api_operations'=>$m['api_operations']??[]];
    foreach(cms_module_required_members($m) as $member) $def['health_files'][]='modules/'.$id.'/'.$member;
    array_push($def['health_files'],...cms_module_template_files($m),...cms_core_service_block_members($m['uses']??[]));
    if (isset($m['feed_formats'])) $def['work_url']='core.php?view=feed_catalog';
    if ($admin) {
        $def['work_url']='module.php?module='.rawurlencode($id);
        // Declared work views use the same administration tabs as built-ins.
        // Do not infer extra views or add a second navigation system.
        if ($def['views']) {
            $views=array_values(array_unique(['index',...$def['views']]));
            $def['technical']=array_combine($views,$views);
        }
    }
    if ($block) {
        $view='ext-'.str_replace(['.','_'],'-',$id);
        $def['block']=['provider'=>'modules/'.$id.'/block.php','view'=>$view];
        if (isset($m['capabilities']['presentation'])) $def['block']['presentation']=$m['capabilities']['presentation'];
        if (!$admin) $def['work_url']='core.php?view=blocks';
    }
    return $def;
}
function cms_module_dependency_order(string $id,?array $packages=null): array {
    $packages??=cms_module_discovery()['packages'];
    $p=$packages[$id]??throw new DomainException('Module unavailable: '.$id);
    if (($p['requires']??[])!==[]) throw new DomainException('Cross-module dependencies are forbidden: '.$id);
    return [$id];
}
