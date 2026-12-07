<?php
// Internal companion of site-builder-admin.php; loaded by its existing entry.
function cms_structure_nested_placements(PDO $db,string $page): array {
    $rows=[];
    foreach(cms_query($db,cms_site_section_instance_relation_sql(true,$db).' ORDER BY ib.position,ib.id',[$page]) as $r) {
        $c=json_decode($r['config_json'],true,32,JSON_THROW_ON_ERROR);
        $view=$c['view']??'';
        if (!cms_presentation_has($view,'nested_groups')||!is_string($r['set_key'])||$r['set_key']==='') continue;
        $rows[]=['id'=>(int)$r['block_id'],'set'=>$r['set_key'],'type'=>$r['type_key'],'view'=>$view,
            'title'=>($c['title']??'')?:cms_t(cms_content_view_labels()[$view]),'display_variant'=>$c['display_variant']??null];
    }
    return $rows;
}
// A managed block has its own identity and placement ACL; the owner may
// select reusable sources or create independent definitions.
function cms_structure_add_forum_block(PDO $db,array $post): void {
    cms_transaction($db,static function(PDO $db) use($post) {
        $row=cms_structure_row($db,$post['section_uid']??null,$post['token']??null);
        cms_site_builder_add_instance_inside($db,$row['page_uid'],cms_plain_text($post['forum_title']??null,4096),$post);
    });
}
function cms_structure_create_subforum(PDO $db,array $post): void {
    cms_transaction($db,static function(PDO $db) use($post) {
        $row=cms_structure_row($db,$post['section_uid']??null,$post['token']??null);
        $parent=cms_content_key($post['parent_key']??null);
        $title=cms_plain_text($post['title']??null,4096);
        $key=cms_content_key($post['draft_key']??null);
        $kind=$post['node_kind']??'catalog';
        // Resolve the submitted parent within this page's forum blocks.
        // Never allow a parent catalog from another page.
        $groups=[];
        $instances=cms_structure_nested_placements($db,$row['page_uid']);
        foreach(cms_content_placement_groups_many($db,array_column($instances,'id'),cms_content_locale(),false) as $candidate)
            if (isset($candidate[$parent])) {$groups=$candidate;break;}
        if (!in_array($kind,['catalog','category'],true)||($groups[$parent]['kind']??null)!=='catalog'||$title===''
            ||!preg_match('/^sf_[a-f0-9]{32}$/D',$key)||!in_array($row['preset'],cms_presentation_capability_keys('section_instances',true),true))
            throw new DomainException(cms_t('mt_stale'));
        $old=cms_query($db,'SELECT parent_key,title,kind FROM core_content_sets WHERE set_key=?',[$key])->fetch();
        if ($old) {
            if ($old['parent_key']!==$parent||$old['title']!==$title||$old['kind']!==$kind) throw new DomainException(cms_t('mt_stale'));
            return;
        }
        cms_query($db,"INSERT INTO core_content_sets(set_key,parent_key,title,kind) VALUES(?,?,?,?)",[$key,$parent,$title,$kind]);
    });
}
function cms_structure_create(PDO $db,array $post,string $primary): string {
    $preset=cms_content_key($post['preset']??null);
    foreach(['title','address'] as $field)
        if (!is_string($post[$field]??null)) throw new InvalidArgumentException('Incomplete structure form.');
    return cms_transaction($db,static function(PDO $db) use($preset,$post,$primary) {
        $draft=cms_site_builder_model($db,$primary,$preset)['rows']['new-'.$preset]??null;
        if (!$draft) throw new DomainException('Structure definition unavailable.');
        $draft=array_replace($draft,array_intersect_key($post,array_fill_keys(['title','address','source_type','source_catalog'],true)));
        $draft['active']=0; // Create a configured draft, not an accidental publication.
        return cms_site_builder_apply_inside($db,['sections_complete'=>'1','sections'=>['new-'.$preset=>$draft]],$primary,true)[0];
    });
}
// Only the owner controller can call this command. A generic block save or
// model-provided action cannot opt into changing managed source identity.
function cms_structure_source_placements(PDO $db,string $uid): array {
    $out=[];
    foreach(cms_query($db,cms_site_section_instance_relation_sql(true,$db).' ORDER BY ib.position,ib.id',[$uid]) as $r) {
        $c=json_decode($r['config_json'],true,32,JSON_THROW_ON_ERROR);
        $out[]=['id'=>(int)$r['block_id'],'revision'=>(int)$r['revision'],'type'=>$r['type_key'],'set'=>$r['set_key'],
            'title'=>(string)($c['title']??$r['type_key'])];
    }
    return $out;
}
function cms_structure_rebind_sources_inside(PDO $db,array $post): array {
    if (!$db->inTransaction()) throw new LogicException('Managed source transaction required.');
    if (($post['confirm']??null)!=='1') throw new DomainException('Confirm source replacement.');
    // Take the writer lock before checking the reviewed source and revision.
    cms_revision_record_reserve_inside($db,'placement');
    $section=cms_structure_row($db,$post['section_uid']??null,$post['token']??null);
    $id=cms_input_integer($post['block_id']??null,1);$revision=cms_input_integer($post['revision']??null,1);
    $row=cms_query($db,'SELECT b.* FROM core_site_instances i JOIN core_page_blocks b ON b.id=i.block_id WHERE i.page_uid=? AND b.page_uid=i.page_uid AND b.id=? AND b.revision=?',[$section['page_uid'],$id,$revision])->fetch();
    if (!$row) throw new DomainException('Placement changed.');
    $type=cms_content_key($post['source_type']??null);$set=cms_content_key($post['source_catalog']??null);
    $definition=cms_content_type($db,$type);
    if (!$definition||!(int)$definition['enabled']||!cms_content_group_defined($db,$set,true)) throw new DomainException('Material source unavailable.');
    $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
    if ($config['type']===$type&&$config['set']===$set) return ['block_id'=>$id,'revision'=>$revision,'type'=>$type,'set'=>$set];
    $wasPublic=isset(cms_content_public_placements($db,[$id],false)[$id]);
    $config['type']=$type;$config['set']=$set;
    // Do not silently reset invalid fields, filters, pins or ordering. The
    // existing validator rejects incompatible settings; edit them explicitly.
    $input=['page_uid'=>$row['page_uid'],'module_id'=>'@content','block_id'=>$id,'revision'=>$revision,'position'=>(int)$row['position'],'config'=>$config];
    if ((int)$row['enabled']) $input['enabled']=1;
    cms_block_save_inside($db,$input,true);
    require_once __DIR__.'/operation-events.php';
    require_once __DIR__.'/owner.php';
    $owner=cms_owner_row($db);
    cms_core_event_append($db,'placements.sources.changed',$owner===null?null:(int)$owner['id'],(string)$id,$revision+1,time());
    if ($wasPublic||isset(cms_content_public_placements($db,[$id],false)[$id])) cms_core_public_catalog_changed($db);
    return ['block_id'=>$id,'revision'=>$revision+1,'type'=>$type,'set'=>$set];
}
function cms_structure_rebind_sources(PDO $db,array $post): array {
    return cms_transaction($db,static fn(PDO $db)=>cms_structure_rebind_sources_inside($db,$post));
}
function cms_structure_save_inside(PDO $db,array $post,string $primary): string {
    $uid=$post['section_uid']??null;$items=$post['sections']??null;
    if (!is_string($uid)||!preg_match('/^[a-f0-9]{32}$/D',$uid)||!is_array($items)||array_keys($items)!==[$uid]||!is_array($items[$uid]))
        throw new InvalidArgumentException('Select exactly one existing section.');
    $item=$items[$uid];
    return cms_site_builder_apply_inside($db,['sections_complete'=>'1','sections'=>[$uid=>$item]],$primary,true)[0];
}
function cms_structure_save(PDO $db,array $post,string $primary): string {
    return cms_transaction($db,static fn(PDO $db)=>cms_structure_save_inside($db,$post,$primary));
}
