<?php
require_once __DIR__.'/site-editor/article.php';
require_once dirname(__DIR__).'/page-composition.php';
require_once dirname(__DIR__).'/page-routes.php';
require_once dirname(__DIR__).'/site-templates.php';
require_once dirname(__DIR__).'/publication-links.php';
require_once __DIR__.'/locale.php';

function sps_site_h($value) {return cms_h($value);}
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
    $mode=$post['page_view']??null;
    if (!in_array($mode,['simple','tabs'],true)) throw new RuntimeException('Выберите вид страницы.');
    $prior=cms_page_authored_tabs($record);
    if (!$prior && isset($record['page_tabs'])) $prior=sps_page_tab_composition($pageId,$record['page_tabs']);
    $record['page_blocks']=sps_page_blocks_validate($post['page_blocks']??null);
    $vectors=sps_page_tab_vectors($post);
    $tabs=sps_site_tab_records($vectors['tab_title'],$vectors['tab_id'],$vectors['tab_html']);
    $tabs=sps_page_tabs_assign($pageId,$tabs,$prior,$vectors['tab_uid']);
    $tabs=sps_page_blocks_from_form($vectors,$tabs);
    if ($mode==='tabs' && !$tabs) throw new RuntimeException('Добавьте хотя бы одну вкладку.');
    unset($record['page_tabs_source_hash']);
    if ($tabs) {
        $record['page_tabs']=$tabs;
        if ($mode==='simple') $record['page_tabs_source_hash']=sps_article_hash($record['source_html']);
    } else unset($record['page_tabs']);
    $record['page_view']=$mode;
    $record['composition_version']=1;
    sps_page_composition_check($record);
    return $record;
}

function sps_site_tab_nav($id,$tabs,$active,?string $form=null): string {
    $links=[];$path=sps_site_page_path($id);
    foreach ($tabs as $tab) $links[]=['id'=>$tab['id'],'label'=>$tab['title'],
        'href'=>cms_local_path($path.'?tab='.rawurlencode($tab['id'])),'current'=>$tab['id']===$active];
    return sps_site_tab_fragment(['links'=>$links],$form);
}
function sps_site_tab_fragment(array $model,?string $form=null): string {
    require_once __DIR__.'/navigation-view.php';
    $root=cms_active_theme_root();
    // Themes written before the tab fragment received this HTML in the page model.
    if (!cms_theme_block_forms($root,'page-tabs')) $root=dirname(__DIR__,2).'/templates/base-minimal';
    $form=cms_theme_choose_form(cms_theme_block_forms($root,'page-tabs'),$form);
    return cms_site_widget_render($root,'page-tabs',$form,$model);
}
function sps_site_tab_body($id,array $active): string {
    sps_page_blocks_validate($active['blocks']??[]);
    return sps_site_tab_fragment(['html'=>sps_publication_local_media_html($active['html'])]);
}
