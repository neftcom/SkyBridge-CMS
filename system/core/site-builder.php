<?php
require_once __DIR__.'/content-presets.php';
require_once __DIR__.'/content-layout.php';
require_once __DIR__.'/structure-functions.php';
require_once __DIR__.'/content-feed-format.php';
require_once __DIR__.'/structure-address.php';
require_once __DIR__.'/site-section-routes.php';
require_once __DIR__.'/pages.php';
require_once __DIR__.'/admin-views.php';

// The builder is a facade over pages, blocks, type definitions and hosts.
function cms_site_builder_bool($value): int {
    if (!in_array($value,[0,1,'0','1'],true)) throw new InvalidArgumentException('Invalid section flag.');
    return (int)$value;
}
function cms_site_builder_rows(PDO $db,?string $uid=null): array {
    $sql="SELECT s.*,p.sitemap,p.slug,p.name AS page_name,p.title,p.access,p.published,p.revision AS page_revision,".cms_site_section_shared_route_sql()." AS shared_route,
        b.enabled,b.position,b.config_json,b.revision AS block_revision,
        t.author_profile,t.title AS type_title,t.enabled AS type_enabled,t.comments,t.moderated,t.allow_create,t.submit_moderated,t.revision AS type_revision,
        h.locale AS host_locale,h.revision AS host_revision,a.visibility,a.default_role,a.revision AS access_revision,
        (".cms_placement_access_read_predicate('b.id')[0].") AS placement_public,
        EXISTS(SELECT 1 FROM core_page_blocks peer WHERE peer.module_id='@content' AND peer.id<>s.block_id
            AND (CASE WHEN json_valid(peer.config_json) THEN json_extract(peer.config_json,'$.type') END)=s.type_key) AS shared_type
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
function cms_site_builder_token(array $row,?array $policy=null): string {
    return hash('sha256',json_encode([$row,$policy??cms_function_policy()],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function cms_site_builder_columns(PDO $db,string $primary,string $defaultLocale,?string $uid=null,?array $policy=null): array {
    $rows=[];$siteLabel=cms_t('site');$policy??=cms_function_policy($db);
    foreach(cms_site_builder_rows($db,$uid) as $key=>$r) {
        $c=json_decode($r['config_json'],true,32,JSON_THROW_ON_ERROR);
        $rows[$key]=['id'=>$key,'preset'=>$r['preset'],'token'=>cms_site_builder_token($r,$policy),
            'title'=>in_array($r['preset'],cms_presentation_capability_keys('section_instances',true),true)&&($c['title']??'')!==''?$c['title']:html_entity_decode($r['title'],ENT_QUOTES|ENT_HTML5,'UTF-8'),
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
    $sql="WITH instances AS MATERIALIZED (".cms_site_section_instance_relation_sql().")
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
    if ($db) {
        $used=array_fill_keys(array_map('strtolower',$db->query("SELECT p.slug FROM core_pages p WHERE NOT EXISTS(SELECT 1 FROM core_site_sections WHERE page_uid=p.uid)
            UNION SELECT substr(route_path,2) FROM core_site_sections WHERE host_origin IS NULL")->fetchAll(PDO::FETCH_COLUMN)),true);
        $rows=cms_site_builder_columns($db,$primary,$defaultLocale);
    }
    ['definitions'=>$definitions,'presets'=>$presets,'choices'=>$choices]=cms_site_builder_choices($db);
    $offerAll=!$rows;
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
    return ['rows'=>$rows,'presets'=>$choices,'primary'=>$primary,'policy'=>$db?cms_function_policy($db):[],'views'=>array_map('cms_t',cms_content_view_labels()),'variant_fields'=>cms_block_variant_fields('core-content'),'layout_enums'=>cms_content_layout_enums(),'languages'=>cms_languages()];
}
function cms_site_builder_create_page(PDO $db,string $slug,string $title,int $enabled): string {
    $uid=bin2hex(random_bytes(16));$name=cms_h($title);
    $seed=cms_page_seed();$body=json_decode($seed['body_json'],true,32,JSON_THROW_ON_ERROR);$body['source_html']='';
    $pos=(int)$db->query('SELECT coalesce(max(position),-1)+1 FROM core_pages')->fetchColumn();
    cms_query($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,module,layout,sitemap,position,modified,body_json)
        VALUES(?,?,?,?,1,?,'no/module','def/template',1,?,?,?)",
        [$uid,$slug,$name,$name,$enabled,$pos,time(),json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
    $navPos=(int)$db->query("SELECT coalesce(max(position),-1)+1 FROM core_navigation_links WHERE group_id='gorizont'")->fetchColumn();
    if (cms_query($db,"SELECT 1 FROM core_navigation_groups WHERE group_id='gorizont' AND kind='links'")->fetchColumn()!==false) {
        cms_query($db,"INSERT INTO core_navigation_links(group_id,page_uid,label,position) VALUES('gorizont',?,?,?)",[$uid,$title,$navPos]);
        cms_query($db,"UPDATE core_navigation_groups SET revision=revision+1 WHERE group_id='gorizont'");
    }
    return $uid;
}
// Explicitly register an additional managed instance. General content
// presets remain ordinary blocks. All data and the membership share one commit.
function cms_site_builder_sources(PDO $db): array {
    $types=[];$catalogs=[];
    foreach(cms_content_types($db,true) as $key=>$type) $types[$key]=cms_content_type_title($type).' · '.$key;
    foreach(cms_content_sets($db) as $key=>$set) if ($set['kind']==='catalog')
        $catalogs[$key]=cms_text_version($set['title'],$set['title_i18n'],cms_locale(),4096).' · '.$key;
    return compact('types','catalogs');
}
// Empty source means create a definition. A nonempty source selects exactly
// that existing definition, without changing its ACL, rules or data.
function cms_site_builder_source_plan(string $preset,array $input): array {
    $type=array_key_exists('source_type',$input)?$input['source_type']:'';
    $set=array_key_exists('source_catalog',$input)?$input['source_catalog']:'';
    if (!is_string($type)||!is_string($set)) throw new InvalidArgumentException('Invalid structure source.');
    $out=['preset'=>$type===''?$preset:cms_content_key($type)];
    if ($type==='') $out['independent_type']=1;
    if ($set==='') $out['independent_catalog']=1;
    else $out['source_catalog']=cms_content_key($set);
    return $out;
}
function cms_site_builder_type_changes(array $row,array $rules,?int $profile=null,?string $visibility=null,?string $defaultRole=null): array {
    $rulesChanged=cms_content_rule_values($row)!==cms_content_rule_values($rules)||($profile!==null&&$profile!==(int)$row['author_profile']);
    $accessChanged=($visibility!==null&&$visibility!==$row['visibility'])||($defaultRole!==null&&$defaultRole!==$row['default_role']);
    if (!empty($row['shared_type'])&&($rulesChanged||$accessChanged)) throw new DomainException(cms_t('structure_shared_type'));
    return ['rules'=>$rulesChanged,'access'=>$accessChanged];
}
function cms_site_builder_add_instance_inside(PDO $db,string $uid,string $title,array $sources=[]): array {
    if (!$db->inTransaction()) throw new LogicException('Section transaction required.');
    $preset=cms_query($db,'SELECT preset FROM core_site_sections WHERE page_uid=?',[$uid])->fetchColumn();
    if (!in_array($preset,cms_presentation_capability_keys('section_instances',true),true))
        throw new DomainException(cms_t('request_rejected'));
    $created=cms_content_preset_create($db,$uid,['complete'=>'1','view'=>cms_content_presets()[$preset],
        'title'=>$title,'enabled'=>1]+cms_site_builder_source_plan($preset,$sources));
    cms_site_section_register_instance_inside($db,$created['block_id']);
    return $created;
}
function cms_site_builder_apply_inside(PDO $db,array $input,string $primary,bool $single=false): array {
    if (!$db->inTransaction()) throw new LogicException('Section transaction required.');
    $policy=cms_function_policy($db,true);
    $rows=$input['sections']??[];
    if (($input['sections_complete']??null)!=='1'||!is_array($rows)) throw new InvalidArgumentException('Incomplete site builder form.');
    $editing=$single&&count($rows)===1&&is_string(array_key_first($rows))&&!str_starts_with(array_key_first($rows),'new-');
    $existing=cms_site_builder_rows($db,$editing?array_key_first($rows):null);
    $presets=$editing?[]:cms_site_builder_definitions($db);
    $out=[];
    if ($single?count($rows)!==1:(bool)array_diff_key($existing,$rows)) throw new DomainException('Section list changed. Reload the builder.');
    foreach($rows as $id=>$item) {
        if (!is_array($item)||!is_string($id)) throw new InvalidArgumentException('Invalid section.');
        $old=$existing[$id]??null;
        $preset=$old?$old['preset']:substr($id,4);
        if (!$old&&(!str_starts_with($id,'new-')||!isset($presets[$preset]))) throw new InvalidArgumentException('Unknown section.');
        if ($old&&(!is_string($item['token']??null)||!hash_equals(cms_site_builder_token($old,$policy),$item['token']))) throw new DomainException('Section changed. Reload the builder.');
        $active=$old&&$single?(int)($old['published']&&$old['enabled']):cms_site_builder_bool($item['active']??null);
        if (!$old&&!$active&&!$single) continue;
        $pageActive=$old&&$single?(int)$old['published']:$active;
        if ($old&&(int)$old['shared_route']) $pageActive=max($pageActive,(int)$old['published']);
        $blockActive=$old&&$single?(int)$old['enabled']:$active;
        $title=cms_plain_text($item['title']??null,4096);
        if (preg_match('/\R/u',$title)) throw new InvalidArgumentException('Section title must be a single line.');
        $locale=cms_language($item['locale']??null);
        $address=cms_structure_address_parse($item['address']??null,$primary);
        $path=$address['path'];$origin=$address['origin']===cms_origin_normalize($primary)?null:$address['origin'];
        if ($origin===null&&$path==='/') throw new DomainException('The primary homepage already owns the root address.');
        $slug=$old['slug']??('section-'.bin2hex(random_bytes(16)));
        if ($origin!==null&&$path==='/'&&$active&&$old&&(int)$old['access']!==1) throw new DomainException('The homepage of an independent host must be public.');
        $view=$item['view']??null;
        if (!is_string($view)||!isset(cms_content_view_labels()[$view])) throw new InvalidArgumentException('Unknown content view.');
        $size=cms_block_bounded_int($item['size']??null,1,200,cms_collection_defaults()['size']);$commentSize=cms_block_bounded_int($item['comment_size']??null,1,200,cms_collection_defaults()['comment_size']);
        $show=cms_site_builder_bool($item['show_fields']??null);
        $visibility=cms_content_access_visibility($item['visibility']??null);
        $defaultRole=$item['default_role']??null;
        if (!in_array($defaultRole,['reader','member','blocked'],true)) throw new InvalidArgumentException('Invalid default role.');
        $flags=cms_content_rule_values($item);
        if (cms_query($db,"SELECT 1 FROM core_site_sections WHERE coalesce(host_origin,'')=? AND route_path=? AND page_uid<>?",[$origin??'',$path,$old['page_uid']??''])->fetchColumn()!==false)
            throw new DomainException('Section address already used.');
        if ($origin===null&&cms_query($db,"SELECT 1 FROM core_pages p WHERE '/'||p.slug=? COLLATE NOCASE AND p.uid<>? AND NOT EXISTS(SELECT 1 FROM core_site_sections WHERE page_uid=p.uid)",[$path,$old['page_uid']??''])->fetchColumn()!==false)
            throw new DomainException('Page address already used.');
        if (!$old) {
            $source=cms_site_builder_source_plan($preset,$item);
            $reuse=!isset($source['independent_type']);
            $uid=cms_site_builder_create_page($db,$slug,$title,$active);
            $created=cms_content_preset_create($db,$uid,['title'=>$title,'view'=>$view,'complete'=>'1']+$source);
            $key=$created['type'];$set=$created['set'];$block=$created['block_id'];$config=[];
            $blockRevision=1;$position=0;$previousOrigin=null;
        } else {
            if (array_key_exists('source_type',$item)||array_key_exists('source_catalog',$item)) throw new InvalidArgumentException('Placement source identity is immutable.');
            $reuse=false;
            $uid=$old['page_uid'];$key=$old['type_key'];$set=$old['set_key'];$block=(int)$old['block_id'];
            $config=json_decode($old['config_json'],true,32,JSON_THROW_ON_ERROR);$blockRevision=(int)$old['block_revision'];
            $position=(int)$old['position'];$previousOrigin=$old['host_origin'];
            if (cms_query($db,"UPDATE core_pages SET slug=?,name=?,title=?,published=?,modified=?,revision=revision+1 WHERE uid=? AND revision=?",
                [$slug,(int)$old['shared_route']?$old['page_name']:cms_h($title),(int)$old['shared_route']?$old['title']:cms_h($title),$pageActive,time(),$uid,(int)$old['page_revision']])->rowCount()!==1) throw new DomainException('Section page changed.');
            if (!(int)$old['shared_route']) {
            cms_query($db,"UPDATE core_navigation_groups SET revision=revision+1 WHERE group_id IN (SELECT group_id FROM core_navigation_links WHERE page_uid=? AND label=?)",[$uid,html_entity_decode($old['title'],ENT_QUOTES|ENT_HTML5,'UTF-8')]);
            cms_query($db,"UPDATE core_navigation_links SET label=? WHERE page_uid=? AND label=?",[$title,$uid,html_entity_decode($old['title'],ENT_QUOTES|ENT_HTML5,'UTF-8')]);
            }
        }
        // A reused definition is never modified as a side effect of creating
        // a placement. Existing shared definitions have one explicit global editor.
        if ($reuse) $flags=cms_content_rule_values(cms_content_type($db,$key));
        else {
            $changes=$old?cms_site_builder_type_changes($old,$flags,null,$visibility,$defaultRole):['rules'=>true,'access'=>true];
            if ($changes['access']) cms_query($db,'UPDATE core_content_access SET visibility=?,default_role=?,revision=revision+1 WHERE type_key=?',[$visibility,$defaultRole,$key]);
            if ($changes['rules']) cms_content_type_rules_write_inside($db,$key,$old?(int)$old['type_revision']:1,$flags);
        }
        $config=array_replace($config,['type'=>$key,'set'=>$set,'view'=>$view,'title'=>$title,
            'size'=>$size,'comment_size'=>$commentSize,'show_fields'=>$show,'accept_entries'=>$old?(int)($config['accept_entries']??0):$flags['allow_create'],
            'order'=>$config['order']??cms_content_typical_output($view)['order'],
            'filter_text'=>$item['filter_text']??($config['filter_text']??'')]);
        $config=array_replace($config,array_intersect_key($item,['display_variant'=>'','pagination_variant'=>'']+cms_content_layout_config([])+cms_content_feed_config([])+cms_content_order_config([])+cms_forum_order_config([])));
        if (array_key_exists('feed_modes',$item)) {
            if (array_key_exists('feed_format',$item)) throw new InvalidArgumentException(cms_t('request_rejected'));
            unset($config['feed_format']);$config['feed_modes']=$item['feed_modes'];
        }
        $post=['page_uid'=>$uid,'module_id'=>'@content','block_id'=>$block,'revision'=>$blockRevision,'position'=>$position,'config'=>$config];
        if ($blockActive) $post['enabled']=1;
        cms_block_save_inside($db,$post);
        if ($single&&!$old&&!array_key_exists('feed_modes',$item)) cms_query($db,"UPDATE core_page_blocks SET config_json=json_set(config_json,'$.feed_inherit',json(?)),revision=revision+1 WHERE id=?",
            [json_encode(['rss','json'],JSON_THROW_ON_ERROR),$block]);
        if ($origin!==null) cms_site_section_register_origin($db,$origin,$path,$uid,$locale,$old!==null&&$previousOrigin===$origin);
        if ($old) cms_query($db,'UPDATE core_site_sections SET host_origin=?,route_path=? WHERE page_uid=?',[$origin,$path,$uid]);
        else cms_query($db,'INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,host_origin,route_path) VALUES(?,?,?,?,?,?,?)',[$uid,$block,$preset,$key,$set,$origin,$path]);
        if ($previousOrigin!==null) cms_site_section_release_origin($db,$previousOrigin,$uid);
        $out[]=$uid;
    }
    return $out;
}
function cms_site_builder_save(PDO $db,array $input,string $primary): array {
    return cms_transaction($db,static fn(PDO $db)=>cms_site_builder_apply_inside($db,$input,$primary));
}
