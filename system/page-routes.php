<?php
require_once __DIR__.'/storage/paths.php';
require_once __DIR__.'/storage-atomic.php';
require_once __DIR__.'/editor-revision.php';

// Use the existing page configuration, not an additional address registry.
function sps_page_slug_valid($id): bool {
    return is_string($id) && strlen($id)<=180 && preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)===1;
}
function sps_page_uid(string $id,string $row): string {
    $fields=explode('<||>',$row);$uid=trim($fields[10] ?? '');
    if ($uid==='') return substr(hash('sha256',"sps.page.v1\0".$id),0,32);
    if (!preg_match('/^[a-f0-9]{32}$/D',$uid)) throw new RuntimeException('Поврежден идентификатор страницы.');
    return $uid;
}
function sps_page_with_uid(string $row,string $uid): string {
    if (!preg_match('/^[a-f0-9]{32}$/D',$uid)) throw new InvalidArgumentException('Некорректный идентификатор страницы.');
    $fields=array_pad(explode('<||>',$row),11,'');$fields[10]=$uid;
    return implode('<||>',$fields);
}
function sps_page_route_list(?string $site=null): array {
    $list=sps_storage_json_read(sps_data_path('pages/list.dat',$site));$used=[];
    if (!array_is_list($list)) throw new RuntimeException('Поврежден список страниц.');
    foreach ($list as $id) {
        if (!sps_page_slug_valid($id) || isset($used[$id])) throw new RuntimeException('Некорректный или повторный адрес страницы.');
        $used[$id]=true;
    }
    return $list;
}
// One metadata reader for rendered pages, navigation, feeds and media access.
// A caller enumerating pages may pass its validated list snapshot. No
// persistent or request-wide cache: subsequent edits are visible immediately.
function sps_page_read_metadata($id,?string $site=null,?array $routes=null): ?array {
    if (!sps_page_slug_valid($id) || !in_array($id,$routes??sps_page_route_list($site),true)) return null;
    try {
        $config=sps_data_path('pages/cfg_'.$id.'.dat',$site);
        $body=sps_data_path('pages/page_'.$id.'.dat',$site);
        if (!is_file($config)||!is_file($body)) return null;
        $raw=@file_get_contents($config);
        if ($raw===false) return null;
        $fields=explode('<||>',$raw);
        if (count($fields)<7||!in_array($fields[4],['0','1','2'],true)) return null;
        $uid=sps_page_uid($id,$raw);
        return ['fields'=>$fields,'uid'=>$uid,'public'=>($fields[4]==='1' && trim($fields[9]??'')!=='hidden')];
    } catch (RuntimeException $error) {return null;}
}
function sps_page_protected_address(string $slug,string $index='index'): bool {
    return $slug===$index || in_array(strtolower($slug),[
        'index','company','services','experts','jobs','documents','scientific','news','contacts','events',
        'fz152','laboratory','expertise','publications','reviews'
    ],true);
}
function sps_page_reserved_address(string $slug,string $index='index'): bool {
    if (sps_page_protected_address($slug,$index)) return true;
    $slug=strtolower($slug);
    return in_array($slug,['files','data','system','vid','modules','templates','docs','tests','bin','pages','expert',
        'search','index.php','robots.txt','ads.txt','sitemap.xml','favicon.svg','sps-favicon-1.png'],true)
        || preg_match('/^(?:news|jobs|scientific|events)-(?:rss\.xml|feed\.json)$/D',$slug)===1
        || preg_match('/\.(?:php[0-9]?|phtml|phar|dat|ini|lock|html?|js|css|json|xml)$/D',$slug)===1;
}
function sps_page_list_plan(array $list,?string $previous,?string $target,string $index='index'): array {
    if ($previous===null && $target===null) throw new InvalidArgumentException('Нет адреса страницы.');
    if (($previous!==null && !sps_page_slug_valid($previous)) || ($target!==null && !sps_page_slug_valid($target)))
        throw new InvalidArgumentException('Некорректный адрес страницы.');
    $position=$previous===null?null:array_search($previous,$list,true);
    if ($position===false) throw new RuntimeException('Страница больше недоступна.');
    if ($target!==null && $target!==$previous) {
        if (sps_page_reserved_address($target,$index) || ($previous!==null && sps_page_protected_address($previous,$index)))
            throw new RuntimeException('Системный адрес нельзя назначить или изменить.');
        if (in_array($target,$list,true)) throw new RuntimeException('Адрес уже используется.');
    }
    if ($target===null) {
        if (sps_page_protected_address($previous,$index))
            throw new RuntimeException('Системный раздел нельзя удалить. При необходимости скройте его на сайте.');
        unset($list[$position]);return array_values($list);
    }
    if ($position===null) $list[]=$target;else $list[$position]=$target;
    return $list;
}

// Change only the first segment of a local href. Preserve query, fragment,
// encoding and the original origin. Never rewrite foreign links or plain text.
function sps_page_relink_url(string $url,string $from,string $to,string $origin,array $tabChanges=[]): string {
    $pattern='~^(https?://[^/?#]+)?(/[^/?#]+)(.*)$~isD';
    if (!preg_match($pattern,$url,$m) || rawurldecode(substr($m[2],1))!==$from) return $url;
    if ($m[1]!=='' && strcasecmp($m[1],rtrim($origin,'/'))!==0) return $url;
    if (preg_match('~[\x00-\x20\x7f<>]~',$url) || str_contains($url,'\\')) return $url;
    $suffix=$m[3];
    if ($tabChanges && str_starts_with($suffix,'?')) {
        [$query,$fragment]=array_pad(preg_split('~(?<!&)#~',$suffix,2),2,null);
        // Keep the original separators and spelling of parameters. Reject
        // ambiguous scalar/array or repeated tab keys, including encoded keys.
        $parts=preg_split('~(&amp;|&#0*38;|&#x0*26;|&)~i',substr($query,1),-1,PREG_SPLIT_DELIM_CAPTURE);
        if ($parts===false) throw new RuntimeException('Не удалось обновить адрес вкладки.');
        $seen=false;
        foreach ($parts as $i=>&$part) {
            if ($i%2) continue;
            [$key,$value]=array_pad(explode('=',$part,2),2,null);
            $name=urldecode($key);
            if (str_starts_with($name,'tab[')) return $url;
            if ($name!=='tab') continue;
            if ($seen || $value===null) return $url;
            $seen=true;$id=rawurldecode($value);
            if (isset($tabChanges[$id])) $part=$key.'='.rawurlencode($tabChanges[$id]);
        }
        unset($part);$query='?'.implode('',$parts);
        $suffix=$query.($fragment!==null?'#'.$fragment:'');
    }
    return $m[1].'/'.rawurlencode($to).$suffix;
}
function sps_page_relink_html(string $html,string $from,string $to,string $origin,array $tabChanges=[]): string {
    $tokens=<<<'REGEX'
~<!--.*?-->|<(?:script|style|textarea)\b[^>]*>.*?</(?:script|style|textarea)\s*>|<(?:"[^"]*"|'[^']*'|[^'"<>])*>~is
REGEX;
    $attributes=<<<'REGEX'
~\s+([^\s=/>]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'<>]+)))?~
REGEX;
    $result=preg_replace_callback($tokens,static function($token) use($attributes,$from,$to,$origin,$tabChanges) {
        if (!preg_match('~^<a(?=\s|>)~i',$token[0])) return $token[0];
        return preg_replace_callback($attributes,static function($attr) use($from,$to,$origin,$tabChanges) {
            if (strtolower($attr[1])!=='href') return $attr[0];
            $value=$attr[2] ?? $attr[3] ?? $attr[4] ?? '';
            $next=sps_page_relink_url($value,$from,$to,$origin,$tabChanges);
            if ($next===$value || $value==='') return $attr[0];
            $pos=strpos($attr[0],'=');$offset=strpos($attr[0],$value,$pos+1);
            return substr_replace($attr[0],$next,$offset,strlen($value));
        },$token[0],-1, $count,PREG_UNMATCHED_AS_NULL) ?? $token[0];
    },$html);
    if ($result===null) throw new RuntimeException('Не удалось обновить ссылки в тексте.');
    return $result;
}
function sps_page_relink_record(string $bytes,string $from,string $to,string $origin,array $tabChanges=[]): string {
    $record=json_decode($bytes,true);
    if (!is_array($record) || ($record['schema'] ?? '')!=='sps.article')
        return sps_page_relink_html($bytes,$from,$to,$origin,$tabChanges);
    $record=sps_article_decode($bytes);$old=$record;
    $record['source_html']=sps_page_relink_html($record['source_html'],$from,$to,$origin,$tabChanges);
    if (isset($record['page_tabs'])) foreach ($record['page_tabs'] as &$tab)
        $tab['html']=sps_page_relink_html($tab['html'],$from,$to,$origin,$tabChanges);
    unset($tab);
    if (($old['page_tabs_source_hash'] ?? '')===sps_article_hash($old['source_html']))
        $record['page_tabs_source_hash']=sps_article_hash($record['source_html']);
    if ($record===$old) return $bytes;
    if ($record['layout']) sps_article_checked_ops($record['layout'],sps_article_positions($record['source_html']));
    return sps_article_bytes($record);
}
function sps_page_relink_menu(string $bytes,string $from,string $to,string $origin,array $tabChanges=[]): string {
    $lines=preg_split('/(\r\n|\n|\r)/',$bytes,-1,PREG_SPLIT_DELIM_CAPTURE);
    foreach ($lines as $i=>&$line) {
        if ($i%2) continue;
        $row=explode('<||>',$line);
        if (($row[0] ?? '')==='page' && ($row[1] ?? '')===$from) $row[1]=$to;
        elseif (($row[0] ?? '')==='http' && isset($row[1])) $row[1]=sps_page_relink_url($row[1],$from,$to,$origin,$tabChanges);
        $line=implode('<||>',$row);
    }
    unset($line);return implode('',$lines);
}
// Only on rename: update exact links in the current editable materials.
// The caller already holds the pages lock; lock the other editable sections
// before reading their live files. No rewrite of code, backups or snapshots.
function sps_page_relink_files(array $list,string $from,string $to,array &$locks,array $tabChanges=[]): array {
    $root=sps_data_root();$origin=getenv('SPS_SITE_URL') ?: 'https://sps-expert.com';
    $prefixes=['documents'=>'txt-','events'=>'content_','experts'=>'prev-','jobs'=>'txt-','newstape'=>'txt-','scientific'=>'txt-'];
    // Publication rename also locks experts. Keep every publication lock
    // before experts to avoid opposite lock order in concurrent page renames.
    $dirs=['navigation','modules/documents','modules/events','modules/jobs','modules/newstape','modules/scientific','modules/experts'];
    foreach ($dirs as $name) {
        $dir=sps_data_path($name);
        if (is_dir($dir)) $locks[]=sps_storage_lock($dir.'/write.lock',true);
    }
    $paths=[];
    foreach ($list as $slug) if ($slug!==$from) $paths[$root.'/pages/page_'.$slug.'.dat']='body';
    foreach (glob($root.'/navigation/links_*.dat') ?: [] as $path) $paths[$path]='menu';
    foreach (glob($root.'/navigation/html_*.dat') ?: [] as $path) $paths[$path]='body';
    foreach ($prefixes as $module=>$prefix) {
        $index=sps_data_path('modules/'.$module.'/list.dat');
        if (!file_exists($index)) continue;
        [, $lines]=sps_content_index_read($index,$module==='events');
        foreach ($lines as $line) {
            $id=sps_content_record_id($module,$line);
            $paths[dirname($index).'/'.$prefix.$id.'.dat']='body';
        }
    }
    $files=[];$expected=[];
    foreach ($paths as $path=>$kind) {
        $before=sps_editor_revision_file($path);
        $after=$kind==='menu'?sps_page_relink_menu($before,$from,$to,$origin,$tabChanges):sps_page_relink_record($before,$from,$to,$origin,$tabChanges);
        if ($after!==$before) {$files[$path]=$after;$expected[$path]=$before;}
    }
    return [$files,$expected];
}
