<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once dirname(__DIR__).'/sps-expert/sections.php';

function sps_publication_missing() {
    http_response_code(404);
    require DR.'/templates/404.html';
    exit;
}

function sps_publication_page($page,$uri,$moduleUri) {
    $module=$page->module;
    $key=array_search($module,sps_feed_modules(),true);
    $base=sps_site_page_path($page->id);
    $query='id-'.$key;
    $id=$module==='events'?($uri[2] ?? null):($_GET[$query] ?? null);
    $topics='';
    if ($module==='newstape' && ($id===null || isset($uri[2]))) {
        require_once dirname(__DIR__).'/news-digest/model.php';
        $digest=sps_digest_read();
        if (($uri[2] ?? '')==='topics' && !isset($uri[4])) {
            $topic=$uri[3] ?? null;
            $html=sps_digest_catalog_html($page->id,$topic,$digest);
            if ($html===null) sps_publication_missing();
            $page->clear();
            $page->title=$page->name=$topic===null?'Каталоги по темам':sps_site_h($digest['topics'][$topic]['name']);
            return '<section class="sps-prose">'.$html.'</section>';
        }
        if (sps_digest_catalogs($digest)) $topics='<p><a href="'.$base.'/topics">Каталоги по темам</a></p>';
    }
    if ($moduleUri!=='/' && ($module!=='events' || !System::validPath($id) || $moduleUri!=='/'.$id)) sps_publication_missing();
    if ($id===null) return $topics.sps_publication_archive($page,$base,$key);
    if (!System::validPath($id) || isset($_GET['archive-page'])) sps_publication_missing();

    $dir=sps_data_root().'/modules/'.$module;
    $page->clear();
    $related='';$files=[];$video='';$source='';$teaser='';$jobTopic='';$jobIllustration=false;
    if ($module==='events') {
        if (!isset(sps_site_rows('events')[$id]) || !is_file($dir.'/cfg_'.$id.'.dat') || !is_file($dir.'/content_'.$id.'.dat')) sps_publication_missing();
        $event=sps_event_fields($dir.'/cfg_'.$id.'.dat');
        $page->name=$event['name_event'];
        $page->title=trim($event['title_event']) ?: $page->name;
        $page->description=$event['description_event'];
        $page->keywords=$event['keywords_event'];
        $date=$event['data_event'];
        $body=file_get_contents($dir.'/content_'.$id.'.dat');
        $photo=$event['link_img'];$files[]=$event['link_file'];$source=$event['link_source'];
    } else {
        $rows=sps_site_rows($module);
        $row=$rows[$id] ?? null;
        if (!$row || !is_file($dir.'/txt-'.$id.'.dat')) sps_publication_missing();
        $article=sps_article_read($dir.'/txt-'.$id.'.dat');
        $page->name=$row[1];
        $page->title=$article['seo']['title']!==''?sps_site_h($article['seo']['title']):$page->name;
        $page->description=sps_site_h($article['seo']['description'] ?: sps_article_teaser($article));
        $page->keywords=sps_site_h($article['seo']['phrase']);
        $body=sps_article_html($article);
        $teaser=sps_article_teaser($article);
        $date=$module==='jobs'?'':($row[2] ?? '');
        $photo=$row[$module==='jobs'?3:5] ?? '';
        $video=sps_article_video_field($row[$module==='jobs'?2:4] ?? '') ?? '';
        if ($module!=='jobs') $files[]=$row[3] ?? '';
        if ($module==='newstape') {
            require_once dirname(__DIR__).'/newstape/attachments.php';
            require_once dirname(__DIR__).'/newstape/related.php';
            $files=array_merge($files,sps_news_attachments_from_row($row));
            $source=$row[6] ?? '';
            $index=sps_news_index(array_map(static fn($fields)=>implode('^',$fields),$rows));
            $related=sps_news_related_html($row,$index,$page->id);
            if ($related==='') {
                $items='';
                foreach (array_slice(array_reverse(array_diff_key($rows,[$id=>true]),true),0,2) as $item)
                    $items.='<li><a href="'.$base.'?id-news='.rawurlencode($item[0]).'">'.sps_site_h(sps_text($item[1])).'</a></li>';
                if ($items!=='') $related='<aside class="news-related"><h2>Другие новости</h2><ul>'.$items.'</ul></aside>';
            }
        }
    }
    if ($module==='jobs') {
        $picture=sps_job_picture($row);
        $photo=$picture['url'];$jobIllustration=$picture['illustration'];
        $jobTopic=sps_job_topic($row);
    } else $photo=sps_site_file_url($photo);
    $source=sps_site_file_url($source);
    $page->endhtml.='<script defer src="/templates/sps-expert/reading.js"></script>';
    require DR.'/templates/sps-expert/publication.php';
    return $html;
}

function sps_publication_archive($page,$base,$key) {
    $setting=['news'=>'amt_news','jobs'=>'amt_jobs','scientific'=>'amt_development','events'=>'amt_events'][$key];
    $size=max(1,(int)(sps_module_settings($page->module)[$setting] ?? 3));
    $dir=sps_module_data($page->module);
    $rows=array_filter(array_reverse(sps_site_rows($page->module),true),static function($row) use($dir,$key) {
        $id=$row[0] ?? '';
        return System::validPath($id) && ($key==='events'?
            is_file($dir.'/cfg_'.$id.'.dat') && is_file($dir.'/content_'.$id.'.dat'):
            is_file($dir.'/txt-'.$id.'.dat'));
    });
    $topic='';
    if ($key==='jobs') {
        $topic=$_GET['topic'] ?? '';
        if ($topic!=='' && !sps_job_topic_valid($topic)) sps_publication_missing();
        if ($topic!=='') $rows=array_filter($rows,static fn($row)=>sps_job_topic($row)===$topic);
    }
    $total=max(1,(int)ceil(count($rows)/$size));
    $number=filter_var($_GET['archive-page'] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>$total]]);
    if ($number===false) sps_publication_missing();
    $items='';
    $slice=array_slice($rows,($number-1)*$size,$size);
    if ($key==='jobs') {
        $html=sps_job_filters($base,$topic).sps_job_cards($slice,$base);
    } else {
    foreach ($slice as $row) {
        $id=$row[0];
        if ($key==='events') {
            $event=sps_event_fields(sps_data_root().'/modules/events/cfg_'.$id.'.dat');
            $title=$event['name_event'];$date=$event['data_event'];$href=$base.'/'.rawurlencode($id);
        } else {
            $title=$row[1];$date=$key==='jobs'?'':($row[2] ?? '');
            $href=$base.'?id-'.$key.'='.rawurlencode($id);
        }
        $items.='<li><a href="'.sps_site_h($href).'">'.sps_site_h(sps_text($title)).'</a>'
            .($date!==''?'<span class="sps-date">'.sps_site_h($date).'</span>':'').'</li>';
    }
    if ($items==='') return '<p>Материалы пока не опубликованы.</p>';
    $html='<ul class="sps-archive">'.$items.'</ul>';
    }
    if ($total>1) {
        $html.='<nav class="sps-pager" aria-label="Страницы архива">';
        if ($number>1) $html.='<a rel="prev" href="'.sps_site_h(sps_job_archive_url($base,$topic,$number-1)).'">← Назад</a>';
        $html.='<span>Страница '.$number.' из '.$total.'</span>';
        if ($number<$total) $html.='<a rel="next" href="'.sps_site_h(sps_job_archive_url($base,$topic,$number+1)).'">Далее →</a>';
        $html.='</nav>';
    }
    return $html;
}
