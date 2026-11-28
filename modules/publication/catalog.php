<?php
require_once dirname(__DIR__).'/site-editor/article.php';
require_once dirname(__DIR__,2).'/system/competencies.php';
require_once dirname(__DIR__,2).'/system/editor-revision.php';
require_once dirname(__DIR__,2).'/system/public-search.php';
require_once dirname(__DIR__,2).'/system/page-routes.php';
// Read the same page IDs and lists as the public templates. The origin is deployment configuration.
function sps_origin() {
    $url = rtrim(getenv('SPS_SITE_URL') ?: 'https://sps-expert.com', '/');
    if (!preg_match('~^https?://[a-z0-9.-]+(?::[0-9]+)?$~iD', $url)) throw new RuntimeException('SPS_SITE_URL');
    return $url;
}
function sps_text($html) {
    return trim(html_entity_decode(strip_tags((string)$html), ENT_QUOTES|ENT_HTML5, 'UTF-8'));
}
function sps_xml($value) {
    return htmlspecialchars((string)$value, ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE|ENT_DISALLOWED, 'UTF-8');
}
function sps_site_page_available($page): bool {
    return $page?->show==='1' && ($page->module==='no/module' || Module::isIntegrationPage($page->module));
}
function sps_sections() {
    global $Config;
    $sections=[];
    $routes=sps_page_route_list();
    foreach ($routes as $id) {
        $page=Page::find($id,$Config,$routes);
        if (sps_site_page_available($page)) $sections[$id]=$page;
    }
    return $sections;
}
function sps_feed_modules() {
    return ['news'=>'newstape', 'jobs'=>'jobs', 'scientific'=>'scientific', 'events'=>'events'];
}
function sps_feed_section($module,$cfg=null) {
    global $Config;
    if (!Module::isIntegrationPage($module)) return null;
    $cfg ??= sps_module_feed_config($module);
    $primary=Page::find($cfg['page'],$Config);
    if ($primary?->module===$module && $primary->show==='1') return $primary;
    foreach (sps_sections() as $page) if ($page->module === $module) return $page;
    return null;
}
function sps_module_feed_config($module) {
    if (!in_array($module,sps_feed_modules(),true)) throw new InvalidArgumentException('module');
    extract(sps_module_settings($module));
    return ['page'=>$idPage, 'title'=>sps_text($name_rss), 'description'=>sps_text($description_rss), 'limit'=>max(0,(int)$amt_rss)];
}
// Reuse the editorial index contract; no persistent cache or new storage.
function sps_site_rows($module): array {
    $path=sps_data_path('modules/'.$module.'/list.dat');
    return sps_content_index_fields($path,$module==='events',true);
}
// A consumer that needs both metadata and rows passes the same checked list.
// Event fields travel with the internal record so cards and sorting do not
// reopen the same configuration. No new fields are emitted in RSS/JSON.
function sps_records($page, $withBody=false, $latest=null, ?array $rows=null) {
    $module=$page->module;
    $queries=['newstape'=>'id-news','jobs'=>'id-jobs','scientific'=>'id-scientific'];
    if (!isset($queries[$module]) && !in_array($module,['experts','events'],true)) return;
    if ($latest!==null && $latest<=0) return;
    $dir=sps_module_data($module);
    $rows ??= sps_site_rows($module);
    if ($latest !== null) $rows=array_reverse($rows,true);
    $count=0;$base='/'.rawurlencode($page->id);$collection=sps_site_page_path($page->id);$origin=sps_origin();
    foreach ($rows as $f) {
        $id=$f[0];
        if (!System::validPath($id)) continue;
        if ($latest!==null && $count>=$latest) break;
        $event=null;
        $path=isset($queries[$module]) ? $collection.'?'.$queries[$module].'='.rawurlencode($id) : $base.'/'.rawurlencode($id);
        $title=$f[1] ?? ''; $image=''; $date=0; $body=''; $type=''; $size=0;
        if ($module==='events') {
            if (!is_file($dir.'/cfg_'.$id.'.dat') || is_link($dir.'/cfg_'.$id.'.dat') || !is_file($dir.'/content_'.$id.'.dat')) continue;
            $event=sps_event_fields($dir.'/cfg_'.$id.'.dat');
            $title=$event['name_event'] ?? ''; $date=strtotime(($event['data_for_rss'] ?? '').' '.($event['time_for_rss'] ?? '')) ?: 0;
            $modified=(int)($event['last_edit_date'] ?? 0);
            $file=$dir.'/content_'.$id.'.dat'; $image=$event['link_img'] ?? '';
            $type=$event['imagetype'] ?? ''; $size=(int)($event['length'] ?? 0);
        } elseif ($module==='experts') {
            $modified=(int)($f[4] ?? 0); $file=$dir.'/prev-'.$id.'.dat';
        } else {
            $offset=['newstape'=>7,'jobs'=>4,'scientific'=>6][$module];
            $date=strtotime(($f[$offset] ?? '').' '.($f[$offset+1] ?? '')) ?: 0;
            $modified=(int)($f[$offset+2] ?? 0);
            $image=$f[$module==='jobs'?3:5] ?? '';
            $size=(int)($f[$offset+3] ?? 0); $type=$f[$offset+4] ?? '';
            $file=$dir.'/txt-'.$id.'.dat';
        }
        if (!is_file($file) || is_link($file) || ($module==='experts' && (!is_file($dir.'/cfg-'.$id.'.dat') || is_link($dir.'/cfg-'.$id.'.dat')))) continue;
        $summary='';
        if ($withBody) {
            if (isset($queries[$module])) {
                $article=sps_article_read($file);
                $view=sps_article_public_view($article,null,false);
                $body=sps_search_plain($view['html']);$summary=$view['summary'];
            } else $body=sps_search_plain(sps_competence_public_html(file_get_contents($file)));
        }
        $url=$origin.$path;
        $guid=isset($queries[$module]) ? $origin.$base.'?id='.rawurlencode($id) : $url;
        $record=['id'=>$id,'url'=>$url,'guid'=>$guid,'title'=>sps_text($title),'text'=>$body,'summary'=>$summary,
            'date'=>$date,'modified'=>$modified];
        if ($event!==null) $record['event']=$event;
        if (str_starts_with($image,'/files/') && $size>0 && str_starts_with($type,'image/')) {
            $record['attachment']=['url'=>$origin.str_replace(' ','%20',$image),'mime_type'=>$type,'size_in_bytes'=>$size];
        }
        ++$count;
        yield $record;
    }
}
// Strict event calendar date, distinct from the RSS publication date.
function sps_pub_event_date(array $record,DateTimeZone $zone): ?DateTimeImmutable {
    $raw=trim($record['event']['data_event'] ?? '');
    $date=DateTimeImmutable::createFromFormat('!d.m.Y',$raw,$zone);
    return $date && $date->format('d.m.Y')===$raw?$date:null;
}
require_once dirname(__DIR__).'/events/record.php';
require_once __DIR__.'/output-settings.php';
// Read metadata first; load bodies only for the selected records. Preserve the
// existing editorial index order for the four standard feeds.
function sps_publication_feed_records(array $profile,array $pages): iterable {
    if ($profile['limit']===0) return;
    if (!$profile['custom'] && $profile['order']==='index') {
        $key=array_key_first($pages);
        foreach (sps_records($pages[$key],true,$profile['limit']) as $record) yield $record+['section'=>$key];
        return;
    }
    $records=[];$indexes=[];
    foreach ($pages as $key=>$page) {
        $indexes[$key]=sps_site_rows($page->module);
        foreach (array_reverse(iterator_to_array(sps_records($page,false,null,$indexes[$key]),false)) as $r)
            if (!isset($records[$r['guid']])) $records[$r['guid']]=$r+['section'=>$key];
    }
    $records=sps_publication_record_sort($records,$profile['order']);
    foreach (array_slice($records,0,$profile['limit']) as $r) {
        $key=$r['section'];$id=$r['id'];
        foreach (sps_records($pages[$key],true,null,[$id=>$indexes[$key][$id]]) as $full) yield $full+['section'=>$key];
    }
}
function sps_feed($key,$format) {
    if (!is_string($key) || !in_array($format,['rss','json'],true)) return null;
    $cfg=sps_publication_profile($key);
    if (!$cfg || !in_array($format,$cfg['formats'],true)) return null;
    $pages=sps_publication_feed_pages($cfg);
    if (!$pages) return null;
    $first=reset($pages);
    $home=sps_origin().sps_site_page_path($first->id);
    if ($cfg['custom'] && count($cfg['sections'])>1)
        $home=sps_origin().(isset(sps_sections()['publications'])?sps_site_page_path('publications'):'/');
    $rows=sps_publication_feed_records($cfg,$pages);
    $feedUrl=sps_origin().sps_publication_feed_path($key,$format);
    $labels=sps_publication_sections();
    if ($format==='json') {
        $items=[];
        foreach ($rows as $r) {
            $item=['id'=>$r['guid'],'url'=>$r['url'],'title'=>$r['title'],
                'content_text'=>sps_publication_feed_text($r,'json',$cfg['content'])];
            if ($r['summary']!=='') $item['summary']=$r['summary'];
            if ($r['date']) $item['date_published']=gmdate('c',$r['date']);
            if ($r['modified']) $item['date_modified']=gmdate('c',$r['modified']);
            if ($cfg['attachments'] && isset($r['attachment'])) $item['attachments']=[$r['attachment']];
            if ($cfg['custom']) $item['tags']=[$labels[$r['section']]];
            $items[]=$item;
        }
        return json_encode(['version'=>'https://jsonfeed.org/version/1.1','title'=>$cfg['title'],
            'home_page_url'=>$home,'feed_url'=>$feedUrl,'description'=>$cfg['description'],
            'language'=>'ru','items'=>$items],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    }
    $xml='<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>';
    $xml.='<title>'.sps_xml($cfg['title']).'</title><link>'.sps_xml($home).'</link><description>'.sps_xml($cfg['description']).'</description><language>ru</language>';
    $xml.='<atom:link href="'.sps_xml($feedUrl).'" rel="self" type="application/rss+xml"/>';
    foreach ($rows as $r) {
        $xml.='<item><title>'.sps_xml($r['title']).'</title><link>'.sps_xml($r['url']).'</link><guid isPermaLink="false">'.sps_xml($r['guid']).'</guid><description>'.sps_xml(sps_publication_feed_text($r,'rss',$cfg['content'])).'</description>';
        if ($r['date']) $xml.='<pubDate>'.gmdate(DATE_RSS,$r['date']).'</pubDate>';
        if ($cfg['custom']) $xml.='<category>'.sps_xml($labels[$r['section']]).'</category>';
        if ($cfg['attachments'] && isset($r['attachment'])) {
            $a=$r['attachment'];$xml.='<enclosure url="'.sps_xml($a['url']).'" length="'.$a['size_in_bytes'].'" type="'.sps_xml($a['mime_type']).'"/>';
        }
        $xml.='</item>';
    }
    return $xml.'</channel></rss>';
}
function sps_sitemap_rows() {
    global $Config;
    $map=sps_module_settings('mod.sitemap');$filtr_page=$map['filtr_page'] ?? '';
    $excluded=array_map('trim',explode(',',$filtr_page));
    foreach (sps_sections() as $id=>$page) {
        if (!$page->inSitemap || in_array($id,$excluded,true)) continue;
        yield ['url'=>sps_origin().'/'.($id===$Config->indexPage?'':rawurlencode($id)), 'modified'=>(int)$page->time,'title'=>sps_text($page->name),'child'=>false];
        if ($map['map_tabs']==='1' && in_array($page->template,['def/template','sps-expert','sps-expert.home','sps-expert.contacts'],true)) {
            require_once dirname(__DIR__).'/sps-expert/page-tabs.php';
            $record=sps_article_read(sps_data_root().'/pages/page_'.$id.'.dat');
            foreach (array_slice(sps_site_public_tabs($id,$record),1) as $tab)
                yield ['url'=>sps_origin().sps_site_page_path($id).'?tab='.rawurlencode($tab['id']),
                    'modified'=>(int)$page->time,'title'=>$tab['title'].' · '.sps_text($page->name),'child'=>true];
        }
        if ($page->module==='newstape' && $map['map_topics']==='1') {
            require_once dirname(__DIR__).'/news-digest/model.php';
            $state=sps_digest_read();$groups=sps_digest_catalogs($state);
            $base=sps_origin().'/'.rawurlencode($id).'/topics';
            if($groups) yield ['url'=>$base,'modified'=>0,'title'=>'Каталоги по темам','child'=>true];
            foreach($groups as $slug=>$items) yield ['url'=>$base.'/'.$slug,'modified'=>max(array_column($items,'edited')),'title'=>$state['topics'][$slug]['name'],'child'=>true];
        }
        $childKey=['newstape'=>'map_news','jobs'=>'map_jobs','scientific'=>'map_scientific','events'=>'map_events','experts'=>'map_experts'][$page->module] ?? null;
        if ($childKey!==null && $map[$childKey]!=='1') continue;
        $people=null;
        if ($page->module==='experts') {
            require_once dirname(__DIR__).'/experts/profile.php';
            $people=sps_site_rows('experts');
        }
        foreach (sps_records($page,false,null,$people) as $r) {
            yield ['url'=>$r['url'],'modified'=>$r['modified'],'title'=>$r['title'],'child'=>true];
            if ($page->module==='experts' && $map['map_expert_docs']==='1') {
                $cfg=sps_fields(sps_data_root().'/modules/experts/cfg-'.$r['id'].'.dat',['cfg_file'])['cfg_file'] ?? [];
                if (sps_expert_public_documents($people[$r['id']] ?? [],$cfg))
                    yield ['url'=>$r['url'].'/documents','modified'=>$r['modified'],'title'=>'Документы · '.$r['title'],'child'=>true];
            }
        }
    }
}
function sps_sitemap_xml() {
    $xml='<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach (sps_sitemap_rows() as $r) {
        $xml.='<url><loc>'.sps_xml($r['url']).'</loc>';
        if ($r['modified']>0) $xml.='<lastmod>'.gmdate('c',$r['modified']).'</lastmod>';
        $xml.='</url>';
    }
    return $xml.'</urlset>';
}
