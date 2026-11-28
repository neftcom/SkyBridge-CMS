<?php
// Output settings are independent of page visibility, editor records and stored content.
require_once dirname(__DIR__,2).'/system/storage/paths.php';
require_once dirname(__DIR__,2).'/system/storage-atomic.php';
require_once dirname(__DIR__,2).'/system/core/catalogs.php';
function sps_publication_sections(): array {
    return ['news'=>'Новости','jobs'=>'Проекты','scientific'=>'Исследования','events'=>'События'];
}
function sps_publication_output_defaults(): array {
    $showcase=[];$feeds=[];
    foreach (sps_publication_sections() as $key=>$label) {
        $showcase[$key]=['enabled'=>true,'mode'=>'feature','count'=>3,'order'=>'auto','pin'=>null,'show_image'=>true,'show_date'=>true,'show_summary'=>true];
        $feeds[$key]=['formats'=>['rss','json'],'content'=>'legacy','order'=>'index','attachments'=>true];
    }
    return ['showcase'=>$showcase,'feeds'=>$feeds,'custom'=>[],'footer'=>['rss'=>'news','json'=>'news']];
}
function sps_publication_slug($slug): bool {
    return is_string($slug) && strlen($slug)<=64 && !preg_match('/^block-[0-9]+$/D',$slug) && preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D',$slug)===1;
}
function sps_publication_count($value,int $min=0): int {
    if ((!is_int($value) && !is_string($value)) || !preg_match('/^\d+$/D',(string)$value)
        || filter_var(ltrim((string)$value,'0') ?: '0',FILTER_VALIDATE_INT)===false || (int)$value<$min)
        throw new InvalidArgumentException('Укажите допустимое количество материалов.');
    return (int)$value;
}
function sps_publication_label($value,bool $empty=false): string {
    if (!is_string($value) || strlen($value)>8192 || !preg_match('//u',$value) || preg_match('/[\x00-\x1f\x7f]/',$value))
        throw new InvalidArgumentException('Проверьте текст настройки.');
    $value=trim($value);
    if (!$empty && $value==='') throw new InvalidArgumentException('Введите название.');
    return $value;
}
function sps_publication_keys($values,array $allowed): array {
    if (!is_array($values) || !array_is_list($values)) throw new InvalidArgumentException('Проверьте перечень значений.');
    $out=[];
    foreach ($values as $v) {
        if (!is_string($v) || !in_array($v,$allowed,true)) throw new InvalidArgumentException('Неизвестное значение настройки.');
        $out[$v]=$v;
    }
    return array_values($out);
}
function sps_publication_showcase_validate(array $cfg): array {
    if (!is_bool($cfg['enabled'] ?? null) || !in_array($cfg['mode'] ?? null,['feature','cards'],true)
        || !in_array($cfg['order'] ?? null,['auto','latest','oldest','title'],true))
        throw new InvalidArgumentException('Проверьте параметры витрины.');
    $pin=$cfg['pin'] ?? null;
    if ($pin!==null && (!is_string($pin) || ($pin!=='' && !preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$pin))))
        throw new InvalidArgumentException('Некорректный материал витрины.');
    $out=['enabled'=>$cfg['enabled'],'mode'=>$cfg['mode'],'count'=>sps_publication_count($cfg['count'] ?? null,1),'order'=>$cfg['order'],'pin'=>$pin];
    foreach (['show_image','show_date','show_summary'] as $field) {
        $value=$cfg[$field] ?? true;
        if (!is_bool($value)) throw new InvalidArgumentException('Проверьте параметры карточки.');
        $out[$field]=$value;
    }
    return $out;
}
// A section key selects every public placement of that material type.
// An explicit section|scope token selects only that independent catalog.
function sps_publication_feed_source(string $token): array {
    $parts=explode('|',$token);
    if (count($parts)>2||!isset(sps_publication_sections()[$parts[0]])) throw new InvalidArgumentException('Unknown feed source.');
    return [$parts[0],isset($parts[1])?cms_catalog_scope($parts[1]):null];
}
function sps_publication_feed_source_list($values): array {
    if (!is_array($values)||!array_is_list($values)) throw new InvalidArgumentException('Invalid feed sources.');
    $out=[];
    foreach($values as $token) {
        if (!is_string($token)) throw new InvalidArgumentException('Invalid feed source.');
        sps_publication_feed_source($token);$out[$token]=true;
    }
    return array_keys($out);
}
function sps_publication_feed_source_options(): array {
    $out=[];
    foreach(sps_feed_modules() as $key=>$module) {
        $label=cms_mt($module,'title',sps_publication_sections()[$key]);
        $out[$key]=$label.' — '.cms_t('catalog_all');
        foreach(cms_catalog_options($module) as $scope=>$name) $out[$key.'|'.$scope]=$label.' / '.$name;
    }
    return $out;
}
function sps_publication_feed_validate(array $cfg,bool $custom=false): array {
    if (!in_array($cfg['content'] ?? null,['legacy','summary','full'],true)
        || !in_array($cfg['order'] ?? null,['index','latest','oldest','title'],true) || !is_bool($cfg['attachments'] ?? null))
        throw new InvalidArgumentException('Проверьте параметры ленты.');
    $out=['formats'=>sps_publication_keys($cfg['formats'] ?? [],['rss','json']),'content'=>$cfg['content'],
        'order'=>$cfg['order'],'attachments'=>$cfg['attachments']];
    if ($custom) {
        $sections=sps_publication_feed_source_list($cfg['sections']??[]);
        if (!$sections) throw new InvalidArgumentException('Выберите хотя бы один раздел ленты.');
        $out+=['title'=>sps_publication_label($cfg['title'] ?? null),'description'=>sps_publication_label($cfg['description'] ?? '',true),
            'sections'=>$sections,'limit'=>sps_publication_count($cfg['limit'] ?? null)];
    }
    return $out;
}
function sps_publication_output_validate(array $input): array {
    $out=sps_publication_output_defaults();
    foreach (['showcase','feeds','custom','footer'] as $name)
        if (isset($input[$name]) && !is_array($input[$name])) throw new InvalidArgumentException('Повреждены настройки публикаций.');
    foreach ($input['showcase'] ?? [] as $key=>$cfg) {
        if (!isset($out['showcase'][$key]) || !is_array($cfg)) throw new InvalidArgumentException('Неизвестный раздел витрины.');
        $out['showcase'][$key]=sps_publication_showcase_validate($cfg);
    }
    foreach ($input['feeds'] ?? [] as $key=>$cfg) {
        if (!isset($out['feeds'][$key]) || !is_array($cfg)) throw new InvalidArgumentException('Неизвестная лента.');
        $out['feeds'][$key]=sps_publication_feed_validate($cfg);
    }
    foreach ($input['custom'] ?? [] as $slug=>$cfg) {
        if (!sps_publication_slug($slug) || !is_array($cfg)) throw new InvalidArgumentException('Некорректный адрес ленты.');
        $out['custom'][$slug]=sps_publication_feed_validate($cfg,true);
    }
    foreach ($input['footer'] ?? [] as $format=>$key) {
        if (!isset($out['footer'][$format]) || !is_string($key) || ($key!=='' && !isset($out['feeds'][$key])
            && (!str_starts_with($key,'custom:') || !isset($out['custom'][substr($key,7)]))))
            throw new InvalidArgumentException('Неизвестная лента для подвала.');
        $out['footer'][$format]=$key;
    }
    return $out;
}
function sps_publication_output(): array {
    return sps_publication_output_validate(sps_storage_json_read(sps_data_path('modules/publication/output.json')));
}
function sps_publication_output_revision(array $state): string {
    return hash('sha256',json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function sps_publication_output_change($expected,callable $change): array {
    if (!is_string($expected) || !preg_match('/^[a-f0-9]{64}$/D',$expected)) throw new InvalidArgumentException('Некорректная ревизия настроек.');
    $path=sps_data_path('modules/publication/output.json');$dir=dirname($path);
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Каталог публикаций недоступен.');
    $lock=sps_storage_lock($path.'.lock',true);
    try {
        $state=sps_publication_output();
        if (!hash_equals(sps_publication_output_revision($state),$expected)) throw new DomainException('Настройки изменились. Откройте форму заново.');
        $change($state);
        $state=sps_publication_output_validate($state);
        sps_storage_json_write($path,$state);
        return $state;
    } finally {fclose($lock);}
}
function sps_publication_showcase(string $key,?array $state=null): array {
    $state ??= sps_publication_output();
    if (!isset($state['showcase'][$key])) throw new InvalidArgumentException('Неизвестный раздел витрины.');
    return $state['showcase'][$key];
}
function sps_publication_showcase_enabled(string $key,?array $state=null): bool {
    return sps_publication_showcase($key,$state)['enabled'];
}
function sps_publication_profile(string $key,?array $state=null): ?array {
    $state ??= sps_publication_output();
    if (isset($state['feeds'][$key])) {
        $legacy=sps_module_feed_config(sps_feed_modules()[$key]);
        return $state['feeds'][$key]+['sections'=>[$key],'title'=>$legacy['title'],'description'=>$legacy['description'],'limit'=>$legacy['limit'],'custom'=>false];
    }
    if (!str_starts_with($key,'custom:')) return null;
    $slug=substr($key,7);
    return isset($state['custom'][$slug])?$state['custom'][$slug]+['custom'=>true]:null;
}
function sps_publication_feed_path(string $key,string $format): string {
    if (!in_array($format,['rss','json'],true)) throw new InvalidArgumentException('Неизвестный формат.');
    if (isset(sps_publication_sections()[$key])) return '/'.$key.($format==='rss'?'-rss.xml':'-feed.json');
    if (!str_starts_with($key,'custom:') || !sps_publication_slug(substr($key,7))) throw new InvalidArgumentException('Неизвестная лента.');
    return '/feeds/'.substr($key,7).'/'.($format==='rss'?'rss.xml':'feed.json');
}
function sps_publication_feed_route(string $path): ?array {
    if (preg_match('~^/(news|jobs|scientific|events)-(rss\.xml|feed\.json)$~D',$path,$m)) return [$m[1],$m[2]==='rss.xml'?'rss':'json'];
    if (preg_match('~^/feeds/([a-z0-9]+(?:-[a-z0-9]+)*)/(rss\.xml|feed\.json)$~D',$path,$m) && sps_publication_slug($m[1]))
        return ['custom:'.$m[1],$m[2]==='rss.xml'?'rss':'json'];
    return null;
}
function sps_publication_feed_pages(array $profile): array {
    $pages=[];
    foreach($profile['sections'] as $token) {
        [$key,$scope]=sps_publication_feed_source($token);$module=sps_feed_modules()[$key];
        $cfg=sps_module_feed_config($module);
        foreach(sps_material_placement_pages($module,$cfg['page']??null,$scope) as $page)
            $pages[$key.'|'.$page->publicationScope]??=$page;
    }
    return $pages;
}
function sps_publication_feed_available(string $key,string $format,?array $state=null): bool {
    $profile=sps_publication_profile($key,$state);
    return $profile!==null && in_array($format,$profile['formats'],true) && sps_publication_feed_pages($profile)!==[];
}
function sps_publication_record_sort(array $records,string $order): array {
    if ($order==='index' || $order==='auto') return $records;
    uasort($records,static function($a,$b) use($order) {
        $ta=(int)($a['date'] ?: $a['modified']);$tb=(int)($b['date'] ?: $b['modified']);
        if ($order==='title') {
            $x=$a['title'];$y=$b['title'];
            if (function_exists('mb_strtolower')) {$x=mb_strtolower($x,'UTF-8');$y=mb_strtolower($y,'UTF-8');}
            $cmp=strnatcasecmp($x,$y);
        }
        elseif ($ta===0 || $tb===0) $cmp=($ta===0)<=>($tb===0);
        else $cmp=$order==='oldest'?($ta<=>$tb):($tb<=>$ta);
        return $cmp ?: strcmp($a['guid'],$b['guid']);
    });
    return $records;
}
function sps_publication_feed_text(array $record,string $format,string $mode): string {
    if ($mode==='full' || ($mode==='legacy' && $format==='json')) return $record['text'];
    if ($record['summary']!=='') return $record['summary'];
    if ($mode==='legacy') return $record['text'];
    if (preg_match('/^(.{600}).+$/us',$record['text'],$m)) return rtrim($m[1]).'…';
    return $record['text'];
}

function sps_publication_feed_links(string $key): string {
    $out='';
    foreach (['rss'=>'RSS','json'=>'JSON'] as $format=>$label)
        if (sps_publication_feed_available($key,$format))
            $out.=($out!==''?' · ':'').'<a href="'.htmlspecialchars(sps_publication_feed_path($key,$format),ENT_QUOTES,'UTF-8').'">'.$label.'</a>';
    return $out;
}
function sps_publication_footer_links(?array $state=null): array {
    $state ??= sps_publication_output();$out=[];
    foreach ($state['footer'] as $format=>$key)
        if ($key!=='' && sps_publication_feed_available($key,$format,$state)) $out[$format]=sps_publication_feed_path($key,$format);
    return $out;
}

// Shared stored showcase selections, also used by contact requisites.
// Reading them does not require the public presentation template.
function sps_site_picks(): array {
    return sps_storage_json_read(sps_data_path('modules/sps-expert/showcase.dat'));
}
