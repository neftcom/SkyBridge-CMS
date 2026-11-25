<?php
require_once dirname(__DIR__).'/site-editor/article.php';
require_once __DIR__.'/section-seeds.php';

function sps_site_h($value) {
    return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function sps_site_tabs($id,$record) {
    if (isset($record['page_view'])) {
        if ($record['page_view']!=='tabs') return [];
        $tabs=$record['page_tabs'] ?? [];
        if ($id==='company' && empty($record['company_documents_configured']) && !in_array('documents',array_column($tabs,'id'),true))
            $tabs[]=['id'=>'documents','title'=>'Документы','html'=>''];
        return $tabs;
    }
    if ($id==='publications') {
        $labels=['news'=>'Новости','jobs'=>'Наши работы','scientific'=>'Научная деятельность','events'=>'Анонсы'];
        $rows=[];
        foreach ($labels as $key=>$label) $rows[]=['id'=>$key,'title'=>$label,'html'=>''];
        return $rows;
    }
    if (!in_array($id,['company','laboratory','expertise'],true)) return [];
    return sps_site_section_seed($id,sps_article_html($record));
}
function sps_site_page_path($id) {
    global $Config;
    return '/'.($id===$Config->indexPage?'':rawurlencode($id));
}
function sps_site_selected_tab($tabs) {
    if (!$tabs) return null;
    $key=$_GET['tab'] ?? $tabs[0]['id'];
    foreach ($tabs as $tab) if ($tab['id']===$key) return $tab;
    return null;
}
function sps_site_tab_records($titles,$ids,$bodies) {
    if (!is_array($titles) || !array_is_list($titles) || !is_array($ids) || !is_array($bodies)
        || array_keys($titles)!==array_keys($bodies) || array_keys($titles)!==array_keys($ids))
        throw new RuntimeException('Не удалось прочитать вкладки. Обновите страницу.');
    $tabs=[];$used=[];
    foreach ($titles as $i=>$title) {
        $id=$ids[$i];$html=$bodies[$i];
        if (!is_string($title) || trim($title)==='' || !is_string($html) || !is_string($id))
            throw new RuntimeException('Введите название каждой вкладки.');
        if ($id==='') $id='tab-'.bin2hex(random_bytes(5));
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$id) || isset($used[$id]))
            throw new RuntimeException('Адреса вкладок должны быть уникальны и состоять из латинских букв, цифр и дефисов.');
        $tabs[]=['id'=>$id,'title'=>trim($title),'html'=>$html];$used[$id]=true;
    }
    return $tabs;
}
function sps_site_page_form_record($record,$post) {
    if (!isset($post['page_view'])) return $record;
    $mode=$post['page_view'];
    if (!in_array($mode,['simple','tabs'],true)) throw new RuntimeException('Выберите вид страницы.');
    if ($mode==='tabs') {
        $tabs=sps_site_tab_records($post['tab_title'] ?? [],$post['tab_id'] ?? [],$post['tab_html'] ?? []);
        if (!$tabs) throw new RuntimeException('Добавьте хотя бы одну вкладку.');
        $record['page_tabs']=$tabs;
        unset($record['page_tabs_source_hash']);
    } else {
        if (!empty($post['tab_title'])) {
            $record['page_tabs']=sps_site_tab_records($post['tab_title'],$post['tab_id'] ?? [],$post['tab_html'] ?? []);
            $record['page_tabs_source_hash']=sps_article_hash($record['source_html']);
        } else {
            unset($record['page_tabs'],$record['page_tabs_source_hash']);
        }
    }
    $record['page_view']=$mode;
    return $record;
}
