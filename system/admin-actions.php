<?php
require_once __DIR__.'/content-visibility.php';
// Shared row actions: SVG markup is static, titles and URLs are escaped.
function sps_admin_icon_svg(string $icon): string {
    $path=match($icon) {
        'up'=>'<path d="M12 19V5m-6 6 6-6 6 6"/>',
        'down'=>'<path d="M12 5v14m-6-6 6 6 6-6"/>',
        'edit'=>'<path d="M12 20H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h8M16 4l4 4M10 14l-1 4 4-1 8-8-4-4z"/>',
        'delete'=>'<path d="M3 6h18M9 6V3h6v3M5 6l1 14h12l1-14M10 10v6m4-6v6"/>',
        'copy'=>'<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
        'eye'=>'<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'=>'<path d="M3 3l18 18M10 5a12 12 0 0 1 2 0c6.5 0 10 7 10 7a20 20 0 0 1-3 4M6 6a20 20 0 0 0-4 6s3.5 7 10 7a11 11 0 0 0 4-1"/>',
        'left'=>'<path d="M19 12H5m6-6-6 6 6 6"/>',
        'right'=>'<path d="M5 12h14m-6-6 6 6-6 6"/>',
        'star'=>'<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9Z"/>',
        'plus'=>'<path d="M12 5v14M5 12h14"/>',
        default=>throw new InvalidArgumentException('Неизвестная иконка действия.')
    };
    return '<svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">'.$path.'</svg>';
}
function sps_admin_icon_attrs(string $icon,string $label): string {
    $h=static fn($v)=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    return ' class="sps-icon-action" data-icon="'.$h($icon).'" title="'.$h($label).'" aria-label="'.$h($label).'"';
}
function sps_admin_icon_link(string $url,string $icon,string $label): string {
    return '<a href="'.htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"'.sps_admin_icon_attrs($icon,$label).'>'.sps_admin_icon_svg($icon).'</a>';
}
function sps_admin_action_group(string ...$actions): string {
    return '<div class="sps-row-actions" role="group" aria-label="Действия с записью">'.implode('',$actions).'</div>';
}
function sps_admin_content_actions($module,$position,$row,$editUrl,$canUp,$canDown): string {
    $actions=[
        sps_admin_row_button($module,'up_link',$position,$row,'Вверх',!$canUp),
        sps_admin_row_button($module,'down_link',$position,$row,'Вниз',!$canDown)
    ];
    if (sps_content_visibility_column($module)!==null) {
        $fields=explode('^',rtrim($row,"\r\n"));
        $visible=sps_content_row_public($module,$fields);
        $actions[]=sps_admin_button('module.php?module='.$module,[
            'act'=>'visibility','row'=>(string)$position,'revision'=>hash('sha256',rtrim($row,"\r\n")),
            'content_visibility'=>$visible?'hidden':'public'
        ],$visible?'Не выводить на сайте':'Вернуть на сайт',false,$visible?'eye-off':'eye');
    }
    $actions[]=sps_admin_icon_link($editUrl,'edit','Редактировать');
    $actions[]=sps_admin_row_button($module,'dell',$position,$row,'Удалить');
    return sps_admin_action_group(...$actions);
}
