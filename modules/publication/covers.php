<?php
require_once dirname(__DIR__).'/jobs/topics.php';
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
// Store only an explicitly allowed thematic asset or a validated actual photo.
function sps_pub_cover_field($value,string $module): string {
    if (!is_string($value)) throw new InvalidArgumentException('Выберите обложку.');
    $url=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if ($url==='' || $url==='/modules/'.$module.'/default.jpg') return '';
    if (sps_pub_cover_theme($url)) return $url;
    return sps_job_photo_field($url);
}
function sps_pub_cover_selector(string $value): string {
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $value=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    $html='<label>Тематическая обложка <select data-cover-theme><option value="">Автоматически / фотография</option>';
    foreach (sps_pub_cover_options() as $item)
        $html.='<option value="'.$h($item['image']).'"'.($value===$item['image']?' selected':'').'>'.$h($item['label']).'</option>';
    return $html.'</select></label>';
}
function sps_pub_cover_form(string $module,string $field,string $value=''): string {
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $value=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if ($value==='/modules/'.$module.'/default.jpg') $value='';
    $fallback=sps_pub_cover_options()[$module==='scientific'?'inspections':'industry']['image'];
    return '<tr><td>Обложка</td><td><div data-publication-cover data-fallback="'.$h($fallback).'">'
        .'<label>Адрес фотографии <input name="'.$h($field).'" id="inputimg" value="'.$h($value).'"></label>'
        .sps_pub_cover_selector($value).'<div class="page-editor-toolbar"><button type="button" data-cover-pick>Выбрать фотографию</button>'
        .'<button type="button" data-cover-auto>Автоматическая обложка</button></div>'
        .'<img data-cover-preview src="'.$h($fallback).'" alt="Предпросмотр обложки" width="360"></div>'
        .'<script type="module" src="/modules/publication/cover-form.js"></script></td></tr>';
}
