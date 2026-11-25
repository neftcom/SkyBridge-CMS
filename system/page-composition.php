<?php
// SEC: deployment-owned block types. Records contain data, never a callable or PHP path.
function sps_page_block_catalog(): array {
    return [
        'docs-company'=>'Документы организации',
        'docs-council'=>'Документы НТС',
        'docs-presentation'=>'Презентация и положение о НТС',
        'docs-laboratory'=>'Документы лаборатории',
        'docs-expertise'=>'Документы негосэкспертизы',
        'people'=>'Специалисты',
        'pub-news'=>'Новости',
        'pub-jobs'=>'Наши работы',
        'pub-scientific'=>'Научная деятельность',
        'pub-events'=>'Анонсы',
        'reviews'=>'Отзывы заказчиков',
        'contact-laboratory'=>'Обращение в лабораторию',
        'contact-expertise'=>'Обращение по экспертизе',
    ];
}
function sps_page_blocks_validate($value): array {
    if (is_string($value)) {
        if (strlen($value)>4096) throw new InvalidArgumentException('Список блоков слишком велик.');
        $value=json_decode($value,true,16,JSON_THROW_ON_ERROR);
    }
    if (!is_array($value) || !array_is_list($value) || count($value)>20)
        throw new InvalidArgumentException('Некорректный список блоков.');
    $allowed=sps_page_block_catalog();$used=[];
    foreach ($value as $id) {
        if (!is_string($id) || !isset($allowed[$id]) || isset($used[$id]))
            throw new InvalidArgumentException('Выберите разрешенные блоки без повторов.');
        $used[$id]=true;
    }
    return $value;
}
// Compatibility only: once a composition has been saved, no page ID supplies its blocks.
function sps_page_legacy_blocks(string $id,string $tab): array {
    if ($id==='publications' && in_array($tab,['news','jobs','scientific','events'],true)) return ['pub-'.$tab];
    return match($id.':'.$tab) {
        'company:specialists'=>['people'],
        'company:documents'=>['docs-presentation'],
        'laboratory:documents'=>['docs-laboratory'],
        'expertise:documents'=>['docs-expertise'],
        'laboratory:overview'=>['contact-laboratory'],
        'expertise:overview'=>['contact-expertise'],
        default=>[]
    };
}
function sps_page_tab_composition(string $id,array $tabs): array {
    foreach ($tabs as &$tab) {
        $tab['blocks']=array_key_exists('blocks',$tab)?sps_page_blocks_validate($tab['blocks']):sps_page_legacy_blocks($id,$tab['id']);
    }
    unset($tab);
    return $tabs;
}
function sps_page_blocks_from_form(array $post,array $tabs,array $previousTabs): array {
    $submitted=$post['tab_blocks'] ?? null;
    if ($submitted!==null && (!is_array($submitted) || !array_is_list($submitted) || count($submitted)!==count($tabs)))
        throw new InvalidArgumentException('Состав вкладок изменился. Откройте редактор заново.');
    $previous=array_column($previousTabs,'blocks','id');
    foreach ($tabs as $i=>&$tab) {
        $tab['blocks']=sps_page_blocks_validate($submitted!==null?$submitted[$i]:($previous[$tab['id']] ?? []));
    }
    unset($tab);
    return $tabs;
}
