<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/translations.php';
require_once __DIR__.'/locale.php';

// Deployment-owned block contracts. Database records select a registered
// module, never a path, function name or executable template.
const CMS_NAVIGATION_PLACEMENTS=['@navigation'=>'navigation','@breadcrumbs'=>'nav_trail'];
function cms_block_available(string $id): bool {return in_array($id,['@content','@selection'],true)||isset(CMS_NAVIGATION_PLACEMENTS[$id])||Module::enabled($id);}
function cms_block_permission(string $id): string {
    if ($id==='@content') throw new LogicException('Content permissions require a structure.');
    if ($id==='@selection') throw new LogicException('Read-only selection has no interaction permission.');
    return 'module.'.$id.'.interact';
}
function cms_block_contract(string $module): array {
    if ($module==='@content') {
        require_once __DIR__.'/content-block.php';
        return cms_content_block_contract();
    }
    if ($module==='@selection') {
        require_once __DIR__.'/selection-block.php';
        return cms_selection_block_contract();
    }
    if (isset(CMS_NAVIGATION_PLACEMENTS[$module])) {
        require_once __DIR__.'/navigation-view.php';
        return cms_nav_placement_contract(substr($module,1));
    }
    static $cache=[];
    if (isset($cache[$module])) return $cache[$module];
    $def=Module::registry()[$module] ?? null;
    if (!is_array($def) || !is_array($def['block'] ?? null)) throw new InvalidArgumentException('Unknown block type.');
    $contract=$def['block'];
    $expected=cms_package_relative($module).'/block.php';
    if (($contract['provider'] ?? null)!==$expected || !preg_match('/^[a-z0-9-]+$/D',$contract['view']??''))
        throw new RuntimeException('Invalid deployed block contract.');
    $path=dirname(__DIR__,2).'/'.$expected;
    if (!is_file($path) || realpath($path)!==$path) throw new RuntimeException('Block provider unavailable.');
    $provider=require $path;
    if (!is_array($provider) || !is_callable($provider['validate']??null) || !is_callable($provider['model']??null) || !is_callable($provider['options']??null))
        throw new RuntimeException('Incomplete block contract.');
    $capabilities=cms_module_capabilities($module);
    if (isset($capabilities['search'])&&!is_callable($provider['search']??null))
        throw new RuntimeException('Declared search capability has no provider.');
    if (isset($capabilities['search'])&&$capabilities['search']['deduplicate']==='scope'&&!is_callable($provider['scope']??null))
        throw new RuntimeException('Declared scope search has no scope resolver.');
    if (isset($capabilities['media'])&&!is_callable($provider['scope']??null))
        throw new RuntimeException('Declared media capability has no scope resolver.');
    $declarations=cms_module_package($module)['data_requests']??[];
    $operations=$declarations['page.render']??[];
    $own=in_array('module.placement.render',$operations,true);
    $external=(bool)array_diff($operations,['module.placement.render']);
    if (isset($provider['data_requests'])||isset($provider['read_models'])!==$own||isset($provider['requests'])!==$external||
        ($own&&!is_callable($provider['read_models']))||($external&&!is_callable($provider['requests'])))
        throw new RuntimeException('Invalid block data request contract.');
    return $cache[$module]=['view'=>$contract['view'],'data_requests'=>$declarations]+$provider;
}
function cms_block_types(array $modes=[],?array $policy=null): array {
    $core=cms_block_contract('@content');
    $selection=cms_block_contract('@selection');
    $out=['@content'=>['label'=>cms_t('j0215'),'fields'=>($core['fields'])(($core['options'])())],
        '@selection'=>['label'=>cms_t('selection_block'),'fields'=>($selection['fields'])(($selection['options'])())]];
    foreach (CMS_NAVIGATION_PLACEMENTS as $id=>$label) {
        $p=cms_block_contract($id);
        $out[$id]=['label'=>cms_t($label),'fields'=>($p['fields'])(($p['options'])())];
    }
    $policy??=cms_function_policy();
    $eligible=array_filter(Module::registry(),static fn($def,$id)=>isset($def['block'])&&cms_module_placement_allowed($modes,$id,$policy),ARRAY_FILTER_USE_BOTH);
    $readiness=cms_presentation_provider_readiness(array_keys($eligible));
    foreach ($eligible as $id=>$def) if ($readiness[$id]) {
        $p=cms_block_contract($id);$options=($p['options'])();
        $fields=isset($p['fields'])?($p['fields'])($options):[];
        $out[$id]=['label'=>$def['title'],'fields'=>cms_block_setting_fields($id,$fields,$modes,$policy),
            'functions'=>array_map(static fn($fn)=>cms_presentation_module_label($id,$fn[0]),array_filter(cms_presentation_module_blocks()[$id][2]??[],static fn($slot)=>cms_module_output_allowed($modes,$id,$slot,$policy),ARRAY_FILTER_USE_KEY))];
    }
    foreach ($out as $id=>&$type) {
        array_push($type['fields'],...cms_block_variant_fields(cms_block_contract($id)['view']));
    }
    unset($type);
    return $out;
}
function cms_block_variant_fields(string $view): array {
    $root=cms_active_theme_root();
    $sources=['display_variant'=>[$view,'block_appearance']];
    $hasPager=$view==='core-content';
    foreach (cms_presentation_module_blocks() as [$moduleView,,$features]) {
        if ($moduleView===$view&&isset($features['pagination'])) $hasPager=true;
    }
    if ($hasPager) $sources['pagination_variant']=['pagination','block_pager'];
    $fields=[];
    foreach ($sources as $key=>[$part,$label]) {
        $choices=cms_theme_block_forms($root,$part);
        if (count($choices)>1) $fields[]=['key'=>$key,'label'=>cms_t($label),'type'=>'select','default'=>'','empty'=>false,
            'options'=>[''=>cms_t('content_auto')]+array_map('cms_t',$choices)];
    }
    return $fields;
}
function cms_block_variant_choices(array $choices,string $saved): array {
    if ($saved!==''&&!isset($choices[$saved])) $choices[$saved]=sprintf(cms_t('block_variant_missing'),$saved);
    return $choices;
}
function cms_block_setting_fields(string $module,array $fields,array $modes,?array $policy=null): array {
    $byKey=array_column($fields,null,'key');
    if (array_diff_key(cms_module_setting_bindings($module),$byKey)) throw new RuntimeException('Function settings binding names an undeclared field.');
    $locked=cms_module_locked_settings($module,$modes,$policy);
    return array_values(array_filter($fields,static fn($field)=>!isset($locked[$field['key']])));
}
// Do not accept a posted locked value, even if a stale browser still displays it.
// Merge only trusted saved values before provider validation, not hidden client inputs.
function cms_block_input_with_locked(array $input,array $saved,array $locked): array {
    if (array_intersect_key($input,$locked)) throw new InvalidArgumentException(cms_t('request_rejected'));
    return $input+array_intersect_key($saved,$locked);
}
function cms_block_assert_locked_preserved(array $config,array $saved,array $locked): void {
    foreach(array_intersect_key($saved,$locked) as $key=>$value)
        if (!array_key_exists($key,$config)||$config[$key]!==$value) throw new DomainException(cms_t('request_rejected'));
}
function cms_block_field_models(array $type,array $config): array {
    $out=[['key'=>'title','label'=>cms_t('j0454'),'type'=>'text','value'=>$config['title']??'','required'=>false]];
    foreach($type['fields'] as $field) {
        $key=$field['key']??'';
        if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_]*$/D',$key)||$key==='title'||
            !in_array($field['type']??null,['text','textarea','select','number','checkbox','ordered_fields'],true))
            throw new LogicException('Invalid deployed block field.');
        $field['value']=$config[$key]??($field['default']??'');
        if (in_array($key,['display_variant','pagination_variant'],true))
            $field['options']=cms_block_variant_choices($field['options'],(string)$field['value']);
        $field['required']=(bool)($field['required']??false);$out[]=$field;
    }
    return $out;
}
function cms_block_bounded_int($value,int $min,int $max,int $default): int {
    $n=filter_var($value??$default,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
    if ($n===false) throw new InvalidArgumentException('Invalid numeric setting.');
    return $n;
}
function cms_block_slug($value): string {
    if (!is_string($value)||!preg_match('/^[a-z][a-z0-9_-]{0,62}$/D',$value)) throw new InvalidArgumentException('Invalid scope key.');
    return $value;
}
function cms_block_number(int $id,string $prefix='bp_'): int {
    return filter_var($_GET[$prefix.$id]??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
}
// Keep first/last and the neighborhood of the current page even in very long threads.
function cms_block_page_links(int $number,int $pages,callable $url): array {
    if ($pages<=1) return [];
    $numbers=array_unique([1,...range(max(1,$number-2),min($pages,$number+2)),$pages]);
    sort($numbers,SORT_NUMERIC);
    $links=[];
    foreach($numbers as $n) $links[$n]=$url($n);
    return $links;
}
function cms_block_pagination(string $path,int $id,int $number,int $pages,array $params=[]): array {
    $url=static fn(int $n)=>cms_block_url($path,$id,$n,$params);
    return ['number'=>$number,'pages'=>$pages,'page_links'=>cms_block_page_links($number,$pages,$url),
        'previous'=>$number>1?$url($number-1):null,'next'=>$number<$pages?$url($number+1):null];
}
function cms_block_rows(string $uid,bool $onlyEnabled=false): array {
    if (!preg_match('/^[a-f0-9]{32}$/D',$uid) || !cms_db_exists()) return [];
    $sql='SELECT * FROM core_page_blocks WHERE page_uid=?'.($onlyEnabled?' AND enabled=1':'').' ORDER BY position,id';
    $rows=cms_query(cms_db(),$sql,[$uid])->fetchAll();
    foreach($rows as &$row) {
        $row['config']=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($row['config'])) throw new RuntimeException('Invalid block configuration.');
    }
    unset($row);return $rows;
}
function cms_block_int($value,int $min=0): int {
    $number=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min]]);
    if ($number===false) throw new InvalidArgumentException('Invalid numeric field.');
    return $number;
}
function cms_block_save(array $post): int {
    $db=cms_db();
    return $db->inTransaction()?cms_block_save_inside($db,$post):cms_transaction($db,static fn(PDO $db)=>cms_block_save_inside($db,$post));
}
function cms_block_save_inside(PDO $db,array $post): int {
    $uid=$post['page_uid']??null;$module=$post['module_id']??null;
    if (!is_string($uid)||cms_page_by_uid($uid)===null||!is_string($module)||!cms_block_available($module))
        throw new InvalidArgumentException('Select a page and an enabled block type.');
    if (!cms_module_placement_current($db,$uid,$module)) throw new DomainException(cms_t('request_rejected'));
    $id=cms_block_int($post['block_id']??0);$revision=cms_block_int($post['revision']??0);
    $position=cms_block_int($post['position']??0);
    $enabled=isset($post['enabled'])?1:0;
    $provider=cms_block_contract($module);
    $input=$post['config']??[];
    if (!is_array($input)) throw new InvalidArgumentException('Invalid block configuration.');
    $previous=$id?cms_query($db,'SELECT config_json FROM core_page_blocks WHERE id=? AND page_uid=? AND module_id=?',[$id,$uid,$module])->fetchColumn():null;
    if ($id&&$previous===false) throw new DomainException('Block changed.');
    $saved=$previous?json_decode($previous,true,32,JSON_THROW_ON_ERROR):[];
    $locked=[];$feed=null;
    if ($module==='@content') {
        $policy=cms_function_policy($db,true);
        $feed=cms_content_feed_update($saved,$input,$policy);
        unset($input['feed_modes'],$input['feed_inherit']);
        $input['feed_format']=$feed['feed_format']??'off';
    }
    if (!str_starts_with($module,'@')&&cms_module_setting_bindings($module)) {
        $locked=cms_module_locked_settings($module,cms_section_output_modes($db,$uid),cms_function_policy($db,true));
        $input=cms_block_input_with_locked($input,$saved,$locked);
    }
    $keys=['display_variant','pagination_variant'];
    $variants=array_intersect_key($input,array_flip($keys));
    $config=($provider['validate'])(array_diff_key($input,array_flip($keys)));
    cms_block_assert_locked_preserved($config,$saved,$locked);
    $fields=array_column(cms_block_variant_fields($provider['view']),null,'key');
    foreach ($keys as $key) {
        $choice=array_key_exists($key,$variants)?$variants[$key]:($saved[$key]??'');
        if ($choice==='') continue;
        if (!is_string($choice)||(!isset($fields[$key]['options'][$choice])&&$choice!==($saved[$key]??null)))
            throw new InvalidArgumentException('Unknown display variant.');
        $config[$key]=$choice;
    }
    if ($module==='@content') {
        // All core placements use the same site policy, not just the primary
        // block of a managed structure. Inheritance is server-owned storage.
        foreach (array_keys($policy,'deny',true) as $key) {
            if (!isset($config[$key])||!is_scalar($config[$key])) continue;
            if (!cms_function_local_edit_allowed($key,(string)($saved[$key]??'auto'),(string)$config[$key],$policy))
                throw new InvalidArgumentException(cms_t('request_rejected'));
        }
        if (!empty($feed['feed_inherit'])) $config['feed_inherit']=$feed['feed_inherit'];
        $managed=$id?cms_query($db,"SELECT json_extract(b.config_json,'$.type') AS type_key,json_extract(b.config_json,'$.set') AS set_key
            FROM core_site_instances i JOIN core_page_blocks b ON b.id=i.block_id WHERE i.block_id=?",[$id])->fetch():false;
        if ($managed) {
            // Matrix-only keys are not editable by a placement form.
            $config+=array_intersect_key($saved,array_flip(['module_output','search_index']));
            if ($config['type']!==$managed['type_key']||$config['set']!==$managed['set_key']||!empty($config['entry'])||in_array($config['view'],['component','form'],true))
                throw new DomainException('The site builder owns this section type and catalog.');
        }
    }
    $scope=isset($provider['scope'])?($provider['scope'])($config):'';
    if (!is_string($scope)) throw new RuntimeException('Invalid block scope.');
    $json=json_encode($config,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    if (!$id) {
        if ($revision!==0) throw new InvalidArgumentException('Invalid revision.');
        // Position is user-supplied; do not overwrite another block.
        cms_query($db,'INSERT INTO core_page_blocks(page_uid,module_id,scope_key,position,config_json,enabled) VALUES(?,?,?,?,?,?)',[$uid,$module,$scope,$position,$json,$enabled]);
        return (int)$db->lastInsertId();
    }
    if (cms_query($db,'UPDATE core_page_blocks SET scope_key=?,position=?,config_json=?,enabled=?,revision=revision+1 WHERE id=? AND page_uid=? AND module_id=? AND revision=?',
        [$scope,$position,$json,$enabled,$id,$uid,$module,$revision])->rowCount()!==1) throw new DomainException('Block changed.');
    return $id;
}
function cms_block_delete(string $uid,int $id,int $revision): void {
    if (cms_query(cms_db(),'SELECT 1 FROM core_site_sections WHERE block_id=?',[$id])->fetchColumn()!==false) throw new DomainException('Disable this section in the site builder.');
    if (cms_query(cms_db(),'DELETE FROM core_page_blocks WHERE page_uid=? AND id=? AND revision=?',[$uid,$id,$revision])->rowCount()!==1)
        throw new DomainException('Block changed.');
}
function cms_block_url(string $pagePath,int $id,int $number,array $extra=[]): string {
    $params=cms_block_query($_GET);
    $key='bp_'.$id;
    if ($number>1) $params[$key]=$number;else unset($params[$key]);
    foreach($extra as $key=>$v) if (is_string($key)&&preg_match('/^(bp|ft|pi|ch|mc|mf|mv|own)_[1-9]\d*$/D',$key,$m)) {
        if (in_array($m[1],['bp','ft'],true)&&is_int($v)) $v=(string)$v;
        if (cms_block_query_value($m[1],$v)) $params[$key]=$v;else unset($params[$key]);
    }
    if (isset($_GET['tab'])&&is_string($_GET['tab'])&&preg_match('/^[a-z0-9-]+$/D',$_GET['tab'])) $params['tab']=$_GET['tab'];
    if (isset($_GET['lang'])&&is_string($_GET['lang'])&&isset(cms_languages()[$_GET['lang']])) $params['lang']=$_GET['lang'];
    return $pagePath.($params?'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986):'');
}
// Forum instances are siblings only on the section index. A branch or topic
// request belongs to a single enabled forum placement of the current page.
// Other kinds of placements retain their independently configured behavior.
function cms_block_context_rows(array $rows,array $query): array {
    $own=[];
    foreach($rows as $row) if ($row['module_id']==='@content'&&array_key_exists('own_'.(int)$row['id'],$query)) $own[]=(int)$row['id'];
    if ($own) {
        $focus=count($own)===1?$own[0]:null;
        return array_values(array_filter($rows,static fn(array $row): bool=>$row['module_id']!=='@content'||(int)$row['id']===$focus));
    }
    $forum=static fn(array $row): bool=>$row['module_id']==='@content'&&($row['config']['view']??'')==='forum';
    $topics=[];$branches=[];
    foreach($rows as $row) {
        if (!$forum($row)||(int)$row['enabled']!==1) continue;
        $id=(int)$row['id'];
        if (array_key_exists('pi_'.$id,$query)) $topics[$id]=true;
        if (array_key_exists('mc_'.$id,$query)&&$query['mc_'.$id]!=='') $branches[$id]=true;
    }
    // A topic link has precedence over stale branch state. Ambiguous
    // selections cannot expand the view to the unrelated forum indexes.
    $selected=$topics?:$branches;
    if (!$selected) return $rows;
    $focus=count($selected)===1?array_key_first($selected):null;
    return array_values(array_filter($rows,static fn(array $row): bool=>!$forum($row)||(int)$row['id']===$focus));
}
// Only the kernel groups requests. The provider returns typed inputs, not SQL.
function cms_block_data_requests(array $provider,array $block,object $page): array {
    $operations=$provider['data_requests']['page.render']??[];
    if (!$operations&&!isset($provider['requests'])) return [];
    require_once __DIR__.'/api.php';
    $own=in_array('module.placement.render',$operations,true);
    $requests=isset($provider['requests'])?($provider['requests'])($block,$page):[];
    if (!is_array($requests)) throw new InvalidArgumentException('Invalid block requests.');
    foreach($requests as $key=>$request) {
        if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_]*$/D',$key)||!is_array($request)||
            array_diff(array_keys($request),['operation','input'])||!is_string($request['operation']??null)||
            !in_array($request['operation'],$operations,true)||$request['operation']==='module.placement.render'||
            ($own&&$key==='placement')||!is_array($request['input']??null))
            throw new InvalidArgumentException('Undeclared block data request.');
        cms_core_api_input($request['operation'],$request['input']);
    }
    // The kernel, never a provider callback, binds the private operation
    // to the current placement. A module cannot request another module's model.
    if ($own) {
        $input=['block_id'=>(int)$block['id'],'revision'=>(int)$block['revision']];
        cms_core_api_input('module.placement.render',$input);
        $requests['placement']=['operation'=>'module.placement.render','input'=>$input];
    }
    return $requests;
}
function cms_block_module_models(PDO $db,object $page,array $inputs,?int $actor): array {
    require_once __DIR__.'/module-render-plan.php';
    require_once __DIR__.'/site-section-routes.php';
    if (!$db->inTransaction()) throw new LogicException('Module render snapshot required.');
    $access=cms_query($db,'SELECT access FROM core_pages WHERE uid=? AND published=1',[$page->uid])->fetchColumn();
    if (!in_array((int)$access,[1,2],true)||((int)$access===2&&($actor===null||!cms_access_allowed($db,$actor,'page.restricted')))||
        !cms_site_section_page_allowed($db,$page->uid)||!cms_content_page_scope_allowed($db,$page->uid,$actor,cms_site_section_host_key()))
        return array_fill(0,count($inputs),['model'=>null,'failed'=>0]);
    $rows=array_column(cms_block_rows($page->uid,true),null,'id');
    return cms_module_render_plan($inputs,$rows,static function(string $module) use($db,$page,$actor): ?callable {
        if (!cms_module_placement_current($db,$page->uid,$module)) return null;
        $provider=cms_block_contract($module);
        if (!in_array('module.placement.render',$provider['data_requests']['page.render']??[],true)) return null;
        return static function(array $rows) use($provider,$db,$page,$actor): array {
            foreach($rows as $row) if (isset($provider['scope'])&&($provider['scope'])($row['config'])!==$row['scope_key'])
                throw new RuntimeException('Invalid placement scope.');
            return ($provider['read_models'])($db,$rows,$page,$actor);
        };
    });
}
function cms_block_models(object $page,?array &$navigation=null,?object $config=null): array {
    if ($config!==null) {
        require_once __DIR__.'/navigation-view.php';
        $navigation=cms_nav_empty_projection();
    }
    require_once __DIR__.'/site-section-routes.php';
    if (cms_db_exists()&&!cms_content_page_scope_allowed(cms_db(),$page->uid,cms_content_access_actor($GLOBALS['User']??null),cms_site_section_host_key())) return [];
    require_once __DIR__.'/presentation-functions.php';
    $modes=cms_db_exists()?cms_section_output_modes(cms_db(),$page->uid):[];
    $out=[];$prepared=[];$groups=[];$failed=[];$data=[];
    if ($config!==null) $groups['navigation.group.render'][]=['id'=>0,'key'=>'shell','input'=>['group'=>'gorizont']];
    foreach (cms_block_context_rows(cms_block_rows($page->uid,true),$_GET) as $block) {
        if (!cms_block_available($block['module_id'])||!cms_module_placement_allowed($modes,$block['module_id'])||
            (!str_starts_with($block['module_id'],'@')&&!cms_presentation_provider_ready($block['module_id']))) continue;
        try {
            $provider=cms_block_contract($block['module_id']);
            if (isset($provider['scope'])&&($provider['scope'])($block['config'])!==$block['scope_key'])
                throw new RuntimeException('Invalid placement scope.');
            $requests=cms_block_data_requests($provider,$block,$page);
            foreach($requests as $key=>$request) $groups[$request['operation']][]=['id'=>$block['id'],'key'=>$key,'input'=>$request['input']];
            $prepared[$block['id']]=[$block,$provider];
        } catch(Throwable $e) {$prepared[$block['id']]=[$block,[]];$failed[$block['id']]=$e;}
    }
    if ($groups) {
        require_once __DIR__.'/api.php';
        $db=cms_db_exists()?cms_db():null;
        $context=CmsCoreApiContext::pageRender($db,$page,$config);
        try {
            $plan=cms_core_api_read_plan(array_map(static fn(array $requests): array=>array_column($requests,'input'),$groups),$context);
            foreach($groups as $operation=>$requests) foreach($requests as $i=>$request) {
                if (isset($plan['failed'][$operation])) $failed[$request['id']]=$plan['failed'][$operation];
                else $data[$request['id']][$request['key']]=$plan['results'][$operation][$i];
            }
        } catch(Throwable $e) {
            foreach($groups as $requests) foreach($requests as $request) $failed[$request['id']]=$e;
        }
    }
    if ($config!==null) {
        if (isset($data[0]['shell'])) $navigation=$data[0]['shell'];
        elseif (isset($failed[0])) error_log('CMS: navigation shell unavailable: '.get_class($failed[0]));
    }
    foreach($prepared as $id=>[$block,$provider]) {
        try {
            if (isset($failed[$id])) throw $failed[$id];
            $model=!empty($provider['data_requests']['page.render'])?($provider['model'])($block,$page,$data[$id]??[]):($provider['model'])($block,$page);
        } catch(Throwable $e) {
            // A disabled, incomplete or damaged module must not take down
            // unrelated page content. Do not expose paths or SQL errors.
            error_log('CMS: block model unavailable: '.$block['module_id'].' '.get_class($e));
            $provider=['view'=>'unavailable'];$model=['title'=>$block['module_id']==='@content'?cms_t('j0215'):(Module::registry()[$block['module_id']]['title']??$block['module_id'])];
        }
        if ($model!==null) {
            $code=$_GET['br_'.$block['id']]??'';
            $model['notice']=is_string($code)&&in_array($code,['saved','pending','error','limit','busy','unavailable'],true)?cms_t('block_'.$code):'';
            $out[]=['id'=>$block['id'],'view'=>$provider['view'],'module_output'=>$modes,'display_variant'=>$block['config']['display_variant']??null,
                'pagination_variant'=>$block['config']['pagination_variant']??null,'data'=>$model];
        }
    }
    return $out;
}
