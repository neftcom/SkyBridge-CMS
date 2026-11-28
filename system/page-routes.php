<?php
require_once __DIR__.'/core/module-store.php';
require_once __DIR__.'/storage/paths.php';
require_once __DIR__.'/storage-atomic.php';
require_once __DIR__.'/editor-revision.php';
require_once __DIR__.'/site-profile.php';

// The page assigned as the homepage has one canonical collection URL.
// Path-based child routes keep the section slug; the root namespace contains
// other pages, so events, expert profiles and topic catalogs cannot omit it.
function sps_site_page_path($id,?string $index=null): string {
    global $Config;
    $index ??= $Config->indexPage ?? 'index';
    return '/'.($id===$index?'':rawurlencode($id));
}
function sps_page_slash_target(string $path,string $index,string $query=''): ?string {
    if (!str_starts_with($path,'/') || preg_match('~[\x00-\x20\x7f\\\\]~',$path)) return null;
    $parts=array_filter(explode('/',$path),static fn($part)=>$part!=='');
    $target='/'.implode('/',$parts);
    if ($target==='/'.$index) $target='/';
    // Preserve the original query octets, never HTML-escape or parse them.
    if ($query!=='' && !preg_match('/[\x00-\x20\x7f]/',$query)) $target.='?'.$query;
    return $target;
}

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
    $list=cms_page_list($site);$used=[];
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
    if (!sps_page_slug_valid($id) || ($routes!==null&&!in_array($id,$routes,true))) return null;
    $row=cms_page_get($id,$site);
    if (!$row) return null;
    return ['fields'=>cms_page_fields($row),'uid'=>$row['uid'],'public'=>(int)$row['access']===1&&(int)$row['published']===1];
}
function sps_page_protected_address(string $slug,string $index='index'): bool {
    return strcasecmp($slug,$index)===0;
}
function sps_page_reserved_address(string $slug,string $index='index'): bool {
    if (sps_page_protected_address($slug,$index)) return true;
    $slug=strtolower($slug);
    return in_array($slug,['files','data','system','vid','modules','templates','docs','tests','bin','pages',
        'search','feeds','account.php','block-action.php','index.php','robots.txt','ads.txt','sitemap.xml','favicon.svg'],true)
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
    return sps_relink_html($html,static fn($url)=>sps_page_relink_url($url,$from,$to,$origin,$tabChanges));
}
function sps_relink_html(string $html,callable $resolve): string {
    $tokens=<<<'REGEX'
~<!--.*?-->|<(?:script|style|textarea|template)\b[^>]*>.*?</(?:script|style|textarea|template)\s*>|<(?:"[^"]*"|'[^']*'|[^'"<>])*>~is
REGEX;
    $attributes=<<<'REGEX'
~\s+([^\s=/>]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'<>]+)))?~
REGEX;
    $result=preg_replace_callback($tokens,static function($token) use($attributes,$resolve) {
        if (!preg_match('~^<a(?=\s|>)~i',$token[0])) return $token[0];
        return preg_replace_callback($attributes,static function($attr) use($resolve) {
            if (strtolower($attr[1])!=='href') return $attr[0];
            $value=$attr[2] ?? $attr[3] ?? $attr[4] ?? '';
            $next=$resolve($value);
            if ($next===$value || $value==='') return $attr[0];
            $pos=strpos($attr[0],'=');$offset=strpos($attr[0],$value,$pos+1);
            return substr_replace($attr[0],$next,$offset,strlen($value));
        },$token[0],-1, $count,PREG_UNMATCHED_AS_NULL) ?? $token[0];
    },$html);
    if ($result===null) throw new RuntimeException('Не удалось обновить ссылки в тексте.');
    return $result;
}
function sps_page_relink_record(string $bytes,string $from,string $to,string $origin,array $tabChanges=[]): string {
    return sps_relink_record($bytes,static fn($url)=>sps_page_relink_url($url,$from,$to,$origin,$tabChanges));
}
function sps_relink_record(string $bytes,callable $resolve): string {
    $record=json_decode($bytes,true);
    if (!is_array($record) || ($record['schema'] ?? '')!=='sps.article')
        return sps_relink_html($bytes,$resolve);
    $record=sps_article_decode($bytes);$old=$record;
    $record['source_html']=sps_relink_html($record['source_html'],$resolve);
    if (isset($record['page_tabs'])) foreach ($record['page_tabs'] as &$tab)
        $tab['html']=sps_relink_html($tab['html'],$resolve);
    unset($tab);
    if (($old['page_tabs_source_hash'] ?? '')===sps_article_hash($old['source_html']))
        $record['page_tabs_source_hash']=sps_article_hash($record['source_html']);
    if ($record===$old) return $bytes;
    if ($record['layout']) sps_article_checked_ops($record['layout'],sps_article_positions($record['source_html']));
    return sps_article_bytes($record);
}
function sps_page_relink_menu(string $bytes,string $from,string $to,string $origin,array $tabChanges=[]): string {
    return sps_relink_menu($bytes,static fn($url)=>sps_page_relink_url($url,$from,$to,$origin,$tabChanges),$from,$to);
}
function sps_relink_menu(string $bytes,callable $resolve,?string $from=null,?string $to=null): string {
    $lines=preg_split('/(\r\n|\n|\r)/',$bytes,-1,PREG_SPLIT_DELIM_CAPTURE);
    foreach ($lines as $i=>&$line) {
        if ($i%2) continue;
        $row=explode('<||>',$line);
        if ($from!==null && ($row[0] ?? '')==='page' && ($row[1] ?? '')===$from) $row[1]=$to;
        elseif (($row[0] ?? '')==='http' && isset($row[1])) $row[1]=$resolve($row[1]);
        $line=implode('<||>',$row);
    }
    unset($line);return implode('',$lines);
}
// The same live editable bodies and menu files are visited for both page
// and publication renames. The caller holds all relevant write locks.
function sps_relink_directories(): array {
    return ['navigation','modules/documents','modules/events','modules/jobs','modules/newstape','modules/scientific','modules/experts'];
}
function sps_relink_paths(array $list,?string $skipPage=null,?string $skipBody=null): array {
    $root=sps_data_root();$paths=[];
    foreach ($list as $slug) if ($slug!==$skipPage) $paths[$root.'/pages/page_'.$slug.'.dat']='body';
    foreach (cms_store_glob($root.'/navigation/links_*.dat') ?: [] as $path) $paths[$path]='menu';
    foreach (cms_store_glob($root.'/navigation/html_*.dat') ?: [] as $path) $paths[$path]='body';
    foreach (['documents'=>'txt-','events'=>'content_','jobs'=>'txt-','newstape'=>'txt-','scientific'=>'txt-','experts'=>'prev-'] as $module=>$prefix) {
        $index=sps_data_path('modules/'.$module.'/list.dat');
        if (!cms_record_exists($index)) continue;
        [, $lines]=sps_content_index_read($index,$module==='events');
        foreach ($lines as $line) {
            $id=sps_content_record_id($module,$line);
            $path=dirname($index).'/'.$prefix.$id.'.dat';
            if ($path!==$skipBody) $paths[$path]='body';
        }
    }
    return $paths;
}
function sps_relink_plan(array $paths,callable $resolve,?string $from=null,?string $to=null): array {
    $files=[];$expected=[];
    foreach ($paths as $path=>$kind) {
        $before=sps_editor_revision_file($path);
        $after=$kind==='menu'?sps_relink_menu($before,$resolve,$from,$to):sps_relink_record($before,$resolve);
        if ($after!==$before) {$files[$path]=$after;$expected[$path]=$before;}
    }
    return [$files,$expected];
}
// The page lock is always first, then the existing section locks.
function sps_page_relink_files(array $list,string $from,string $to,array &$locks,array $tabChanges=[]): array {
    foreach (sps_relink_directories() as $name) {
        $dir=sps_data_path($name);
        if (is_dir($dir)) $locks[]=sps_storage_lock($dir.'/write.lock',true);
    }
    require_once __DIR__.'/site-origin.php';
    $origin=sps_site_origin_configured();
    if ($origin==='') $origin=sps_site_origin_from_server();
    // Navigation page links already reference the page UID. Only explicit URLs need rewriting.
    return sps_relink_plan(sps_relink_paths($list,$from),static fn($url)=>sps_page_relink_url($url,$from,$to,$origin,$tabChanges));
}
// Public requests share the same section snapshots as administrative editors.
// No persistent cache, no new locks or storage format.
function sps_public_content_read_locks(?string $site=null): array {
    $locks=[];
    try {
        foreach (array_merge(['pages'],sps_relink_directories(),['modules/advantages','modules/gratitude','modules/sps-expert']) as $name) {
            $dir=sps_data_path($name,$site);
            if (is_dir($dir)) $locks[]=sps_storage_lock($dir.'/write.lock',false);
        }
    } catch (Throwable $error) {
        foreach (array_reverse($locks) as $lock) fclose($lock);
        throw $error;
    }
    return $locks;
}
// Preserve query spelling, unrelated parameters, HTML separators and fragments.
// Only exact, unambiguous local public record URLs may be changed.
function sps_publication_relink_url(string $url,array $pages,string $key,string $from,string $to,string $origin,?string $index=null): string {
    if (!preg_match('~^(https?://[^/?#]+)?(/[^?#]*)(.*)$~isD',$url,$m)) return $url;
    if ($m[1]!=='' && strcasecmp($m[1],rtrim($origin,'/'))!==0) return $url;
    if (preg_match('~[\x00-\x20\x7f<>]~',$url) || str_contains($url,'\\')) return $url;
    $path=explode('/',substr($m[2],1));$page=rawurldecode($path[0] ?? '');
    if ($page==='' && count($path)===1 && $key!=='events' && $index!==null) $page=$index;
    if (!in_array($page,$pages,true)) return $url;
    if ($key==='events') {
        if (count($path)!==2 || rawurldecode($path[1])!==$from) return $url;
        return $m[1].'/'.$path[0].'/'.rawurlencode($to).$m[3];
    }
    if (count($path)!==1 || !str_starts_with($m[3],'?')) return $url;
    [$query,$fragment]=array_pad(preg_split('~(?<!&)#~',$m[3],2),2,null);
    $parts=preg_split('~(&amp;|&#0*38;|&#x0*26;|&)~i',substr($query,1),-1,PREG_SPLIT_DELIM_CAPTURE);
    if ($parts===false) throw new RuntimeException('Не удалось обновить адрес публикации.');
    $param='id-'.$key;$seen=false;$changed=false;
    foreach ($parts as $i=>&$part) {
        if ($i%2) continue;
        [$name,$value]=array_pad(explode('=',$part,2),2,null);
        $decoded=urldecode($name);
        // PHP may normalize whitespace or truncate a NUL in parameter names.
        if (preg_match('/[\x00-\x20\x7f]/',$decoded)) return $url;
        if (str_starts_with($decoded,$param.'[')) return $url;
        if ($decoded!==$param) continue;
        if ($seen || $value===null) return $url;
        $seen=true;
        if (urldecode($value)===$from) {$part=$name.'='.rawurlencode($to);$changed=true;}
    }
    unset($part);
    return $changed?$m[1].$m[2].'?'.implode('',$parts).($fragment!==null?'#'.$fragment:''):$url;
}

// Resolve the block address without changing its page identity or other arguments.
function cms_block_material_relink_url(string $url,array $placements,string $old,string $new,string $origin): string {
    if (!preg_match('~^(https?://[^/?#]+)?(/[^?#]*)(\?[^#]*.*)$~isD',$url,$m)) return $url;
    if ($m[1]!==''&&strcasecmp($m[1],rtrim($origin,'/'))!==0) return $url;
    if (preg_match('~[\x00-\x20\x7f<>]~',$url)||str_contains($url,'\\')) return $url;
    [$query,$fragment]=array_pad(preg_split('~(?<!&)#~',$m[3],2),2,null);
    $parts=preg_split('~(&amp;|&#0*38;|&#x0*26;|&)~i',substr($query,1),-1,PREG_SPLIT_DELIM_CAPTURE);
    if ($parts===false) throw new RuntimeException('Invalid material address.');
    $seen=[];$changed=false;
    foreach($parts as $i=>&$part) {
        if ($i%2) continue;
        [$name,$value]=array_pad(explode('=',$part,2),2,null);
        $decoded=urldecode($name);
        if (preg_match('/[\x00-\x20\x7f]/',$decoded)) return $url;
        if (preg_match('/^pi_[0-9]+\[/',$decoded)) return $url;
        if (!preg_match('/^pi_([1-9][0-9]*)$/D',$decoded,$p)) continue;
        if (isset($seen[$decoded])||$value===null) return $url;
        $seen[$decoded]=true;
        if (($placements[$p[1]]??null)!==$m[2]||urldecode($value)!==$old) continue;
        $part=$name.'='.rawurlencode($new);$changed=true;
    }
    unset($part);
    return $changed?$m[1].$m[2].'?'.implode('',$parts).($fragment!==null?'#'.$fragment:''):$url;
}
