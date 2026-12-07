<?php
require_once __DIR__.'/content-admin.php';
require_once __DIR__.'/content-access.php';
require_once __DIR__.'/content-media.php';
require_once __DIR__.'/content-submit.php';
require_once __DIR__.'/placement-write.php';

// Management is separate from the owner panel. Only scoped actions are
// accepted here; arbitrary owner operations, account grants, and page
// routes cannot be posted through this service.
function cms_content_manage_types(PDO $db,int $actor): array {
    $out=[];
    $sql='SELECT t.type_key,t.title,t.title_i18n,m.permissions AS mask FROM core_content_types t
        JOIN ('.cms_content_access_query(null).') m ON m.type_key=t.type_key
        WHERE (m.permissions&32)<>0 AND (m.permissions&28)<>0 ORDER BY t.type_key';
    foreach(cms_query($db,$sql,[$actor,time()]) as $type)
        $out[$type['type_key']]=['title'=>cms_content_type_title($type),'mask'=>(int)$type['mask']];
    return $out;
}
function cms_content_manage_session(PDO $db,int $actor): void {
    if (cms_account_session_actor($db)!==$actor) throw new DomainException('Access denied.');
}
function cms_content_manage_entry(PDO $db,string $type,$id): array {
    $entry=cms_content_entry($db,cms_content_id($id));
    if (!$entry||$entry['type_key']!==$type) throw new DomainException('Access denied.');
    return $entry;
}
// The managed instance is a block, not a type. The U2.1 relation is the
// authority for membership; a normal projection is not a settings target.
// A local policy narrows the type grant independently for each placement.
function cms_content_manage_placements(PDO $db,int $actor,?int $id=null): array {
    require_once __DIR__.'/site-section-routes.php';
    $sql='WITH instances AS ('.cms_site_section_instance_relation_sql(false,$db).'), masks AS ('.cms_content_access_query(null).'), local_masks AS ('.cms_placement_access_query(null).')
        SELECT i.block_id AS id,i.revision,i.page_uid,i.type_key,i.config_json,s.route_path,
            s.host_origin,i.primary_id,p.title FROM instances i JOIN masks m ON m.type_key=i.type_key LEFT JOIN local_masks l ON l.block_id=i.block_id
        JOIN core_site_sections s ON s.page_uid=i.page_uid JOIN core_pages p ON p.uid=i.page_uid
        WHERE i.enabled=1 AND (m.permissions & coalesce(l.permissions,63) & 48)=48'.($id===null?'':' AND i.block_id=?').' ORDER BY p.position,p.uid,i.position,i.block_id';
    $now=time();$args=[$actor,$now,$actor,$now];if ($id!==null) $args[]=$id;
    $out=[];
    foreach(cms_query($db,$sql,$args) as $row) {
        $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        $block=(int)$row['id'];$label=$config['title']??'';
        if ($label==='') $label=html_entity_decode(strip_tags($row['title']),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $out[$block]=['id'=>$block,'revision'=>(int)$row['revision'],'page_uid'=>$row['page_uid'],
            'type_key'=>$row['type_key'],'title'=>$label,'address'=>($row['host_origin']??'').$row['route_path'].($block===(int)$row['primary_id']?'':'#block-'.$block),
            'accept_entries'=>(int)($config['accept_entries']??0),'config'=>$config];
    }
    return $out;
}
function cms_content_placement_submission_choice(array $placement,int $id,int $revision,int $accept): int {
    if ($id!==$placement['id']||$revision!==$placement['revision']) throw new DomainException('Placement changed.');
    return cms_content_policy_flag($accept);
}
function cms_content_manage_placement_inside(PDO $db,int $actor,int $id,int $revision,int $accept): array {
    if (!$db->inTransaction()) throw new LogicException('Scoped management transaction required.');
    $block=cms_content_manage_placements($db,$actor,$id)[$id]??null;
    if ($block===null) throw new DomainException('Access denied.');
    $accept=cms_content_placement_submission_choice($block,$id,$revision,$accept);
    if ($accept!==$block['accept_entries']) {
        $config=$block['config'];$config['accept_entries']=$accept;
        cms_content_submission_change($db,$block['config'],$config);
        cms_placement_store_inside($db,$block['page_uid'],'@content',$id,$revision,['config'=>$config],1);
        ++$revision;
    }
    return ['block_id'=>$id,'revision'=>$revision,'accept_entries'=>$accept];
}
function cms_content_manage_type_rules_inside(PDO $db,int $actor,string $type,int $revision,array $rules): array {
    if (!$db->inTransaction()) throw new LogicException('Scoped management transaction required.');
    $key=cms_content_key($type);
    cms_content_access_require($db,$actor,$key,'settings');
    if (array_diff_key($rules,cms_content_rule_labels())) throw new InvalidArgumentException('Unknown type rule.');
    $rules=cms_content_rule_values($rules);
    cms_content_type_rules_write_inside($db,$key,$revision,$rules);
    return ['type_key'=>$key,'revision'=>$revision+1,'rules'=>$rules];
}
function cms_content_manage_action_inside(PDO $db,int $actor,string $type,string $action,array $post): array {
    if (!$db->inTransaction()) throw new LogicException('Scoped management transaction required.');
    if (($post['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete form.');
    $key=cms_content_key($type);
    if (!in_array($action,['scope_moderate_entry','scope_moderate_comment','scope_edit_entry'],true))
        throw new InvalidArgumentException('Unknown management action.');
    cms_content_access_require($db,$actor,$key,$action==='scope_edit_entry'?'edit':'moderate');
    return cms_content_manage_object_inside($db,$key,$action,$post);
}
// Both entry points authorize the actor before changing the same revision.
function cms_content_manage_object_inside(PDO $db,string $key,string $action,array $post): array {
    if (!$db->inTransaction()) throw new LogicException('Content transaction required.');
    $entry=cms_content_manage_entry($db,$key,$post['entry_id']??null);$id=$entry['entry_id'];
    if ($action==='scope_edit_comment') {
        $number=cms_content_revision($post['comment_id']??null,1);
        $revision=cms_content_revision($post['revision']??null,1);
        $reply=cms_query($db,'SELECT entry_id FROM core_content_entries WHERE thread_id=? AND reply_no=? AND revision=?',[$id,$number,$revision])->fetchColumn();
        $value=cms_content_plain_input(cms_content_input_fields(CMS_CONTENT_REPLY_PROFILE),['body'=>$post['body']??null]);
        if (!$reply) throw new DomainException('Content changed.');
        cms_revision_record_write_inside($db,'material',['entry_id'=>$reply,'type_key'=>$key,'thread_id'=>$id],$revision,['body'=>$value['body'],'updated_at'=>time()]);
        cms_content_history_append($db,$reply);
        return [];
    }
    if (!in_array($action,['scope_moderate_entry','scope_moderate_comment','scope_edit_entry'],true)) throw new DomainException('Unknown command.');
    if ($action!=='scope_edit_entry') cms_content_moderate($db,$action==='scope_moderate_entry'?'entry':'comment',$post);
    else {
        $revision=cms_content_revision($post['revision']??null,1);
        $schema=cms_content_revision($post['type_revision']??null,1);
        if ($revision!==(int)$entry['revision']) throw new DomainException('Content changed.');
        $fields=cms_content_active_fields($db,$key);
        $current=array_column(cms_content_values($db,$key,$id),'value','field_key');
        $values=array_replace(array_fill_keys(array_keys($fields),''),array_intersect_key($current,$fields));
        // A delegated editor may edit public scalar characteristics, but
        // does not acquire the global file manager or hidden references.
        $editable=cms_content_scoped_fields($fields);
        $input=$post['values']??[];
        if (!is_array($input)||array_diff_key($input,$editable)||array_diff_key($editable,$input))
            throw new InvalidArgumentException('Incomplete content fields.');
        $values=array_replace($values,$input);
        $body=$post['body']??null;
        require_once dirname(__DIR__).'/editor-html.php';
        sps_editor_html_validate($body);
        // Existing library references can be retained. Do not let a local
        // editor turn a guessed private path into a public file claim.
        $before=cms_content_media_paths($entry['body'],DR);
        if (array_diff_key(cms_content_media_paths($body,DR),$before))
            throw new DomainException('Use the site file administrator to attach new library files.');
        $data=['type_key'=>$key,'type_revision'=>$schema,'entry_id'=>$id,'revision'=>$revision,
            'title'=>$post['title']??null,'summary'=>$post['summary']??'','body'=>$body,
            'locale'=>$entry['locale'],'state'=>$entry['state'],'publish_at'=>$entry['publish_at'],
            'position'=>$entry['position'],'sets'=>cms_content_members($db,$id),'values'=>$values];
        if ($entry['discussion_closed']) $data['discussion_closed']=1;
        cms_content_save($db,$data);
        return ['entry_id'=>$id];
    }
    return ['state'=>cms_content_moderation_state($post['queue_state']??'pending')];
}
function cms_content_manage_model(PDO $db,int $actor,array $query): array {
    $types=array_filter(cms_content_manage_types($db,$actor),static fn(array $t): bool=>(bool)($t['mask']&16));
    $placements=array_map(static fn(array $p): array=>array_diff_key($p,['config'=>true]),cms_content_manage_placements($db,$actor));
    $key=$query['manage_type']??'';$block=$query['manage_block']??'';
    $out=['types'=>$types,'placements'=>$placements,'key'=>'','block_id'=>0,'settings'=>null,'placement'=>null];
    if ($key!==''&&$block!=='') throw new DomainException('Select one settings scope.');
    if ($key!=='') {
        if (!is_string($key)||!isset($types[$key])) throw new DomainException('Access denied.');
        $out['key']=$key;$out['title']=$types[$key]['title'];$type=cms_content_type($db,$key);
        if ($type===null) throw new DomainException('Access denied.');
        $out['settings']=['revision'=>(int)$type['revision']]+cms_content_rule_values($type);
        // The normal settings view remains available even when a selected
        // evidence preview exceeds its per-request budget.
        if($db->inTransaction()) {
            require_once __DIR__.'/api.php';
            require_once __DIR__.'/evidence-sources.php';
            try {
                $input=['type_key'=>$key,'revision'=>(int)$type['revision']];
                $result=cms_selected_type_read($db,$actor,$input);
                $out['ai_evidence']=['result'=>$result,'receipt'=>cms_selected_evidence_receipt('structures.type_schema',1,$input,$result)];
            } catch(DomainException|InvalidArgumentException $e) {}
        }
    } elseif ($block!=='') {
        $id=cms_content_revision($block,1);
        if (!isset($placements[$id])) throw new DomainException('Access denied.');
        $out['block_id']=$id;$out['title']=$placements[$id]['title'];$out['placement']=$placements[$id];
    }
    return $out;
}
