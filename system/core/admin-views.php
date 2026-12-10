<?php
require_once __DIR__.'/content-layout.php';
// One fixed administration catalog. No request-derived include path.
function cms_core_admin_catalog(): array {
    return [
        'core_site_group'=>['site_builder'=>null,'content_types'=>null,'content_groups'=>null,'blocks'=>null,'widgets'=>null,'visualizer'=>['visualizer/admin.php',true],'components'=>null,'hosts'=>null,'translations'=>null],
        'core_content_group'=>['content_records'=>null,'document_import'=>['document-import-admin.php',true],'document_vision'=>['site-editor/document-vision-admin.php',true],'document_prepare'=>['document-prepare-admin.php',false]],
        'core_access_group'=>['accounts'=>null,'access'=>null,'section_access'=>null],
        'core_storage_group'=>['file_settings'=>['file_manager/storage-settings.php',false],'file_upload'=>['file_manager/storage-settings.php',true],
            'text_files'=>['file_manager/text-files.php',true],'backup_files'=>['file_manager/backup-settings.php',true]],
        'core_editor_group'=>['theme_editor'=>['site-editor/theme-editor.php',true],'theme_manifest'=>['site-editor/theme-manifest.php',true],'branding'=>null],
        'core_ai_group'=>['ai_connections'=>['site-editor/settings.php',true],'ai_permissions'=>['site-editor/settings.php',true],'ai_prompts'=>['site-editor/settings.php',true],
            'ai_research'=>['site-editor/research.php',true]],
        'core_index_group'=>['search'=>null,'public_addresses'=>null,'feed_catalog'=>null],
        'applications'=>['editors'=>null],
        'services'=>['runtime'=>null,'services'=>null,'network_connections'=>['network-connections.php',true],'messaging_connections'=>['messaging-connections.php',true],'diagnostics'=>['diagnostics/admin.php',true],'backups'=>['file_manager/database-settings.php',true]]
    ];
}
// One deployment-owned declaration supplies scoped routing and navigation.
// A module cannot register a request-derived controller or URL here.
function cms_admin_structure_routes(): array {
    return [
        'site_builder'=>['core.php','site_builder','builder','settings',['structure'=>'@preset']],
        'functions'=>['core.php','site_builder','builder','structure_functions',['structure'=>'@functions']],
        'blocks'=>['core.php','blocks','blocks','blocks',[]],
        'navigation'=>['bloks.php',null,'navigation','navigation',[]],
        'public'=>[null,null,null,'site_link',[]],
        'content_types'=>['core.php','content_types','type','admin_form_settings',['ctype'=>'@type']],
        'section_access'=>['core.php','section_access','type','section_access',['ctype'=>'@type']]
    ];
}
function cms_admin_section_scope(string $controller,$view): ?string {
    foreach(cms_admin_structure_routes() as [$file,$route,$scope])
        if ($file!==null&&$controller==='/vid/'.$file&&($route===null||$route===$view)) return $scope;
    return null;
}
function cms_admin_structure_route_url(string $route,array $section): ?string {
    $spec=cms_admin_structure_routes()[$route]??null;
    if ($spec===null) throw new InvalidArgumentException('Unknown structure settings route.');
    [$file,$view,,$label,$params]=$spec;
    if ($file===null) return $section['address']??null;
    $query=$view===null?[]:['view'=>$view];
    foreach($params as $key=>$value) {
        $value=match($value){'@preset'=>$section['preset']??null,'@type'=>$section['type_key']??null,default=>$value};
        if (!is_string($value)||$value==='') return null;
        $query[$key]=$value;
    }
    $query['section_uid']=$section['id'];
    return $file.'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);
}
function cms_admin_structure_links(array $section): array {
    $links=[];
    foreach(cms_admin_structure_routes() as $id=>$spec) {
        $url=cms_admin_structure_route_url($id,$section);
        if ($url!==null) $links[$id]=[cms_t($spec[3]),$url];
    }
    // These are already resolved, allowed placements, not site-wide module settings.
    foreach($section['settings_blocks']??[] as $id=>$block)
        $links['block:'.$id]=[$block['label'],cms_admin_structure_route_url('blocks',$section).'&block_id='.(int)$id];
    return $links;
}
function cms_core_admin_groups(): array {return array_map('array_keys',cms_core_admin_catalog());}
function cms_core_admin_views(): array {return array_merge(...array_values(cms_core_admin_groups()));}
function cms_core_admin_group(string $view): string {
    foreach(cms_core_admin_groups() as $group=>$views) if (in_array($view,$views,true)) return $group;
    throw new InvalidArgumentException('Unknown core administration view.');
}
// A controller has one functional navigation owner, independent of how it was linked.
function cms_core_admin_area(string $view): string {
    if ($view==='backup_files') return 'index';
    if (in_array($view,['blocks','widgets','visualizer'],true)) return 'display';
    return match(cms_core_admin_group($view)) {
        'core_site_group'=>'core','core_content_group'=>'publications','core_editor_group'=>'theme_editor','core_access_group'=>'accounts',
        'core_storage_group'=>'files','core_ai_group'=>'ai','core_index_group'=>'discovery','applications'=>'applications',default=>'setting'
    };
}
// Fieldsets preserve the full POST contract, including fields in collapsed groups.
function cms_admin_block_field_groups(array $fields): array {
    $groups=[
        'admin_selection'=>['type','set','entry','filter_text','order','sort_field','pin','forum_order','forum_positions','source_scope','selection_sources','record_kind','selection_order'],
        'content_view'=>['view','display_variant','pagination_variant','selection_text','show_fields','preview_fields','detail_fields','preview_groups','detail_groups','image_field','date_field','size',...array_keys(cms_content_layout_enums()),...array_keys(cms_content_field_flags())],
        'content_component'=>['component_direction','component_align','component_gap','component_variant','component_size','component_color'],
        'content_form'=>['form_fields','form_phone_fields','form_audience','form_action','form_channel','form_reply_field','accept_entries','comment_size'],
        'content_feed_formats'=>['feed_format','feed_title','feed_description','feed_size','feed_text','feed_attachments','feed_order','feed_sources']
    ];
    $out=['settings'=>[]];
    foreach($groups as $label=>$keys) $out[$label]=[];
    foreach($fields as $field) {
        $group='settings';
        foreach($groups as $label=>$keys) if(in_array($field['key'],$keys,true)) {$group=$label;break;}
        $out[$group][]=$field;
    }
    return array_filter($out);
}
function cms_core_admin_service(string $view): ?array {
    foreach(cms_core_admin_catalog() as $views) if (isset($views[$view])) {
        [$file,$write]=$views[$view];
        return ['file'=>'system/core/'.$file,'methods'=>$write?['GET','HEAD','POST']:['GET','HEAD']];
    }
    return null;
}
