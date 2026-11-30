<?php
// Module placements are owned by core_page_blocks, not article metadata.
// Generic page composition is determined by the stored document, not by
// its slug, the active theme or any particular publication module.
function cms_page_authored_tabs(array $record): array {
    if (array_key_exists('composition_version',$record)) {
        sps_page_composition_check($record);
        return $record['page_view']==='tabs'?$record['page_tabs']:[];
    }
    if (($record['page_view']??'simple')!=='tabs') return [];
    $tabs=$record['page_tabs']??[];
    if (!is_array($tabs)||!array_is_list($tabs)) throw new RuntimeException('Invalid authored tabs.');
    $seen=[];
    foreach($tabs as &$tab) {
        if (!is_array($tab)||!is_string($tab['id']??null)||!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$tab['id'])||
            isset($seen[$tab['id']])||!is_string($tab['title']??null)||!is_string($tab['html']??null))
            throw new RuntimeException('Invalid authored tab.');
        $seen[$tab['id']]=true;$tab['blocks']=sps_page_blocks_validate($tab['blocks']??[]);
        $tab['appearance']='standard';
    }
    unset($tab);return $tabs;
}
function sps_page_blocks_validate($value): array {
    if (is_string($value)) {
        if (strlen($value)>4096) throw new InvalidArgumentException('Список блоков слишком велик.');
        $value=json_decode($value,false,16,JSON_THROW_ON_ERROR);
    }
    if ($value!==[]) throw new InvalidArgumentException('Размещения блоков настраиваются в структуре сайта.');
    return $value;
}
function sps_page_tab_appearance($value): string {
    if ($value!=='standard') throw new InvalidArgumentException('Неизвестное оформление вкладки.');
    return $value;
}
function sps_page_tab_composition(string $id,array $tabs): array {
    foreach ($tabs as &$tab) {
        $tab['blocks']=array_key_exists('blocks',$tab)?sps_page_blocks_validate($tab['blocks']):[];
        $tab['appearance']=sps_page_tab_appearance($tab['appearance'] ?? 'standard');
    }
    unset($tab);
    return $tabs;
}
// Identity is local to the page and independent of the public tab slug.
function sps_page_tab_uid_valid($uid): bool {
    return is_string($uid) && preg_match('/^[a-f0-9]{32}$/D',$uid)===1;
}
function sps_page_tabs_identify(string $page,array $tabs): array {
    $used=[];
    foreach ($tabs as &$tab) {
        $tab['uid'] ??= substr(hash('sha256',"sps.tab.v1\0".$page."\0".$tab['id']),0,32);
        if (!sps_page_tab_uid_valid($tab['uid']) || isset($used[$tab['uid']]))
            throw new RuntimeException('Поврежден идентификатор вкладки.');
        $used[$tab['uid']]=true;
    }
    unset($tab);return $tabs;
}
function sps_page_tabs_assign(string $page,array $tabs,array $prior,$submitted): array {
    $prior=sps_page_tabs_identify($page,$prior);
    $byUid=array_column($prior,null,'uid');
    if (!is_array($submitted) || !array_is_list($submitted) || count($submitted)!==count($tabs))
        throw new InvalidArgumentException('Состав вкладок изменился. Откройте редактор заново.');
    $used=[];
    foreach ($tabs as $i=>&$tab) {
        $uid=$submitted[$i];
        if (!is_string($uid) || ($uid!=='' && (!sps_page_tab_uid_valid($uid) || !isset($byUid[$uid]))))
            throw new InvalidArgumentException('Неизвестная вкладка. Откройте редактор заново.');
        $tab['uid']=$uid!==''?$uid:bin2hex(random_bytes(16));
        if (isset($used[$tab['uid']])) throw new InvalidArgumentException('Повтор идентификатора вкладки.');
        $used[$tab['uid']]=true;
    }
    unset($tab);return $tabs;
}
function sps_page_tab_renames(array $previous,array $next): array {
    $before=array_column($previous,'id','uid');$changes=[];
    foreach ($next as $tab) if (isset($before[$tab['uid']]) && $before[$tab['uid']]!==$tab['id'])
        $changes[$before[$tab['uid']]]=$tab['id'];
    return $changes;
}
// Save, draft and preview use the same tab vectors.
// Until the page-record migration, the two fixed metadata fields remain
// explicit invariants, not a second placement API.
function sps_page_tab_vectors(array $post): array {
    $out=[];$count=null;
    foreach(['tab_title','tab_id','tab_html','tab_uid','tab_blocks','tab_appearance'] as $name) {
        $values=array_key_exists($name,$post)?$post[$name]:[];
        if (!is_array($values)||!array_is_list($values)||($count!==null&&count($values)!==$count))
            throw new InvalidArgumentException('Состав вкладок изменился. Откройте редактор заново.');
        $count=count($values);$out[$name]=$values;
    }
    return $out;
}
function sps_page_blocks_from_form(array $post,array $tabs): array {
    $blocks=$post['tab_blocks']??[];$appearances=$post['tab_appearance']??[];
    if (!is_array($blocks)||!array_is_list($blocks)||count($blocks)!==count($tabs)||
        !is_array($appearances)||!array_is_list($appearances)||count($appearances)!==count($tabs))
        throw new InvalidArgumentException('Состав вкладок изменился. Откройте редактор заново.');
    foreach($tabs as $i=>&$tab) {
        $tab['blocks']=sps_page_blocks_validate($blocks[$i]);
        $tab['appearance']=sps_page_tab_appearance($appearances[$i]);
    }
    unset($tab);return $tabs;
}

// A current record has explicit composition; reads never infer its content from the URL.
function sps_page_composition_check(array $record): void {
    if (($record['composition_version'] ?? null)!==1 || !in_array($record['page_view'] ?? null,['simple','tabs'],true))
        throw new RuntimeException('Неизвестный формат композиции страницы.');
    sps_page_blocks_validate($record['page_blocks'] ?? []);
    $tabs=$record['page_tabs'] ?? [];
    if (!is_array($tabs) || !array_is_list($tabs) || count($tabs)>100 || ($record['page_view']==='tabs' && !$tabs))
        throw new RuntimeException('Некорректные вкладки страницы.');
    $used=[];$uids=[];
    foreach ($tabs as $tab) {
        if (!is_array($tab) || !is_string($tab['id'] ?? null) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$tab['id'])
            || isset($used[$tab['id']]) || !is_string($tab['title'] ?? null) || trim($tab['title'])==='' || !is_string($tab['html'] ?? null)
            || !array_key_exists('blocks',$tab) || !array_key_exists('appearance',$tab))
            throw new RuntimeException('Повреждена композиция вкладки.');
        if (array_key_exists('uid',$tab)) {
            if (!sps_page_tab_uid_valid($tab['uid']) || isset($uids[$tab['uid']])) throw new RuntimeException('Поврежден идентификатор вкладки.');
            $uids[$tab['uid']]=true;
        }
        sps_page_blocks_validate($tab['blocks']);sps_page_tab_appearance($tab['appearance']);$used[$tab['id']]=true;
    }
}
