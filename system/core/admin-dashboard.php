<?php
require_once __DIR__.'/site-builder-admin.php';

function cms_admin_dashboard_sections(PDO $db): array {
    $items=[];$primary=cms_primary_origin();
    foreach (cms_site_builder_rows($db) as $uid=>$row) {
        $items[]=[
            'id'=>$uid,
            'title'=>html_entity_decode($row['title'],ENT_QUOTES|ENT_HTML5,'UTF-8'),
            'address'=>($row['host_origin']??$primary).$row['route_path'],
            'token'=>cms_function_policy_token($row),
            'active'=>(bool)($row['published']&&$row['enabled']),
            'available'=>(bool)$row['type_enabled'],
            'settings'=>cms_structure_url($row['preset'],['section_uid'=>$uid]),
        ];
    }
    return $items;
}
