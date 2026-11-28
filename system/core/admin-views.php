<?php
// One fixed administration catalog. No request-derived include path.
function cms_core_admin_groups(): array {
    return [
        'core_site_group'=>['site_builder','blocks','components','branding','hosts','translations'],
        'core_content_group'=>['content_types','content_groups','content_records','content_moderation'],
        'core_access_group'=>['accounts','access','section_access'],
        'core_storage_group'=>['file_settings','file_upload','text_files','backups','backup_files'],
        'core_editor_group'=>['editors','ai_connections','ai_prompts'],
        'core_index_group'=>['search','sitemap'],
        'services'=>['services']
    ];
}
function cms_core_admin_views(): array {return array_merge(...array_values(cms_core_admin_groups()));}
function cms_core_admin_group(string $view): string {
    foreach(cms_core_admin_groups() as $group=>$views) if (in_array($view,$views,true)) return $group;
    throw new InvalidArgumentException('Unknown core administration view.');
}
function cms_core_admin_service(string $view): ?array {
    $read=['GET','HEAD'];$write=[...$read,'POST'];
    $services=[
        'file_settings'=>['file'=>'system/core/file_manager/storage-settings.php','methods'=>$read],
        'file_upload'=>['file'=>'system/core/file_manager/storage-settings.php','methods'=>$write],
        'text_files'=>['file'=>'system/core/file_manager/text-files.php','methods'=>$write],
        'backup_files'=>['file'=>'system/core/file_manager/backup-settings.php','methods'=>$write],
        'ai_connections'=>['file'=>'system/core/site-editor/settings.php','methods'=>$write],
        'ai_prompts'=>['file'=>'system/core/site-editor/settings.php','methods'=>$write]
    ];
    return $services[$view]??null;
}
