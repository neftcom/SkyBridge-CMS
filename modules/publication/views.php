<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
// Shared presentation for the four publication collections. Legacy adapters own
// record formats and public URLs; the view does not write or migrate their data.
require_once __DIR__.'/covers.php';
require_once dirname(__DIR__,2).'/system/core/page-tabs.php';
function sps_site_pub_choices() {
    return ['news'=>['новость','Все новости'],'jobs'=>['работу','Все работы'],
        'scientific'=>['материал','Все научные материалы'],'events'=>['анонс','Все анонсы']];
}
function sps_site_chosen_record($page,$tab,$today,?iterable $records=null) {
    $pin=sps_publication_showcase($tab)['pin'] ?? '';
    $chosen=null;$best=null;
    foreach ($records ?? sps_records($page) as $item) {
        if ($item['id']===$pin) return $item;
        $rank=$item['date'] ?: $item['modified'];
        if ($tab==='events') {
            $date=sps_pub_event_date($item,$today->getTimezone());
            if (!$date || $date<$today) continue;
            $rank=-$date->getTimestamp();$item['event_date']=$date->format('d.m.Y');
        }
        if ($best===null || $rank>=$best) {$best=$rank;$chosen=$item;}
    }
    return $chosen;
}
require_once dirname(__DIR__,2).'/system/site-templates.php';
require_once dirname(__DIR__,2).'/system/storage/image-variants.php';
function sps_pub_records($page,?array $rows=null): array {
    $records=[];
    foreach (sps_records($page,false,null,$rows) as $record) $records[$record['id']]=$record;
    return $records;
}
function sps_pub_card($page,array $record,array $row): array {
    $module=$page->module;$id=$record['id'];$dir=sps_module_data($module);
    if ($module==='events') {
        $fields=$record['event'];
        $date=sps_text($fields['data_event'] ?? '');
        $body=sps_article_plain(cms_record_contents($dir.'/content_'.$id.'.dat'));
    } else {
        $date=$module==='jobs'?'':sps_text($row[2] ?? '');
        $body=sps_article_public_view(sps_article_read($dir.'/txt-'.$id.'.dat'))['teaser'];
    }
    $body=trim(preg_replace('/\s+/u',' ',$body) ?? '');
    if (preg_match('/^(.{280}).+$/us',$body,$m)) {
        $cut=$m[1];
        if (preg_match('/^(.{1,280})\s+.+$/us',$body,$words)) $cut=$words[1];
        $body=$cut.'…';
    }
    return ['id'=>$id,'url'=>substr($record['url'],strlen(sps_origin())),'title'=>$record['title'],
        'date'=>$date,'summary'=>$body,'photo'=>''];
}
function sps_pub_preview_records($page,string $key,array $records): array {
    $now=new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow'));
    // Choose in original index order (ties retain the previous policy).
    $cfg=sps_publication_showcase($key);
    $chosen=$cfg['order']==='auto'?sps_site_chosen_record($page,$key,$now,$records):null;
    $pin=$cfg['pin'] ?? '';
    if ($pin!=='' && isset($records[$pin])) $chosen=$records[$pin];
    $records=array_reverse($records,true);
    if ($cfg['order']!=='auto') $records=sps_publication_record_sort($records,$cfg['order']);
    elseif ($key==='events') {
        $ranks=[];
        foreach ($records as $id=>$record) {
            $stamp=sps_pub_event_date($record,$now->getTimezone())?->getTimestamp() ?? 0;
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
    $rows=sps_site_rows($page->module);$records=sps_pub_preview_records($page,$key,sps_pub_records($page,$rows));$total=count($records);
    $cfg=sps_publication_showcase($key);
    $cfg['show_image']=false;
    if ($cfg['mode']==='cards') {
        [$one,$all]=sps_site_pub_choices()[$key];
        return sps_pub_archive_cards($page,array_slice($records,0,$cfg['count']),$rows,$cfg)
            .'<div class="sps-pub-controls"><div class="sps-pub-all"><a href="'.sps_site_h(sps_site_page_path($page->id)).'">'.$all.'</a>'
            .'</div>'
            .'<div class="sps-pub-feeds">'.sps_publication_feed_links($key).'</div></div>';
    }
    $pos=filter_var($_GET['item-'.$key] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>max(1,$total)]]);
    if ($pos===false) {http_response_code(404);return '<p>Материал не найден.</p>';}
    [$one,$all]=sps_site_pub_choices()[$key];$html='<article class="sps-feature sps-pub-feature'.($cfg['show_image']?'':' sps-pub-text-only').'">';
    if ($total) {
        $record=$records[$pos-1];$card=sps_pub_card($page,$record,$rows[$record['id']] ?? [$record['id']]);
        $href=sps_site_h($card['url']);
        $html.='<div>'.($cfg['show_date'] && $card['date']!==''?'<p class="sps-date">'.sps_site_h($card['date']).'</p>':'')
            .'<h2><a href="'.$href.'">'.sps_site_h($card['title']).'</a></h2>'
            .($cfg['show_summary'] && $card['summary']!==''?'<p>'.sps_site_h($card['summary']).'</p>':'')
            .'<a class="sps-action" href="'.$href.'">Открыть '.$one.'</a></div>'
             .($cfg['show_image']?'<img class="sps-pub-cover" src="'.sps_site_h(sps_image_variant_url($card['photo'],'card')).'" alt="" decoding="async">':'');
    } else $html.='<p>Материалы пока не опубликованы.</p>';
    $html.='</article><div class="sps-pub-controls"><div class="sps-pub-all"><a href="'.sps_site_h(sps_site_page_path($page->id)).'">'.$all.'</a>';
    $html.='</div><nav class="sps-pub-step" aria-label="Просмотр публикаций">'
        .sps_pub_nav_button('prev',$pos>1?sps_pub_preview_url($key,$pos-1):null,'Предыдущая публикация')
        .'<span>'.($total?$pos.' / '.$total:'0 / 0').'</span>'
        .sps_pub_nav_button('next',$pos<$total?sps_pub_preview_url($key,$pos+1):null,'Следующая публикация')
        .'</nav><div class="sps-pub-feeds">'.sps_publication_feed_links($key).'</div></div>';
    return $html;
}
function sps_pub_archive_cards($page,array $records,array $rows,?array $display=null): string {
    $display ??= ['show_image'=>true,'show_date'=>true,'show_summary'=>true];
    $display['show_image']=false;
    $html='';
    foreach ($records as $record) {
        $card=sps_pub_card($page,$record,$rows[$record['id']] ?? [$record['id']]);
        $html.='<li><a class="sps-job-card sps-pub-card'.($display['show_image']?'':' sps-pub-text-only').'" href="'.sps_site_h($card['url']).'">'
             .($display['show_image']?'<span class="sps-job-thumb"><img loading="lazy" decoding="async" src="'.sps_site_h(sps_image_variant_url($card['photo'],'thumb')).'" alt=""></span>':'')
            .'<span class="sps-job-card-copy"><strong>'.sps_site_h($card['title']).'</strong>'
            .($display['show_date'] && $card['date']!==''?'<span class="sps-date">'.sps_site_h($card['date']).'</span>':'')
            .($display['show_summary'] && $card['summary']!==''?'<span class="sps-job-summary">'.sps_site_h($card['summary']).'</span>':'')
            .'<span class="sps-job-more">Подробнее →</span></span></a></li>';
    }
    return $html!==''?'<ul class="sps-archive sps-job-cards sps-pub-cards">'.$html.'</ul>':'<p>Материалы пока не опубликованы.</p>';
}
