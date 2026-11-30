<?php
// Shared row actions: SVG markup is static, titles and URLs are escaped.
require_once dirname(__DIR__).'/templates/admin/components/icons.php';
function sps_admin_icon_svg(string $icon): string {return cms_admin_icon($icon);}
// Visibility controls display the current state, not the next action.
function sps_admin_visibility_icon(bool $visible): string {return $visible?'eye':'eye-off';}
function sps_admin_visibility_label(bool $visible): string {return $visible?'Включено — скрыть с сайта':'Выключено — вернуть на сайт';}
function sps_admin_icon_attrs(string $icon,string $label): string {return cms_admin_icon_control($icon,$label,'sps-icon-action');}
function sps_admin_icon_link(string $url,string $icon,string $label): string {
    return '<a href="'.htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"'.sps_admin_icon_attrs($icon,$label).'>'.sps_admin_icon_svg($icon).'</a>';
}
function sps_admin_state_icon(bool $enabled,string $label): string {
    $icon=sps_admin_visibility_icon($enabled);
    $h=htmlspecialchars($label,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    return '<span class="sps-state-icon" role="img" title="'.$h.'" aria-label="'.$h.'">'.sps_admin_icon_svg($icon).'</span>';
}
function sps_admin_action_group(string ...$actions): string {
    return '<div class="sps-row-actions" role="group" aria-label="Действия с записью">'.implode('',$actions).'</div>';
}
