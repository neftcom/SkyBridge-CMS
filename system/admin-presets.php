<?php
// Read-only catalog of deployment-owned images. Publication groups are built
// from the same registries that validate covers and serve the AI catalog.
require_once dirname(__DIR__).'/modules/publication/covers.php';
require_once __DIR__.'/site-profile.php';
require_once dirname(__DIR__).'/modules/sps-expert/hero-images.php';
function sps_admin_preset_groups(): array {
    if (sps_site_is_generic()) return [];
    $dir='/templates/sps-expert/assets/images/';
    $items=static function(array $registry): array {
        return array_values(array_map(static fn($r)=>['path'=>$r['image'],'label'=>$r['label']],$registry));
    };
    $row=static fn(string $path,string $label)=>['path'=>$path,'label'=>$label];
    $home=[];
    foreach (array_combine(sps_home_hero_catalog(),['Горное предприятие','Подземные сооружения','Инструментальное обследование']) as $path=>$label)
        $home[]=$row($path,$label);
    $banner=array_map(static fn($r)=>['path'=>$r['path'].'?preset=1','label'=>$r['label']],$home);
    $advantages=[$row('/modules/advantages/default.jpg','Стандартная иллюстрация')];
    foreach (['Научно-техническое сопровождение','Инженерное проектирование','Моделирование и расчеты','Экспертиза промышленной безопасности','Изыскания и обследования','Аудит и консалтинг'] as $i=>$label)
        $advantages[]=$row('/files/advantages/icon'.($i+1).'.webp',$label);
    return [
        'newstape'=>['label'=>'Новости','items'=>$items(sps_pub_cover_options('newstape'))],
        'scientific'=>['label'=>'Научная деятельность','items'=>$items(sps_pub_cover_options('scientific'))],
        'jobs'=>['label'=>'Наши работы','items'=>$items(sps_pub_cover_options('jobs'))],
        'events'=>['label'=>'Анонсы','items'=>$items(sps_pub_cover_options('events'))],
        'sections'=>['label'=>'Разделы сайта','items'=>[$row($dir.'laboratory.webp','Лаборатория'),$row($dir.'expertise.webp','Негосударственная экспертиза')]],
        'home'=>['label'=>'Главная страница','items'=>$home],
        'banner'=>['label'=>'Баннеры главной страницы','items'=>$banner],
        'logo'=>['label'=>'Логотип','items'=>[$row($dir.'sps-logo.webp','Логотип СПС-Экспертиза')]],
        'favicon-svg'=>['label'=>'Значок SVG','items'=>[$row($dir.'favicon.svg','Значок сайта SVG')]],
        'favicon-png'=>['label'=>'Значок PNG','items'=>[$row($dir.'sps-favicon-1.png','Значок сайта PNG')]],
        'portrait'=>['label'=>'Фото специалиста','items'=>[$row('/modules/experts/avatar.png','Стандартный аватар — без фотографии')]],
        'gratitude'=>['label'=>'Отзывы','items'=>[$row('/modules/gratitude/skr.jpg','Стандартная обложка отзыва')]],
        'advantages'=>['label'=>'Компетенции','items'=>$advantages]
    ];
}
function sps_admin_preset_json(): string {
    return json_encode((object)sps_admin_preset_groups(),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR);
}
