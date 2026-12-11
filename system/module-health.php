<?php
require_once __DIR__.'/core/db.php';
require_once __DIR__.'/core/admin-views.php';
// Read-only local diagnostics. No network requests, secret reads, repair or
// automatic state changes. "Ready locally" is not a verified integration.
function sps_module_registry_errors(array $registry): array {
    $errors=[];$routes=[];
    foreach(cms_module_discovery()['errors'] as $id=>$error) $errors[]=$id.': '.$error;
    foreach ($registry as $id=>$def) {
        try {
            cms_module_dependency_order($id,$registry);
            if (isset($def['capabilities']['search'])&&!isset($def['block'])) throw new RuntimeException('Search requires a block contract.');
        } catch(Throwable $e) {$errors[]=$id.': '.$e->getMessage();}
        foreach ($def['relations'] ?? [] as $target=>$label)
            if ($id===$target || !isset($registry[$target]) || !is_string($label) || $label==='' || (empty($def['core'])&&empty($registry[$target]['core']))) $errors[]=$id.': неверная связь '.$target;
        foreach ($def['technical_routes'] ?? [] as $view=>$url) {
            if (!isset($def['technical'][$view]) || !is_string($url)
                || (!preg_match('~^setting\.php\?act=[a-z-]+(?:&view=[a-z-]+)?$~D',$url)
                    && (empty($def['core'])||!str_starts_with($url,'core.php?view=')||!cms_core_admin_service(substr($url,strlen('core.php?view='))))) || isset($routes[$url]))
                $errors[]=$id.': неверный или повторяющийся адрес настройки '.$view;
            else $routes[$url]=$id;
        }
        foreach ($def['technical'] ?? [] as $view=>$label) {
            if (isset($def['technical_routes'][$view])) continue;
            if (!in_array('admin',$def['hooks'] ?? [],true) || ($view!=='index' && !in_array($view,$def['views'] ?? [],true)))
                $errors[]=$id.': вкладка без зарегистрированного обработчика '.$view;
        }
        foreach (($def['health_files'] ?? []) as $path)
            if (!is_string($path) || !preg_match('~^(?:modules|system|templates|vid)/[a-zA-Z0-9._/-]+$~D',$path)
                || preg_match('~(?:^|/)\.{1,2}(?:/|$)|//~',$path)
                || (empty($def['core'])&&preg_match('~^(?:modules/|templates/[^/]+/modules/)([^/]+)/~',$path,$owner)&&$owner[1]!==$id)) $errors[]=$id.': неверный путь контрольного файла';
    }
    return $errors;
}
function sps_module_health_one(string $id,array $def,callable $exists,callable $requested,callable $handlers,callable $file,callable $extension,?PDO $db=null): array {
    $installed=$exists($id);$want=null;$stateError=false;
    try {$want=$requested($id);} catch (Throwable $e) {$stateError=true;}
    $missing=$installed?$handlers($id):[];
    foreach (array_unique(($def['health_files'] ?? [])) as $path)
        if (!$file($path)) $missing[]=$path;
    $blocks=array_map(static fn(array $row)=>$row['state'],cms_core_module_block_report($def));
    $missing=array_values(array_unique($missing));
    $extensions=[];
    foreach (cms_module_php_extensions($def,$db) as $name) if (!$extension($name)) $extensions[]=$name;
    $state=!$installed?'missing':($stateError?'state-error':($want===false?'off':(($missing||in_array(false,array_map(static fn($v)=>$v==='ready',$blocks),true))?'incomplete':($extensions?'degraded':'ready'))));
    return ['id'=>$id,'installed'=>$installed,'requested'=>$want,'state'=>$state,'missing'=>$missing,'extensions'=>$extensions,
        'optional'=>!empty($def['optional']),'internal'=>!empty($def['internal']),'title'=>$def['title'],'group'=>!empty($def['core'])?'Ядро':$def['group'],
        'purpose'=>$def['purpose']??null,'capabilities'=>$def['capabilities']??[],'core_blocks'=>$blocks];
}
function sps_module_dependency_health(array $registry,array $rows): array {
    foreach ($rows as &$row) {$row['needs']=[];$row['used_by']=[];}
    unset($row);
    foreach ($registry as $id=>$def) {
        if (!isset($rows[$id])) continue;
        try {$dependencies=cms_module_dependency_order($id,$registry);}
        catch (DomainException $failure) {
            $dependencies=$def['requires']??[];
            $rows[$id]['dependency_error']=true;
        }
        foreach ($dependencies as $dep) {
            if ($dep===$id) continue;
            $state=$rows[$dep]['state']??'missing';
            if ($state!=='ready') $rows[$id]['needs'][$dep]=$state;
            if ($rows[$id]['requested']===true&&$rows[$id]['installed']&&isset($rows[$dep]))
                $rows[$dep]['used_by'][]=$id;
        }
    }
    foreach ($rows as &$row) if ($row['state']==='ready'&&($row['needs']||!empty($row['dependency_error']))) $row['state']='incomplete';
    unset($row);
    return $rows;
}
function sps_module_health_projection(array $registry,?PDO $db,bool $dbError=false): array {
    $ids=array_keys($registry);$rows=[];
    $requested=Module::requestedMany($ids);
    $schemas=$dbError?array_fill_keys($ids,cms_module_schema_error()):cms_module_schema_status_many($ids,$db);
    foreach ($registry as $id=>$def) {
        $row=sps_module_health_one($id,$def,[Module::class,'exists'],
            static fn($id)=>$requested[$id]??throw new RuntimeException('Module state unavailable.'),
            [Module::class,'missingHandlers'],static function(string $relative): bool {
                $path=DR.'/'.$relative;
                return is_file($path) && realpath($path)===$path && is_readable($path);
            },'extension_loaded',$db);
        $row['schema']=$schemas[$id];
        if ($row['requested']===true&&in_array($row['schema']['status'],['error','update'],true)) $row['state']='schema-error';
        $rows[$id]=$row;
    }
    return ['modules'=>sps_module_dependency_health($registry,$rows),'registry_errors'=>sps_module_registry_errors($registry)];
}
function sps_module_health_report(): array {
    $registry=Module::registry();$db=null;
    try {
        if (cms_db_exists()) $db=cms_db();
        $read=static fn(?PDO $db)=>sps_module_health_projection($registry,$db);
        return $db&&!$db->inTransaction()?cms_transaction($db,$read):$read($db);
    } catch(Throwable) {return sps_module_health_projection($registry,null,true);}
}
function sps_module_health_labels(): array {
    return array_map('cms_t',['ready'=>'module_ready','off'=>'module_off','missing'=>'module_missing',
        'incomplete'=>'module_incomplete','degraded'=>'module_degraded','state-error'=>'module_state_error','schema-error'=>'module_schema_error']);
}
function sps_module_health_problem(array $row): bool {return !in_array($row['state'],['ready','off'],true);}
function sps_module_health_summary(array $rows): array {
    $counts=['total'=>0,'ready'=>0,'off'=>0,'problem'=>0];
    foreach ($rows as $row) {
        if ($row['internal']) continue;
        ++$counts['total'];
        ++$counts[sps_module_health_problem($row)?'problem':$row['state']];
    }
    return $counts;
}
