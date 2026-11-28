<?php
require_once dirname(__DIR__,2).'/system/site-profile.php';
function sps_pub_cover_revision(): string {return 'science-natural-v6-20261125';}
require_once dirname(__DIR__).'/jobs/topics.php';
require_once dirname(__DIR__).'/newstape/cover-types.php';
require_once dirname(__DIR__).'/scientific/cover-types.php';
function sps_pub_cover_options(?string $module=null): array {
    if (sps_site_is_generic()) return [];
    return match($module) {'newstape'=>sps_news_cover_catalog(),'scientific'=>sps_science_cover_catalog(),default=>sps_job_topics()};
}
// Automatic covers share the same registry in public cards, AI, and editors.
function sps_pub_cover_auto(string $module,string $title,array $row=[]): string {
    if (sps_site_is_generic()) return '';
    if ($module==='newstape') return sps_news_cover_auto($title);
    if ($module==='scientific') return sps_science_cover_auto($title);
    $topic=sps_job_topic($module==='jobs' && $row ? $row : ['', $title]);
    // Preserve the established public default for unclassified announcements.
    if ($module!=='jobs' && $topic==='other') $topic='industry';
    return sps_job_topics()[$topic]['image'];
}
function sps_pub_cover_rules(string $module): array {
    if (sps_site_is_generic()) return [];
    if (in_array($module,['newstape','scientific'],true)) return array_values(sps_pub_cover_options($module));
    $topics=sps_job_topics();$out=[];
    foreach (sps_job_topic_rules() as $id=>$pattern) $out[]=$topics[$id]+['pattern'=>$pattern];
    return $out;
}
// Draft previews must keep local, not-yet-published photos. The authenticated
// preview endpoint checks the file itself; the public reader checks existence.
function sps_pub_cover_draft(string $module,string $photo,string $title,array $row=[]): string {
    $photo=trim($photo);
    if ($module==='scientific' && !sps_site_is_generic()) $photo=sps_science_cover_saved($photo);
    if ($photo==='' || in_array($photo,['/modules/'.$module.'/default.jpg','modules/'.$module.'/default.jpg'],true))
        return sps_pub_cover_auto($module,$title,$row);
    return $photo;
}
function sps_pub_cover_theme(string $url): bool {
    if (sps_site_is_generic()) return false;
    $url=sps_science_cover_normalize($url);
    return in_array($url,array_column(sps_job_topics(),'image'),true) || in_array($url,array_column(sps_news_cover_catalog(),'image'),true) || in_array($url,array_column(sps_science_cover_catalog(),'image'),true);
}
function sps_pub_cover_allowed(string $module,string $url): bool {
    if (sps_site_is_generic()) return false;
    if ($module==='scientific' && !sps_site_is_generic()) $url=sps_science_cover_saved($url);
    // Retain explicitly selected legacy photography; new document graphics belong to news only.
    return in_array($url,array_column(sps_job_topics(),'image'),true) ||
        (in_array($module,['newstape','scientific'],true) && in_array($url,array_column(sps_pub_cover_options($module),'image'),true));
}
function sps_pub_cover_url(string $module,string $photo,string $title,array $row=[]): string {
    if ($module==='jobs' && !sps_site_is_generic()) return sps_job_picture($row)['url'];
    $photo=trim(html_entity_decode($photo,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if ($module==='scientific' && !sps_site_is_generic()) {
        if (in_array($photo,['','/modules/scientific/default.jpg','modules/scientific/default.jpg'],true)) return sps_science_cover_auto($title);
        $photo=sps_science_cover_saved($photo);
    }
    if (sps_pub_cover_allowed($module,$photo)) return $photo;
    $url=sps_site_file_url($photo);
    if ($url!=='' && in_array(strtolower(pathinfo(parse_url($url,PHP_URL_PATH) ?? '',PATHINFO_EXTENSION)),['jpg','jpeg','png','webp','gif'],true)) return $url;
    return sps_pub_cover_auto($module,$title,$row);
}
// Store only an explicitly allowed thematic asset or a validated actual photo.
function sps_pub_cover_field($value,string $module): string {
    if (!is_string($value)) throw new InvalidArgumentException('Выберите обложку.');
    $url=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if ($module==='scientific' && !sps_site_is_generic()) $url=sps_science_cover_saved($url);
    if ($url==='' || $url==='/modules/'.$module.'/default.jpg' || ($module==='scientific' && $url==='modules/scientific/default.jpg')) return '';
    if (sps_pub_cover_allowed($module,$url)) return $url;
    return sps_job_photo_field($url);
}
function sps_pub_cover_selector(string $value,?string $module=null): string {
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $value=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if (sps_site_is_generic()) return '';
    if ($module==='scientific' && !sps_site_is_generic()) $value=sps_science_cover_saved($value);
    $options=sps_pub_cover_options($module);
    if (in_array($module,['newstape','scientific'],true) && !in_array($value,array_column($options,'image'),true)) {
        foreach (sps_job_topics() as $item) if ($value===$item['image']) $options['legacy']=$item;
    }
    $html='<label>Тематическая обложка <select data-cover-theme><option value="">Автоматически / фотография</option>';
    foreach ($options as $item)
        $html.='<option value="'.$h($item['image']).'"'.($value===$item['image']?' selected':'').'>'.$h($item['label']).'</option>';
    return $html.'</select></label>';
}
function sps_pub_cover_form(string $module,string $field,string $value='',string $title=''): string {
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $value=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if ($module==='scientific' && !sps_site_is_generic()) $value=sps_science_cover_saved($value);
    if (in_array($value,['/modules/'.$module.'/default.jpg','modules/'.$module.'/default.jpg'],true)) $value='';
    $fallback=sps_pub_cover_auto($module,'');
    $initial=sps_pub_cover_auto($module,$title);
    $rules=sps_pub_cover_rules($module);
    $titleField=$module==='events'?'name_event':'name_development';
    return '<tr><td>Обложка</td><td><div data-publication-cover data-cover-kind="'.$h($module).'" data-title-field="'.$h($titleField).'" data-fallback="'.$h($fallback).'" data-cover-rules="'.$h(json_encode($rules,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)).'">'
        .'<label>Адрес фотографии <input name="'.$h($field).'" id="inputimg" value="'.$h($value).'"></label>'
        .sps_pub_cover_selector($value,$module).'<div class="page-editor-toolbar"><button type="button" data-cover-pick>Выбрать фотографию</button>'
        .'<button type="button" data-cover-auto>'.(sps_site_is_generic()?'Убрать обложку':'Автоматическая обложка').'</button></div>'
        .'<img data-cover-preview'.($initial!==''?' src="'.$h($initial).'"':' hidden').' alt="Предпросмотр обложки" width="360"></div>'
        .'<script type="module" src="/modules/publication/cover-form.js?v=20261128-1"></script></td></tr>';
}
