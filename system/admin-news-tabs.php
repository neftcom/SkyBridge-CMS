<?php
// Shared queue state for the top navigation and the news-digest handler.
function sps_admin_digest_filters(): array {
    return ['pending'=>'Входящие','ready'=>'На согласовании',
        'published'=>'Опубликованные / каталоги','dismissed'=>'Отложенные','excluded'=>'Исключённые'];
}
function sps_admin_digest_filter($value): string {
    return is_string($value) && isset(sps_admin_digest_filters()[$value])?$value:'ready';
}
function sps_admin_digest_url($value=null): string {
    return 'module.php?module=news-digest&filter='.sps_admin_digest_filter($value);
}
function sps_admin_news_tabs(bool $enabled,string $module,string $view,$filter=null): array {
    $tabs=['list'=>['Список','module.php?module=newstape'],
        'add'=>['Добавить','module.php?module=newstape&act=add_block']];
    if ($enabled) foreach (sps_admin_digest_filters() as $key=>$label)
        $tabs['digest-'.$key]=[$label,sps_admin_digest_url($key)];
    $active=$enabled && $module==='news-digest'?'digest-'.sps_admin_digest_filter($filter):($view==='add_block'?'add':'list');
    return [$tabs,$active];
}
