<?php
require_once __DIR__.'/content-layout.php';
// One fixed administration catalog. No request-derived include path.
function cms_core_admin_catalog(): array {
    return [
        'core_site_group'=>['site_builder'=>null,'content_types'=>null,'content_groups'=>null,'blocks'=>null,'components'=>null,'hosts'=>null,'translations'=>null],
        'core_content_group'=>['content_records'=>null],
        'core_access_group'=>['accounts'=>null,'access'=>null,'section_access'=>null],
        'core_storage_group'=>['file_settings'=>['file_manager/storage-settings.php',false],'file_upload'=>['file_manager/storage-settings.php',true],
            'text_files'=>['file_manager/text-files.php',true],'backups'=>null,'backup_files'=>['file_manager/backup-settings.php',true]],
        'core_editor_group'=>['theme_editor'=>['site-editor/theme-editor.php',true],'branding'=>null],
        'core_ai_group'=>['ai_connections'=>['site-editor/settings.php',true],'ai_prompts'=>['site-editor/settings.php',true],
            'ai_research'=>['site-editor/research.php',true]],
        'core_index_group'=>['search'=>null,'sitemap'=>null],
        'services'=>['editors'=>null,'services'=>null,'diagnostics'=>['diagnostics/admin.php',true]]
    ];
}
// A structure address is meaningful only on a controller that consumes its identity.
function cms_admin_section_scope(string $controller,$view): ?string {
    if ($controller==='/vid/bloks.php') return 'navigation';
    if ($controller!=='/vid/core.php'||!is_string($view)) return null;
    return match ($view) {
        'site_builder'=>'builder','blocks'=>'blocks','content_types','section_access'=>'type',
        default=>null
    };
}
function cms_core_admin_groups(): array {return array_map('array_keys',cms_core_admin_catalog());}
function cms_core_admin_views(): array {return array_merge(...array_values(cms_core_admin_groups()));}
function cms_core_admin_group(string $view): string {
    foreach(cms_core_admin_groups() as $group=>$views) if (in_array($view,$views,true)) return $group;
    throw new InvalidArgumentException('Unknown core administration view.');
}
// A controller has one functional navigation owner, independent of how it was linked.
function cms_core_admin_area(string $view): string {
    return match(cms_core_admin_group($view)) {
        'core_site_group'=>'core','core_content_group'=>'publications','core_editor_group'=>'theme_editor','core_access_group'=>'accounts',
        'core_storage_group'=>'files','core_ai_group'=>'ai',default=>'setting'
    };
}
// Fieldsets preserve the full POST contract, including fields in collapsed groups.
function cms_admin_block_field_groups(array $fields): array {
    $groups=[
        'admin_selection'=>['type','set','entry','filter_text','order','sort_field','pin'],
        'content_view'=>['view','display_variant','pagination_variant','show_fields','preview_fields','detail_fields','preview_groups','detail_groups','image_field','date_field','size',...array_keys(cms_content_layout_enums()),...array_keys(cms_content_field_flags())],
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
