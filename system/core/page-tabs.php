<?php
require_once __DIR__.'/site-editor/article.php';
require_once dirname(__DIR__).'/page-composition.php';
require_once dirname(__DIR__).'/page-routes.php';
require_once dirname(__DIR__).'/site-templates.php';
require_once dirname(__DIR__).'/publication-links.php';
require_once __DIR__.'/locale.php';

function sps_site_h($value) {
    return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
// Page names never synthesize corporate tabs or bind records to old catalogs.
function sps_site_tabs($id,$record) {return cms_page_authored_tabs($record);}
function sps_site_public_tabs($id,array $record): array {return cms_page_authored_tabs($record);}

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
        require_once dirname(__DIR__).'/editor-html.php';
        sps_editor_html_validate($html);
        $tabs[]=['id'=>$id,'title'=>trim($title),'html'=>$html];$used[$id]=true;
    }
    return $tabs;
}
function sps_site_page_form_record($record,$post,$pageId='') {
    if (!isset($post['page_view'])) return $record;
    $prior=sps_site_tabs($pageId,$record);
    if (!$prior && isset($record['page_tabs'])) $prior=sps_page_tab_composition($pageId,$record['page_tabs']);
    $prior=sps_page_tabs_identify($pageId,$prior);
    if (array_key_exists('page_blocks',$post)) $record['page_blocks']=sps_page_blocks_validate($post['page_blocks']);
    $mode=$post['page_view'];
    if (!in_array($mode,['simple','tabs'],true)) throw new RuntimeException('Выберите вид страницы.');
    if ($mode==='tabs') {
        $tabs=sps_site_tab_records($post['tab_title'] ?? [],$post['tab_id'] ?? [],$post['tab_html'] ?? []);
        if (!$tabs) throw new RuntimeException('Добавьте хотя бы одну вкладку.');
        $tabs=sps_page_tabs_assign($pageId,$tabs,$prior,$post['tab_uid'] ?? null);
        $record['page_tabs']=sps_page_blocks_from_form($post,$tabs,$prior);
        unset($record['page_tabs_source_hash']);
    } else {
        if (!empty($post['tab_title'])) {
            $tabs=sps_site_tab_records($post['tab_title'],$post['tab_id'] ?? [],$post['tab_html'] ?? []);
            $tabs=sps_page_tabs_assign($pageId,$tabs,$prior,$post['tab_uid'] ?? null);
            $record['page_tabs']=sps_page_blocks_from_form($post,$tabs,$prior);
            $record['page_tabs_source_hash']=sps_article_hash($record['source_html']);
        } else {
            unset($record['page_tabs'],$record['page_tabs_source_hash']);
        }
    }
    $record['page_view']=$mode;
    $record['composition_version']=1;
    $record['page_blocks'] ??= [];
    sps_page_composition_check($record);
    return $record;
}

function sps_site_tab_nav($id,$tabs,$active) {
    $html='<nav class="sps-tabs" aria-label="'.cms_h(cms_t('pages')).'">';
    foreach ($tabs as $tab) {
        $html.='<a data-page-tab="'.sps_site_h($tab['id']).'" href="'.cms_h(cms_local_path(sps_site_page_path($id).'?tab='.rawurlencode($tab['id']))).'"'
            .($tab['id']===$active?' aria-current="page"':'').'>'.sps_site_h($tab['title']).'</a>';
    }
    return $html.'</nav>';
}
// Common content renderer for the live tab and the read-only editorial preview.
function sps_site_tab_body($id,array $active): string {
    sps_page_blocks_validate($active['blocks']??[]);
    return '<div class="sps-prose">'.sps_publication_local_media_html($active['html']).'</div>';
}
