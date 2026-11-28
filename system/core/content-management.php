<?php
require_once __DIR__.'/content-admin.php';
require_once __DIR__.'/content-access.php';
require_once __DIR__.'/content-media.php';

// Management is separate from the owner panel. Only scoped actions are
// accepted here; arbitrary owner operations, account grants, and page
// routes cannot be posted through this service.
function cms_content_manage_types(PDO $db,int $actor): array {
    $out=[];
    foreach(cms_content_types($db) as $key=>$type) {
        $mask=cms_content_access_effective($db,$actor,$key);
        if (($mask&32)&&($mask&28)) $out[$key]=['title'=>cms_content_type_title($type),'mask'=>$mask];
    }
    return $out;
}
function cms_content_manage_session(PDO $db,int $actor): void {
    $hash=sps_user_session_key($_COOKIE['__Host-cms_user']??null);
    if (!$hash||!cms_query($db,'SELECT 1 FROM core_user_sessions WHERE token_hash=? AND account_id=? AND origin=? AND expires_at>?',
        [$hash,$actor,cms_current_origin(),time()])->fetchColumn()) throw new DomainException('Access denied.');
}
function cms_content_manage_entry(PDO $db,string $type,$id): array {
    $entry=cms_content_entry($db,cms_content_id($id));
    if (!$entry||$entry['type_key']!==$type) throw new DomainException('Access denied.');
    return $entry;
}
function cms_content_manage_action_inside(PDO $db,int $actor,string $type,string $action,array $post): array {
    if (!$db->inTransaction()) throw new LogicException('Scoped management transaction required.');
    if (($post['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete form.');
    $key=cms_content_key($type);
    if ($action==='scope_settings') {
        cms_content_access_require($db,$actor,$key,'settings');
        $rev=cms_content_revision($post['type_revision']??null,1);
        $flags=[];
        foreach(['comments','moderated','allow_create','submit_moderated'] as $name) {
            $v=$post[$name]??null;
            if (!in_array($v,['0','1',0,1],true)) throw new InvalidArgumentException('Invalid setting.');
            $flags[]=(int)$v;
        }
        // Type policy alone is not permission to change placement routes,
        // grants, global configuration, or disabled status.
        if (cms_query($db,'UPDATE core_content_types SET comments=?,moderated=?,allow_create=?,submit_moderated=?,revision=revision+1 WHERE type_key=? AND revision=?',
            [...$flags,$key,$rev])->rowCount()!==1) throw new DomainException('Structure changed.');
        // Only the canonical section placement follows the section's posting
        // rule. Other curated placements retain their owner-selected settings.
        $block=cms_query($db,'SELECT b.* FROM core_site_sections s JOIN core_page_blocks b ON b.id=s.block_id WHERE s.type_key=?',[$key])->fetch();
        if ($block&&(int)$block['enabled']&&$flags[2]!== (int)(json_decode($block['config_json'],true,32,JSON_THROW_ON_ERROR)['accept_entries']??0)) {
            $config=json_decode($block['config_json'],true,32,JSON_THROW_ON_ERROR);
            $config['accept_entries']=$flags[2];
            cms_block_save_inside($db,['page_uid'=>$block['page_uid'],'module_id'=>'@content','block_id'=>$block['id'],'revision'=>$block['revision'],
                'position'=>$block['position'],'enabled'=>1,'config'=>$config]);
        }
        return [];
    }
    if (!in_array($action,['scope_moderate_entry','scope_moderate_comment','scope_edit_entry'],true))
        throw new InvalidArgumentException('Unknown management action.');
    cms_content_access_require($db,$actor,$key,$action==='scope_edit_entry'?'edit':'moderate');
    $entry=cms_content_manage_entry($db,$key,$post['entry_id']??null);$id=$entry['entry_id'];
    if ($action==='scope_moderate_entry') cms_content_moderate_entry_inside($db,$post);
    elseif ($action==='scope_moderate_comment') cms_content_comment_moderate($db,$post);
    else {
        $revision=cms_content_revision($post['revision']??null,1);
        $schema=cms_content_revision($post['type_revision']??null,1);
        if ($revision!==(int)$entry['revision']) throw new DomainException('Content changed.');
        $fields=array_filter(cms_content_fields($db,$key),static fn($f)=>!(int)$f['archived']);
        $current=array_column(cms_content_values($db,$key,$id),'value','field_key');
        $values=array_replace(array_fill_keys(array_keys($fields),''),array_intersect_key($current,$fields));
        // A delegated editor may edit public scalar characteristics, but
        // does not acquire the global file manager or hidden references.
        $editable=array_filter($fields,static fn($f)=>(int)$f['public']&&!cms_content_media_type($f['field_type'])&&!cms_content_reference_type($f['field_type']));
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
function cms_content_manage_action(PDO $db,int $actor,string $type,string $action,array $post): array {
    cms_user_require_post();
    return cms_transaction($db,static function(PDO $db) use($actor,$type,$action,$post) {
        cms_content_manage_session($db,$actor);
        return cms_content_manage_action_inside($db,$actor,$type,$action,$post);
    });
}
function cms_content_manage_model(PDO $db,int $actor,array $query): array {
    $types=cms_content_manage_types($db,$actor);
    $key=$query['manage_type']??'';
    $out=['types'=>$types,'key'=>'','entry'=>null,'queue'=>null,'entries'=>null,'settings'=>null,'fields'=>[]];
    if ($key==='') return $out;
    if (!is_string($key)||!isset($types[$key])) throw new DomainException('Access denied.');
    $out['key']=$key;$mask=$types[$key]['mask'];
    $out['title']=$types[$key]['title'];
    $type=cms_content_type($db,$key);
    $number=filter_var($query['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    if ($mask&8) {
        $state=cms_content_moderation_state($query['state']??'pending');
        $queue=cms_content_moderation_page($db,$state,$key,$number);
        foreach($queue['items'] as &$row) {
            $row['preview']=$row['kind']==='entry'?sps_search_plain($row['body']):$row['body'];
            unset($row['body']);
        }
        unset($row);$out['queue']=$queue;
    }
    if ($mask&4) {
        $out['entries']=cms_content_page($db,['type'=>$key],$number,30,false);
        if (isset($query['entry_id'])&&$query['entry_id']!=='') {
            $entry=cms_content_manage_entry($db,$key,$query['entry_id']);
            $out['entry']=$entry;$out['type_revision']=$type['revision'];
            $out['fields']=array_filter(cms_content_fields($db,$key),static fn($f)=>!(int)$f['archived']&&(int)$f['public']&&
                !cms_content_media_type($f['field_type'])&&!cms_content_reference_type($f['field_type']));
            $out['values']=array_intersect_key(array_column(cms_content_values($db,$key,$entry['entry_id']),'value','field_key'),$out['fields']);
        }
    }
    if ($mask&16) $out['settings']=$type;
    return $out;
}
