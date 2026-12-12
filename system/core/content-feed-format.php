<?php
require_once __DIR__.'/function-policy.php';
require_once __DIR__.'/plain-text.php';
require_once __DIR__.'/dictionary.php';
require_once __DIR__.'/output-format.php';
// The format has no knowledge of storage, sessions, or specialized content types.
function cms_content_feed_modes(): array {
    return ['off'=>'content_feed_off','rss'=>'RSS','json'=>'JSON Feed','both'=>'content_feed_both'];
}
function cms_content_feed_orders(): array {
    return ['placement'=>'content_feed_inherit','newest'=>'material_newest','oldest'=>'material_oldest','title'=>'title','position'=>'position'];
}
function cms_content_feed_source_ids($value): array {
    $value=cms_plain_text($value,16384,true);
    $ids=[];
    foreach(preg_split('/[\s,]+/u',trim($value),-1,PREG_SPLIT_NO_EMPTY) as $token) {
        if (!preg_match('/^[1-9][0-9]*$/D',$token)||
            ($id=filter_var($token,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]))===false)
            throw new InvalidArgumentException('Invalid feed source ID.');
        $ids[$id]=$id;
    }
    return array_values($ids);
}
function cms_content_feed_config(array $config): array {
    $mode=$config['feed_format']??'off';$size=$config['feed_size']??20;
    if (!is_string($mode)||!isset(cms_content_feed_modes()[$mode])||
        (!is_int($size)&&!is_string($size))||
        ($size=filter_var($size,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>200]]))===false)
        throw new InvalidArgumentException('Invalid feed configuration.');
    $text=$config['feed_text']??'summary';$attachments=$config['feed_attachments']??0;$order=$config['feed_order']??'placement';
    if (!is_string($text)||!in_array($text,['summary','full'],true)||!in_array($attachments,[0,1,'0','1'],true)
        ||!is_string($order)||!isset(cms_content_feed_orders()[$order]))
        throw new InvalidArgumentException('Invalid feed projection.');
    return ['feed_format'=>$mode,'feed_size'=>$size,'feed_text'=>$text,'feed_attachments'=>(int)$attachments,
        'feed_title'=>cms_plain_text($config['feed_title']??'',4096,true),'feed_description'=>cms_plain_text($config['feed_description']??'',16384,true),
        'feed_order'=>$order,'feed_sources'=>implode("\n",cms_content_feed_source_ids($config['feed_sources']??''))];
}
function cms_content_feed_attachments_enabled(array $config,array $policy): bool {
    return in_array($config['feed_attachments']??0,[1,'1'],true)&&($policy['feed_attachments']??'auto')!=='deny';
}
function cms_content_feed_mode(bool $rss,bool $json): string {
    if ($rss) return $json?'both':'rss';
    return $json?'json':'off';
}
function cms_content_feed_local_modes(array $config): array {
    $selected=cms_content_feed_selection($config);
    $inherited=$config['feed_inherit']??[];
    $modes=[];
    foreach (['rss','json'] as $key) $modes[$key]=in_array($key,$inherited,true)?'auto':(in_array($key,$selected,true)?'1':'0');
    return $modes;
}
function cms_content_feed_formats(array $config,?array $policy=null,?array $providers=null): array {
    $out=[];$selected=[];
    foreach (cms_content_feed_local_modes($config) as $key=>$mode) if (cms_function_effective($key,$mode,false,$policy)) $selected[]=$key;
    $providers??=cms_content_feed_providers($selected);
    foreach($selected as $key) if (isset($providers[$key])) $out[]=$key;
    return $out;
}
function cms_content_feed_selection(array $config): array {
    // Selection reads only the stored mode; metadata is validated separately on write.
    $mode=$config['feed_format']??'off';
    if (!is_string($mode)||!isset(cms_content_feed_modes()[$mode])) throw new InvalidArgumentException('Invalid feed configuration.');
    return match($mode) {
        'rss'=>['rss'],'json'=>['json'],'both'=>['rss','json'],default=>[]
    };
}
// Local modes are the only editable choices; the combined format and inherited
// bits remain the canonical storage projection. Auto retains the stored bit.
function cms_content_feed_apply_modes(array $config,array $changes,array $policy): array {
    if (array_diff_key($changes,['rss'=>true,'json'=>true])) throw new InvalidArgumentException(cms_t('request_rejected'));
    if (!$changes) return $config;
    $formats=array_fill_keys(cms_content_feed_selection($config),true);
    $inherit=array_fill_keys($config['feed_inherit']??[],true);
    $current=cms_content_feed_local_modes($config);$changed=false;
    foreach($changes as $key=>$value) {
        if (!in_array($value,['auto','0','1'],true)||($policy[$key]??null)==='deny')
            throw new InvalidArgumentException(cms_t('request_rejected'));
        if ($value===$current[$key]) continue;
        $changed=true;
        if ($value==='auto') $inherit[$key]=true;
        else {unset($inherit[$key]);$formats[$key]=$value==='1';}
    }
    if (!$changed) return $config;
    $mode=cms_content_feed_mode(!empty($formats['rss']),!empty($formats['json']));
    if ($mode!==($config['feed_format']??'off')) $config['feed_format']=$mode;
    if ($inherit) $config['feed_inherit']=array_keys(array_intersect_key(['rss'=>true,'json'=>true],$inherit)); else unset($config['feed_inherit']);
    return $config;
}
// Native forms post independent modes. Internal installation/preset calls may
// still supply the stored combined format, but cannot change a denied bit.
function cms_content_feed_update(array $saved,array $input,array $policy): array {
    if (array_key_exists('feed_modes',$input)) {
        if (!is_array($input['feed_modes'])||array_key_exists('feed_format',$input)) throw new InvalidArgumentException(cms_t('request_rejected'));
        return cms_content_feed_apply_modes($saved,$input['feed_modes'],$policy);
    }
    if (!array_key_exists('feed_format',$input)) return $saved;
    $before=cms_content_feed_selection($saved);$after=cms_content_feed_selection(['feed_format'=>$input['feed_format']]);$changes=[];
    foreach(['rss','json'] as $key) if (in_array($key,$before,true)!==in_array($key,$after,true))
        $changes[$key]=in_array($key,$after,true)?'1':'0';
    return cms_content_feed_apply_modes($saved,$changes,$policy);
}
function cms_content_feed_controls(array $config,array $policy): array {
    $out=[];
    foreach(cms_content_feed_local_modes($config) as $key=>$mode) {
        $available=cms_content_feed_provider($key)!==null;
        $effective=$available&&cms_function_effective($key,$mode,false,$policy);
        $out[$key]=['label'=>$key==='rss'?'RSS':'JSON Feed','mode'=>$mode,'effective'=>$effective,
            'blocked'=>($policy[$key]??null)==='deny',
            'options'=>['auto'=>cms_t('content_auto').' ('.cms_t($available&&cms_function_effective($key,'auto',false,$policy)?'yes':'no').')','0'=>cms_t('no'),'1'=>cms_t('yes')]];
    }
    return $out;
}
function cms_content_feed_route(string $path): ?array {
    require_once __DIR__.'/module-public-routes.php';
    $match=cms_module_public_route_match($path);
    if ($match===null||!in_array($match[0],['/feeds/block-{id}/rss.xml','/feeds/block-{id}/feed.json'],true)||!is_int($match[1]['id']??null)) return null;
    return [$match[1]['id'],$match[0]==='/feeds/block-{id}/rss.xml'?'rss':'json'];
}
function cms_content_feed_path(int $id,string $format,string $locale): string {
    if ($id<1||!in_array($format,['rss','json'],true)||!cms_locale_code($locale))
        throw new InvalidArgumentException('Invalid feed address.');
    return '/feeds/block-'.$id.'/'.($format==='rss'?'rss.xml':'feed.json').'?lang='.$locale;
}
// RSS descriptions can be interpreted as HTML after XML decoding.
function cms_content_feed_description(string $value): string {
    return cms_xml_escape(htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
}
// Feed readers receive plain text, never executable editorial HTML.
// Preserve paragraph boundaries and do not treat escaped markup as tags.
function cms_content_feed_attachment_valid(array $a): bool {
    if (!is_string($a['url']??null)||!is_string($a['mime_type']??null)||!is_int($a['size_in_bytes']??null)||$a['size_in_bytes']<0||
        !filter_var($a['url'],FILTER_VALIDATE_URL)||preg_match('/[\x00-\x20\x7f]/',$a['url'])) return false;
    $p=parse_url($a['url']);
    return is_array($p)&&in_array($p['scheme']??'',['http','https'],true)&&!isset($p['user'])&&!isset($p['pass'])&&
        str_starts_with($p['path']??'','/files/')&&preg_match('~^[a-z0-9.+-]+/[a-z0-9.+-]+$~D',$a['mime_type'])===1;
}
function cms_content_feed_item_attachments(array $r): array {
    $out=[];
    foreach($r['attachments']??[] as $a) if (is_array($a)&&cms_content_feed_attachment_valid($a)&&!isset($out[$a['url']])) {
        $item=['url'=>$a['url'],'mime_type'=>$a['mime_type'],'size_in_bytes'=>$a['size_in_bytes']];
        if (is_string($a['title']??null)&&$a['title']!=='') $item['title']=$a['title'];
        $out[$a['url']]=$item;
    }
    return array_values($out);
}
// Generate one item at a time; the HTTP controller stages the complete feed
// on a spill-to-disk stream before sending headers and releasing the snapshot.
// Resolve the unique deployed provider; never load a caller-selected path.
function cms_content_feed_provider_catalog(array $formats): array {
    require_once __DIR__.'/module-catalog.php';
    $owners=array_fill_keys($formats,[]);$out=[];
    if (!$owners) return $out;
    foreach(cms_module_discovery()['packages'] as $id=>$package)
        foreach($package['feed_formats']??[] as $format) if (isset($owners[$format])) $owners[$format][]=$id;
    foreach($owners as $format=>$ids) if (count($ids)===1) $out[$format]=$ids[0];
    return $out;
}
function cms_content_feed_providers(array $formats,?array $activity=null): array {
    $out=cms_content_feed_provider_catalog($formats);
    if (!$out||!class_exists('Module',false)&&$activity===null) return $out;
    $ids=array_values(array_unique($out));
    // A caller may share one current-request activity snapshot with another
    // module catalog. Independent calls retain their fresh validation path.
    $activity??=is_callable(['Module','enabledMany'])?Module::enabledMany($ids):array_combine($ids,array_map(static fn($id)=>Module::enabled($id),$ids));
    return array_filter($out,static fn($id)=>!empty($activity[$id]));
}
function cms_content_feed_provider(string $format): ?string {return cms_content_feed_providers([$format])[$format]??null;}
function cms_content_feed_chunks(array $model,string $format): iterable {
    $id=cms_content_feed_provider($format);
    if ($id===null) throw new InvalidArgumentException('Feed provider unavailable.');
    $file=cms_package_directory($id).'/'.$format.'.php';
    if (!is_file($file)||realpath($file)!==$file) throw new RuntimeException('Feed provider unavailable.');
    $handler=cms_module_prefix($id).$format.'_chunks';
    require_once $file;
    if (!function_exists($handler)) throw new RuntimeException('Invalid feed provider.');
    yield from $handler($model);
}
function cms_content_feed_render(array $model,string $format): string {
    return implode('',iterator_to_array(cms_content_feed_chunks($model,$format),false));
}
