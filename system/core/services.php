<?php
// The distribution owns these services. Modules consume them, not replace them.
function cms_core_services(): array {
    return [
        'database'=>'admin_database','modules'=>'modules','pages'=>'pages','navigation'=>'navigation',
        'users'=>'accounts','access'=>'access','locale'=>'language','hosts'=>'hosts',
        'files'=>'files','wysiwyg'=>'wysiwyg','search'=>'search','sitemap'=>'sitemap',
        'site_builder'=>'site_builder','typed_pages'=>'content_page','content'=>'content_records','content_types'=>'content_types','content_queries'=>'admin_query_service','content_views'=>'content_view','forms'=>'blocks','components'=>'components','branding'=>'branding','discussions'=>'content_comments','section_access'=>'section_access',
        'ai'=>'ai_connections','backups'=>'backups','history'=>'history','security'=>'access'
    ];
}
function cms_core_packages(): array {
    return ['file_manager','site-editor','content-blocks','mod.sitemap','diagnostics'];
}
function cms_core_package(string $id): bool {return in_array($id,cms_core_packages(),true);}
