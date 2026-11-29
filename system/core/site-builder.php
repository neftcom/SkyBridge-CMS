<?php
require_once __DIR__.'/content-presets.php';
require_once __DIR__.'/content-layout.php';
require_once __DIR__.'/content-feed-format.php';
require_once __DIR__.'/hosts.php';
require_once __DIR__.'/site-section-routes.php';
require_once __DIR__.'/pages.php';

// The builder is a facade over pages, blocks, type definitions and hosts.
function cms_site_builder_bool($value): int {
    if (!in_array($value,[0,1,'0','1'],true)) throw new InvalidArgumentException('Invalid section flag.');
    return (int)$value;
}
function cms_site_builder_address($mode,$slug,$host,string $primary): array {
    $primary=cms_origin_normalize($primary);
    if (!str_starts_with($primary,'https://')) throw new InvalidArgumentException('HTTPS required.');
    if (!is_string($slug)||!sps_page_slug_valid($slug)||sps_page_reserved_address($slug)||strtolower($slug)!==$slug)
        throw new InvalidArgumentException('Invalid or reserved section address.');
    if (!in_array($mode,['path','subdomain','domain'],true)||!is_string($host)) throw new InvalidArgumentException('Invalid route mode.');
    if ($mode==='path') {
        if ($host!=='') throw new InvalidArgumentException('A path must use the primary origin.');
        return [$slug,null];
    }
    $origin=cms_origin_normalize($host);
    if (!str_starts_with($origin,'https://')||$origin===$primary||$mode==='subdomain'&&!cms_host_is_subdomain($origin,$primary)||
        $mode==='domain'&&cms_host_is_subdomain($origin,$primary))
        throw new InvalidArgumentException('Select a distinct HTTPS origin matching the route mode.');
    return [$slug,$origin];
}
function cms_site_builder_rows(PDO $db): array {
    $rows=$db->query("SELECT s.*,p.slug,p.title,p.access,p.published,p.revision AS page_revision,
        b.enabled,b.position,b.config_json,b.revision AS block_revision,
        t.title AS type_title,t.enabled AS type_enabled,t.comments,t.moderated,t.allow_create,t.submit_moderated,t.revision AS type_revision,
        h.locale AS host_locale,h.revision AS host_revision,a.visibility,a.default_role,a.revision AS access_revision
        FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid JOIN core_page_blocks b ON b.id=s.block_id
        JOIN core_content_types t ON t.type_key=s.type_key JOIN core_content_access a ON a.type_key=s.type_key LEFT JOIN core_site_hosts h ON h.origin=s.host_origin
        ORDER BY p.position,p.uid")->fetchAll();
    return array_column($rows,null,'page_uid');
}
function cms_site_builder_token(array $row): string {
    return hash('sha256',json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function cms_site_builder_model(?PDO $db,string $primary,string $new=''): array {
    $rows=[];$used=[];$managed=[];
    if ($db) {
        $used=array_fill_keys(array_map('strtolower',$db->query('SELECT slug FROM core_pages')->fetchAll(PDO::FETCH_COLUMN)),true);
        foreach(cms_site_builder_rows($db) as $key=>$r) {
            $managed[$r['type_key']]=true;
            $c=json_decode($r['config_json'],true,32,JSON_THROW_ON_ERROR);
            $rows[$key]=['id'=>$key,'preset'=>$r['preset'],'token'=>cms_site_builder_token($r),
                'title'=>html_entity_decode($r['title'],ENT_QUOTES|ENT_HTML5,'UTF-8'),
                'slug'=>$r['slug'],'host'=>$r['host_origin']??'',
                'mode'=>$r['host_origin']===null?'path':(cms_host_is_subdomain($r['host_origin'],$primary)?'subdomain':'domain'),
                'locale'=>$r['host_locale']??cms_language_settings()['default'],'active'=>(int)((int)$r['published']&&(int)$r['enabled']),'type_enabled'=>(int)$r['type_enabled'],
                'records_url'=>'core.php?'.http_build_query(['view'=>'content_records','ctype'=>$r['type_key'],'cset'=>$r['set_key']]),
                'type_url'=>'core.php?'.http_build_query(['view'=>'content_types','ctype'=>$r['type_key']]),
                'access_url'=>'core.php?'.http_build_query(['view'=>'section_access','ctype'=>$r['type_key']]),
                'visibility'=>$r['visibility'],'default_role'=>$r['default_role'],'filter_text'=>$c['filter_text']??'','view'=>$c['view'],'size'=>$c['size'],'comment_size'=>$c['comment_size']??30,'show_fields'=>$c['show_fields']??0,
                'comments'=>$r['comments'],'moderated'=>$r['moderated'],'allow_create'=>$r['allow_create'],'submit_moderated'=>$r['submit_moderated']]+cms_content_layout_config($c)+cms_content_feed_config($c)+cms_content_order_config($c);
        }
    }
    $presets=cms_content_presets();$choices=[];$offerAll=!$rows;
    $definitions=$db?array_diff_key(cms_content_types($db,true),$managed):[];
    if ($db) {
        $presets=array_intersect_key($presets,$definitions)+array_fill_keys(array_keys($definitions),'list');
    }
    foreach($presets as $preset=>$mode) {
        $definition=$definitions[$preset]??null;
        $choices[$preset]=$definition?cms_content_type_title($definition):cms_t('ctype_'.$preset);
        if (!$offerAll&&$new!==$preset) continue;
        $stem=trim(preg_replace('/[^a-z0-9]+/','-',$preset),'-');
        if (sps_page_reserved_address($stem)) $stem='section-'.$stem;
        $slug=$stem;for($n=2;isset($used[strtolower($slug)]);$n++) $slug=$stem.'-'.$n;
        $rows['new-'.$preset]=['id'=>'new-'.$preset,'preset'=>$preset,'token'=>'','title'=>$choices[$preset],
            'slug'=>$slug,'host'=>'','mode'=>'path','locale'=>cms_language_settings()['default'],'active'=>0,
            'visibility'=>'public','default_role'=>'member','filter_text'=>'','view'=>$mode,'size'=>20,'comment_size'=>30,'show_fields'=>in_array($mode,['cards','table','feed','directory','documents','catalog','agenda'],true)?1:0,
            'comments'=>$definition['comments']??(in_array($preset,['forum','blog'],true)?1:0),'moderated'=>$definition['moderated']??1,'allow_create'=>$definition['allow_create']??($preset==='forum'?1:0),'submit_moderated'=>$definition['submit_moderated']??1]+cms_content_layout_config([])+cms_content_feed_config([])+cms_content_order_config(['order'=>$mode==='gallery'?'position':'newest']);
    }
    return ['rows'=>$rows,'presets'=>$choices,'primary'=>$primary,'views'=>array_map('cms_t',cms_content_view_labels()),'layout_enums'=>cms_content_layout_enums(),'languages'=>cms_languages()];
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
function cms_site_builder_apply_inside(PDO $db,array $input,string $primary,bool $single=false): array {
    if (!$db->inTransaction()) throw new LogicException('Section transaction required.');
    $rows=$input['sections']??[];
    if (($input['sections_complete']??null)!=='1'||!is_array($rows)) throw new InvalidArgumentException('Incomplete site builder form.');
    $existing=cms_site_builder_rows($db);$presets=array_diff_key(cms_content_types($db,true),array_fill_keys(array_column($existing,'type_key'),true));$out=[];
    if ($single?count($rows)!==1:(bool)array_diff_key($existing,$rows)) throw new DomainException('Section list changed. Reload the builder.');
    foreach($rows as $id=>$item) {
        if (!is_array($item)||!is_string($id)) throw new InvalidArgumentException('Invalid section.');
        $old=$existing[$id]??null;
        $preset=$old?$old['preset']:substr($id,4);
        if (!$old&&(!str_starts_with($id,'new-')||!isset($presets[$preset]))) throw new InvalidArgumentException('Unknown section.');
        if ($old&&(!is_string($item['token']??null)||!hash_equals(cms_site_builder_token($old),$item['token']))) throw new DomainException('Section changed. Reload the builder.');
        $active=cms_site_builder_bool($item['active']??null);
        if (!$old&&!$active&&!$single) continue;
        $pageActive=$old&&$single?(int)$old['published']:$active;
        $blockActive=$old&&$single?(int)$old['enabled']:$active;
        $title=cms_plain_text($item['title']??null,4096);
        if (preg_match('/\R/u',$title)) throw new InvalidArgumentException('Section title must be a single line.');
        $locale=cms_language($item['locale']??null);
        [$slug,$origin]=cms_site_builder_address($item['mode']??null,$item['slug']??null,$item['host']??null,$primary);
        if ($origin!==null&&$active&&$old&&(int)$old['access']!==1) throw new DomainException('The homepage of an independent host must be public.');
        $view=$item['view']??null;
        if (!is_string($view)||!isset(cms_content_view_labels()[$view])) throw new InvalidArgumentException('Unknown content view.');
        $size=cms_block_bounded_int($item['size']??null,1,200,20);$commentSize=cms_block_bounded_int($item['comment_size']??null,1,200,30);
        $show=cms_site_builder_bool($item['show_fields']??null);
        $visibility=cms_content_access_visibility($item['visibility']??null);
        $defaultRole=$item['default_role']??null;
        if (!in_array($defaultRole,['reader','member','blocked'],true)) throw new InvalidArgumentException('Invalid default role.');
        $flags=[];foreach(['comments','moderated','allow_create','submit_moderated'] as $f) $flags[$f]=cms_site_builder_bool($item[$f]??null);
        if (cms_query($db,'SELECT 1 FROM core_pages WHERE slug=? COLLATE NOCASE AND uid<>?',[$slug,$old['page_uid']??''])->fetchColumn()!==false)
            throw new DomainException('Section address already used.');
        if ($origin!==null&&$origin!==($old['host_origin']??null)&&cms_query($db,'SELECT 1 FROM core_site_hosts WHERE origin=?',[$origin])->fetchColumn()!==false)
            throw new DomainException('Host already registered.');
        if (!$old) {
            $uid=cms_site_builder_create_page($db,$slug,$title,$active);
            $created=cms_content_preset_create($db,$uid,['preset'=>$preset,'title'=>$title,'view'=>$view,'independent_type'=>1,'independent_catalog'=>1,'complete'=>'1']);
            $key=$created['type'];$set=$created['set'];$block=$created['block_id'];$config=[];
            $blockRevision=1;$position=0;$previousOrigin=null;
        } else {
            $uid=$old['page_uid'];$key=$old['type_key'];$set=$old['set_key'];$block=(int)$old['block_id'];
            $config=json_decode($old['config_json'],true,32,JSON_THROW_ON_ERROR);$blockRevision=(int)$old['block_revision'];
            $position=(int)$old['position'];$previousOrigin=$old['host_origin'];
            if (cms_query($db,"UPDATE core_pages SET slug=?,name=?,title=?,published=?,modified=?,revision=revision+1 WHERE uid=? AND revision=?",
                [$slug,cms_h($title),cms_h($title),$pageActive,time(),$uid,(int)$old['page_revision']])->rowCount()!==1) throw new DomainException('Section page changed.');
            cms_query($db,"UPDATE core_navigation_groups SET revision=revision+1 WHERE group_id IN (SELECT group_id FROM core_navigation_links WHERE page_uid=? AND label=?)",[$uid,html_entity_decode($old['title'],ENT_QUOTES|ENT_HTML5,'UTF-8')]);
            cms_query($db,"UPDATE core_navigation_links SET label=? WHERE page_uid=? AND label=?",[$title,$uid,html_entity_decode($old['title'],ENT_QUOTES|ENT_HTML5,'UTF-8')]);
        }
        // Type policies are shared by all placements of this section's type.
        cms_query($db,'UPDATE core_content_access SET visibility=?,default_role=?,revision=revision+1 WHERE type_key=?',[$visibility,$defaultRole,$key]);
        cms_query($db,'UPDATE core_content_types SET comments=?,moderated=?,allow_create=?,submit_moderated=?,revision=revision+1 WHERE type_key=?',
            [...array_values($flags),$key]);
        $config=array_replace($config,['type'=>$key,'set'=>$set,'view'=>$view,'title'=>$title,
            'size'=>$size,'comment_size'=>$commentSize,'show_fields'=>$show,'accept_entries'=>$flags['allow_create'],
            'order'=>$config['order']??($view==='gallery'?'position':'newest'),
            'filter_text'=>$item['filter_text']??($config['filter_text']??'')]);
        $config=array_replace($config,array_intersect_key($item,cms_content_layout_config([])+cms_content_feed_config([])+cms_content_order_config([])));
        $post=['page_uid'=>$uid,'module_id'=>'@content','block_id'=>$block,'revision'=>$blockRevision,'position'=>$position,'config'=>$config];
        if ($blockActive) $post['enabled']=1;
        cms_block_save_inside($db,$post);
        if ($origin!==null) {
            if ($origin===$previousOrigin) cms_query($db,'UPDATE core_site_hosts SET locale=?,revision=revision+1 WHERE origin=? AND home_uid=?',[$locale,$origin,$uid]);
            else cms_query($db,'INSERT INTO core_site_hosts(origin,locale,home_uid) VALUES(?,?,?)',[$origin,$locale,$uid]);
        }
        if ($old) cms_query($db,'UPDATE core_site_sections SET host_origin=? WHERE page_uid=?',[$origin,$uid]);
        else cms_query($db,'INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,host_origin) VALUES(?,?,?,?,?,?)',[$uid,$block,$preset,$key,$set,$origin]);
        if ($previousOrigin!==null&&$previousOrigin!==$origin) {
            cms_query($db,'DELETE FROM core_account_challenges WHERE origin=?',[$previousOrigin]);
            cms_query($db,'DELETE FROM core_user_sessions WHERE origin=?',[$previousOrigin]);
            cms_query($db,'DELETE FROM core_site_hosts WHERE origin=?',[$previousOrigin]);
        }
        if (!$active&&$origin!==null&&!$single) {
            cms_query($db,'DELETE FROM core_account_challenges WHERE origin=?',[$origin]);
            cms_query($db,'DELETE FROM core_user_sessions WHERE origin=?',[$origin]);
        }
        $out[]=$uid;
    }
    return $out;
}
function cms_site_builder_save(PDO $db,array $input,string $primary): array {
    return cms_transaction($db,static fn(PDO $db)=>cms_site_builder_apply_inside($db,$input,$primary));
}
