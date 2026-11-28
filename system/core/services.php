<?php
// The distribution owns these services. Modules consume them, not replace them.
function cms_core_services(): array {
    return [
        'database'=>'storage','modules'=>'modules','pages'=>'pages','navigation'=>'navigation',
        'users'=>'accounts','access'=>'access','locale'=>'language','hosts'=>'hosts',
        'files'=>'files','wysiwyg'=>'wysiwyg','search'=>'search','sitemap'=>'sitemap',
        'ai'=>'ai_connections','backups'=>'backups','history'=>'history','security'=>'access'
    ];
}
function cms_core_package(string $id): bool {
    return in_array($id,['file_manager','site-editor'],true);
}
