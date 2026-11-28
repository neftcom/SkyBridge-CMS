<?php
require_once dirname(__DIR__).'/newstape/related.php';
require_once dirname(__DIR__).'/newstape/storage.php';
require_once __DIR__.'/queue-order.php';
require_once __DIR__.'/source-catalog.php';
require_once dirname(__DIR__,2).'/system/site-profile.php';
require_once __DIR__.'/search-policy.php';
require_once __DIR__.'/dedup.php';
require_once __DIR__.'/journal-source.php';
require_once __DIR__.'/source-revisions.php';
require_once dirname(__DIR__,2).'/system/storage-atomic.php';

function sps_digest_defaults() {
    if (sps_site_is_generic()) return ['sources'=>[],'topics'=>[],'items'=>[],'sort_order'=>'relevance',
        'source_catalog_revision'=>1,'source_types'=>[],'telegram_channels'=>[],'telegram_groups'=>[],
        'telegram_editors'=>[],'telegram_ai_permissions'=>[],'disabled_sources'=>[]];
    return ['sources'=>['https://www.mdpi.com/rss/journal/geotechnics','https://www.mdpi.com/rss/journal/buildings'],
        'topics'=>['ai-geomechanics'=>['name'=>'ИИ в геомеханике','criteria'=>'Применение ИИ и машинного обучения для геомеханических моделей, прогноза деформаций и мониторинга массива.'],
                   'ai-design'=>['name'=>'ИИ в проектировании','criteria'=>'Применение ИИ при инженерном проектировании, расчетах, работе с BIM и выборе проектных решений.']],
        'items'=>[],'sort_order'=>'relevance','source_types'=>[],'telegram_channels'=>[],'telegram_groups'=>[],'telegram_editors'=>[],'telegram_ai_permissions'=>[]];
}
function sps_digest_dir() {return sps_module_data('news-digest');}
function sps_digest_read(?string &$raw=null) {
    $file=sps_digest_dir().'/catalog.dat';$raw=null;
    if (is_link($file) || (file_exists($file) && !is_file($file)))
        throw new RuntimeException('Недоступен каталог подбора.');
    if (is_file($file)) {
        $bytes=@file_get_contents($file);
        if ($bytes===false) throw new RuntimeException('Недоступен каталог подбора.');
        $raw=$bytes;
        $state=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
        if (!is_array($state) || !is_array($state['sources'] ?? null)
            || !is_array($state['topics'] ?? null) || !is_array($state['items'] ?? null))
            throw new RuntimeException('Поврежден каталог подбора.');
        $state+=['source_types'=>[],'telegram_channels'=>[],'telegram_groups'=>[],'telegram_editors'=>[],'telegram_ai_permissions'=>[]];
    } else $state=sps_digest_defaults();
    $state=sps_digest_upgrade_sources($state);
    $state['search_policy']=sps_digest_policy($state);
    $state['disabled_sources'] ??= [];
    $state['sort_order']=sps_digest_sort_order($state['sort_order'] ?? null);
    sps_digest_telegram_purge($state);
    return $state;
}
function sps_digest_prepare() {
    $dir=sps_digest_dir();
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Не удалось создать каталог подбора.');
    return $dir;
}
function sps_digest_change($change) {
    $dir=sps_digest_prepare();
    $lock=sps_storage_lock($dir.'/write.lock',true);
    try {
        $data=sps_digest_read($raw);$result=$change($data);
        $bytes=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
        if (strlen($bytes)>64*1024*1024) throw new RuntimeException('Хранилище новостей заполнено.');
        // Persist migrations and permission expiry, but do not replace an
        // unchanged catalog on duplicate import or ignored webhook traffic.
        if ($bytes!==$raw) sps_storage_atomic($dir.'/catalog.dat',$bytes);
        return $result;
    } finally {flock($lock,LOCK_UN);fclose($lock);}
}
function sps_digest_text($value,$length) {
    if (!is_string($value)) return '';
    $text=trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($value),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?? '');
    return mb_substr($text,0,max(0,(int)$length),'UTF-8');
}
function sps_digest_import_keys(array $entry): array {
    $keys=array_merge(sps_digest_journal_keys($entry),sps_digest_fingerprints($entry));
    $stable=sps_digest_document_identity($entry['url'] ?? '');
    if ($stable!=='') $keys[]=$stable;
    if (($entry['kind'] ?? '')==='event' && !empty($entry['url'])) $keys[]='event:'.sps_digest_event_key($entry['url']);
    return array_values(array_unique($keys));
}
function sps_digest_import_result(array $entries,?array $sourceSnapshot=null): array {
    return sps_digest_change(static function (&$data) use($entries,$sourceSnapshot) {
        if ($sourceSnapshot!==null) sps_digest_require_source($data,$sourceSnapshot[0],$sourceSnapshot[1]);
        $new=0;$updated=0;$inactive=0;$ids=[];$aliases=[];$skipped=0;$newIds=[];$filtered=0;$duplicates=0;
        $today=(new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        $rows=sps_digest_news_rows();
        $published=sps_digest_published_news($rows);$oldLinks=sps_digest_legacy_document_links($rows);
        foreach ($data['items'] as $key=>$item) foreach (sps_digest_import_keys($item) as $alias) {
            if (!array_key_exists($alias,$aliases)) $aliases[$alias]=$key;
            elseif ($aliases[$alias]!==$key) $aliases[$alias]=null;
        }
        foreach ($entries as $entry) {
            if (sps_digest_filter_reason($entry,$data)!=='') {++$filtered;continue;}
            $id=hash('sha256',$entry['url']);
            $keys=sps_digest_import_keys($entry);
            if (isset($published[$id]) || array_intersect_key($oldLinks,array_fill_keys($keys,true))) {++$skipped;continue;}
            if (!isset($data['items'][$id])) {
                $matches=[];
                foreach ($keys as $alias) {
                    if (!array_key_exists($alias,$aliases)) continue;
                    if ($aliases[$alias]===null) {++$duplicates;continue 2;}
                    $matches[$aliases[$alias]]=true;
                }
                if (count($matches)>1) {++$duplicates;continue;}
                if ($matches) {
                    $id=array_key_first($matches);
                    if (sps_digest_filter_reason($data['items'][$id],$data)!=='' && ($data['items'][$id]['source'] ?? '')!==($entry['source'] ?? '')
                        && empty($data['items'][$id]['published']) && empty($data['items'][$id]['dismissed']) && !isset($published[$id]))
                        $id=hash('sha256',$entry['url']);
                    else ++$duplicates;
                }
            }
            if (isset($published[$id])) {++$skipped;continue;}
            $inactiveEntry=sps_digest_event_inactive($entry,$today);
            if (!isset($data['items'][$id]) && $inactiveEntry) {++$inactive;continue;}
            if (!isset($data['items'][$id])) {
                if (count($data['items'])>=5000) throw new RuntimeException('Очередь источников заполнена. Разберите очередь и освободите место в хранилище.');
                $data['items'][$id]=$entry+['added'=>time(),'published'=>[],'dismissed'=>false,'review'=>null,'edited'=>0];
                ++$new;$newIds[$id]=true;
            } else {
                $before=$data['items'][$id];
                $after=sps_digest_source_refresh($before,$entry,time());
                // A shared URL can remain available through another enabled feed.
                // Keep the previous provenance, never replace protected editorial records.
                if (in_array($before['kind'] ?? '',['rss','json','page','crossref','event'],true)
                    && in_array($entry['kind'] ?? '',['rss','json','page','crossref','event'],true)
                    && ($before['kind']==='event')===($entry['kind']==='event')
                    && empty($before['dismissed']) && empty($before['published'])
                    && ($before['source'] ?? '')!==($entry['source'] ?? '')
                    && sps_digest_filter_reason($before,$data)!=='') {
                    $after=array_replace($before,$entry,['review'=>null,'source_changed_at'=>time(),
                        'source_history'=>array_values(array_unique(array_merge($before['source_history'] ?? [],[$before['source']])) )]);
                    unset($after['draft']);
                }
                if ($before!==$after) {++$updated;$data['items'][$id]=$after;}
            }
            // Additional identity information does not invalidate an unchanged review.
            if (empty($data['items'][$id]['doi']) && isset($entry['doi']) && sps_digest_doi_key($entry['doi'])!=='')
                $data['items'][$id]['doi']=$entry['doi'];
            if (empty($data['items'][$id]['publisher_url']) && ($publisher=sps_digest_mdpi_article_key($entry['url']))!=='')
                $data['items'][$id]['publisher_url']='https://www.mdpi.com/'.substr($publisher,5);
            foreach (sps_digest_import_keys($data['items'][$id]) as $alias) {
                if (!array_key_exists($alias,$aliases)) $aliases[$alias]=$id;
                elseif ($aliases[$alias]!==$id) $aliases[$alias]=null;
            }
            if ($inactiveEntry || sps_digest_event_inactive($data['items'][$id],$today)) {unset($ids[$id]);++$inactive;continue;}
            $ids[$id]=true;
        }
        return ['added'=>$new,'updated'=>$updated,'inactive'=>$inactive,'ids'=>array_keys($ids),'known'=>count(array_diff_key($ids,$newIds)),'published'=>$skipped,'filtered'=>$filtered,'duplicates'=>$duplicates];
    });
}
function sps_digest_import($entries) {
    return sps_digest_import_result($entries)['added'];
}
function sps_digest_catalogs($state,?array $published=null) {
    // A topic flag is not a publication receipt. Deleted news and incomplete
    // records must not keep an old public catalog entry alive.
    $catalogs=[];$published ??= sps_digest_published_news();
    foreach ($state['items'] as $key=>$item) {
        if (empty($item['published']) || !isset($published[$key])) continue;
        $file=sps_data_path('modules/newstape/txt-'.$published[$key].'.dat');
        if (!is_file($file)) continue;
        foreach ($item['published'] as $topic) if (isset($state['topics'][$topic])) $catalogs[$topic][$key]=$item;
    }
    $ordered=[];
    foreach ($state['topics'] as $id=>$topic) if (isset($catalogs[$id])) {
        uasort($catalogs[$id],static fn($a,$b)=>$b['edited']<=>$a['edited']);
        $ordered[$id]=$catalogs[$id];
    }
    return $ordered;
}
function sps_digest_catalog_html($page,$topic,$state) {
    $published=sps_digest_published_news();
    $groups=sps_digest_catalogs($state,$published); $base='/'.rawurlencode($page).'/topics';
    if (!$groups || ($topic!==null && !isset($groups[$topic]))) return null;
    $h='sps_news_h';
    if ($topic===null) {
        $html='<h2>Каталоги по темам</h2><ul>';
        foreach($groups as $id=>$items) $html.='<li><a href="'.$base.'/'.$id.'">'.$h($state['topics'][$id]['name']).'</a> ('.count($items).')</li>';
        return $html.'</ul>';
    }
    $html='<p><a href="'.$base.'">Все темы</a></p><h2>'.$h($state['topics'][$topic]['name']).'</h2>';
    require_once dirname(__DIR__,2).'/system/page-routes.php';
    foreach ($groups[$topic] as $id=>$item) {
        $url=sps_news_web_url($item['url'] ?? '');
        if ($url==='') $url=isset($published[$id])?sps_site_page_path($page).'?id-news='.rawurlencode($published[$id]):'';
        $title=$h($item['title']);
        $html.='<article><h3>'.($url!==''?'<a href="'.$h($url).'">'.$title.'</a>':$title).'</h3><small>'
            .$h(parse_url($item['url'],PHP_URL_HOST) ?: 'Материал редакции').($item['date']?' · '.$h($item['date']):'').'</small>';
        if (!empty($item['note'])) $html.='<p>'.$h($item['note']).'</p>';
        $html.='</article>';
    }
    return $html;
}

function sps_digest_news_rows(): array {
    $file=sps_module_data('newstape').'/list.dat';
    if (is_link($file) || (file_exists($file) && !is_file($file)))
        throw new RuntimeException('Недоступен список опубликованных новостей.');
    if (!is_file($file)) return [];
    [, $rows]=sps_content_index_read($file);
    return $rows;
}
function sps_digest_published_news(?array $rows=null): array {
    $out=[];
    foreach ($rows ?? sps_digest_news_rows() as $line) {
        $f=explode('^',$line);
        if (preg_match('/^[a-f0-9]{64}$/D',$f[15] ?? '')) {
            if (isset($out[$f[15]])) throw new RuntimeException('Повтор отметки публикации новости.');
            $out[$f[15]]=$f[0];
        }
    }
    return $out;
}
// Permissions are scoped to a stable source channel ID and delivery context.
// These are the administrator's recorded confirmations, not evidence that Telegram granted an exception.
function sps_digest_telegram_permission(array $state,string $channel,string $context): ?array {
    if (!preg_match('/^-100[0-9]{4,16}$/D',$channel) ||
        ($context!=='channel' && !preg_match('/^-[1-9][0-9]{0,18}$/D',$context))) return null;
    $permission=$state['telegram_ai_permissions'][$channel.'|'.$context] ?? null;
    if (!is_array($permission) || !is_string($permission['basis'] ?? null) || trim($permission['basis'])==='' ||
        !is_string($permission['until'] ?? null) || $permission['until']<gmdate('Y-m-d') ||
        !is_string($permission['revision'] ?? null)) return null;
    if ($context!=='channel' && !in_array($context,$state['telegram_groups'] ?? [],true)) return null;
    if ($context==='channel' && !in_array($channel,$state['telegram_channels'] ?? [],true)) return null;
    return $permission;
}
function sps_digest_telegram_url($url): bool {
    $host=rtrim(strtolower((string)parse_url(is_string($url)?$url:'',PHP_URL_HOST)),'.');
    foreach (['t.me','telegram.me','telegram.org','telegram.dog'] as $domain)
        if ($host===$domain || str_ends_with($host,'.'.$domain)) return true;
    return false;
}
function sps_digest_manual(array $item): bool {
    return in_array($item['kind'] ?? '',['manual-web','manual-text'],true)
        && ($item['editor_confirmed'] ?? false)===true
        && is_string($item['source_text'] ?? null) && trim($item['source_text'])!=='';
}
function sps_digest_ai_allowed(array $item,?array $state=null): bool {
    if (($item['kind'] ?? '')==='event') return false;
    if (str_starts_with((string)($item['kind'] ?? ''),'telegram')) {
        if (($item['kind'] ?? '')!=='telegram-news' || !is_string($item['source_text'] ?? null) || trim($item['source_text'])==='') return false;
        $state ??= sps_digest_read();
        $channel=$item['telegram_channel_id'] ?? '';$context=$item['telegram_context'] ?? '';
        if (!is_string($channel) || !is_string($context)) return false;
        $permission=sps_digest_telegram_permission($state,$channel,$context);
        return $permission!==null && is_string($item['permission_revision'] ?? null) &&
            hash_equals($permission['revision'],$item['permission_revision']);
    }
    foreach (['url','source','submitted_url'] as $field)
        if (sps_digest_telegram_url($item[$field] ?? '')) return false;
    if (str_starts_with((string)($item['kind'] ?? ''),'manual-')) return sps_digest_manual($item);
    return true;
}
// Keep the reference and any already published news, but remove imported text and AI drafts
// when permission is withdrawn, expires or changes scope. Never delete a published article silently.
function sps_digest_telegram_purge(array &$state): int {
    $count=0;
    foreach ($state['items'] as &$item) {
        if (($item['kind'] ?? '')!=='telegram-news' || sps_digest_ai_allowed($item,$state)) continue;
        $item['kind']='telegram-reference';
        $item['title']='Публикация @'.basename((string)($item['source'] ?? 'telegram'));
        $item['excerpt']='Ссылка для ручного ознакомления редактора.';
        unset($item['source_text'],$item['permission_revision'],$item['review'],$item['draft']);
        $item['review']=null;
        $item['edited']=time();++$count;
    }
    unset($item);
    return $count;
}
function sps_digest_telegram_permissions_text(array $state): string {
    $lines=[];
    foreach ($state['telegram_ai_permissions'] ?? [] as $permission)
        $lines[]=implode(' | ',[$permission['channel'],$permission['context'],$permission['until'],$permission['basis']]);
    return implode("\n",$lines);
}
function sps_digest_source_lines(array $s): array {
    $lines=[];
    foreach ($s['sources'] as $url) $lines[]=($s['source_types'][$url] ?? 'auto').' '.$url;
    foreach ($s['telegram_channels'] ?? [] as $channel) $lines[]='telegram '.$channel;
    foreach ($s['telegram_groups'] ?? [] as $group) $lines[]='telegram-group '.$group;
    foreach ($s['telegram_editors'] ?? [] as $editor) $lines[]='telegram-editor '.$editor;
    return $lines;
}

// Match only stable document identities in the old publication archive.
// A broad agency landing page must never suppress every future article.
function sps_digest_document_identity(string $raw): string {
    $url=trim(html_entity_decode($raw,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    $p=parse_url($url);
    if (!$p || !in_array(strtolower($p['scheme'] ?? ''),['http','https'],true) || isset($p['user']) || isset($p['pass'])) return '';
    $host=strtolower($p['host'] ?? '');$path=$p['path'] ?? '';
    if ($host==='publication.pravo.gov.ru') {
        if (preg_match('~^/document/(?:view/)?(\d{16})/?$~iD',$path,$m)) return 'pravo:'.$m[1];
        if (strtolower($path)==='/file/pdf') {
            parse_str($p['query'] ?? '',$q);$q=array_change_key_case($q,CASE_LOWER);
            if (is_string($q['eonumber'] ?? null) && preg_match('/^\d{16}$/D',$q['eonumber'])) return 'pravo:'.$q['eonumber'];
        }
    }
    if ($host==='regulation.gov.ru' && preg_match('~^/projects/(\d+)/?$~D',$path,$m)) return 'regulation:'.$m[1];
    if ($host==='regulation.gov.ru' && strtolower(rtrim($path,'/'))==='/regulation/npa/publicview') {
        parse_str($p['query'] ?? '',$query);$query=array_change_key_case($query,CASE_LOWER);
        if (is_string($query['npaid'] ?? null) && preg_match('/^\d+$/D',$query['npaid'])) return 'regulation:'.$query['npaid'];
    }
    if ($host==='protect.gost.ru' && preg_match('~^/(?:gost|sp|rules|ok|tr)/(?:details|changesdetails)/[a-f0-9-]{36}/?$~iD',$path))
        return 'standard:'.rtrim(strtolower($path),'/');
    if (in_array($host,['minstroyrf.gov.ru','www.minstroyrf.gov.ru'],true) && preg_match('~^/docs/(\d+)/?$~D',$path,$m)) return 'minstroy:'.$m[1];
    return sps_digest_mdpi_article_key($url) ?: sps_digest_doi_key($url);
}
function sps_digest_legacy_document_links(?array $rows=null): array {
    $out=[];
    foreach ($rows ?? sps_digest_news_rows() as $line) {
        $row=explode('^',$line);
        foreach (sps_digest_fingerprints(['title'=>$row[1] ?? '','date'=>$row[2] ?? '']) as $key) $out[$key]=$row[0];
        if (preg_match('/^[a-f0-9]{64}$/D',$row[15] ?? '')) {
            $canonical=sps_digest_canonical_url($row[6] ?? '');
            if ($canonical!=='') $out[$canonical]=$row[0];
        }
        foreach ([$row[3] ?? '',$row[6] ?? ''] as $url) {
            $key=sps_digest_document_identity($url);
            if ($key!=='') $out[$key]=$row[0];
        }
    }
    return $out;
}
