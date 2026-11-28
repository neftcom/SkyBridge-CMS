<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
require_once __DIR__.'/page-tabs.php';
require_once dirname(__DIR__,2).'/system/public-media.php';
require_once dirname(__DIR__).'/publication/catalog.php';
require_once dirname(__DIR__).'/jobs/topics.php';
require_once dirname(__DIR__).'/publication/views.php';
require_once dirname(__DIR__,2).'/system/storage-atomic.php';

function sps_site_write_picks($values,$revision=null) {
    $dir=sps_module_data('sps-expert');
    if (is_link($dir) || is_link($dir.'/write.lock')) throw new RuntimeException('Недоступен каталог подборок.');
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Каталог недоступен.');
    require_once dirname(__DIR__,2).'/system/core/site-editor/history.php';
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
        try {$relative=sps_media_alias_target(DR,$relative);$file=sps_data_path('media/'.$relative);if (!cms_record_is_file($file) || realpath($file)!==$file) return '';}
        catch (Throwable $error) {return '';}
        return '/files/'.implode('/',array_map('rawurlencode',explode('/',$relative)));
    }
    return sps_publication_external_url($value);
}
function sps_site_page_public($id) {
    return sps_site_page_available(Page::find($id));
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
    sps_page_blocks_validate($active['blocks']??[]);
    return '<div class="sps-prose">'.sps_publication_local_media_html($active['html']).'</div>';
}
function sps_site_tab_panel($id,$tabs,$active,$moduleHtml='') {
    return sps_site_tab_nav($id,$tabs,$active['id']).'<section class="sps-panel" data-section="'.sps_site_h($id)
        .'" data-tab="'.sps_site_h($active['id']).'" aria-label="'.sps_site_h($active['title']).'">'.sps_site_tab_body($id,$active)
        .($active['id']===$tabs[0]['id']?$moduleHtml:'').'</section>';
}
function sps_site_requisite_values($state) {return $state+['inn'=>'','ogrn'=>'','kpp'=>''];}
function sps_site_requisites() {
    $settings=sps_site_requisite_values(sps_site_picks());
    $html='';
    foreach (['inn'=>'ИНН','kpp'=>'КПП','ogrn'=>'ОГРН'] as $key=>$label) {
        if (!empty($settings[$key])) $html.='<dt>'.$label.'</dt><dd>'.sps_site_h($settings[$key]).'</dd>';
    }
    return $html?'<dl>'.$html.'</dl>':'';
}
