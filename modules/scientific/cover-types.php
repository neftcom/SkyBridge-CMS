<?php
function sps_science_cover_revision(): string {return 'science-natural-v6-20261125';}
// The scientific section uses exactly seven editorial illustrations. Old URLs
// remain valid as stored values through normalization, not duplicate files.
function sps_science_cover_asset(string $id): string {
    if (!in_array($id,['tunnel','quarry','tailings','building','monitoring','laboratory','patent'],true)) return '';
    // URL is a fixed, public asset identifier, not a filesystem-derived value.
    // Do not drop every cover if PHP has open_basedir, a symlinked web root,
    // an outdated stat cache, or lacks a WebP decoder. Deployment verifies bytes.
    return '/templates/sps-expert/assets/images/scientific/'.$id.'-natural-v4.webp';
}
function sps_science_cover_natural_asset(string $id): string {return sps_science_cover_asset($id);}
function sps_science_cover_natural(): bool {return true;}
function sps_science_cover_modern(): bool {return sps_science_cover_natural();}
function sps_science_cover_normalize(string $url): string {
    $dir='/templates/sps-expert/assets/images/scientific/';
    $candidate='/'.ltrim($url,'/');
    $oldDir='/modules/sps-expert/images/scientific/';
    if (str_starts_with($candidate,$oldDir)) $candidate=$dir.substr($candidate,strlen($oldDir));
    if (!str_starts_with($candidate,$dir)) return $url;
    $name=substr($candidate,strlen($dir));
    if (!preg_match('~^([a-z]+)(?:-light-v3|-natural-v4)?\.(?:svg|webp)(?:\?v=[a-zA-Z0-9.-]+)?$~D',$name,$m)) return $url;
    $aliases=['geomechanics'=>'tunnel','junction'=>'tunnel','creep'=>'tunnel','shaft'=>'tunnel'];
    return sps_science_cover_asset($aliases[$m[1]] ?? $m[1]) ?: $url;
}
function sps_science_cover_saved(string $url): string {
    $url=sps_science_cover_normalize($url);
    $candidate='/'.ltrim($url,'/');
    $dir='/templates/sps-expert/assets/images/';
    $old=[
        '/files/previews/preview_001.png'=>'tunnel',
        '/files/previews/preview_002.png'=>'tunnel',
        $dir.'jobs/mines.webp'=>'tunnel', $dir.'jobs/shafts.webp'=>'tunnel',
        $dir.'quarry.webp'=>'quarry', $dir.'jobs/tailings.webp'=>'tailings',
        $dir.'jobs/industry.webp'=>'building', $dir.'ultrasonic-testing.webp'=>'monitoring',
        $dir.'jobs/other.webp'=>'tunnel'
    ];
    return isset($old[$candidate]) ? (sps_science_cover_asset($old[$candidate]) ?: $url) : $url;
}
function sps_science_cover_catalog(): array {
    $items=[
        'patent'=>['Патенты и изобретения','^патент(?:\s|$)|патент[а-яё]*\s+на\s+изобретен'],
        'monitoring'=>['Мониторинг и инструментальные исследования','мониторинг|инструментальн[а-яё]*\s+измерен'],
        'tailings'=>['Моделирование хвостохранилищ','хвостохранилищ|хвостов[а-яё]*\s+(?:дамб|хозяйств)|ограждающ[а-яё]*\s+дамб|гидротехническ[а-яё]*\s+сооружен'],
        'quarry'=>['Расчет бортов карьеров','карьер|устойчивост[а-яё]*\s+(?:борт|откос)|открыт[а-яё]*\s+горн[а-яё]*\s+работ'],
        'laboratory'=>['Лабораторные исследования','лабораторн[а-яё]*|(?:испытан[а-яё]*|определен[а-яё]*)\s+(?:образц|керн|прочност|физико-механическ)'],
        'tunnel'=>['Горные выработки и шахтные стволы','ствол|шахтн[а-яё]*\s+под[ъь][её]м|вертикальн[а-яё]*\s+(?:горн[а-яё]*\s+)?выработ|безрасстрельн[а-яё]*\s+армировк|тоннел|туннел|выработ|сопряжени|ползуч|реолог|торкрет|геомеханик|геомеханическ'],
        'building'=>['Расчет зданий и сооружений','здан[а-яё]*|каркас|железобетонн[а-яё]*\s+конструкц|металлоконструкц|строительн[а-яё]*\s+конструкц']
    ];
    $out=[];
    foreach ($items as $id=>[$label,$pattern]) {
        $asset=sps_science_cover_asset($id);
        $out[$id]=['label'=>$label,'pattern'=>$pattern,'image'=>$asset];
    }
    return $out;
}
function sps_science_cover_auto(string $title): string {
    $title=trim(preg_replace('/[\s\p{Z}]+/u',' ',html_entity_decode(strip_tags($title),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?? '');
    $catalog=sps_science_cover_catalog();
    foreach ($catalog as $item) if ($item['pattern']!=='' && preg_match('~'.$item['pattern'].'~iu',$title)) return $item['image'];
    return $catalog['tunnel']['image'] ?? (reset($catalog)['image'] ?? '');
}
