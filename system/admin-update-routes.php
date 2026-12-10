<?php
// One deployment-owned route catalogue for package maintenance. Neither an
// installed extension nor a request may introduce a controller path here.
function sps_admin_update_routes(): array {
    return [
        'centre'=>['up_centre','update.php?kind=centre'],
        'core'=>['core','update.php'],
        'blocks'=>['thematic_blocks','update.php?kind=blocks'],
        'modules'=>['modules','modules.php?group=diagnostics'],
        'templates'=>['up_templates','update.php?kind=templates'],
        'vendor'=>['up_vendors','update.php?kind=vendor']
    ];
}
function sps_admin_update_kind($value): ?string {
    return is_string($value)&&isset(sps_admin_update_routes()[$value])?$value:null;
}
function sps_admin_update_tabs(): array {
    return array_map(static fn($row)=>[cms_t($row[0]),$row[1]],sps_admin_update_routes());
}
function sps_admin_update_context_kind(string $page,string $act,array $query): ?string {
    if($page==='update') return sps_admin_update_kind($query['kind']??'core')??'core';
    return $page==='modules'&&$act==='index'&&($query['group']??null)==='diagnostics'?'modules':null;
}
