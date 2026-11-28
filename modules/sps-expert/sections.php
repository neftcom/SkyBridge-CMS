<?php
require_once __DIR__.'/page-tabs.php';
require_once dirname(__DIR__,2).'/system/public-media.php';
require_once dirname(__DIR__).'/publication/catalog.php';
require_once dirname(__DIR__).'/jobs/topics.php';
require_once dirname(__DIR__).'/gratitude/review-selection.php';
require_once dirname(__DIR__).'/publication/views.php';
require_once dirname(__DIR__,2).'/system/storage-atomic.php';
require_once dirname(__DIR__,2).'/system/competencies.php';

function sps_site_picks() {
    $file=sps_data_root().'/modules/sps-expert/showcase.dat';
    if (is_link(dirname($file)) || is_link($file)) throw new RuntimeException('Недоступен каталог подборок.');
    if (!is_file($file)) return [];
    return json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
}
function sps_site_write_picks($values,$revision=null) {
    $dir=sps_module_data('sps-expert');
    if (is_link($dir) || is_link($dir.'/write.lock')) throw new RuntimeException('Недоступен каталог подборок.');
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Каталог недоступен.');
    require_once dirname(__DIR__).'/site-editor/history.php';
    $lock=sps_history_lock($dir);
    try {
        $state=sps_site_picks();
        if ($revision!==null && !hash_equals(hash('sha256',json_encode($state)),(string)$revision))
            throw new RuntimeException('Подборка уже изменена. Откройте страницу заново.');
        foreach ($values as $key=>$value) {
            if ($key==='requisites_file') {
                if ($value!=='') {
                    $value=sps_public_media_file($value,['pdf','png','jpg','jpeg','webp'],true);
                    if ($value==='') throw new RuntimeException('Выберите существующую справку в файлах сайта.');
                }
                $state[$key]=$value;continue;
            }
            if (isset(['inn'=>1,'kpp'=>1,'ogrn'=>1][$key])) {
                $length=['inn'=>10,'kpp'=>9,'ogrn'=>13][$key];
                if (!is_string($value) || ($value!=='' && (strlen($value)!==$length || !ctype_digit($value))))
                    throw new RuntimeException('Проверьте реквизиты организации.');
                $state[$key]=$value;continue;
            }
            if (!in_array($key,['jobs','scientific'],true) || !is_string($value)
                || ($value!=='' && !isset(sps_site_rows($key)[$value]))) throw new RuntimeException('Материал больше недоступен.');
            $state[$key]=$value;
        }
        // The old review pin is obsolete; retain other showcase and contact values.
        unset($state['gratitude']);
        sps_storage_atomic($dir.'/showcase.dat',json_encode($state,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    } finally {fclose($lock);}
}
require_once dirname(__DIR__,2).'/system/publication-links.php';
function sps_site_file_url($value) {
    $value=trim(html_entity_decode((string)$value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if (str_starts_with($value,'files/')) $value='/'.$value;
    if ($value==='' || preg_match('~[\x00-\x1f"<>\\\\]~',$value)) return '';
    $parts=parse_url($value);
    if (is_array($parts) && sps_publication_legacy_media_host($parts)) $value=$parts['path'];
    if (str_starts_with($value,'/files/')) {
        require_once DR.'/system/storage/media-access.php';
        $relative=sps_media_ref_path($value);
        if ($relative==='') return '';
        require_once DR.'/system/storage/media-aliases.php';
        try {$relative=sps_media_alias_target(DR,$relative);$file=sps_data_path('media/'.$relative);if (!is_file($file) || realpath($file)!==$file) return '';}
        catch (Throwable $error) {return '';}
        return '/files/'.implode('/',array_map('rawurlencode',explode('/',$relative)));
    }
    return sps_publication_external_url($value);
}
function sps_site_doc_groups() {
    return ['company'=>'Общий каталог','council'=>'Компания · Документы НТС','laboratory'=>'Лаборатория · Документы','expertise'=>'Негосэкспертиза · Документы'];
}
// Shared visibility for the public document blocks and the search adapter.
function sps_site_doc_group_public(string $group): bool {
    return Module::isIntegrationPage('documents') && sps_document_group_public($group,'sps_site_page_public');
}
function sps_site_doc_group($row) {return sps_document_group($row);}
function sps_site_document_row(string $name,string $url,string $body='',string $description='collapsed'): string {
    $title=sps_site_h(sps_text($name));
    $body=$description==='title'?'':sps_publication_local_media_html(sps_document_description_html($body,$name));
    // Render the static marker in HTML. It must not depend on a cached
    // stylesheet or masquerade as a disclosure when there is no description.
    $info=$body!==''
        ?'<details'.($description==='expanded'?' open':'').'><summary>'.$title.'</summary><div class="sps-prose">'.$body.'</div></details>'
        :'<div class="sps-document-static-title" style="position:relative;display:block;box-sizing:border-box;color:var(--sps-navy,#182263);font-family:var(--sps-font,inherit);font-size:inherit;line-height:1.35;font-weight:700;padding-block:.55rem;padding-inline-start:1.35em;padding-inline-end:.3rem;overflow-wrap:anywhere">'
        .'<svg aria-hidden="true" focusable="false" viewBox="0 0 50 66" style="position:absolute;inset-inline-start:.13em;top:1.225em;width:.5em;height:.66em;display:block;transform:translateY(-50%)"><path d="M0 0 50 33 0 66Z" fill="currentColor"/></svg>'
        .'<strong style="font:inherit;color:inherit">'.$title.'</strong></div>';
    $format=strtoupper(pathinfo(parse_url($url,PHP_URL_PATH) ?? '',PATHINFO_EXTENSION));
    return '<li>'.$info.($url?'<a class="sps-doc-open" aria-label="Открыть документ — '.$title.'" href="'.sps_site_h($url).'">'.sps_site_h($format ?: 'Открыть').' ↗</a>':'').'</li>';
}
function sps_site_documents($group,array $sectionLinks=[],array $resources=[]) {
    $cfg=sps_module_settings('documents');
    $order=$cfg['doc_'.$group.'_order'] ?? 'catalog';
    $description=$cfg['doc_'.$group.'_description'] ?? 'collapsed';
    $items='';
    foreach ($resources as $resource) {
        $url=sps_site_file_url($resource['url'] ?? '');
        if ($url!=='') $items.=sps_site_document_row($resource['label'],$url);
    }
    foreach (sps_module_display_rows(sps_site_rows('documents'),$order) as $row) {
        if (!sps_content_row_public('documents',$row) || $group!==sps_site_doc_group($row)) continue;
        $file=sps_data_root().'/modules/documents/txt-'.$row[0].'.dat';
        $body=$description!=='title' && is_file($file)?trim(file_get_contents($file)):'';
        $url=sps_site_file_url($row[2] ?? '');
        $items.=sps_site_document_row($row[1],$url,$body,$description);
    }
    foreach ($sectionLinks as $link) {
        $items.='<li class="sps-doc-section-link"><a href="'.sps_site_h($link['url']).'">'.sps_site_h($link['label']).'</a></li>';
    }
    return $items?'<ul class="sps-documents">'.$items.'</ul>':'<p>Документы пока не опубликованы.</p>';
}
function sps_site_review_heading(): string {
    return sps_text(sps_module_settings('gratitude')['name_section']) ?: 'Отзывы заказчиков';
}
function sps_site_reviews($featured=false) {
    $cfg=sps_module_settings('gratitude');
    $rows=sps_site_rows('gratitude');
    if (!$rows || ($featured && ($cfg['show_section']!=='1' || (int)$cfg['amt_reviews']===0))) return '';
    if (!$featured) $rows=sps_module_display_rows($rows,$cfg['review_archive_order']);
    $cards=sps_review_cards($rows,'sps_site_file_url','sps_text');
    if ($featured) $cards=sps_review_home_cards($cards,(int)$cfg['amt_reviews'],$cfg['review_home_order']);
    $html='';
    foreach ($cards as $card) {
        $url=$card['document'];$image=$card['image'];
        $name=sps_site_h($card['name']);
        $scan=$image?'<img src="'.sps_site_h(sps_image_variant_url($image,'large')).'" alt="" loading="lazy" decoding="async">':'';
        if ($scan!=='' && $url!=='') $scan='<a class="sps-review-scan" aria-label="Открыть письмо — '.$name.'" href="'.sps_site_h($url).'">'.$scan.'</a>';
        $html.='<article class="sps-review">'.$scan
            .'<div class="sps-review-copy"><h3>'.$name.'</h3>'
            .($url?'<a href="'.sps_site_h($url).'">Открыть письмо (PDF)</a>':'').'</div></article>';
    }
    return $html;
}
function sps_site_page_public($id) {
    return sps_site_page_available(Page::find($id));
}
function sps_site_people($pageId=null,$rows=null,$preview=false) {
    require_once dirname(__DIR__).'/experts/profile.php';
    $cfgDisplay=sps_module_settings('experts');
    $pageId ??= $cfgDisplay['id_page'];
    $page=Page::find($pageId);
    if (!sps_site_page_available($page) || $page->module!=='experts') return '';
    $html='<ul class="sps-people">';
    foreach ($rows ?? sps_module_display_rows(sps_site_rows('experts'),$cfgDisplay['people_order']) as $row) {
        $profile='/'.rawurlencode($pageId).'/'.rawurlencode($row[0]);
        $name=sps_text($row[1]);
        $cfg=sps_fields(sps_data_root().'/modules/experts/cfg-'.$row[0].'.dat',['cfg_file'])['cfg_file'] ?? [];
        $photo=sps_expert_photo($row[3] ?? '',$name,'sps-list-portrait');
        $html.='<li>'.($photo?'<a class="sps-person-photo" href="'.$profile.'">'.$photo.'</a>':'').'<div><a class="sps-person-name" href="'.$profile.'"><strong>'.sps_site_h($name).'</strong></a>'
            .'<span>'.sps_site_h(sps_text($row[2])).'</span>';
        if (sps_expert_public_documents($row,$cfg)) $html.='<a class="sps-person-docs" href="'.$profile.'/documents">Документы</a>';
        if ($preview && $cfgDisplay['people_bio']==='1' && ($row[5] ?? '')==='1') {
            $bio=file_get_contents(sps_data_root().'/modules/experts/prev-'.$row[0].'.dat');
            if (is_string($bio) && trim($bio)!=='') $html.='<details><summary>Краткая справка</summary>'.sps_publication_local_media_html(sps_competence_public_html($bio)).'</details>';
        }
        $html.='</div></li>';
    }
    return $html.'</ul>';
}
function sps_site_pub_choices() {
    return ['news'=>['новость','Все новости'],'jobs'=>['работу','Все работы'],
        'scientific'=>['материал','Все научные материалы'],'events'=>['анонс','Все анонсы']];
}
function sps_site_chosen_record($page,$tab,$today,?iterable $records=null) {
    $pin=sps_publication_showcase($tab)['pin'] ?? (in_array($tab,['jobs','scientific'],true)?(sps_site_picks()[$tab] ?? ''):'');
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
function sps_site_publication($tab) {
    $module=sps_feed_modules()[$tab] ?? null;
    if (!$module || !sps_publication_showcase_enabled($tab)) return '';
    if (!($page=sps_feed_section($module))) return '<p>Раздел пока недоступен.</p>';
    return sps_pub_preview($page,$tab);
}
function sps_site_resource_link($key,$label) {
    global $Snippet;
    $url=sps_site_file_url($Snippet->{$key} ?? '');
    return $url?'<p><a class="sps-action" href="'.sps_site_h($url).'">'.sps_site_h($label).'</a></p>':'';
}
// Stable compatibility entry point for the shared block and search. This
// guard also permits the immediately preceding page-tabs.php during deployment.
if (!function_exists('sps_site_services_detail')) {
    function sps_site_services_detail(): string {
        if (function_exists('sps_site_service_catalog_html')) return sps_site_service_catalog_html();
        // Older page-tabs.php is still present; use its supported content filter.
        try {
            $page=Page::find('services');
            if (!sps_site_page_available($page) || $page->module!=='no/module') return '';
            $record=sps_article_read(sps_data_path('pages/page_services.dat'));
            if (($record['page_view'] ?? 'simple')!=='simple') return '';
            return sps_competence_public_html(sps_article_html($record),true);
        } catch (Throwable $error) {
            error_log('SPS: service catalog unavailable: '.get_class($error));
            return '';
        }
    }
}
function sps_site_render_blocks(array $blocks,string $source='',bool $legacyCompetences=false,?string $competenceHtml=null): string {
    $html='';
    foreach (sps_page_blocks_validate($blocks) as $block) {
        if ($block==='competencies') {$html.=$competenceHtml ?? sps_competence_missing_html($source,sps_competence_catalog(),$legacyCompetences);continue;}
        if ($block==='services-detail') {
            $detail=sps_site_services_detail();
            if (trim($detail)!=='') $html.='<section class="sps-prose sps-services-detail" aria-labelledby="sps-services-detail-title"><h2 id="sps-services-detail-title">Компетенции и услуги</h2>'.sps_publication_local_media_html($detail).'</section>';
            continue;
        }
        if (str_starts_with($block,'pub-')) {
            $html.=sps_site_publication(substr($block,4));continue;
        }
        if (str_starts_with($block,'docs-')) {
            if (!Module::isIntegrationPage('documents')) continue;
            $group=substr($block,5);
            if ($group==='presentation') {
                if (!sps_site_doc_group_public('council')) continue;
                global $Snippet;
                $html.=sps_site_documents('council',[],[['url'=>$Snippet->presentation ?? '','label'=>'Презентация компании']]);
            } elseif (sps_site_doc_group_public($group)) $html.=sps_site_documents($group);
            continue;
        }
        if ($block==='people' && Module::isIntegrationPage('experts')) $html.=sps_site_people();
        if ($block==='reviews' && Module::isIntegrationPage('gratitude') && sps_site_page_public('reviews'))
            $html.='<div class="sps-reviews-archive">'.sps_site_reviews().'</div>';
        if (str_starts_with($block,'contact-') && sps_site_page_public('contacts')) {
            $topic=substr($block,8);
            $html.='<p><a class="sps-action" href="/contacts?topic='.$topic.'">'
                .($topic==='laboratory'?'Обратиться в лабораторию':'Обратиться по экспертизе').'</a></p>';
        }
    }
    return $html;
}
function sps_site_tab_nav($id,$tabs,$active) {
    $html='<nav class="sps-tabs" aria-label="Разделы страницы">';
    foreach ($tabs as $tab) {
        $html.='<a data-page-tab="'.sps_site_h($tab['id']).'" href="'.sps_site_page_path($id).'?tab='.rawurlencode($tab['id']).'"'
            .($tab['id']===$active?' aria-current="page"':'').'>'.sps_site_h($tab['title']).'</a>';
    }
    return $html.'</nav>';
}
// Common content renderer for the live tab and the read-only editorial preview.
function sps_site_tab_body($id,array $active): string {
    $legacyCompetences=($id==='company' && $active['id']==='services') || $id==='services';
    $blocks=$active['blocks'] ?? [];$competenceHtml=null;
    if (in_array('competencies',$blocks,true))
        $competenceHtml=sps_competence_missing_html($active['html'],sps_competence_catalog(),$legacyCompetences,$content);
    else $content=sps_competence_public_html($active['html'],$legacyCompetences);
    $extra=sps_site_render_blocks($blocks,$active['html'],$legacyCompetences,$competenceHtml);
    $content=sps_publication_local_media_html($content);
    $appearance=sps_page_tab_appearance($active['appearance'] ?? 'standard');
    $body='<div class="sps-prose">'.$content.'</div>';
    if ($appearance==='people-first') {
        $body=$extra.(trim($active['html'])!==''?'<details class="sps-team-background"><summary>Научные школы и кадровый потенциал</summary>'.$body.'</details>':'');
    } elseif ($appearance==='lab-overview' && !preg_match('~<(?:img|picture|figure)\b~i',$active['html'])
        && is_file(DR.'/templates/sps-expert/assets/images/laboratory.webp')) {
        $body='<div class="sps-lab-overview"><div>'.$body.$extra.'</div><img src="/templates/sps-expert/assets/images/laboratory.webp" alt="Иллюстрация лабораторного неразрушающего контроля"></div>';
    } elseif ($id==='expertise' && $active['id']==='overview'
        && !preg_match('~<(?:img|picture|figure)\b~i',$active['html'])
        && is_file(DR.'/templates/sps-expert/assets/images/expertise.webp')) {
        $body='<div class="sps-lab-overview"><div>'.$body.$extra.'</div><img src="/templates/sps-expert/assets/images/expertise.webp" alt="Иллюстрация анализа проектной документации специалистами"></div>';
    } else $body.=$extra;
    return $body;
}
function sps_site_tab_panel($id,$tabs,$active,$moduleHtml='') {
    $body=sps_site_tab_body($id,$active);
    $reviewRedirect=$id==='company' && in_array($active['id'],['about','documents'],true)
        && sps_site_page_public('reviews')?' data-reviews-url="/reviews"':'';
    return sps_site_tab_nav($id,$tabs,$active['id']).'<section class="sps-panel"'.$reviewRedirect.' data-section="'.sps_site_h($id)
        .'" data-tab="'.sps_site_h($active['id']).'" aria-label="'.sps_site_h($active['title']).'">'.$body
        .($active['id']===$tabs[0]['id']?$moduleHtml:'').'</section><script src="/templates/sps-expert/tab-links.js?v=4" defer></script>';
}
function sps_site_requisite_values($state) {
    return $state+['inn'=>'9729305247','ogrn'=>'1217700072402','kpp'=>''];
}
function sps_site_requisites() {
    $settings=sps_site_requisite_values(sps_site_picks());
    $html='';
    foreach (['inn'=>'ИНН','kpp'=>'КПП','ogrn'=>'ОГРН'] as $key=>$label) {
        if (!empty($settings[$key])) $html.='<dt>'.$label.'</dt><dd>'.sps_site_h($settings[$key]).'</dd>';
    }
    return $html?'<dl>'.$html.'</dl>':'';
}
