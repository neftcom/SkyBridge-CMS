<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
// Shared presentation for the four publication collections. Legacy adapters own
// record formats and public URLs; the view does not write or migrate their data.
require_once __DIR__.'/covers.php';
require_once dirname(__DIR__,2).'/system/core/page-tabs.php';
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
function sps_pub_nav_button(string $rel,?string $url,string $label): string {
    $arrow=$rel==='prev'?'←':'→';$label=sps_site_h($label);
    return $url!==null?'<a class="sps-pub-nav-button" rel="'.$rel.'" href="'.sps_site_h($url).'" aria-label="'.$label.'" title="'.$label.'">'.$arrow.'</a>':
        '<span class="sps-pub-nav-button" aria-disabled="true" aria-label="'.$label.'">'.$arrow.'</span>';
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
