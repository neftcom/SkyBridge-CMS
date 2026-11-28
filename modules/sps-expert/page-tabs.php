<?php
require_once dirname(__DIR__).'/site-editor/article.php';
require_once __DIR__.'/section-seeds.php';
require_once dirname(__DIR__,2).'/system/page-composition.php';
require_once dirname(__DIR__,2).'/system/page-routes.php';
require_once dirname(__DIR__,2).'/system/competencies.php';
require_once dirname(__DIR__).'/publication/output-settings.php';
require_once dirname(__DIR__,2).'/system/site-templates.php';

function sps_site_h($value) {
    return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function sps_site_tabs($id,$record) {
    if (array_key_exists('composition_version',$record)) {
        sps_page_composition_check($record);
        return $record['page_view']==='tabs'?$record['page_tabs']:[];
    }
    if (sps_site_is_generic()) {
        // Old imported content can have authored tabs, but must never acquire
        // the former corporate site's synthetic composition.
        if (($record['page_view'] ?? '')!=='tabs') return [];
        $tabs=$record['page_tabs'] ?? [];
        if (!is_array($tabs) || !array_is_list($tabs)) throw new RuntimeException('Повреждены вкладки страницы.');
        foreach ($tabs as &$tab) {
            $tab['blocks']=sps_page_blocks_validate($tab['blocks'] ?? []);
            $tab['appearance']='standard';
        }
        unset($tab);return $tabs;
    }
    if (isset($record['page_view'])) {
        if ($record['page_view']!=='tabs') return [];
        $tabs=$record['page_tabs'] ?? [];
        if ($id==='company' && empty($record['company_documents_configured']) && !in_array('documents',array_column($tabs,'id'),true))
            $tabs[]=['id'=>'documents','title'=>'Документы','html'=>''];
        // Corporate licenses belong in the central document catalog. Drop only the
        // recognized legacy duplicate from the authored document tab, not other content.
        if ($id==='company') foreach ($tabs as &$entry) {
            if ($entry['id']==='documents' || $entry['id']==='about')
                $entry['html']=sps_site_without_legacy_licenses($entry['html']);
        }
        unset($entry);
        return sps_page_tab_composition($id,$tabs);
    }
    if ($id==='publications') {
        $labels=['news'=>'Новости','jobs'=>'Наши работы','scientific'=>'Научная деятельность','events'=>'Анонсы'];
        $rows=[];
        foreach ($labels as $key=>$label) $rows[]=['id'=>$key,'title'=>$label,'html'=>''];
        return sps_page_tab_composition($id,$rows);
    }
    if (!in_array($id,['company','laboratory','expertise'],true)) return [];
    return sps_page_tab_composition($id,sps_site_section_seed($id,sps_article_html($record)));
}

// Public output can hide a section without changing stored tabs or editor forms.
function sps_site_public_tabs($id,array $record): array {
    if (sps_site_is_generic()) return cms_page_authored_tabs($record);
    // The base theme displays authored composition only. A page name by itself
    // must not synthesize a company-specific tab or block in a fresh site.
    if (sps_site_theme_minimal() && !array_key_exists('composition_version',$record)) {
        $tabs=($record['page_view'] ?? '')==='tabs'?($record['page_tabs'] ?? []):[];
        if (!is_array($tabs)) throw new RuntimeException('Повреждены вкладки страницы.');
        foreach ($tabs as &$tab) {
            $tab['blocks']=sps_page_blocks_validate($tab['blocks'] ?? []);
            $tab['appearance']='standard';
        }
        unset($tab);
    } else $tabs=sps_site_tabs($id,$record);
    if ($id!=='publications') return $tabs;
    $state=sps_publication_output();$keys=sps_publication_sections();
    return array_values(array_filter($tabs,static fn($tab)=>!isset($keys[$tab['id']]) || sps_publication_showcase_enabled($tab['id'],$state)));
}

// Unique implementation name: the previous release declares
// sps_site_services_detail in sections.php. A partial update must not redeclare it.
function sps_site_service_catalog_html(): string {
    try {
        $page=Page::find('services');
        if (!$page || $page->show!=='1' || $page->module!=='no/module') return '';
        $record=sps_article_read(sps_data_path('pages/page_services.dat'));
        if (($record['page_view'] ?? 'simple')!=='simple') return '';
        $source=sps_article_html($record);
        if (!function_exists('sps_competence_services_html'))
            return sps_competence_public_html($source,true);
        return sps_competence_services_html($source,sps_competence_catalog(),in_array('competencies',$record['page_blocks'] ?? [],true));
    } catch (Throwable $error) {
        error_log('SPS: service catalog unavailable: '.get_class($error).' in '.basename($error->getFile()).':'.$error->getLine());
        return '';
    }
}

// Resolve generated links against the editor's actual tab IDs and anchors.
function sps_site_tab_link($id,$tab,$anchor='') {
    return sps_site_tab_links($id,$tab,[$anchor])[$anchor] ?? '';
}
// Resolve several anchors against one rendered tab (the homepage service links).
function sps_site_tab_links($id,$tab,array $anchors): array {
    if (!$anchors) return [];
    static $lookup=[];
    if (!array_key_exists($id,$lookup)) {
        $lookup[$id]=[];
        try {
            if (Page::find($id)?->show==='1') {
                $record=sps_article_read(sps_data_root().'/pages/page_'.$id.'.dat');
                $lookup[$id]=sps_site_public_tabs($id,$record);
            }
        } catch (Throwable $error) {
            error_log('SPS: optional tab links unavailable: '.get_class($error).' in '.basename($error->getFile()).':'.$error->getLine());
        }
    }
    foreach ($lookup[$id] as $entry) {
        if ($entry['id']!==$tab) continue;
        $path=sps_site_page_path($id).'?tab='.rawurlencode($tab);
        $html='';
        if (array_filter($anchors,static fn($anchor)=>$anchor!=='')) {
            $legacy=($id==='company' && $tab==='services') || $id==='services';
            try {
                if (in_array('competencies',$entry['blocks'] ?? [],true)) {
                    $extra=sps_competence_missing_html($entry['html'],sps_competence_catalog(),$legacy,$html);
                    $html.=$extra;
                } else $html=sps_competence_public_html($entry['html'],$legacy);
                if (in_array('services-detail',$entry['blocks'] ?? [],true)) $html.=sps_site_service_catalog_html();
            } catch (Throwable $error) {
                // A broken optional anchor must not make the whole homepage fail.
                $html='';
                error_log('SPS: optional tab anchors unavailable: '.get_class($error).' in '.basename($error->getFile()).':'.$error->getLine());
            }
        }
        $links=[];
        foreach ($anchors as $anchor)
            $links[$anchor]=$path.($anchor!=='' && preg_match('~\bid\s*=\s*(["\x27])'.preg_quote($anchor,'~').'\1~i',$html)?'#'.rawurlencode($anchor):'');
        return $links;
    }
    return array_fill_keys($anchors,'');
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
        require_once dirname(__DIR__,2).'/system/editor-html.php';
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
// Explicit one-time conversion. Keep original source_html, SEO, layout, and history lineage.
function sps_site_migrate_page_record(string $id,array $record): array {
    if (array_key_exists('composition_version',$record)) {
        sps_page_composition_check($record);
        return $record;
    }
    $tabs=sps_site_tabs($id,$record);
    $record['page_view']=$tabs?'tabs':'simple';
    if ($tabs) $record['page_tabs']=$tabs;
    elseif (!empty($record['page_tabs'])) $record['page_tabs']=sps_page_tab_composition($id,$record['page_tabs']);
    $record['page_blocks'] ??= [];
    $record['composition_version']=1;
    sps_page_composition_check($record);
    return $record;
}
