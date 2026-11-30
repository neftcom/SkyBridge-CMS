<?php
// One fixed administration catalog. No request-derived include path.
function cms_core_admin_catalog(): array {
    return [
        'core_site_group'=>['site_builder'=>null,'theme_editor'=>['site-editor/theme-editor.php',true],'blocks'=>null,'components'=>null,'branding'=>null,'hosts'=>null,'translations'=>null],
        'core_content_group'=>['content_types'=>null,'content_groups'=>null,'content_records'=>null,'content_moderation'=>null],
        'core_access_group'=>['accounts'=>null,'access'=>null,'section_access'=>null],
        'core_storage_group'=>['file_settings'=>['file_manager/storage-settings.php',false],'file_upload'=>['file_manager/storage-settings.php',true],
            'text_files'=>['file_manager/text-files.php',true],'backups'=>null,'backup_files'=>['file_manager/backup-settings.php',true]],
        'core_editor_group'=>['editors'=>null],
        'core_ai_group'=>['ai_connections'=>['site-editor/settings.php',true],'ai_prompts'=>['site-editor/settings.php',true],
            'ai_research'=>['site-editor/research.php',true]],
        'core_index_group'=>['search'=>null,'sitemap'=>null],
        'services'=>['services'=>null,'diagnostics'=>['diagnostics/admin.php',true]]
    ];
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
        'core_site_group'=>'core','core_content_group'=>'materials','core_access_group'=>'accounts',
        'core_storage_group'=>'files','core_ai_group'=>'ai',default=>'setting'
    };
}
// Fieldsets preserve the full POST contract, including fields in collapsed groups.
function cms_admin_block_field_groups(array $fields): array {
    $groups=[
        'admin_selection'=>['type','set','entry','filter_text','order','sort_field','pin'],
        'content_view'=>['view','show_fields','preview_fields','detail_fields','preview_groups','detail_groups','navigation','card_width','image_position','image_field','date_field','grid_columns','scroll_height','field_labels','show_summary','show_type','show_date','show_author','size','display_filters','display_feed_links','display_submission','display_discussion','display_neighbors'],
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
