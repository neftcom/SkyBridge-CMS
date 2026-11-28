<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/content-access.php';
require_once dirname(__DIR__).'/system/core/site-section-routes.php';
[$anonymous,$unused]=cms_content_access_read_predicate('e.type_key');
[$signed,$args]=cms_content_access_read_predicate('e.type_key',1);
echo json_encode(['mask'=>cms_content_access_sql(),'anonymous'=>$anonymous,'signed'=>$signed,
    'pages'=>cms_content_page_scope_public_sql(),'active'=>cms_site_section_active_sql(),
    'visible'=>cms_site_section_visible_sql(),'time'=>$args[1]],JSON_THROW_ON_ERROR);
