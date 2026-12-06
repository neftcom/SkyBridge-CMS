<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
require_once dirname(__DIR__,2).'/system/core/content-import.php';
require_once dirname(__DIR__,2).'/system/core/locale.php';
require_once __DIR__.'/queue-order.php';
require_once __DIR__.'/source-catalog.php';
require_once __DIR__.'/search-policy.php';
require_once __DIR__.'/dedup.php';
require_once __DIR__.'/journal-source.php';
require_once __DIR__.'/source-revisions.php';
require_once dirname(__DIR__,2).'/system/storage-atomic.php';

function sps_digest_defaults() {
    return ['sources'=>[],'topics'=>[],'items'=>[],'sort_order'=>'relevance',
        'source_types'=>[],'telegram_channels'=>[],'telegram_groups'=>[],
        'telegram_editors'=>[],'telegram_ai_permissions'=>[],'disabled_sources'=>[]];
}
function sps_digest_dir() {return sps_module_data('news-digest');}
function sps_digest_address(): array {
    $a=cms_store_address(sps_digest_dir().'/catalog.dat');
    if (!$a||$a['space']!=='module:news-digest'||$a['key']!=='catalog.dat')
        throw new LogicException('Invalid digest record namespace.');
    return $a;
}
function sps_digest_decode(?string $raw): array {
    return sps_digest_normalize($raw===null?null:json_decode($raw,true,64,JSON_THROW_ON_ERROR));
}
function sps_digest_normalize($state): array {
    if ($state!==null) {
        if (!is_array($state) || !is_array($state['sources'] ?? null)
            || !is_array($state['topics'] ?? null) || !is_array($state['items'] ?? null))
            throw new RuntimeException('Поврежден каталог подбора.');
        $state+=['source_types'=>[],'telegram_channels'=>[],'telegram_groups'=>[],'telegram_editors'=>[],'telegram_ai_permissions'=>[]];
    } else $state=sps_digest_defaults();
    $state['search_policy']=sps_digest_policy($state);
    $state['disabled_sources'] ??= [];
    $state['sort_order']=sps_digest_sort_order($state['sort_order'] ?? null);
    $state+=['settings_epoch'=>'','source_observations'=>[],'scan_cycle'=>null];
    if (!is_string($state['settings_epoch'])||($state['settings_epoch']!==''&&!preg_match('/^[a-f0-9]{32}$/D',$state['settings_epoch']))||!is_array($state['source_observations']))
        throw new RuntimeException('Invalid digest settings revision.');
    sps_digest_telegram_purge($state);
    return $state;
}
function sps_digest_read(?string &$raw=null,?PDO $db=null): array {
    $a=sps_digest_address();cms_store_assert_clean($a);
    if ($db===null&&!cms_db_exists()) {$raw=null;return sps_digest_decode(null);}
    $db??=cms_db();
    $read=static fn(PDO $db)=>cms_store_read($a,$db);
    $raw=$db->inTransaction()?$read($db):cms_transaction($db,$read);
    return sps_digest_decode($raw);
}
function sps_digest_header(?PDO $db=null): array {
    if ($db===null&&!cms_db_exists()) return sps_digest_decode(null);
    $db??=cms_db();$read=static fn(PDO $db)=>sps_digest_normalize(cms_store_digest_parts($db,sps_digest_address(),[])['head']);
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
function sps_digest_items(PDO $db,array $head,?array $ids=null): iterable {
    foreach(cms_store_digest_items($db,sps_digest_address(),$ids) as $id=>$item) {
        if (($item['kind']??'')==='telegram-news') {
            $copy=$head;$copy['items']=[$id=>$item];sps_digest_telegram_purge($copy);$item=$copy['items'][$id];
        }
        yield $id=>$item;
    }
}
function sps_digest_candidate_snapshot(PDO $db,string $id): array {
    $read=static function(PDO $db)use($id): array {
        $head=sps_digest_header($db);$head['items']=iterator_to_array(sps_digest_items($db,$head,[$id]),true);
        return ['state'=>$head,'context'=>sps_digest_queue_context($db,$head)];
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
function sps_digest_prepare() {
    $dir=sps_digest_dir();
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Не удалось создать каталог подбора.');
    return $dir;
}
// A null selection is reserved for operations needing the complete queue;
// [] reads settings only; explicit IDs or a trusted selector read a slice.
function sps_digest_change(callable $change,?PDO $db=null,array|callable|null $selection=null): mixed {
    $db??=cms_db();$a=sps_digest_address();
    $write=static function(PDO $db) use($a,$change,$selection): mixed {
        cms_store_reserve_inside($db);
        $parts=cms_store_digest_parts($db,$a,[]);$head=sps_digest_normalize($parts['head']);
        $ids=is_callable($selection)?$selection($db,$head):$selection;
        $old=$ids===[]?[]:iterator_to_array(cms_store_digest_items($db,$a,$ids),true);
        $data=$head;$data['items']=$old;sps_digest_telegram_purge($data);
        $previous=sps_digest_settings_fingerprint($data);$epoch=$data['settings_epoch'];
        $result=$change($data,$db);
        $data['settings_epoch']=$previous===sps_digest_settings_fingerprint($data)?$epoch:bin2hex(random_bytes(16));
        $data['source_observations']=array_intersect_key($data['source_observations']??[],array_fill_keys($data['sources'],true));
        $next=$data['items'];$data['items']=[];
        // Preserve the full logical writer's explicit order for trusted bulk
        // replacements. Ordinary delta writes never renumber unaffected rows.
        if($ids===null&&array_keys($next)!==array_keys(array_intersect_key($old,$next)+array_diff_key($next,$old))) {
            $data['items']=$next;cms_store_write_inside($db,$a,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        } else cms_store_digest_delta($db,$a,$parts['head'],$data,$old,$next);
        return $result;
    };
    return $db->inTransaction()?$write($db):cms_transaction($db,$write);
}
function sps_digest_telegram_items(PDO $db,array $head): array {
    $ids=[];foreach(cms_store_digest_items($db,sps_digest_address()) as $id=>$item) if(($item['kind']??'')==='telegram-news') $ids[]=$id;
    return $ids;
}
function sps_digest_import_selection(array $entries): Closure {
    return static function(PDO $db,array $head) use($entries): array {
        $ids=[];$keys=[];
        foreach($entries as $entry) {$ids[hash('sha256',$entry['url'])]=true;foreach(sps_digest_import_keys($entry) as $k)$keys[$k]=true;}
        if(!$entries) return [];
        foreach(sps_digest_items($db,$head) as $id=>$item) {
            if(isset($ids[$id])) continue;
            foreach(sps_digest_import_keys($item) as $k) if(isset($keys[$k])) {$ids[$id]=true;break;}
        }
        return array_keys($ids);
    };
}
function sps_digest_text($value,$length) {
    if (!is_string($value)) return '';
    $text=trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($value),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?? '');
    if (!function_exists('mb_substr')) throw new RuntimeException('Для обработки текста требуется PHP mbstring.');
    return mb_substr($text,0,max(0,(int)$length),'UTF-8');
}
// Receipt identity is durable; fuzzy title/text matches are queue hints only.
function sps_digest_strong_keys(array $entry): array {
    $keys=sps_digest_journal_keys($entry);
    $url=$entry['url']??'';
    // Do not turn looser queue matching heuristics into permanent identities.
    $exact=sps_digest_url($url);
    if ($exact!=='') $keys[]='exact-url:'.explode('#',$exact,2)[0];
    $stable=sps_digest_document_identity($url);
    if ($stable!=='') $keys[]=$stable;
    if (($entry['kind']??'')==='event'&&$url!=='') $keys[]='event:'.sps_digest_event_key($url);
    if (isset($entry['telegram_channel_id'],$entry['telegram_message_id']))
        $keys[]='telegram:'.$entry['telegram_channel_id'].':'.$entry['telegram_message_id'];
    return array_values(array_unique($keys));
}
function sps_digest_import_keys(array $entry): array {
    return array_values(array_unique(array_merge(sps_digest_strong_keys($entry),sps_digest_fingerprints($entry))));
}
function sps_digest_receipts(?PDO $db=null,?array $ids=null): array {
    return $db!==null||cms_db_exists()?cms_content_import_receipts($db??cms_db(),'news-digest',$ids):[];
}
function sps_digest_receipt_aliases(?PDO $db=null,?array $hashes=null): array {
    return $db!==null||cms_db_exists()?cms_content_import_alias_map($db??cms_db(),'news-digest',$hashes):[];
}
function sps_digest_alias_hashes(iterable $entries): array {
    $out=[];foreach($entries as $entry) foreach(sps_digest_strong_keys($entry) as $key) $out[cms_content_import_alias_hash($key)]=true;
    return array_keys($out);
}
function sps_digest_alias_receipt(array $entry,array $aliases): bool {
    foreach(sps_digest_strong_keys($entry) as $key)
        if (isset($aliases[cms_content_import_alias_hash($key)])) return true;
    return false;
}
function sps_digest_url($value): string {
    try {return cms_material_value('url',$value);}
    catch(InvalidArgumentException $e) {return '';}
}
function sps_digest_import_result(array $entries,?array $sourceSnapshot=null,?PDO $db=null): array {
    return sps_digest_change(static fn(array &$data,PDO $db)=>sps_digest_import_inside($data,$entries,$sourceSnapshot,$db),$db,sps_digest_import_selection($entries));
}
// Caller owns the existing catalogue writer transaction. The scan result and
// its operational checkpoint can be committed together with imported rows.
function sps_digest_import_inside(array &$data,array $entries,?array $sourceSnapshot=null,?PDO $db=null): array {
        if ($sourceSnapshot!==null) sps_digest_require_source($data,$sourceSnapshot[0],$sourceSnapshot[1],$sourceSnapshot[2]??null);
        $new=0;$updated=0;$inactive=0;$ids=[];$aliases=[];$skipped=0;$newIds=[];$filtered=0;$duplicates=0;
        $today=date('Y-m-d');
        $receiptIds=array_keys($data['items']);foreach($entries as $entry) $receiptIds[]=hash('sha256',$entry['url']);
        $receipts=sps_digest_receipts($db,$receiptIds);$receiptAliases=sps_digest_receipt_aliases($db,sps_digest_alias_hashes($entries));
        foreach ($data['items'] as $key=>$item) foreach (sps_digest_import_keys($item) as $alias) {
            if (!array_key_exists($alias,$aliases)) $aliases[$alias]=$key;
            elseif ($aliases[$alias]!==$key) $aliases[$alias]=null;
        }
        foreach ($entries as $entry) {
            if (sps_digest_filter_reason($entry,$data)!=='') {++$filtered;continue;}
            $id=hash('sha256',$entry['url']);
            $keys=sps_digest_import_keys($entry);
            if (isset($receipts[$id]) || sps_digest_alias_receipt($entry,$receiptAliases)) {
                // Update the observation, never the transferred content or its receipt.
                if (isset($receipts[$id],$data['items'][$id])) {
                    $before=$data['items'][$id];$after=sps_digest_source_refresh($before,$entry,time());
                    if ($before!==$after) {++$updated;$data['items'][$id]=$after;}
                }
                ++$skipped;continue;
            }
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
                        && empty($data['items'][$id]['dismissed']) && !isset($receipts[$id]))
                        $id=hash('sha256',$entry['url']);
                    else ++$duplicates;
                }
            }
            if (isset($receipts[$id])) {++$skipped;continue;}
            $inactiveEntry=sps_digest_event_inactive($entry,$today);
            if (!isset($data['items'][$id]) && $inactiveEntry) {++$inactive;continue;}
            if (!isset($data['items'][$id])) {
                $data['items'][$id]=$entry+['added'=>time(),'dismissed'=>false,'review'=>null,'edited'=>0];
                ++$new;$newIds[$id]=true;
            } else {
                $before=$data['items'][$id];
                $after=sps_digest_source_refresh($before,$entry,time());
                // A shared URL can remain available through another enabled feed.
                // Keep the previous provenance, never replace protected editorial records.
                if (in_array($before['kind'] ?? '',['rss','json','page','crossref','event'],true)
                    && in_array($entry['kind'] ?? '',['rss','json','page','crossref','event'],true)
                    && ($before['kind']==='event')===($entry['kind']==='event')
                    && empty($before['dismissed'])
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
        return ['added'=>$new,'updated'=>$updated,'inactive'=>$inactive,'ids'=>array_keys($ids),'known'=>count(array_diff_key($ids,$newIds)),'transferred'=>$skipped,'filtered'=>$filtered,'duplicates'=>$duplicates];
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
        $state ??= sps_digest_header();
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

// Match stable document identities across explicitly configured sources.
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
