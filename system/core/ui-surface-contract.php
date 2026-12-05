<?php
// Declarative UI contributions are data, not renderer paths or execution
// grants. All contexts are supplied by the already authorized controller.
function cms_ui_surface_contexts(): array {
    return [
        'site'=>['service'=>null,'fields'=>[],'zones'=>['header','footer','sidebar-left','sidebar-right'],'private'=>false],
        'profile'=>['service'=>'users','fields'=>[],'zones'=>['section','tabs','actions'],'private'=>true],
        'page'=>['service'=>'pages','fields'=>['page_uid'=>'string'],'zones'=>['tabs','actions'],'private'=>false],
        'material'=>['service'=>'content_queries','fields'=>['page_uid'=>'string','block_id'=>'integer','entry_id'=>'string','revision'=>'positive'],'zones'=>['tabs','actions'],'private'=>false],
        'project'=>['service'=>'access','fields'=>['group_id'=>'string','revision'=>'positive'],'zones'=>['tabs','actions'],'private'=>true],
        'file'=>['service'=>'files','fields'=>['workspace_id'=>'string','node_id'=>'string','revision'=>'positive'],'zones'=>['tabs','actions'],'private'=>true]
    ];
}
function cms_ui_surface_result_spec(): array {
    return ['items'=>['$list'=>['label'=>'string','value'=>'string','href'=>'string']]];
}
function cms_ui_surface_name($name): bool {return is_string($name)&&preg_match('/^[a-z][a-z0-9_-]*$/D',$name)===1;}
function cms_ui_surface_validate_spec(array $package,$name,$s): array {
    if (cms_core_package($package['id'])||!in_array('modules',$package['uses'],true)||
        !cms_ui_surface_name($name)||!is_array($s)||array_diff(array_keys($s),['title','operation','version','context','zones'])||count($s)!==5||
        !is_string($s['title']??null)||!preg_match('/^[a-z][a-z0-9_.-]*$/D',$s['title'])||
        !is_string($s['operation']??null)||!is_int($s['version']??null)||!is_string($s['context']??null)||
        !is_array($s['zones']??null)||!array_is_list($s['zones'])||!$s['zones'])
        throw new InvalidArgumentException('Invalid UI surface declaration.');
    $ctx=cms_ui_surface_contexts()[$s['context']]??null;
    $op=$package['provides_operations'][$s['operation']]??null;
    if (!$ctx||($ctx['service']!==null&&!in_array($ctx['service'],$package['uses'],true))||
        array_filter($s['zones'],static fn($z)=>!is_string($z))||
        count(array_unique($s['zones']))!==count($s['zones'])||array_diff($s['zones'],$ctx['zones'])||
        !$op||$op['version']!==$s['version']||$op['effect']!=='read'||
        ($ctx['private']&&$op['access']!=='account')||!in_array($op['access'],['public','account'],true)||
        $op['fields']!=$ctx['fields']||count($op['required'])!==count($ctx['fields'])||
        array_diff(array_keys($ctx['fields']),$op['required'])||$op['result']!=cms_ui_surface_result_spec())
        throw new InvalidArgumentException('UI surface requires an exact typed context read.');
    return $s;
}
function cms_ui_surface_manifest(array $package,$sections): array {
    if (!is_array($sections)||!$sections||array_is_list($sections)) throw new InvalidArgumentException('Invalid UI surfaces.');
    foreach($sections as $name=>$s) {
        if (isset($package['profile_sections'][$name])) throw new InvalidArgumentException('Duplicate UI section identity.');
        cms_ui_surface_validate_spec($package,$name,$s);
    }
    return $sections;
}
// The established profile_sections declaration is a private profile section
// in the same catalogue. It has no separate executor or placement store.
function cms_ui_surface_catalog(array $packages): array {
    $out=[];
    foreach($packages as $id=>$p) {
        $specs=$p['ui_surfaces']??[];
        foreach($p['profile_sections']??[] as $name=>$s)
            $specs[$name]=$s+['context'=>'profile','zones'=>['section']];
        foreach($specs as $name=>$s) {
            $s=cms_ui_surface_validate_spec($p,$name,$s);
            $op=$p['provides_operations'][$s['operation']];
            $section='module.'.$id.'.'.$name;
            foreach($s['zones'] as $zone) {
                $key=$section.'|'.$zone;
                $out[$key]=['id'=>$section,'module'=>$id,'title'=>$s['title'],'operation'=>'module.'.$id.'.'.$s['operation'],
                    'version'=>$s['version'],'context'=>$s['context'],'zone'=>$zone,'access'=>$op['access'],
                    'default'=>isset($p['profile_sections'][$name])&&$zone==='section'];
            }
        }
    }
    ksort($out,SORT_STRING);return $out;
}
function cms_ui_surface_href(string $href): bool {
    if ($href==='') return true;
    if (!preg_match('//u',$href)||preg_match('/[\x00-\x20\x7f\\\\]/',$href)) return false;
    if ($href[0]==='/') {
        // Reject encoded slash/backslash/control at the route boundary too.
        $path=explode('?',explode('#',$href,2)[0],2)[0];
        return !str_starts_with($href,'//')&&!preg_match('~%(?:2f|5c|0[0-9a-f]|1[0-9a-f]|7f|25)~i',$path);
    }
    if (!str_starts_with($href,'https://')||filter_var($href,FILTER_VALIDATE_URL)===false) return false;
    $p=parse_url($href);
    return is_array($p)&&!empty($p['host'])&&!isset($p['user'])&&!isset($p['pass']);
}
function cms_ui_surface_items(array $items): array {
    if (!array_is_list($items)) throw new InvalidArgumentException('Invalid UI items.');
    foreach($items as $item) {
        if (!is_array($item)||!cms_core_api_type($item,['label'=>'string','value'=>'string','href'=>'string'])||
            trim($item['label'])===''||!preg_match('//u',$item['label'])||!preg_match('//u',$item['value'])||
            preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$item['label'].$item['value'])||
            !cms_ui_surface_href($item['href']))
            throw new InvalidArgumentException('Invalid UI item.');
    }
    return $items;
}
function cms_ui_surface_scope($scope): string {
    if (!is_string($scope)||($scope!=='site'&&!preg_match('/^[a-f0-9]{32}$/D',$scope))) throw new InvalidArgumentException('Invalid UI scope.');
    return $scope;
}
function cms_ui_surface_policy_decode(?string $raw): array {
    if ($raw===null) return [];
    $v=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($v)||array_diff(array_keys($v),['schema','version','scopes'])||
        ($v['schema']??null)!=='cms.ui-surfaces'||($v['version']??null)!==1||!is_array($v['scopes']??null))
        throw new RuntimeException('Invalid UI placement record.');
    $out=[];
    foreach($v['scopes'] as $scope=>$rows) {
        cms_ui_surface_scope($scope);
        if (!is_array($rows)) throw new RuntimeException('Invalid UI placement scope.');
        foreach($rows as $key=>$row) {
            if (!is_string($key)||!preg_match('/^module\.[a-z][a-z0-9._-]*\.[a-z][a-z0-9_-]*\|(?:header|footer|sidebar-left|sidebar-right|section|tabs|actions)$/D',$key)||
                !is_array($row)||count($row)!==2||!in_array($row['mode']??null,['on','off'],true)||
                !is_int($row['position']??null)||$row['position']<0) throw new RuntimeException('Invalid UI placement.');
            $out[$scope][$key]=['mode'=>$row['mode'],'position'=>$row['position']];
        }
        if (isset($out[$scope])) ksort($out[$scope],SORT_STRING);
    }
    ksort($out,SORT_STRING);return $out;
}
function cms_ui_surface_effective(string $key,array $spec,array $policy,?string $page): array {
    $base=$policy['site'][$key]??['mode'=>$spec['default']?'on':'off','position'=>0];
    if ($page!==null&&in_array($spec['context'],['site','page','material'],true))
        return $policy[$page][$key]??$base;
    return $base;
}
function cms_ui_surface_catalog_scope(array $catalog,string $scope): array {
    return $scope==='site'?$catalog:array_filter($catalog,static fn($r)=>in_array($r['context'],['site','page','material'],true));
}
function cms_ui_surface_policy_token(array $catalog,array $policy,string $scope): string {
    return hash('sha256',json_encode([$scope,$catalog,$policy],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function cms_ui_surface_policy_change(array $catalog,array $policy,string $scope,array $input): array {
    cms_ui_surface_scope($scope);$catalog=cms_ui_surface_catalog_scope($catalog,$scope);
    if (array_diff_key($input,$catalog)||array_diff_key($catalog,$input)) throw new DomainException('UI placement catalog changed.');
    foreach($input as $key=>$row) {
        if (!is_array($row)||count($row)!==2||!in_array($row['mode']??null,['inherit','on','off'],true)||
            (!is_int($row['position']??null)&&!is_string($row['position']??null))||
            ($n=filter_var($row['position'],FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]))===false)
            throw new InvalidArgumentException('Invalid UI placement setting.');
        if ($row['mode']==='inherit') unset($policy[$scope][$key]);
        else $policy[$scope][$key]=['mode'=>$row['mode'],'position'=>$n];
    }
    if (empty($policy[$scope])) unset($policy[$scope]);else ksort($policy[$scope],SORT_STRING);
    ksort($policy,SORT_STRING);return $policy;
}
// Compile one read per section/context input, even when it is placed in
// several zones. A context is not accepted from request parameters.
function cms_ui_surface_plan(array $catalog,array $policy,array $contexts,?string $page,array $baseJobs=[],?callable $allowed=null): array {
    $jobs=$baseJobs;$bindings=[];$private=false;$byInput=[];
    foreach($catalog as $key=>$spec) {
        $ctx=$contexts[$spec['context']]??null;
        if ($ctx===null||($spec['access']==='public'&&($ctx['public']??false)!==true)||
            ($allowed!==null&&!$allowed($spec['module']))) continue;
        $mode=cms_ui_surface_effective($key,$spec,$policy,$page);
        if ($mode['mode']!=='on') continue;
        $input=$ctx['input']??null;
        if (!is_array($input)||!cms_core_api_type($input,cms_ui_surface_contexts()[$spec['context']]['fields']))
            throw new LogicException('Invalid authorized UI context.');
        $signature=hash('sha256',serialize([$spec['operation'],$spec['version'],$input]));
        $job=$byInput[$signature]??='ui_'.$signature;
        if (!isset($jobs[$job])) $jobs[$job]=['read'=>['operation'=>$spec['operation'],'input'=>$input]];
        $bindings[]=$spec+['job'=>$job,'position'=>$mode['position']];
        $private=$private||$spec['access']==='account';
    }
    usort($bindings,static fn($a,$b)=>[$a['position'],$a['id'],$a['zone']]<=>[$b['position'],$b['id'],$b['zone']]);
    return compact('jobs','bindings','private');
}
function cms_ui_surface_project(array $bindings,array $results,callable $title): array {
    $out=[];
    foreach($bindings as $s) {
        if (!isset($results[$s['job']]['read']['items'])) continue;
        try {$items=cms_ui_surface_items($results[$s['job']]['read']['items']);}
        catch(InvalidArgumentException|TypeError $e) {continue;}
        if ($s['zone']==='actions') $items=array_values(array_filter($items,static fn($r)=>$r['href']!==''));
        if (!$items) continue;
        $out[$s['context']][$s['zone']][]=['id'=>$s['id'],'title'=>$title($s['module'],$s['title']),'items'=>$items];
    }
    return $out;
}
