<?php
// Shared presentation for the four publication collections. Legacy adapters own
// record formats and public URLs; the view does not write or migrate their data.
function sps_pub_cover_options(): array {
    return sps_job_topics();
}
function sps_pub_cover_theme(string $url): bool {
    return in_array($url,array_column(sps_pub_cover_options(),'image'),true);
}
function sps_pub_cover_url(string $module,string $photo,string $title,array $row=[]): string {
    if ($module==='jobs') return sps_job_picture($row)['url'];
    $photo=trim(html_entity_decode($photo,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if (sps_pub_cover_theme($photo)) return $photo;
    $url=sps_site_file_url($photo);
    if ($url!=='' && in_array(strtolower(pathinfo(parse_url($url,PHP_URL_PATH) ?? '',PATHINFO_EXTENSION)),['jpg','jpeg','png','webp','gif'],true)) return $url;
    $topic=sps_job_topic(['',$title]);
    if ($topic==='other') $topic=$module==='scientific'?'inspections':($module==='events'?'industry':'other');
    return sps_pub_cover_options()[$topic]['image'];
}
function sps_pub_records($page): array {
    $records=[];
    foreach (sps_records($page) as $record) $records[$record['id']]=$record;
    return $records;
}
function sps_pub_card($page,array $record,array $row): array {
    $module=$page->module;$id=$record['id'];$dir=sps_module_data($module);
    if ($module==='events') {
        $fields=sps_event_fields($dir.'/cfg_'.$id.'.dat');
        $date=sps_text($fields['data_event'] ?? '');
        $body=sps_article_plain(file_get_contents($dir.'/content_'.$id.'.dat'));
        $photo=$fields['link_img'] ?? '';
    } else {
        $date=$module==='jobs'?'':sps_text($row[2] ?? '');
        $body=sps_article_teaser(sps_article_read($dir.'/txt-'.$id.'.dat'));
        $photo=$row[$module==='jobs'?3:5] ?? '';
    }
    $body=trim(preg_replace('/\s+/u',' ',$body) ?? '');
    if (preg_match('/^(.{1,280})\s+.+$/us',$body,$m)) $body=$m[1].'…';
    elseif (preg_match('/^(.{280}).+$/us',$body,$m)) $body=$m[1].'…';
    return ['id'=>$id,'url'=>substr($record['url'],strlen(sps_origin())),'title'=>$record['title'],
        'date'=>$date,'summary'=>$body,'photo'=>sps_pub_cover_url($module,$photo,$record['title'],$row)];
}
function sps_pub_preview_records($page,string $key,array $records): array {
    $now=new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow'));
    $records=array_reverse($records,true);
    $chosen=sps_site_chosen_record($page,$key,$now);
    if ($key==='events') {
        $ranks=[];$dir=sps_module_data('events');
        foreach ($records as $id=>$record) {
            $fields=sps_event_fields($dir.'/cfg_'.$id.'.dat');
            $raw=trim($fields['data_event'] ?? '');
            $date=DateTimeImmutable::createFromFormat('!d.m.Y',$raw,$now->getTimezone());
            $stamp=$date && $date->format('d.m.Y')===$raw?$date->getTimestamp():0;
            $ranks[$id]=$stamp>=$now->getTimestamp()?[0,$stamp]:[1,-$stamp];
        }
        uksort($records,static fn($a,$b)=>$ranks[$a]<=>$ranks[$b]);
    }
    if ($chosen && isset($records[$chosen['id']])) $records=[$chosen['id']=>$records[$chosen['id']]]+$records;
    return array_values($records);
}
function sps_pub_preview_url(string $key,int $position): string {
    global $Page,$Config;
    $base=isset($Page->id)?sps_site_page_path($Page->id):'/publications';
    $params=[];
    if (isset($_GET['tab']) && is_string($_GET['tab']) && preg_match('/^[a-z0-9-]+$/D',$_GET['tab'])) $params['tab']=$_GET['tab'];
    elseif ($base==='/publications') $params['tab']=$key;
    foreach (sps_feed_modules() as $kind=>$module) {
        $value=filter_var($_GET['item-'.$kind] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($value!==false && $value>1) $params['item-'.$kind]=$value;
    }
    if ($position>1) $params['item-'.$key]=$position;else unset($params['item-'.$key]);
    return $base.($params?'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986):'');
}
function sps_pub_nav_button(string $rel,?string $url,string $label): string {
    $arrow=$rel==='prev'?'←':'→';$label=sps_site_h($label);
    return $url!==null?'<a class="sps-pub-nav-button" rel="'.$rel.'" href="'.sps_site_h($url).'" aria-label="'.$label.'" title="'.$label.'">'.$arrow.'</a>':
        '<span class="sps-pub-nav-button" aria-disabled="true" aria-label="'.$label.'">'.$arrow.'</span>';
}
function sps_pub_preview($page,string $key): string {
    $rows=sps_site_rows($page->module);$records=sps_pub_preview_records($page,$key,sps_pub_records($page));$total=count($records);
    $pos=filter_var($_GET['item-'.$key] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>max(1,$total)]]);
    if ($pos===false) {http_response_code(404);return '<p>Материал не найден.</p>';}
    [$one,$all]=sps_site_pub_choices()[$key];$html='<article class="sps-feature sps-pub-feature">';
    if ($total) {
        $record=$records[$pos-1];$card=sps_pub_card($page,$record,$rows[$record['id']] ?? [$record['id']]);
        $href=sps_site_h($card['url']);
        $html.='<div>'.($card['date']!==''?'<p class="sps-date">'.sps_site_h($card['date']).'</p>':'')
            .'<h2><a href="'.$href.'">'.sps_site_h($card['title']).'</a></h2>'
            .($card['summary']!==''?'<p>'.sps_site_h($card['summary']).'</p>':'')
            .'<a class="sps-action" href="'.$href.'">Открыть '.$one.'</a></div>'
            .'<img class="sps-pub-cover" src="'.sps_site_h($card['photo']).'" alt="" decoding="async">';
    } else $html.='<p>Материалы пока не опубликованы.</p>';
    $html.='</article><div class="sps-pub-controls"><div class="sps-pub-all"><a href="'.sps_site_h(sps_site_page_path($page->id)).'">'.$all.'</a>';
    global $Snippet;
    if ($key==='jobs' && ($reference=sps_site_file_url($Snippet->referencing ?? ''))) $html.='<a href="'.sps_site_h($reference).'">Референс-лист</a>';
    $html.='</div><nav class="sps-pub-step" aria-label="Просмотр публикаций">'
        .sps_pub_nav_button('prev',$pos>1?sps_pub_preview_url($key,$pos-1):null,'Предыдущая публикация')
        .'<span>'.($total?$pos.' / '.$total:'0 / 0').'</span>'
        .sps_pub_nav_button('next',$pos<$total?sps_pub_preview_url($key,$pos+1):null,'Следующая публикация')
        .'</nav><div class="sps-pub-feeds"><a href="/'.$key.'-rss.xml">RSS</a><a href="/'.$key.'-feed.json">JSON</a></div></div>';
    return $html;
}
function sps_pub_archive_cards($page,array $records,array $rows): string {
    $html='';
    foreach ($records as $record) {
        $card=sps_pub_card($page,$record,$rows[$record['id']] ?? [$record['id']]);
        $html.='<li><a class="sps-job-card sps-pub-card" href="'.sps_site_h($card['url']).'">'
            .'<span class="sps-job-thumb"><img loading="lazy" decoding="async" src="'.sps_site_h($card['photo']).'" alt=""></span>'
            .'<span class="sps-job-card-copy"><strong>'.sps_site_h($card['title']).'</strong>'
            .($card['date']!==''?'<span class="sps-date">'.sps_site_h($card['date']).'</span>':'')
            .($card['summary']!==''?'<span class="sps-job-summary">'.sps_site_h($card['summary']).'</span>':'')
            .'<span class="sps-job-more">Подробнее →</span></span></a></li>';
    }
    return $html!==''?'<ul class="sps-archive sps-job-cards sps-pub-cards">'.$html.'</ul>':'<p>Материалы пока не опубликованы.</p>';
}
