<?php
// Editorial illustrations: no imitation of official emblems or seals.
// Match the issuer only in an explicit leading attribution, not a mention in the subject.
function sps_news_cover_catalog(): array {
    $dir='/templates/sps-expert/assets/images/news/';
    $items=[
        'project'=>['Проект документа','^проект(?:\\s|$)'],
        'order-rtn'=>['Приказ Ростехнадзора','^приказ\\s+(?:ростехнадзора|федеральной\\s+службы\\s+по\\s+экологическому,?\\s+технологическому\\s+и\\s+атомному\\s+надзору)(?:\\s|$)'],
        'order-minstroy'=>['Приказ Минстроя','^приказ\\s+(?:минстроя|министерства\\s+строительства\\s+и\\s+жилищно-коммунального\\s+хозяйства)(?:\\s|$)'],
        'order-minprirody'=>['Приказ Минприроды','^приказ\\s+(?:минприроды|министерства\\s+природных\\s+ресурсов\\s+и\\s+экологии)(?:\\s|$)(?!.*федерального\\s+агентства)'],
        'letter-minstroy'=>['Письмо Минстроя','^письмо\\s+(?:минстроя|министерства\\s+строительства\\s+и\\s+жилищно-коммунального\\s+хозяйства)(?:\\s|$)'],
        'letter-mchs'=>['Письмо МЧС','^письмо\\s+(?:мчс|министерства\\s+российской\\s+федерации\\s+по\\s+делам\\s+гражданской\\s+обороны)(?:[\\s,]|$)'],
        'government'=>['Постановление Правительства','^постановление\\s+правительства(?:\\s|$)'],
        'law'=>['Закон','^(?:федеральный\\s+(?:конституционный\\s+)?закон|фкз|закон)(?:\\s|$)'],
        'order'=>['Приказ','^приказ(?:\\s|$)'],
        'letter'=>['Письмо','^письмо(?:\\s|$)'],
        'decree'=>['Постановление','^постановление(?:\\s|$)'],
        'gost'=>['ГОСТ','^(?:изменени[ея][^.!?]{0,60}\\s+к\\s+)?гост(?:\\s|$)'],
        'sp'=>['Свод правил','^(?:изменени[ея][^.!?]{0,60}\\s+к\\s+)?(?:сп|свод\\s+правил)(?:\\s|$)'],
        'pnst'=>['ПНСТ','^(?:изменени[ея][^.!?]{0,60}\\s+к\\s+)?пнст(?:\\s|$)'],
        'xml'=>['XML и цифровая документация','(?:^|[\\s«"(])xml(?:[-\\s»",).]|$)'],
        'general'=>['Отраслевая новость','']
    ];
    $out=[];
    foreach ($items as $id=>[$label,$pattern]) $out[$id]=['label'=>$label,'pattern'=>$pattern,'image'=>$dir.$id.'.svg'];
    return $out;
}
function sps_news_cover_auto(string $title): string {
    $title=trim(preg_replace('/[\\s\\p{Z}]+/u',' ',html_entity_decode(strip_tags($title),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?? '');
    $catalog=sps_news_cover_catalog();
    foreach ($catalog as $item) if ($item['pattern']!=='' && preg_match('~'.$item['pattern'].'~iu',$title)) return $item['image'];
    return $catalog['general']['image'];
}
