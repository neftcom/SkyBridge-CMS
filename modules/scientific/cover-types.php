<?php
// Editorial illustrations: demonstration models, not results of published studies.
function sps_science_cover_catalog(): array {
    $dir='/templates/sps-expert/assets/images/scientific/';
    $items=[
        'patent'=>['Патенты и изобретения','^патент(?:\\s|$)'],
        'monitoring'=>['Геомеханический мониторинг','мониторинг|инструментальн[а-яё]*\\s+измерен'],
        'junction'=>['Сопряжения выработок','сопряжени'],
        'tailings'=>['Моделирование хвостохранилищ','хвостохранилищ|хвостов[а-яё]*\\s+(?:дамб|хозяйств)|ограждающ[а-яё]*\\s+дамб|гидротехническ[а-яё]*\\s+сооружен'],
        'quarry'=>['Расчет бортов карьеров','карьер|устойчивост[а-яё]*\\s+(?:борт|откос)|открыт[а-яё]*\\s+горн[а-яё]*\\s+работ'],
        'building'=>['Расчет зданий и сооружений','(?:стадий[а-яё]*\\s+расч[её]т|расч[её]т[а-яё]*\\s+(?:здан|каркас)|каркас[а-яё]*\\s+здан|здан[а-яё]*|железобетонн[а-яё]*\\s+конструкц|металлоконструкц|строительн[а-яё]*\\s+конструкц)'],
        'creep'=>['Ползучесть и длительная прочность','ползуч|реолог|длительн[а-яё]*\\s+прочност'],
        'tunnel'=>['Тоннели и подземные сооружения','тоннел|туннел|горных\\s+выработ'],
        'shaft'=>['Стволы, расчет и крепь','ствол|торкрет|армировк'],
        'geomechanics'=>['Численное моделирование','']
    ];
    $out=[];
    foreach ($items as $id=>[$label,$pattern]) {
        $ext=in_array($id,['tailings','quarry','building'],true)?'.webp':'.svg';
        $image=$dir.$id.$ext;
        $path=dirname(__DIR__,2).$image;
        if (!is_file($path) || is_link($path) || realpath($path)!==$path) continue;
        $out[$id]=['label'=>$label,'pattern'=>$pattern,'image'=>$image];
    }
    return $out;
}
function sps_science_cover_auto(string $title): string {
    $title=trim(preg_replace('/[\\s\\p{Z}]+/u',' ',html_entity_decode(strip_tags($title),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?? '');
    $catalog=sps_science_cover_catalog();
    foreach ($catalog as $item) if ($item['pattern']!=='' && preg_match('~'.$item['pattern'].'~iu',$title)) return $item['image'];
    return $catalog['geomechanics']['image'] ?? (reset($catalog)['image'] ?? '');
}
