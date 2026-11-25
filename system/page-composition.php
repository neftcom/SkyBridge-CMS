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
        'competencies'=>'Компетенции (дополнение перечня)',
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
function sps_page_tab_appearances(): array {
    return ['standard'=>'Обычное','people-first'=>'Список специалистов и свернутый текст','lab-overview'=>'Обзор с иллюстрацией лаборатории'];
}
function sps_page_tab_appearance($value): string {
    if (!is_string($value) || !isset(sps_page_tab_appearances()[$value])) throw new InvalidArgumentException('Неизвестное оформление вкладки.');
    return $value;
}
function sps_page_tab_composition(string $id,array $tabs): array {
    foreach ($tabs as &$tab) {
        $tab['blocks']=array_key_exists('blocks',$tab)?sps_page_blocks_validate($tab['blocks']):sps_page_legacy_blocks($id,$tab['id']);
        $tab['appearance']=sps_page_tab_appearance($tab['appearance'] ?? match($id.':'.$tab['id']) {
            'company:specialists'=>'people-first','laboratory:overview'=>'lab-overview',default=>'standard'
        });
    }
    unset($tab);
    return $tabs;
}
function sps_page_blocks_from_form(array $post,array $tabs,array $previousTabs): array {
    $submitted=$post['tab_blocks'] ?? null;
    if ($submitted!==null && (!is_array($submitted) || !array_is_list($submitted) || count($submitted)!==count($tabs)))
        throw new InvalidArgumentException('Состав вкладок изменился. Откройте редактор заново.');
    $appearances=$post['tab_appearance'] ?? null;
    if ($appearances!==null && (!is_array($appearances) || !array_is_list($appearances) || count($appearances)!==count($tabs)))
        throw new InvalidArgumentException('Не удалось прочитать оформление вкладок.');
    $previous=array_column($previousTabs,null,'id');
    foreach ($tabs as $i=>&$tab) {
        $tab['blocks']=sps_page_blocks_validate($submitted!==null?$submitted[$i]:($previous[$tab['id']]['blocks'] ?? []));
        $tab['appearance']=sps_page_tab_appearance($appearances!==null?$appearances[$i]:($previous[$tab['id']]['appearance'] ?? 'standard'));
    }
    unset($tab);
    return $tabs;
}

// A current record has explicit composition; reads never infer its content from the URL.
function sps_page_composition_check(array $record): void {
    if (($record['composition_version'] ?? null)!==1 || !in_array($record['page_view'] ?? null,['simple','tabs'],true))
        throw new RuntimeException('Неизвестный формат композиции страницы.');
    sps_page_blocks_validate($record['page_blocks'] ?? []);
    $tabs=$record['page_tabs'] ?? [];
    if (!is_array($tabs) || !array_is_list($tabs) || count($tabs)>100 || ($record['page_view']==='tabs' && !$tabs))
        throw new RuntimeException('Некорректные вкладки страницы.');
    $used=[];
    foreach ($tabs as $tab) {
        if (!is_array($tab) || !is_string($tab['id'] ?? null) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$tab['id'])
            || isset($used[$tab['id']]) || !is_string($tab['title'] ?? null) || trim($tab['title'])==='' || !is_string($tab['html'] ?? null)
            || !array_key_exists('blocks',$tab) || !array_key_exists('appearance',$tab))
            throw new RuntimeException('Повреждена композиция вкладки.');
        sps_page_blocks_validate($tab['blocks']);sps_page_tab_appearance($tab['appearance']);$used[$tab['id']]=true;
    }
}
