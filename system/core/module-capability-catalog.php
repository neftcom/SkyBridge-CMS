<?php
// Internal companion of module-catalog.php; loaded by its existing entry.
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
                !is_array($type)||array_diff(array_keys($type),['fields','label','function_fields','selectors'])||
                !is_array($type['fields']??null)||!array_is_list($type['fields'])||
                array_filter($type['fields'],static fn($field)=>!is_string($field))||
                !in_array('title',$type['fields'],true)||
                array_diff($type['fields'],['title','summary','text'])||
                count(array_unique($type['fields']))!==count($type['fields'])||
                !is_string($type['label']??null)||!preg_match('/^[a-z][a-z0-9_.-]*$/D',$type['label']))
                throw new InvalidArgumentException('Invalid search type or criteria.');
            // A provider can declare stable, placement-local numeric resource
            // selectors. It never supplies a URL or overrides common query keys.
            if(array_key_exists('selectors',$type)) {
                $selectors=$type['selectors'];
                if(!is_array($selectors)||!array_is_list($selectors)||!$selectors||count($selectors)>8)
                    throw new InvalidArgumentException('Invalid resource selectors.');
                foreach($selectors as $key) if(!is_string($key)||!preg_match('/^[a-z][a-z0-9]{1,15}$/D',$key)||
                    in_array($key,['pi','ft','bp','lang','own','mc','mf','mv','tab','ch'],true))
                    throw new InvalidArgumentException('Invalid resource selector key.');
                if(count($selectors)!==count(array_unique($selectors)))
                    throw new InvalidArgumentException('Duplicate resource selector.');
            }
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
