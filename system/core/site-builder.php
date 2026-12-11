<?php
require_once __DIR__.'/content-presets.php';
require_once __DIR__.'/content-layout.php';
require_once __DIR__.'/structure-functions.php';
require_once __DIR__.'/content-feed-format.php';
require_once __DIR__.'/structure-address.php';
require_once __DIR__.'/site-section-routes.php';
require_once __DIR__.'/pages.php';
require_once __DIR__.'/placement-write.php';
require_once __DIR__.'/admin-views.php';

// The builder is a facade over pages, blocks, type definitions and hosts.
function cms_site_builder_bool($value): int {
    if (!in_array($value,[0,1,'0','1'],true)) throw new InvalidArgumentException('Invalid section flag.');
    return (int)$value;
}
require_once __DIR__.'/site-builder-read.php';

function cms_site_builder_create_page(PDO $db,string $slug,string $title,int $enabled): string {
    $uid=bin2hex(random_bytes(16));$name=cms_h($title);
    cms_page_store_inside($db,$uid,0,['slug'=>$slug,'name'=>$name,'title'=>$name,'access'=>1,
        'published'=>$enabled,'sitemap'=>1,'modified'=>time(),'body_json'=>cms_content_page_empty_body()]);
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
        if ($old&&(!is_string($item['token']??null)||!hash_equals(cms_function_policy_token($old,$policy),$item['token']))) throw new DomainException('Section changed. Reload the builder.');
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
        $foldedSlug=cms_database_ascii_order_sql($db,'p.slug');
        if ($origin===null&&cms_query($db,"SELECT 1 FROM core_pages p WHERE $foldedSlug=? AND p.uid<>? AND NOT EXISTS(SELECT 1 FROM core_site_sections WHERE page_uid=p.uid)",[strtolower(substr($path,1)),$old['page_uid']??''])->fetchColumn()!==false)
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
            cms_page_store_inside($db,$uid,(int)$old['page_revision'],['slug'=>$slug,
                'name'=>(int)$old['shared_route']?$old['page_name']:cms_h($title),'title'=>(int)$old['shared_route']?$old['title']:cms_h($title),
                'published'=>$pageActive,'modified'=>time()]);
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
        if ($single&&!$old&&!array_key_exists('feed_modes',$item)) {
            $saved=cms_query($db,'SELECT config_json FROM core_page_blocks WHERE id=? AND page_uid=? AND revision=?',[$block,$uid,$blockRevision+1])->fetchColumn();
            if ($saved===false) throw new DomainException('Block changed.');
            $stored=json_decode($saved,true,32,JSON_THROW_ON_ERROR);$stored['feed_inherit']=['rss','json'];
            cms_placement_store_inside($db,$uid,'@content',$block,$blockRevision+1,['config'=>$stored]);
        }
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
