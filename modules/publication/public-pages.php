<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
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
        if (sps_digest_catalogs($digest)) $topics='<p><a href="/'.rawurlencode($page->id).'/topics">Каталоги по темам</a></p>';
    }
    if ($moduleUri!=='/' && ($module!=='events' || !System::validPath($id) || $moduleUri!=='/'.$id)) sps_publication_missing();
    if ($id===null) return $topics.sps_publication_archive($page,$base,$key);
    if (!System::validPath($id) || isset($_GET['archive-page'])) sps_publication_missing();

    $dir=sps_data_root().'/modules/'.$module;
    $page->clear();
    $related='';$files=[];$video='';$source='';$teaser='';$jobTopic='';$jobIllustration=false;
    if ($module==='events') {
        if (!isset(sps_site_rows('events')[$id]) || !cms_record_is_file($dir.'/cfg_'.$id.'.dat') || !cms_record_is_file($dir.'/content_'.$id.'.dat')) sps_publication_missing();
        $event=sps_event_fields($dir.'/cfg_'.$id.'.dat');
        $page->name=$event['name_event'];
        $page->title=trim($event['title_event']) ?: $page->name;
        $page->description=$event['description_event'];
        $page->keywords=$event['keywords_event'];
        $date=$event['data_event'];
        $body=sps_competence_public_html(cms_record_contents($dir.'/content_'.$id.'.dat'));
        $photo=$event['link_img'];$files[]=$event['link_file'];$source=$event['link_source'];
    } else {
        $rows=sps_site_rows($module);
        $row=$rows[$id] ?? null;
        if (!$row || !cms_record_is_file($dir.'/txt-'.$id.'.dat')) sps_publication_missing();
        $article=sps_article_read($dir.'/txt-'.$id.'.dat');
        $page->name=$row[1];
        $page->title=$article['seo']['title']!==''?sps_site_h($article['seo']['title']):$page->name;
        $view=sps_article_public_view($article);
        $page->description=sps_site_h($article['seo']['description'] ?: $view['teaser']);
        $page->keywords=sps_site_h($article['seo']['phrase']);
        $body=$view['html'];
        $teaser=$view['teaser'];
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
    if (sps_site_theme_minimal()) {
        // Covers belong to presentation, not article content. Do not select or load them.
        $photo='';
    } elseif ($module==='jobs') {
        $picture=sps_job_picture($row);
        $photo=$picture['url'];$jobIllustration=$picture['illustration'];
        $jobTopic=sps_job_topic($row);
    } else {
        $photo=sps_pub_cover_url($module,$photo,sps_text($page->name));
        $jobIllustration=sps_pub_cover_theme($photo);
    }
    // The same link normalization applies to news, works, science and events.
    $body=sps_publication_local_media_html($body);
    $source=sps_site_file_url($source);
    require DR.'/templates/base-minimal/publication.php';
    return $html;
}

function sps_publication_archive($page,$base,$key) {
    $setting=['news'=>'amt_news','jobs'=>'amt_jobs','scientific'=>'amt_development','events'=>'amt_events'][$key];
    $size=max(1,min(100,(int)(sps_module_settings($page->module)[$setting] ?? 5)));
    $rows=sps_site_rows($page->module);$records=array_reverse(sps_pub_records($page,$rows),true);
    $topic='';
    if ($key==='jobs') {
        $topic=$_GET['topic'] ?? '';
        if ($topic!=='' && !sps_job_topic_valid($topic)) sps_publication_missing();
        if ($topic!=='') $records=array_filter($records,static fn($record)=>sps_job_topic($rows[$record['id']] ?? [])===$topic);
    }
    $total=max(1,(int)ceil(count($records)/$size));
    $number=filter_var($_GET['archive-page'] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>$total]]);
    if ($number===false) sps_publication_missing();
    $html=sps_pub_archive_cards($page,array_slice($records,($number-1)*$size,$size),$rows);
    if ($total>1) {
        $html.='<nav class="sps-pager" aria-label="Страницы архива">'
            .sps_pub_nav_button('prev',$number>1?sps_job_archive_url($base,$topic,$number-1):null,'Предыдущая страница')
            .'<span>Страница '.$number.' из '.$total.'</span>'
            .sps_pub_nav_button('next',$number<$total?sps_job_archive_url($base,$topic,$number+1):null,'Следующая страница').'</nav>';
    }
    return $html;
}
