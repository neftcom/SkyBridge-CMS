<?php
// Read-side site-builder projections; shared route and access contracts.
function cms_site_builder_rows(PDO $db,?string $uid=null): array {
    $type=cms_database_json_text_sql($db,'peer.config_json','type',true);
    $sql="SELECT s.*,p.sitemap,p.slug,p.name AS page_name,p.title,p.access,p.published,p.revision AS page_revision,".cms_site_section_shared_route_sql($db)." AS shared_route,
        b.enabled,b.position,b.config_json,b.revision AS block_revision,
        t.author_profile,t.title AS type_title,t.enabled AS type_enabled,t.comments,t.moderated,t.allow_create,t.submit_moderated,t.revision AS type_revision,
        h.locale AS host_locale,h.revision AS host_revision,a.visibility,a.default_role,a.revision AS access_revision,
        (".cms_placement_access_read_predicate('b.id')[0].") AS placement_public,
        EXISTS(SELECT 1 FROM core_page_blocks peer WHERE peer.module_id='@content' AND peer.id<>s.block_id
            AND ($type)=s.type_key) AS shared_type
        FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid JOIN core_page_blocks b ON b.id=s.block_id
        JOIN core_content_types t ON t.type_key=s.type_key JOIN core_content_access a ON a.type_key=s.type_key LEFT JOIN core_site_hosts h ON h.origin=s.host_origin ";
    $rows=cms_query($db,$sql.($uid===null?'ORDER BY p.position,p.uid':'WHERE s.page_uid=?'),$uid===null?[]:[$uid])->fetchAll();
    return array_column($rows,null,'page_uid');
}
function cms_structure_settings_links(array $row): array {
    $scope=['id'=>$row['page_uid'],'type_key'=>$row['type_key'],'preset'=>$row['preset']];
    return [
        'records_url'=>'core.php?'.http_build_query(['view'=>'content_records','ctype'=>$row['type_key'],'cset'=>$row['set_key']]),
        'type_url'=>cms_admin_structure_route_url('content_types',$scope),
        'access_url'=>cms_admin_structure_route_url('section_access',$scope)
    ];
}
function cms_site_builder_columns(PDO $db,string $primary,string $defaultLocale,?string $uid=null,?array $policy=null): array {
    $rows=[];$siteLabel=cms_t('site');$policy??=cms_function_policy($db);
    $instancePresets=cms_presentation_capability_keys('section_instances',true);
    foreach(cms_site_builder_rows($db,$uid) as $key=>$r) {
        $c=json_decode($r['config_json'],true,32,JSON_THROW_ON_ERROR);
        $rows[$key]=['id'=>$key,'preset'=>$r['preset'],'token'=>cms_function_policy_token($r,$policy),
            'title'=>in_array($r['preset'],$instancePresets,true)&&($c['title']??'')!==''?$c['title']:html_entity_decode($r['title'],ENT_QUOTES|ENT_HTML5,'UTF-8'),
            'address'=>($r['host_origin']??$primary).$r['route_path'],
            'locale'=>$r['host_locale']??$defaultLocale,'active'=>(int)((int)$r['published']&&(int)$r['enabled']),'type_enabled'=>(int)$r['type_enabled'],'placement_public'=>(bool)$r['placement_public'],'shared_type'=>(bool)$r['shared_type'],
            'author_profile'=>(int)$r['author_profile'],'page_access'=>(int)$r['access'],'location'=>$r['host_origin']??$siteLabel,'type_key'=>$r['type_key'],'block_id'=>(int)$r['block_id'],'set_key'=>$r['set_key'],
            'display_variant'=>$c['display_variant']??'','pagination_variant'=>$c['pagination_variant']??'',
            'feed_inherit'=>$c['feed_inherit']??[],'search_index'=>$c['search_index']??'auto','module_output'=>$c['module_output']??[],'sitemap'=>(int)$r['sitemap'],'visibility'=>$r['visibility'],'default_role'=>$r['default_role'],'accept_entries'=>(int)($c['accept_entries']??0),'filter_text'=>$c['filter_text']??'','view'=>$c['view'],'size'=>$c['size'],'comment_size'=>$c['comment_size']??30,'show_fields'=>$c['show_fields']??0,
            'comments'=>$r['comments'],'moderated'=>$r['moderated'],'allow_create'=>$r['allow_create'],'submit_moderated'=>$r['submit_moderated']]+cms_structure_settings_links($r)+cms_content_layout_config($c)+cms_content_feed_config($c)+cms_content_order_config($c)+cms_forum_order_config($c);
    }
    return $rows;
}
// Profile tabs are independent from the reusable source catalog. Preserve
// built-in and explicitly configured profiles, not incidental copied types.
function cms_site_builder_definitions(PDO $db): array {
    $builtins=cms_content_presets();$definitions=[];
    $sql="WITH instances AS MATERIALIZED (".cms_site_section_instance_relation_sql(false,$db).")
        SELECT t.*
        FROM core_content_types t WHERE t.enabled=1
        AND (t.type_key IN (".cms_presentation_sql_keys(array_keys($builtins)).") OR EXISTS(SELECT 1 FROM core_site_sections s WHERE s.preset=t.type_key)
            OR NOT EXISTS(SELECT 1 FROM instances i WHERE i.type_key=t.type_key))
        ORDER BY t.type_key";
    foreach($db->query($sql) as $row) {
        $definitions[$row['type_key']]=$row;
    }
    return $definitions;
}
// Use the same definition contract in navigation and creation.
function cms_site_builder_choices(?PDO $db): array {
    $definitions=$db?cms_site_builder_definitions($db):[];
    $presets=cms_content_presets();$choices=[];
    if ($db) $presets=array_intersect_key($presets,$definitions)+array_fill_keys(array_keys($definitions),'list');
    foreach($presets as $preset=>$mode) $choices[$preset]=isset($definitions[$preset])?cms_content_type_title($definitions[$preset]):cms_t('ctype_'.$preset);
    return compact('definitions','presets','choices');
}
// Opening the matrix needs no new address, draft or theme variant model.
// Tokens and projection use the same explicit policy snapshot.
function cms_site_builder_matrix_model(PDO $db,string $primary,?string $uid,array $policy): array {
    $rows=cms_site_builder_columns($db,$primary,cms_language_view_settings()['default'],$uid,$policy);
    $presets=$uid===null?cms_site_builder_choices($db)['choices']:[];
    return compact('rows','presets','policy');
}
function cms_site_builder_model(?PDO $db,string $primary,string $new=''): array {
    $rows=[];$used=[];
    $defaultLocale=cms_language_settings()['default'];
    $policy=$db?cms_function_policy($db):[];
    if ($db) $rows=cms_site_builder_columns($db,$primary,$defaultLocale,null,$policy);
    ['definitions'=>$definitions,'presets'=>$presets,'choices'=>$choices]=cms_site_builder_choices($db);
    $offerAll=!$rows;
    // Slug collision checks are only needed when offering a new structure.
    if($db&&($offerAll||isset($presets[$new]))) {
        $used=array_fill_keys(array_map('strtolower',$db->query("SELECT p.slug FROM core_pages p WHERE NOT EXISTS(SELECT 1 FROM core_site_sections WHERE page_uid=p.uid)
            UNION SELECT substr(route_path,2) FROM core_site_sections WHERE host_origin IS NULL")->fetchAll(PDO::FETCH_COLUMN)),true);
    }
    foreach($presets as $preset=>$mode) {
        $definition=$definitions[$preset]??null;
        if (!$offerAll&&$new!==$preset) continue;
        $stem=trim(preg_replace('/[^a-z0-9]+/','-',$preset),'-');
        if (sps_page_reserved_address($stem)) $stem='section-'.$stem;
        $slug=$stem;for($n=2;isset($used[strtolower($slug)]);$n++) $slug=$stem.'-'.$n;
        $rules=cms_structure_rule_defaults($preset);
        $rows['new-'.$preset]=['id'=>'new-'.$preset,'preset'=>$preset,'token'=>'','title'=>$choices[$preset],
            'address'=>'/'.$slug,'locale'=>$defaultLocale,'active'=>0,
            'visibility'=>'public','default_role'=>'member','filter_text'=>'']+array_intersect_key($definition??[],$rules)+$rules+cms_content_typical_output($mode)+cms_content_feed_config([])+cms_content_order_config([])+cms_forum_order_config([]);
    }
    return ['rows'=>$rows,'presets'=>$choices,'primary'=>$primary,'policy'=>$policy,'views'=>array_map('cms_t',cms_content_view_labels()),'variant_fields'=>cms_block_variant_fields('core-content'),'layout_enums'=>cms_content_layout_enums(),'languages'=>cms_languages(),'feedSourceChoices'=>$db?cms_content_collection_catalog($db):[]];
}
