<?php
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/block-actor.php';

function cms_inline_access(PDO $db,string $type,?int $actor,?array $block=null,?string $entryId=null): array {
    $owner=defined('HTTPS')&&HTTPS&&($GLOBALS['status']??'')==='admin';
    $mask=!$owner&&defined('HTTPS')&&HTTPS&&$actor!==null&&$type!==''?
        ($block===null?cms_content_access_effective($db,$actor,$type):cms_content_placement_mask($db,$actor,$block,$entryId)):0;
    $read=($mask&32)!==0;
    // Unpublished objects in a mixed collection require a typed scope for review.
    return ['owner'=>$owner,'edit'=>$owner||($read&&($mask&12)!==0),'fields_editable'=>$owner||($read&&($mask&4)!==0),
        'moderate'=>$type!==''&&($owner||($read&&($mask&8)!==0))];
}
function cms_inline_model(PDO $db,array $identity,array $entry,array $access,string $locale): array {
    require_once __DIR__.'/content-management.php';
    $key=$entry['type_key'];$id=$entry['entry_id'];$fields=[];$values=[];$source=null;
    if ($access['edit']) {
        $source=cms_content_entry($db,$id);
        $fields=$access['fields_editable']?cms_content_scoped_fields(cms_content_fields($db,$key)):[];
        foreach($fields as &$f) $f['title']=cms_text_version($f['title'],$f['title_i18n'],$locale,4096);
        unset($f);
        $values=array_intersect_key(array_column(cms_content_values($db,$key,$id),'value','field_key'),$fields);
    }
    return $access+['identity'=>['act'=>'inline_manage','csrf'=>$access['owner']?$_SESSION['csrf']:cms_user_csrf(),
        'entry_id'=>$id,'ui_language'=>$locale]+$identity,
        'fields'=>$fields,'values'=>$values,'source'=>$source,'type_revision'=>cms_content_type($db,$key)['revision']];
}
function cms_inline_http(array $post,object $user,object $config): never {
    require_once __DIR__.'/content-management.php';
    $owner=($GLOBALS['status']??'')==='admin';
    try {if ($owner) sps_admin_post();else cms_user_require_post();}
    catch (DomainException $e) {http_response_code(403);exit;}
    try {
        $result=cms_transaction(cms_db(),static function(PDO $db) use($owner,$post,$user,$config) {
            $cmd=$post['command']??null;
            $permission=match($cmd) {
                'scope_edit_entry','scope_edit_comment'=>'edit',
                'scope_moderate_entry','scope_moderate_comment'=>'moderate',
                default=>throw new DomainException('Unknown command.')
            };
            $id=cms_content_id($post['entry_id']??null);
            $actor=cms_content_access_actor($user);
            $comment=str_ends_with($cmd,'_comment');
            if (isset($post['page_uid'])) {
                $binding=cms_content_page_binding($db,$id);
                if (!$binding||$comment||$binding['uid']!==$post['page_uid']||(int)$binding['revision']!==cms_content_revision($post['page_revision']??null,1))
                    throw new DomainException('Page changed.');
                $page=Page::find($binding['slug'],$config);
                $entry=cms_content_page_entry($db,$binding['uid'],cms_content_locale(),$actor);
                if (!$entry||!$page||!$page->visibleTo($user)) throw new DomainException('Page unavailable.');
                $type=$entry['type_key'];$access=cms_inline_access($db,$type,$actor);
                if (!$access[$permission]) throw new DomainException('Access denied.');
                if (!$owner) cms_content_manage_session($db,$actor);
                elseif (!sps_is_admin($config)) throw new DomainException('Owner session expired.');
                $return=['url'=>cms_local_path($cmd==='scope_moderate_entry'&&($post['state']??null)!=='published'?'/':sps_site_page_path($binding['slug']),cms_content_locale())];
            } else {
                $row=cms_query($db,"SELECT * FROM core_page_blocks WHERE id=? AND revision=? AND enabled=1 AND module_id='@content'",
                    [cms_input_integer($post['block_id']??null,1),cms_input_integer($post['block_revision']??null,1)])->fetch();
                if (!$row) throw new DomainException('Placement changed.');
                $row['config']=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
                $c=$row['config'];$type=cms_content_access_type_for_block($db,$row,$id);
                if ($type===''||in_array($c['view']??'',['component','form'],true)) throw new DomainException('Wrong placement.');
                $slug=cms_page_by_uid($row['page_uid']);$page=$slug===null?null:Page::find($slug,$config);
                if (!$page||!$page->visibleTo($user)) throw new DomainException('Page unavailable.');
                $access=cms_inline_access($db,$type,$actor,$row,$id);
                $grant=$permission==='edit'&&!$access['fields_editable']?'moderate':$permission;
                if (!$access[$permission]||(!$owner&&!cms_block_actor_current($db,$row,$user,$grant,$id))) throw new DomainException('Access denied.');
                if ($owner&&!sps_is_admin($config)) throw new DomainException('Owner session expired.');
                [$where,$args]=cms_content_predicate($db,cms_content_placed_selection($row),true,$id,$actor,$c['type']!==''&&$access['moderate']);
                if (!cms_query($db,'SELECT 1 FROM core_content_entries e JOIN core_content_types t USING(type_key) WHERE '.$where,$args)->fetchColumn())
                    throw new DomainException('Object unavailable.');
                if ($comment&&!cms_content_author_action_available($c,'content_comment',cms_function_policy($db,true))) throw new DomainException('Discussion unavailable.');
                if ($comment&&!$access['moderate']&&!cms_query($db,'WITH RECURSIVE '.cms_content_comment_tree(cms_content_comment_root('thread_id=?')).' SELECT 1 FROM visible WHERE id=?',[$id,cms_content_revision($post['comment_id']??null,1)])->fetchColumn()) throw new DomainException('Reply unavailable.');
                $params=['pi_'.$row['id']=>$id];
                if ($comment) {
                    $number=cms_content_revision($post['comment_id']??null,1);
                    $size=cms_block_bounded_int($c['comment_size']??null,1,200,30);
                    $params['ft_'.$row['id']]=$access['moderate']?cms_content_comment_number((int)cms_query($db,'SELECT count(*) FROM core_content_entries WHERE thread_id=? AND reply_no>=?',[$id,$number])->fetchColumn(),$size):cms_content_comment_page($db,$id,$number,$size);
                }
                $return=['url'=>cms_block_return(['block'=>$row,'path'=>sps_site_page_path($slug)],'saved',$params).($comment?'-comment-'.$number:'')];
            }
            if ($cmd==='scope_edit_entry'&&!$access['fields_editable']) {
                // A moderator may correct text. Preserve every structured field as stored.
                if (!empty($post['values'])) throw new DomainException('Field editing unavailable.');
                $fields=cms_content_scoped_fields(cms_content_fields($db,$type));
                $current=array_column(cms_content_values($db,$type,$id),'value','field_key');
                $post['values']=array_replace(array_fill_keys(array_keys($fields),''),array_intersect_key($current,$fields));
            }
            cms_content_manage_object_inside($db,$type,$cmd,$post);
            return $return;
        });
        header('Location: '.$result['url'],true,303);
    } catch (DomainException|InvalidArgumentException $e) {http_response_code(409);echo cms_h(cms_t('mt_stale'));}
    exit;
}
