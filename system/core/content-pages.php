<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/pages.php';
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/site-section-routes.php';
require_once __DIR__.'/hosts.php';
require_once __DIR__.'/content-layout.php';

// Any ordinary content definition can use the same direct page service.
function cms_content_page_type_keys(): array {return ['page'];}
function cms_content_page_binding(PDO $db,string $entry): ?array {
    return cms_query($db,'SELECT p.uid,p.slug,p.access,p.published,p.sitemap,p.layout,p.revision,cp.presentation
        FROM core_content_pages cp JOIN core_pages p ON p.uid=cp.page_uid WHERE cp.entry_id=?',[cms_content_id($entry)])->fetch()?:null;
}
function cms_content_page_id(PDO $db,string $uid): ?string {
    $id=cms_query($db,'SELECT entry_id FROM core_content_pages WHERE page_uid=?',[$uid])->fetchColumn();
    return $id===false?null:$id;
}
function cms_content_page_bound(PDO $db,string $uid): bool {
    return cms_content_page_id($db,$uid)!==null;
}
function cms_content_page_empty_body(): string {
    $body=json_decode(cms_page_seed()['body_json'],true,32,JSON_THROW_ON_ERROR);
    $body['source_html']='';
    return json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}
function cms_content_page_bool($value): int {return cms_content_policy_flag($value);}
function cms_content_page_settings(array $input,?string $existingSlug=null): array {
    $slug=$input['slug']??null;$presentation=$input['presentation']??null;
    if (!is_string($slug)||!sps_page_slug_valid($slug)||($slug!==$existingSlug&&sps_page_reserved_address($slug,$GLOBALS['Config']->indexPage??'index'))||strtolower($slug)!==$slug)
        throw new InvalidArgumentException('Invalid or reserved page address.');
    if (!in_array($presentation,['standard','card'],true)) throw new InvalidArgumentException('Invalid page presentation.');
    $access=cms_content_revision($input['access']??null);
    if (!in_array($access,[0,1,2],true)) throw new InvalidArgumentException('Invalid page access.');
    $published=cms_content_page_bool($input['published']??null);
    $sitemap=cms_content_page_bool($input['sitemap']??null);
    $menu=cms_content_page_bool($input['menu']??null);
    $revision=cms_content_revision($input['revision']??null);
    return compact('slug','presentation','access','published','sitemap','menu','revision');
}
function cms_content_page_save_inside(PDO $db,string $id,array $input): string {
    if (!$db->inTransaction()) throw new LogicException('Typed page transaction required.');
    $id=cms_content_id($id);
    $entry=cms_content_entry($db,$id);
    if (!$entry) throw new DomainException('Content unavailable.');
    $old=cms_content_page_binding($db,$id);$c=cms_content_page_settings($input,$old['slug']??null);
    if (($old?(int)$old['revision']:0)!==$c['revision']) throw new DomainException('Page changed. Reload the editor.');
    $uid=$old['uid']??bin2hex(random_bytes(16));
    if (cms_query($db,'SELECT 1 FROM core_pages WHERE slug=? COLLATE NOCASE AND uid<>?',[$c['slug'],$uid])->fetchColumn()!==false)
        throw new DomainException('Page address already used.');
    if ($old) {
        if (sps_page_protected_address($old['slug'],$GLOBALS['Config']->indexPage??'index')&&($c['slug']!==$old['slug']||!$c['published']||$c['access']!==1))
            throw new DomainException('Choose another primary homepage first.');
        if ((!$c['published']||$c['access']!==1)&&cms_query($db,'SELECT 1 FROM core_site_hosts WHERE home_uid=?',[$uid])->fetchColumn()!==false)
            throw new DomainException('Select another public host homepage first.');
        if (cms_query($db,'UPDATE core_pages SET slug=?,access=?,published=?,sitemap=?,modified=?,revision=revision+1 WHERE uid=? AND revision=?',
            [$c['slug'],$c['access'],$c['published'],$c['sitemap'],time(),$uid,$c['revision']])->rowCount()!==1)
            throw new DomainException('Page changed.');
        cms_query($db,'UPDATE core_content_pages SET presentation=? WHERE page_uid=?',[$c['presentation'],$uid]);
    } else {
        $position=(int)$db->query('SELECT coalesce(max(position),-1)+1 FROM core_pages')->fetchColumn();
        cms_query($db,"INSERT INTO core_pages(uid,slug,name,title,description,access,published,module,layout,sitemap,position,modified,body_json)
            VALUES(?,?,'','','',?,?,'no/module','def/template',?,?,?,?)",
            [$uid,$c['slug'],$c['access'],$c['published'],$c['sitemap'],$position,time(),cms_content_page_empty_body()]);
        cms_query($db,'INSERT INTO core_content_pages(page_uid,entry_id,presentation) VALUES(?,?,?)',[$uid,$id,$c['presentation']]);
    }
    // A blank menu label follows the object title at read time.
    $link=cms_query($db,"SELECT id FROM core_navigation_links WHERE group_id='gorizont' AND page_uid=? AND label=''",[$uid])->fetchColumn();
    if ($c['menu']&&$link===false&&cms_query($db,"SELECT 1 FROM core_navigation_groups WHERE group_id='gorizont' AND kind='links'")->fetchColumn()!==false) {
        $position=(int)$db->query("SELECT coalesce(max(position),-1)+1 FROM core_navigation_links WHERE group_id='gorizont'")->fetchColumn();
        cms_query($db,"INSERT INTO core_navigation_links(group_id,page_uid,label,position) VALUES('gorizont',?,'',?)",[$uid,$position]);
        cms_query($db,"UPDATE core_navigation_groups SET revision=revision+1 WHERE group_id='gorizont'");
    } elseif (!$c['menu']&&$link!==false) {
        cms_query($db,'DELETE FROM core_navigation_links WHERE id=?',[$link]);
        cms_query($db,"UPDATE core_navigation_groups SET revision=revision+1 WHERE group_id='gorizont'");
    }
    return $uid;
}
// Removing an address archives the object first, so detaching a private
// page can never accidentally publish its object in an existing catalog.
function cms_content_page_remove(PDO $db,array $post): array {
    $id=cms_content_id($post['entry_id']??null);
    $revision=cms_content_revision($post['revision']??null,1);
    $pageRevision=cms_content_revision($post['page_revision']??null,1);
    if (($post['confirm_remove']??null)!=='1') throw new InvalidArgumentException('Confirm removal of the page address.');
    return cms_transaction($db,static function(PDO $db) use($id,$revision,$pageRevision) {
        $entry=cms_content_entry($db,$id);$page=cms_content_page_binding($db,$id);
        if (!$entry||!$page||(int)$entry['revision']!==$revision||(int)$page['revision']!==$pageRevision)
            throw new DomainException('Page changed.');
        $uid=$page['uid'];
        if (sps_page_protected_address($page['slug'],$GLOBALS['Config']->indexPage??'index')||
            cms_query($db,'SELECT 1 FROM core_site_hosts WHERE home_uid=?',[$uid])->fetchColumn()!==false)
            throw new DomainException('Choose another homepage first.');
        if (cms_query($db,'SELECT 1 FROM core_page_blocks WHERE page_uid=?',[$uid])->fetchColumn()!==false)
            throw new DomainException('Remove or relocate page blocks before deleting this address.');
        if (cms_query($db,"UPDATE core_content_entries SET state='archived',updated_at=?,revision=revision+1 WHERE entry_id=? AND revision=?",
            [time(),$id,$revision])->rowCount()!==1) throw new DomainException('Content changed.');
        cms_content_history_append($db,$id);
        cms_query($db,'UPDATE core_navigation_groups SET revision=revision+1 WHERE group_id IN (SELECT group_id FROM core_navigation_links WHERE page_uid=?)',[$uid]);
        cms_query($db,'DELETE FROM core_content_pages WHERE page_uid=?',[$uid]);
        if (cms_query($db,'DELETE FROM core_pages WHERE uid=? AND revision=?',[$uid,$pageRevision])->rowCount()!==1)
            throw new DomainException('Page changed.');
        return $entry;
    });
}
function cms_content_page_admin_model(PDO $db,?array $entry,string $key,bool $create=false): array {
    $binding=$entry?cms_content_page_binding($db,$entry['entry_id']):null;
    if (!$binding&&!$create) return ['enabled'=>false,'slug'=>'','presentation'=>'standard','access'=>1,'published'=>1,'sitemap'=>1,'menu'=>0,'revision'=>0];
    $model=$binding??['slug'=>'','presentation'=>'standard',
        'access'=>1,'published'=>1,'sitemap'=>1,'revision'=>0];
    $model['enabled']=true;
    $model['menu']=$binding?(int)(cms_query($db,"SELECT 1 FROM core_navigation_links WHERE group_id='gorizont' AND page_uid=? AND label=''",[$binding['uid']])->fetchColumn()!==false):0;
    return $model;
}
// The requested route and published content are checked independently.
function cms_content_page_entries_many(PDO $db,array $uids,string $locale,?int $actor=null): array {
    $out=[];
    [$read,$args]=cms_content_access_read_predicate('e.type_key',$actor);
    foreach(array_chunk(array_values(array_unique($uids)),400) as $batch) {
        $bind=implode(',',array_fill(0,count($batch),'?'));
        $sql='SELECT e.*,cp.presentation,cp.page_uid AS _page_uid'.cms_content_translation_columns(true).' FROM core_content_pages cp
            JOIN core_content_entries e ON e.entry_id=cp.entry_id JOIN core_content_types t ON t.type_key=e.type_key
            LEFT JOIN core_content_translations tr ON tr.entry_id=e.entry_id AND tr.locale=?
            WHERE cp.page_uid IN ('.$bind.") AND t.enabled=1 AND e.state='published' AND e.publish_at<=? AND ".cms_content_group_gate_sql().' AND '.$read;
        foreach(cms_query($db,$sql,[cms_language($locale),...$batch,time(),...$args]) as $row) {
            $uid=$row['_page_uid'];unset($row['_page_uid']);$out[$uid]=cms_content_localize_row($row);
        }
    }
    return $out;
}
function cms_content_page_entry(PDO $db,string $uid,string $locale,?int $actor=null): ?array {
    return cms_content_page_entries_many($db,[$uid],$locale,$actor)[$uid]??null;
}
// Public list membership cannot bypass the access/state of a canonical page.
function cms_content_page_public_gate(PDO $db,?int $actor=null): string {
    $allowed=$actor!==null&&cms_access_allowed($db,$actor,'page.restricted')?'1,2':'1';
    return "NOT EXISTS(SELECT 1 FROM core_content_pages cp JOIN core_pages pg ON pg.uid=cp.page_uid
        WHERE cp.entry_id=e.entry_id AND (pg.access NOT IN ($allowed) OR pg.published=0))";
}
// A direct address has precedence over collection placements. One query per
// bounded batch includes the translated title; all visibility gates remain live.
function cms_content_page_locations(PDO $db,array $ids,?string $locale=null,?int $actor=null): array {
    $ids=array_values(array_unique(array_map('cms_content_id',$ids)));if (!$ids) return [];
    [$read,$args]=cms_content_access_read_predicate('e.type_key',$actor);
    $allowed=$actor!==null&&cms_access_allowed($db,$actor,'page.restricted')?'1,2':'1';
    $title=$locale===null?'e.title':"coalesce(nullif(tr.title,''),e.title)";
    $join=$locale===null?'':' LEFT JOIN core_content_translations tr ON tr.entry_id=e.entry_id AND tr.locale=?';
    $bind=$locale===null?[]:[cms_language($locale)];$out=[];
    foreach(array_chunk($ids,400) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));
        foreach(cms_query($db,"SELECT cp.entry_id,p.slug,$title AS title,cp.page_uid FROM core_content_pages cp
            JOIN core_pages p ON p.uid=cp.page_uid JOIN core_content_entries e ON e.entry_id=cp.entry_id
            JOIN core_content_types t ON t.type_key=e.type_key$join WHERE cp.entry_id IN ($in) AND p.access IN ($allowed) AND p.published=1
            AND t.enabled=1 AND e.state='published' AND e.publish_at<=? AND ".cms_content_group_gate_sql().' AND '.$read,[...$bind,...$batch,time(),...$args]) as $row) {
            $id=$row['entry_id'];unset($row['entry_id']);
            $out[$id]=$row+['block'=>null,'host_origin'=>null,'section_uid'=>null,'route_path'=>null];
        }
    }
    return $out;
}
function cms_content_page_location(PDO $db,string $id,?string $locale=null,?int $actor=null): ?array {
    return cms_content_page_locations($db,[$id],$locale,$actor)[$id]??null;
}
function cms_content_location_href(array $location,string $id,string $locale): string {
    // Ordinary pages belong to the primary route namespace even when an
    // alias exposes the same slug or replaces the homepage. The route snapshot
    // already contains managed paths: formatting must not query the database.
    $foreign=($location['host_origin']??'')!==cms_site_section_host_key();
    $home=$GLOBALS['cms_host']['primary_home_slug']??$GLOBALS['Config']->indexPage??'index';
    $path=cms_content_placement_path($location,$home);
    if ($foreign) $path=($location['host_origin']??$GLOBALS['cms_host']['primary_origin']??cms_primary_origin()).$path;
    $params=$location['block']===null?[]:['pi_'.$location['block']=>$id];
    // Explicit locale preserves the chosen translation on every destination
    // and avoids a per-link read of the language settings record.
    $params['lang']=cms_language($locale);
    return $path.'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986).
        ($location['block']===null?'':'#block-'.$location['block']);
}
function cms_content_project_fields(array $fields,string $order,callable $resolve): array {
    $fields=cms_content_layout_select($fields,$order);
    foreach($fields as $key=>&$f) {
        if (cms_content_reference_type($f['field_type'])) {
            $links=[];
            foreach(cms_content_reference_ids($f['field_type'],$f['value']) as $id) {
                if ($link=$resolve($id)) $links[]=$link;
            }
            if (!$links) {unset($fields[$key]);continue;}
            // Never send hidden IDs, inaccessible titles or raw relation values to a template.
            $f['value']=implode("\n",array_column($links,'title'));
            if ($f['field_type']==='reference') $f['href']=$links[0]['href'];
            else $f['links']=$links;
        } elseif (cms_content_choice_type($f['field_type'])) {
            $f['value']=implode(', ',$f['choice_labels']);unset($f['choice_labels']);
        } elseif ($f['field_type']==='url') {
            $f['href']=cms_material_value('url',$f['value']);
        } elseif ($f['field_type']==='email') {
            $f['href']='mailto:'.cms_material_value('email',$f['value']);
        } elseif (cms_content_media_type($f['field_type'])) {
            $f['href']=cms_media_reference_key($f['value']);
        }
    }
    unset($f);return $fields;
}
// Authorization and host/locale routing are evaluated against the current DB.
// This cache is local to one projection, never reused after a write or across requests.
function cms_content_display_fields_many(PDO $db,array $entries,string $locale,?int $actor=null,string $order='*',bool $localOnly=false): array {
    $values=cms_content_values_many($db,$entries,true,false,$locale);$ids=[];
    // Resolve only selected public fields, not every stored relationship.
    foreach($values as $records) foreach($records as $fields)
        foreach(cms_content_layout_select($fields,$order) as $field)
            if (cms_content_reference_type($field['field_type']))
                foreach(cms_content_reference_ids($field['field_type'],$field['value']) as $id) $ids[$id]=true;
    $links=[];foreach(cms_content_public_locations($db,array_keys($ids),$locale,$localOnly,$actor,false,true) as $id=>$location)
        $links[$id]=['href'=>cms_content_location_href($location,$id,$locale),'title'=>$location['title']];
    foreach($values as &$records) foreach($records as &$fields) $fields=cms_content_project_fields($fields,$order,static fn($id)=>$links[$id]??null);
    unset($fields,$records);return $values;
}
function cms_content_display_fields(PDO $db,array $entry,string $locale,?int $actor=null,string $order='*'): array {
    return cms_content_display_fields_many($db,[$entry],$locale,$actor,$order)[$entry['type_key']][$entry['entry_id']]??[];
}
