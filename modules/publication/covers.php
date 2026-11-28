<?php
require_once dirname(__DIR__).'/jobs/topics.php';
require_once dirname(__DIR__,2).'/system/public-media.php';
// A cover is authored content, never a deployment-provided illustration.
function sps_pub_cover_draft(string $module,string $photo,string $title,array $row=[]): string {
    return trim($photo);
}
function sps_pub_cover_url(string $module,string $photo,string $title,array $row=[]): string {
    $url=sps_site_file_url(trim(html_entity_decode($photo,ENT_QUOTES|ENT_HTML5,'UTF-8')));
    return $url!=='' && in_array(strtolower(pathinfo(parse_url($url,PHP_URL_PATH) ?? '',PATHINFO_EXTENSION)),['jpg','jpeg','png','webp','gif'],true)?$url:'';
}
function sps_pub_cover_field($value,string $module): string {
    return sps_job_photo_field($value);
}
function sps_pub_cover_form(string $module,string $field,string $value='',string $title=''): string {
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $value=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    return '<tr><td>Обложка</td><td><div data-publication-cover>'
        .'<label>Адрес фотографии <input name="'.$h($field).'" id="inputimg" value="'.$h($value).'"></label>'
        .'<div class="page-editor-toolbar"><button type="button" data-cover-pick>Выбрать фотографию</button>'
        .'<button type="button" data-cover-auto>Убрать обложку</button></div>'
        .'<img data-cover-preview hidden alt="Предпросмотр обложки" width="360"></div>'
        .'<script type="module" src="/modules/publication/cover-form.js?v=20261128-2"></script></td></tr>';
}
