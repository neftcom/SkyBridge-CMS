<?php
require_once dirname(__DIR__).'/core/module-store.php';
require_once dirname(__DIR__).'/page-routes.php';
require_once __DIR__.'/media-aliases.php';
require_once dirname(__DIR__).'/publication-links.php';
require_once dirname(__DIR__).'/site-origin.php';
require_once dirname(__DIR__).'/competencies.php';
require_once dirname(__DIR__).'/editor-revision.php';

// No CMS bootstrap is required for a public attachment authorization decision.
function sps_media_ref_path($url): string {
    if (!is_string($url)) return '';
    $url=trim(html_entity_decode($url,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    // The visual editor also emits absolute same-site URLs. Do not trust HTTP_HOST.
    if (preg_match('~^https?://~i',$url)) {
        $parts=parse_url($url);
        try {
            $configured=sps_site_origin_configured();
            $origin=parse_url($configured!==''?$configured:(sps_site_is_generic()?sps_site_origin_from_server():'https://sps-expert.com'));
        } catch (Throwable $e) {return '';}
        if (!$parts || isset($parts['user']) || isset($parts['pass'])) return '';
        if (!sps_publication_legacy_media_host($parts) && (!$origin ||
            strcasecmp($parts['host'] ?? '',$origin['host'] ?? '')!==0 ||
            ($parts['port'] ?? (($parts['scheme'] ?? '')==='https'?443:80))!==($origin['port'] ?? (($origin['scheme'] ?? '')==='https'?443:80)))) return '';
        $url=$parts['path'] ?? '';
    }
    if (str_starts_with($url,'files/')) $url='/'.$url;
    if (!str_starts_with($url,'/files/')) return '';
    // A query or fragment describes a view of the same file, not its name.
    $path=rawurldecode(substr($url,0,strcspn($url,'?#')));
    return preg_match('~^/files/(?!\.)(?!.*(?:/\.|//|[\x00-\x1f\x7f\\\\:%?#<>"]))[^/].*$~D',$path)?substr($path,7):'';
}
function sps_media_public_pages(string $site): array {
    $out=[];$routes=sps_page_route_list($site);
    foreach ($routes as $id) {
        $meta=sps_page_read_metadata($id,$site,$routes);
        if ($meta!==null && $meta['public']) $out[$id]=$meta['fields'][5];
    }
    return $out;
}
function sps_media_page_public(string $site,string $id): bool {
    return sps_page_read_metadata($id,$site)['public']??false;
}
function sps_media_rows(string $site,string $module): array {
    $path=sps_data_path('modules/'.$module.'/list.dat',$site);
    if (!cms_record_is_file($path)) return [];
    [, $rows]=sps_content_index_read($path,$module==='events');
    return $rows;
}
function sps_media_public_modules(string $site): array {
    return array_fill_keys(array_values(sps_media_public_pages($site)),true);
}
function sps_media_matches(string $relative,array $refs): bool {
    foreach ($refs as $ref) if (sps_media_ref_path($ref)===$relative) return true;
    return false;
}
function sps_media_html_paths(string $html): array {
    // Only real tags and their URL attributes, not comments or data-href.
    $tokens=<<<'REGEX'
~<!--.*?-->|<(?:script|style|template|textarea)\b[^>]*>.*?</(?:script|style|template|textarea)\s*>|<(?:"[^"]*"|'[^']*'|[^'"<>])*>~is
REGEX;
    $attrs=<<<'REGEX'
~\s+([^\s=/>]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'<>]+)))?~
REGEX;
    if (preg_match_all($tokens,$html,$matches)===false) throw new RuntimeException('Не удалось проверить ссылки в тексте.');
    $out=[];
    foreach ($matches[0] as $tag) {
        if (!preg_match('/^<(a|img|video|audio|source)(?=\s|\/?>)/i',$tag,$m)) continue;
        $names=match(strtolower($m[1])) {'a'=>['href'],'video'=>['src','poster'],default=>['src']};
        if (preg_match_all($attrs,$tag,$fields,PREG_SET_ORDER|PREG_UNMATCHED_AS_NULL)===false)
            throw new RuntimeException('Не удалось проверить атрибуты ссылки.');
        foreach($fields as $field) {
            if (!in_array(strtolower($field[1]),$names,true)) continue;
            $relative=sps_media_ref_path($field[2] ?? $field[3] ?? $field[4] ?? '');
            if ($relative!=='') $out[$relative]=true;
        }
    }
    return array_keys($out);
}
function sps_media_body_paths(string $file,?string $site=null,?string $documentTitle=null): array {
    if (!cms_record_is_file($file) || is_link($file) || cms_record_size($file)>8000000) return [];
    $raw=cms_record_contents($file);
    if ($raw===false) throw new RuntimeException('Не удалось прочитать материал.');
    if ($documentTitle!==null) return sps_media_html_paths(sps_document_description_html($raw,$documentTitle,$site));
    $article=json_decode($raw,true);
    if (is_array($article) && ($article['schema'] ?? '')==='sps.article') {
        $raw=($article['page_view'] ?? '')==='tabs'?
            implode("\n",array_column($article['page_tabs'] ?? [],'html')):($article['source_html'] ?? '');
    } elseif (str_starts_with(ltrim($raw),'{') && str_contains($raw,'"sps.article"')) return [];
    if ($site!==null) $raw=sps_competence_public_html($raw,in_array(basename($file),['page_company.dat','page_services.dat'],true),$site);
    return sps_media_html_paths($raw);
}
function sps_media_body_refs(string $file,string $relative,?string $site=null): bool {
    return in_array($relative,sps_media_body_paths($file,$site),true);
}
// Section-owned media is private until a live public reference exists.
// Generic legacy media remains public unless explicitly bound to a restricted record.

function sps_media_record_exists(string $site,string $module,string $id): bool {
    if (!preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)) return false;
    $files=match($module) {
        'events'=>['cfg_'.$id.'.dat','content_'.$id.'.dat'],
        'experts'=>['cfg-'.$id.'.dat','prev-'.$id.'.dat'],
        'newstape','jobs','scientific'=>['txt-'.$id.'.dat'],
        default=>[]
    };
    foreach ($files as $file) if (!cms_record_is_file(sps_data_path('modules/'.$module.'/'.$file,$site))) return false;
    return true;
}
function sps_media_access_many(string $site,array $relatives): array {
    $state=[];$requested=[];$resolved=[];$aliasMap=null;$indexes=[];$recordChecks=[];
    // Reuse exactly the index read for metadata when scanning its public bodies.
    $rowsFor=static function(string $module) use($site,&$indexes): array {
        return $indexes[$module] ??= sps_media_rows($site,$module);
    };
    // Only test record files for matching references or a necessary body
    // scan. Reuse that decision within this authorization pass, never across
    // requests (or even across two separate calls in the same process).
    $recordExists=static function(string $module,string $id) use($site,&$recordChecks): bool {
        return $recordChecks[$module][$id] ??= sps_media_record_exists($site,$module,$id);
    };
    // Existing migration aliases are identities of the same resource, not
    // independent permissions. Use a request-local memo, never a stored ACL.
    $resolve=static function(string $relative) use($site,&$resolved,&$aliasMap): string {
        return $resolved[$relative] ??= sps_media_alias_target($site,$relative,$aliasMap);
    };
    foreach ($relatives as $relative) {
        if (!is_string($relative) || $relative==='') throw new InvalidArgumentException('Некорректный путь файла.');
        $canonical=$resolve($relative);$requested[$relative]=$canonical;
        $bound=in_array(explode('/',$canonical,2)[0],['experts','news','jobs','scientific','events','documents','article','patent','gratitude','advantages','editor'],true);
        $state[$canonical]=['bound'=>$bound,'public'=>false,'hidden'=>false];
    }
    if (!$state) return [];
    $pages=sps_media_public_pages($site);
    $modules=array_fill_keys(array_values($pages),true);
    // These built-in record modules are enabled by default; their actual public
    // output now depends on an enabled instance on a public universal page.
    require_once dirname(__DIR__).'/core/media-references.php';
    $placed=[];$db=cms_media_read_existing($site);
    if ($db) foreach($db->query("SELECT DISTINCT b.module_id FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid WHERE b.enabled=1 AND p.access=1 AND p.published=1") as $b) {
        $id=$b['module_id'];
        if (in_array($id,['newstape','jobs','scientific','events','documents','advantages','gratitude'],true)&&isset(cms_module_discovery()['packages'][$id])&&cms_module_schema_status($id,$db)['status']==='ready') $placed[$id]=true;
    }
    $modules+=$placed;
    $pagePublic=static fn($id)=>isset($pages[$id]);
    $mark=static function(array $refs,bool|callable $visible) use(&$state,$resolve) {
        $decision=is_bool($visible)?$visible:null;
        foreach($refs as $ref) {
            $relative=sps_media_ref_path($ref);
            if ($relative==='') continue;
            $relative=$resolve($relative);
            if (!isset($state[$relative]) || $state[$relative]['public']) continue;
            $decision ??= $visible();
            $state[$relative]['bound']=true;
            $state[$relative][$decision?'public':'hidden']=true;
        }
    };
    require_once dirname(__DIR__).'/core/media-references.php';
    foreach(cms_media_marks($site,array_keys($state),array_keys($pages)) as $path=>$public) $mark([$path],$public);
    // Check exact expert references, including hidden credentials outside the experts directory.
    $expertPage=isset($modules['experts']);
    foreach ($rowsFor('experts') as $line) {
        $row=explode('^',$line);
        $visible=static fn()=> $expertPage && $recordExists('experts',$row[0]);
        $mark([$row[3] ?? ''],$visible);
        if (trim($row[7] ?? '')==='') continue;
        $docs=json_decode(rawurldecode($row[7]),true,32,JSON_THROW_ON_ERROR);
        if (!is_array($docs)) throw new RuntimeException('Некорректные данные документов специалиста.');
        foreach ($docs as $doc) $mark([$doc['file'] ?? ''],($doc['visible'] ?? false)===true?$visible:false);
    }
    // Corporate documents belong to the corresponding public section; shared public references are allowed.
    foreach ($rowsFor('documents') as $line) {
        $row=explode('^',$line);
        $mark([$row[2] ?? ''],sps_content_row_public('documents',$row) && (isset($placed['documents']) || sps_document_group_public(sps_document_group($row),$pagePublic)));
    }
    foreach (['newstape'=>[3,4,5,6], 'jobs'=>[2,3], 'scientific'=>[3,4,5], 'advantages'=>[2], 'gratitude'=>[2,3]] as $module=>$columns) {
        $visible=match($module) {
            'advantages'=>isset($placed['advantages']),
            'gratitude'=>isset($placed['gratitude']) || isset($modules['gratitude']),
            default=>isset($modules[$module])
        };
        foreach ($rowsFor($module) as $line) {
            $row=explode('^',$line);$refs=[];
            foreach ($columns as $column) $refs[]=$row[$column] ?? '';
            if ($module==='newstape' && trim($row[12] ?? '')!=='') {
                $extra=json_decode(rawurldecode($row[12]),true,32,JSON_THROW_ON_ERROR);
                if (is_array($extra)) $refs=array_merge($refs,$extra);
            }
            $mark($refs,static fn()=> $visible && sps_content_row_public($module,$row) && $recordExists($module,$row[0]));
        }
    }
    require_once dirname(__DIR__).'/record-fields.php';
    foreach ($rowsFor('events') as $line) {
        $id=trim(explode('^',$line,2)[0]);
        if (!preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)) continue;
        $event=sps_fields(sps_data_path('modules/events/cfg_'.$id.'.dat',$site),['link_img','link_file','link_source']);
        $mark(array_values($event),static fn()=> isset($modules['events']) && $recordExists('events',$id));
    }
    // Snippet links are rendered only by these specific public sections.
    $snippets=sps_storage_json_read(sps_data_path('modules/snippets/snippets.dat',$site));
    foreach ($snippets as $snippet) {
        if (!is_array($snippet) || !in_array($snippet['id'] ?? '',['presentation','referencing'],true)) continue;
        $mark([$snippet['snippet'] ?? ''],$snippet['id']==='presentation'?$pagePublic('company'):isset($modules['jobs']));
    }
    // An explicitly chosen public requisites attachment is another public reference.
    $picks=sps_storage_json_read(sps_data_path('modules/sps-expert/showcase.dat',$site));
    $mark([$picks['requisites_file'] ?? ''],$pagePublic('contacts'));
    // Old editorial HTML can contain inline pictures and document links not present in
    // an index. Consider public bodies only; a hidden credential never becomes public
    // merely because it is mentioned in its own closed metadata.
    $pending=[];
    foreach ($state as $relative=>$entry)
        if ($entry['bound'] && !$entry['public'] && !$entry['hidden']) $pending[$relative]=true;
    $body=static function(string $file,?string $documentTitle=null) use(&$pending,&$state,$site,$resolve) {
        foreach (sps_media_body_paths($file,$site,$documentTitle) as $relative) {
            $relative=$resolve($relative);
            if (!isset($pending[$relative])) continue;
            $state[$relative]['public']=true;unset($pending[$relative]);
        }
    };
    foreach ($pages as $id=>$module) {
        if (!$pending) break;
        $body(sps_data_path('pages/page_'.$id.'.dat',$site));
    }
    foreach (['newstape'=>'txt-','jobs'=>'txt-','scientific'=>'txt-','events'=>'content_'] as $module=>$prefix) {
        if (!$pending) break;
        if (!isset($modules[$module])) continue;
        foreach ($rowsFor($module) as $line) {
            if (!$pending) break;
            $id=explode('^',$line,2)[0];
            if (!$recordExists($module,$id)) continue;
            $body(sps_data_path('modules/'.$module.'/'.$prefix.$id.'.dat',$site));
        }
    }
    // These two catalog sections also render authored HTML. Apply the same
    // visibility checks as their public screens, without opening hidden scans.
    if ($pending && $expertPage) foreach ($rowsFor('experts') as $line) {
        if (!$pending) break;
        $id=sps_content_record_id('experts',$line);
        if (in_array($id,['lukyanov-aleksandr-sergeevich','mityashin-vyacheslav-aleksandrovich'],true)
            || !$recordExists('experts',$id)) continue;
        $body(sps_data_path('modules/experts/prev-'.$id.'.dat',$site));
    }
    if ($pending) foreach ($rowsFor('documents') as $line) {
        if (!$pending) break;
        $row=explode('^',$line);
        if (!sps_content_row_public('documents',$row) || !isset($placed['documents']) && !sps_document_group_public(sps_document_group($row),$pagePublic)) continue;
        $body(sps_data_path('modules/documents/txt-'.$row[0].'.dat',$site),$row[1] ?? '');
    }
    $out=[];
    foreach ($requested as $relative=>$canonical) {
        $entry=$state[$canonical];
        $out[$relative]=['allowed'=>!$entry['bound'] || $entry['public'],'controlled'=>$entry['bound'] || $entry['hidden']];
    }
    return $out;
}
function sps_media_access(string $site,string $relative): array {
    return sps_media_access_many($site,[$relative])[$relative];
}
