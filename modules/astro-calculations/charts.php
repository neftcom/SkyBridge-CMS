<?php
// SPDX-License-Identifier: MIT
// Pure presentation geometry. Only trusted, verified chart data is passed
// here. Templates escape all captions and use these coordinates verbatim.
require_once dirname(__DIR__,2).'/system/core/visualizer/astrology-divisions.php';
function mod_astro_calculations__wheel_point(float $longitude,float $asc,float $radius): array {
    mod_astro_calculations__geometry();
    return cms_visualizer_astro_wheel_point($longitude,$asc,$radius);
}
function mod_astro_calculations__wheel(array $chart): array {
    $frame=mod_astro_calculations__traditional_call('house_frame',['ascendant'=>$chart['ascendant'],
        'midheaven'=>$chart['midheaven'],'cusps'=>$chart['cusps']]);
    return cms_visualizer_astro_wheel($chart,$frame);
}
function mod_astro_calculations__wheel_scene(array $chart,array $facts,string $title,array $palette,?array $w=null): array {
    return cms_visualizer_astro_wheel_scene($chart,$facts['aspects'],$title,$palette,$w??mod_astro_calculations__wheel($chart));
}
// Preserve the module's rendering entry points for installed site templates.
function mod_astro_calculations__north_cells(array $division): array {
    return cms_visualizer_astro_north_cells($division);
}
function mod_astro_calculations__south_cells(array $division): array {
    return cms_visualizer_astro_south_cells($division);
}
function mod_astro_calculations__division_scene(string $name,array $division,string $layout,string $title,array $palette): array {
    return cms_visualizer_astro_division_scene($name,$division,$layout,$title,$palette);
}
