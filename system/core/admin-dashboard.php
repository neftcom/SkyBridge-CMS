<?php
// Overview uses the same section identifiers and catalogue filters as the editor.
function cms_admin_dashboard_sections(PDO $db,int $requested): array {
    $size=6;
    $total=(int)$db->query('SELECT count(*) FROM core_site_sections')->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));
    $page=max(1,min($requested,$pages));
    $rows=cms_query($db,"SELECT s.page_uid,s.preset,s.type_key,s.set_key,coalesce(nullif(p.title,''),p.name) AS title,
        p.published,b.enabled,t.enabled AS type_enabled
        FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid JOIN core_page_blocks b ON b.id=s.block_id
        JOIN core_content_types t ON t.type_key=s.type_key ORDER BY p.position,p.uid LIMIT ? OFFSET ?",[$size,($page-1)*$size]);
    $items=[];
    foreach ($rows as $row) {
        $items[]=['title'=>html_entity_decode($row['title'],ENT_QUOTES|ENT_HTML5,'UTF-8'),
            'active'=>(bool)($row['published']&&$row['enabled']&&$row['type_enabled']),
            'records'=>'core.php?'.http_build_query(['view'=>'content_records','ctype'=>$row['type_key'],'cset'=>$row['set_key']]),
            'settings'=>'core.php?'.http_build_query(['view'=>'site_builder','structure'=>$row['preset'],'section_uid'=>$row['page_uid']])];
    }
    return compact('items','total','pages','page');
}
