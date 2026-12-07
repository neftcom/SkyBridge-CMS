<?php
// Declarations are data; the fixed api.php provider is loaded only during
// authorized execution. Installed PHP remains deployment-trusted, not sandboxed.
function cms_module_api_name(string $name): ?array {
    if (!preg_match('/^module\.(.+)\.([a-z][a-z0-9_]*)$/D',$name,$m)||!cms_module_id_valid($m[1])) return null;
    return [$m[1],$m[2]];
}
function cms_module_api_type_spec($type): void {
    if (is_array($type)) {
        if (array_keys($type)===['$list']) {cms_module_api_type_spec($type['$list']);return;}
        cms_module_api_fields($type);return;
    }
    if (!in_array($type,['string','integer','positive','flag','boolean','nullable_string','nullable_integer','nullable_boolean'],true)) throw new InvalidArgumentException('Invalid module operation type.');
}
function cms_module_api_fields($fields): array {
    if (!is_array($fields)) throw new InvalidArgumentException('Invalid operation fields.');
    foreach($fields as $key=>$type) {
        if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_]*$/D',$key)) throw new InvalidArgumentException('Invalid module operation field.');
        cms_module_api_type_spec($type);
    }
    return $fields;
}
function cms_module_api_exports(array $package,$exports): array {
    if (cms_core_package($package['id'])||!in_array('modules',$package['uses'],true)||!is_array($exports)||!$exports)
        throw new InvalidArgumentException('Module operations require the modules service.');
    foreach($exports as $name=>$spec) {
        if (!is_string($name)||!preg_match('/^[a-z][a-z0-9_]*$/D',$name)||!is_array($spec)||
            array_diff(array_keys($spec),['version','access','effect','description','permission','fields','required','result','ai_licensed','ai_evidence'])||
            !is_int($spec['version']??null)||$spec['version']<1||($spec['effect']??null)!=='read'||
            !in_array($spec['access']??null,['public','account','owner'],true)||!is_string($spec['description']??null)||trim($spec['description'])==='')
            throw new InvalidArgumentException('Invalid module operation declaration.');
        if (array_key_exists('ai_licensed',$spec)&&($spec['ai_licensed']!==true||$spec['access']!=='account'||!in_array('ai',$package['uses'],true)))
            throw new InvalidArgumentException('Licensed AI export requires account access and the shared AI service.');
        if (isset(cms_core_builtin_api_definitions()['module.'.$package['id'].'.'.$name]))
            throw new InvalidArgumentException('Reserved core operation identity.');
        $fields=cms_module_api_fields($spec['fields']??null);$result=cms_module_api_fields($spec['result']??null);
        $required=$spec['required']??null;
        if (!$result||!is_array($required)||!array_is_list($required)||
            array_filter($required,static fn($v)=>!is_string($v)||!isset($fields[$v]))||count(array_unique($required))!==count($required))
            throw new InvalidArgumentException('Invalid required or result fields.');
        if(array_key_exists('ai_evidence',$spec)&&($spec['ai_evidence']!==true||$spec['access']!=='account'||
            isset($spec['ai_licensed'])||!$required||array_diff(array_keys($fields),$required)||
            array_filter($fields,static fn($type)=>!in_array($type,['string','positive','integer'],true))))
            throw new InvalidArgumentException('Selected AI evidence requires an exact scalar account reference.');
        if ($spec['access']==='public') {
            if (array_key_exists('permission',$spec)) throw new InvalidArgumentException('Public operation cannot request account permission.');
        } elseif ($spec['access']==='owner') {
            if (array_key_exists('permission',$spec)||!in_array('security',$package['uses'],true))
                throw new InvalidArgumentException('Owner operation requires the security service and no account permission.');
        } elseif (!is_string($spec['permission']??null)||!in_array($spec['permission'],$package['permissions'],true))
            throw new InvalidArgumentException('Account operation requires its declared module permission.');
    }
    return $exports;
}
function cms_module_api_definitions(array $packages): array {
    $out=[];
    foreach($packages as $id=>$p) foreach($p['provides_operations']??[] as $name=>$spec) {
        $full='module.'.$id.'.'.$name;
        $out[$full]=$spec+['service'=>'modules','module_owner'=>$id,'module_operation'=>$name,'batch_handler'=>'cms_module_api_batch'];
    }
    return $out;
}
// A module may use core operations or its own exported operation, never
// another module's export (including optional dependencies).
function cms_module_api_reference(array $package,string $name,int $version): void {
    $parts=cms_module_api_name($name);
    if ($version<1||$parts===null||$parts[0]!==$package['id']||!in_array('modules',$package['uses'],true))
        throw new InvalidArgumentException('Cross-module API dependency is forbidden.');
    if (($package['provides_operations'][$parts[1]]['version']??null)!==$version)
        throw new InvalidArgumentException('Missing or incompatible own module operation.');
}
function cms_module_api_validate_links(array $package): void {
    foreach($package['api_operations']??[] as $name=>$version) {
        if (!str_starts_with($name,'module.')||$name==='module.placement.render') continue;
        cms_module_api_reference($package,$name,$version);
    }
}
// Check the direct source boundary at public dispatcher entrypoints. This is
// an architecture guard for trusted PHP, not a sandbox or an ACL substitute.
function cms_module_api_caller(string $file,string $root): ?string {
    $prefix=rtrim($root,'/').'/';
    if (!str_starts_with($file,$prefix)) return null;
    $relative=substr($file,strlen($prefix));
    if (!preg_match('~^(?:modules/|templates/[a-z][a-z0-9_-]*/modules/)([^/]+)/~D',$relative,$m)||!cms_module_id_valid($m[1])) return null;
    return $m[1];
}
function cms_module_api_assert_caller(string $operation,string $file,?string $root=null): void {
    if($operation==='evidence.read') {cms_module_api_assert_internal($file,$root);return;}
    if (!str_starts_with($operation,'module.')||$operation==='module.placement.render') return;
    $caller=cms_module_api_caller($file,$root??dirname(__DIR__,2));
    $parts=cms_module_api_name($operation);
    if ($caller!==null&&($parts===null||$parts[0]!==$caller)) throw new DomainException('Cross-module API invocation is forbidden.');
}
function cms_module_api_assert_internal(string $file,?string $root=null): void {
    if (cms_module_api_caller($file,$root??dirname(__DIR__,2))!==null)
        throw new DomainException('Direct module access to a core dispatcher is forbidden.');
    if(function_exists('cms_core_service_block_caller')&&cms_core_service_block_caller($file,$root)!==null)
        throw new DomainException('Direct thematic block access to a core dispatcher is forbidden.');
}
function cms_module_api_check_upgrade(?array $old,array $next): void {
    foreach($old['provides_operations']??[] as $name=>$previous) {
        $candidate=$next['provides_operations'][$name]??null;
        if ($candidate===null) continue; // Core consumers must handle unavailable optional exports.
        if ($candidate['version']<$previous['version']) throw new InvalidArgumentException('Operation version downgrade.');
        if ($candidate['version']!==$previous['version']) continue;
        unset($previous['description'],$candidate['description']);
        if ($previous!=$candidate) throw new InvalidArgumentException('Operation contract changed without a new version.');
    }
}
function cms_module_api_provider(string $id): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    static $loaded=[];
    $package=cms_module_package($id);
    $path=cms_package_directory($id).'/api.php';
    if (!is_file($path)||realpath($path)!==$path||!is_readable($path)) throw new RuntimeException('Module operation provider unavailable.');
    if (isset($loaded[$id])) return $loaded[$id];
    $provider=(static fn(string $path)=>require $path)($path);
    $exports=$package['provides_operations']??[];
    if (!is_array($provider)||array_diff_key($provider,$exports)||array_diff_key($exports,$provider))
        throw new RuntimeException('Module operation provider does not match its manifest.');
    foreach($provider as $handler) if (!$handler instanceof Closure) throw new RuntimeException('Invalid module operation handler.');
    return $loaded[$id]=$provider;
}
// The ordinary account cookie and a caller-supplied account ID cannot
// authorize an owner-only export. The existing administration session is
// the only browser authority; there is no public endpoint for this context.
function cms_module_owner_session(PDO $db): bool {
    if (!defined('DR')||!defined('HTTPS')||($GLOBALS['status']??null)!=='admin'||
        !is_object($GLOBALS['Config']??null)||$db!==cms_db()) return false;
    require_once dirname(__DIR__).'/admin-session.php';
    return sps_is_admin($GLOBALS['Config']);
}
function cms_module_api_batch(array $definition,array $inputs,?PDO $db,?int $actor,bool $ownerContext=false): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    require_once __DIR__.'/module-lifecycle.php';
    require_once __DIR__.'/module-store.php';
    if ($db===null||!$db->inTransaction()) throw new DomainException('Module operation requires a live read snapshot.');
    $id=$definition['module_owner'];$name=$definition['module_operation'];
    $package=cms_module_package($id);
    $spec=$package['provides_operations'][$name]??null;
    if (!$spec||$definition!==($spec+['service'=>'modules','module_owner'=>$id,'module_operation'=>$name,'batch_handler'=>'cms_module_api_batch']))
        throw new DomainException('Module operation contract changed.');
    $raw=cms_query($db,"SELECT payload FROM core_records WHERE space='core' AND record_key='module-state.dat'")->fetchColumn();
    $state=json_decode($raw===false?cms_store_defaults()['@core/module-state.dat']:$raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($state)||!cms_module_runtime_enabled($id,cms_module_raw_registry(),$state,$db))
        throw new DomainException('Module operation unavailable.');
    if ($spec['access']==='account') {
        require_once __DIR__.'/access.php';
        if ($actor===null||!cms_access_allowed($db,$actor,'module.'.$id.'.'.$spec['permission'])) throw new DomainException('Module operation access denied.');
    } elseif ($spec['access']==='owner') {
        if (!$ownerContext||!cms_module_owner_session($db)) throw new DomainException('Owner operation access denied.');
        $actor=null; // no account capability or owner ID passed to provider
    } else $actor=null;
    // Defensive write guard for the shared PDO connection; not a sandbox
    // against deployment-trusted code opening other resources.
    $previous=(int)$db->query('PRAGMA query_only')->fetchColumn();
    $db->exec('PRAGMA query_only=ON');
    try {
        if (!empty($package['ui_surfaces'])||!empty($package['profile_sections'])) {
            require_once __DIR__.'/ui-surface-access.php';
            cms_ui_surface_export_guard($db,$package,$name,$inputs,$actor);
        }
        $provider=cms_module_api_provider($id);
        $results=$provider[$name]($db,$inputs,$actor);
        if (!$db->inTransaction()||!is_array($results)) throw new LogicException('Invalid module operation execution.');
        return $results;
    } finally {$db->exec('PRAGMA query_only='.($previous===0?'OFF':'ON'));}
}
