<?php
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/access.php';
require_once dirname(__DIR__).'/public-search.php';

function cms_content_admin_view(string $view): bool {return in_array($view,['content_types','content_groups','content_records','content_moderation'],true);}
function cms_content_admin_publish_time($value): int {
    if ($value==='') return 0;
    if (!is_string($value)) throw new InvalidArgumentException('Invalid publication date.');
    $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,new DateTimeZone('UTC'));
    if (!$date||$date->format('Y-m-d\TH:i')!==$value||$date->getTimestamp()<0) throw new InvalidArgumentException('Invalid publication date.');
    return $date->getTimestamp();
}
function cms_content_admin_action(PDO $db,string $view,string $act,array $post): array {
    if (($post['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete form.');
    switch($view.':'.$act) {
        case 'content_types:save_type':
            return ['ctype'=>cms_content_type_save($db,$post)];
        case 'content_types:save_field':
            cms_content_field_save($db,$post);return ['ctype'=>cms_content_key($post['type_key']??null)];
        case 'content_groups:save_set':
            return ['cset'=>cms_content_set_save($db,$post)];
        case 'content_records:save_entry':
            $post['publish_at']=cms_content_admin_publish_time($post['publish_time']??'');
            $page=$post['page']??null;
            if ($page!==null&&!is_array($page)) throw new InvalidArgumentException('Invalid page settings.');
            $id=cms_transaction($db,static function(PDO $db) use($post,$page) {
                $id=cms_content_save($db,$post,cms_owner_id($db));
                if ($page!==null) {
                    $enabled=cms_content_page_bool($page['enabled']??null);
                    if ($enabled) cms_content_page_save_inside($db,$id,$page);
                    elseif (cms_content_page_binding($db,$id)) throw new DomainException('Hide the existing page instead of detaching its address.');
                }
                return $id;
            });
            return ['ctype'=>cms_content_key($post['type_key']??null),'entry_id'=>$id,'cset'=>is_string($post['cset']??null)?$post['cset']:'']+
                (cms_content_page_binding($db,$id)?['create_page'=>'1']:[]);
        case 'content_records:remove_page':
            $entry=cms_content_page_remove($db,$post);
            return ['ctype'=>$entry['type_key'],'entry_id'=>$entry['entry_id'],'cset'=>is_string($post['cset']??null)?$post['cset']:''];
        case 'content_records:save_translation':
            $id=cms_content_translation_save($db,$post);
            $entry=cms_content_entry($db,$id);
            return ['ctype'=>$entry['type_key'],'entry_id'=>$id,'cset'=>is_string($post['cset']??null)?$post['cset']:'',
                'translation_locale'=>cms_language($post['translation_locale'])];
        case 'content_moderation:moderate_entry':
        case 'content_moderation:moderate_comment':
            $state=cms_content_moderation_state($post['queue_state']??'pending');
            $filter=$post['queue_type']??'';
            if ($filter!=='') cms_content_key($filter);
            if ($act==='moderate_entry') cms_content_moderate_entry($db,$post);
            else cms_content_comment_moderate($db,$post);
            return ['state'=>$state,'ctype'=>$filter,'p'=>cms_content_revision($post['queue_page']??1,1)];
        case 'content_records:moderate_comment':
            $id=cms_content_id($post['entry_id']??null);
            $entry=cms_content_entry($db,$id);
            if (!$entry) throw new DomainException('Content unavailable.');
            cms_content_comment_moderate($db,$post);
            return ['ctype'=>$entry['type_key'],'entry_id'=>$id];
        default: throw new InvalidArgumentException('Unknown content action.');
    }
}
function cms_content_admin_model(PDO $db,string $view,array $query): array {
    $types=cms_content_types($db);
    if ($view==='content_moderation') {
        $state=$query['state']??'pending';
        if (!in_array($state,['pending','published','hidden'],true)) $state='pending';
        $filter=$query['ctype']??'';$filter=is_string($filter)&&isset($types[$filter])?$filter:'';
        $number=filter_var($query['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
        $queue=cms_content_moderation_page($db,$state,$filter,$number);
        foreach($queue['items'] as &$row) {
            $row['preview']=$row['kind']==='entry'?sps_search_plain($row['body']):$row['body'];
            $row['date']=gmdate('Y-m-d H:i',(int)$row['created_at']).' UTC';
            $row['href']='core.php?'.http_build_query(['view'=>'content_records','ctype'=>$row['type_key'],'entry_id'=>$row['entry_id']],'','&',PHP_QUERY_RFC3986);
            unset($row['body']);
        }
        unset($row);
        return ['types'=>$types,'queue'=>$queue];
    }
    $sets=cms_content_sets($db);
    $key=$query['ctype']??$query['type_key']??'';
    $key=is_string($key)&&isset($types[$key])?$key:(array_key_first($types)??'');
    $type=$types[$key]??null;
    $out=['types'=>$types,'type'=>$type,'sets'=>$sets,'key'=>$key];
    if ($view==='content_types') {
        $out['fields']=$type?cms_content_fields($db,$key):[];
        $out['field_types']=cms_content_field_types();
        return $out;
    }
    if ($view==='content_groups') {
        $set=$query['cset']??$query['set_key']??'';
        $out['set']=is_string($set)?($sets[$set]??null):null;return $out;
    }
    if (!$type) return $out+['entries'=>null,'entry'=>null];
    $number=filter_var($query['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    $group=$query['cset']??'';$group=is_string($group)&&isset($sets[$group])?$group:'';
    $out['group']=$group;
    $out['entries']=cms_content_page($db,['type'=>$key,'set'=>$group],$number,30,false);
    $out['fields']=array_filter(cms_content_fields($db,$key),static fn($f)=>!(int)$f['archived']);
    $id=$query['entry_id']??'';$entry=null;
    if (is_string($id)&&preg_match('/^c-[a-f0-9]{32}$/D',$id)) $entry=cms_content_entry($db,$id);
    if ($entry&&$entry['type_key']!==$key) $entry=null;
    $out['page']=cms_content_page_admin_model($db,$entry,$key,($query['create_page']??null)==='1');
    $out['entry']=$entry;$out['values']=$entry?array_column(cms_content_values($db,$key,$entry['entry_id']),'value','field_key'):[];
    $out['members']=$entry?cms_content_members($db,$entry['entry_id']):($group!==''?[$group]:[]);
    if ($entry) {
        $id=$entry['entry_id'];
        $lang=$query['translation_locale']??'';
        $out['translation_locale']=is_string($lang)&&isset(cms_languages()[$lang])&&$lang!==$entry['locale']?$lang:'';
        $out['translation']=$out['translation_locale']!==''?cms_content_translation($db,$id,$out['translation_locale']):null;
        $out['translation_fields']=cms_content_translatable_fields($db,$entry);
        $count=(int)cms_query($db,'SELECT count(*) FROM core_content_comments WHERE entry_id=?',[$id])->fetchColumn();
        $pages=max(1,(int)ceil($count/30));$number=min($pages,filter_var($query['cp']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1);
        $items=cms_query($db,'SELECT c.*,a.login AS author FROM core_content_comments c LEFT JOIN core_accounts a ON a.id=c.author_id WHERE c.entry_id=? ORDER BY c.id DESC LIMIT 30 OFFSET ?',[$id,($number-1)*30])->fetchAll();
        $out['comments']=compact('items','pages','number');
        $out['history']=cms_query($db,'SELECT revision,created_at FROM core_content_history WHERE entry_id=? ORDER BY revision DESC',[$id])->fetchAll();
        $rev=filter_var($query['hr']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $out['snapshot']=$rev?cms_query($db,'SELECT snapshot FROM core_content_history WHERE entry_id=? AND revision=?',[$id,$rev])->fetchColumn():false;
    }
    return $out;
}
