<?php
// Editorial model illustrations, not numerical results of published studies.
function sps_science_cover_catalog(): array {
    $dir='/templates/sps-expert/assets/images/scientific/';
    $items=[
        'patent'=>['Патенты и изобретения','^патент(?:\\s|$)'],
        'monitoring'=>['Геомеханический мониторинг','мониторинг|инструментальн[а-яё]*\\s+измерен'],
        'junction'=>['Сопряжения выработок','сопряжени'],
        'creep'=>['Ползучесть и длительная прочность','ползуч|реолог|длительн[а-яё]*\\s+прочност'],
        'tunnel'=>['Тоннели и подземные сооружения','тоннел|туннел|горных\\s+выработ'],
        'shaft'=>['Стволы, расчет и крепь','ствол|торкрет|армировк'],
        'geomechanics'=>['Численное моделирование','']
    ];
    $out=[];
    foreach ($items as $id=>[$label,$pattern]) $out[$id]=['label'=>$label,'pattern'=>$pattern,'image'=>$dir.$id.'.svg'];
    return $out;
}
function sps_science_cover_auto(string $title): string {
    $title=trim(preg_replace('/[\\s\\p{Z}]+/u',' ',html_entity_decode(strip_tags($title),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?? '');
    $catalog=sps_science_cover_catalog();
    foreach ($catalog as $item) if ($item['pattern']!=='' && preg_match('~'.$item['pattern'].'~iu',$title)) return $item['image'];
    return $catalog['geomechanics']['image'];
}
