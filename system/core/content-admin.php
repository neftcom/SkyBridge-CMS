<?php
require_once __DIR__.'/content-history-view.php';
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/content-import.php';
require_once __DIR__.'/content-components.php';
require_once __DIR__.'/access.php';
require_once dirname(__DIR__).'/public-search.php';

function cms_content_locale_label(array $row,string $locale): array {
    $labels=cms_text_versions_read($row['title_i18n'],4096);
    return ['text'=>$labels[$locale]??$row['title'],'translated'=>isset($labels[$locale])];
}
function cms_content_locale_export(PDO $db,string $locale): array {
    if (!isset(cms_languages()[$locale])) throw new InvalidArgumentException('Unsupported language.');
    $label=static fn($row)=>cms_content_locale_label($row,$locale);
    $out=['schema'=>'sps.content.locale','locale'=>$locale,'parameters'=>array_map($label,cms_content_parameters($db)),
        'groups'=>array_map($label,cms_content_sets($db)),'types'=>[]];
    foreach(cms_content_types($db) as $key=>$type) {
        $fields=[];
        foreach(cms_content_fields($db,$key) as $name=>$field) $fields[$name]=$label($field)+['parameter_key'=>$field['parameter_key'],
            'options'=>(object)array_map($label,$field['options']??[])];
        $out['types'][$key]=$label($type)+['fields'=>(object)$fields];
    }
    foreach(['parameters','groups','types'] as $key) $out[$key]=(object)$out[$key];
    return $out;
}
function cms_content_admin_view(string $view): bool {return in_array($view,['content_types','content_groups','content_records'],true);}
function cms_content_admin_publish_time($value): int {
    if ($value==='') return 0;
    if (!is_string($value)) throw new InvalidArgumentException('Invalid publication date.');
    $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,new DateTimeZone('UTC'));
    if (!$date||$date->format('Y-m-d\TH:i')!==$value||$date->getTimestamp()<0) throw new InvalidArgumentException('Invalid publication date.');
    return $date->getTimestamp();
}
function cms_editor_group_selection(PDO $db,array $post): array {
    $type=cms_content_key($post['type_key']??null);$source=$post['cset']??'';
    $rows=$post['selected']??[];$operation=$post['group_action']??null;
    $target=is_string($post['group_target']??null)?explode(':',$post['group_target']):[];
    if (!is_string($source)||!is_array($rows)||!$rows||count($target)!==2||!in_array($operation,['add','remove'],true))
        throw new InvalidArgumentException(cms_t('editor_select_group_items'));
    $group=cms_content_key($target[0]);$groupRevision=cms_content_revision($target[1],1);
    return cms_transaction($db,static function(PDO $db) use($type,$source,$rows,$operation,$group,$groupRevision) {
        $sets=cms_content_sets($db);
        if ((int)($sets[$group]['revision']??0)!==$groupRevision||($source!==''&&!isset($sets[$source])))
            throw new DomainException(cms_t('mt_stale'));
        [$from,$args]=cms_content_from($db,['type'=>$type,'set'=>$source],false);
        foreach($rows as $id=>$revision) {
            $id=cms_content_id($id);$rev=cms_content_revision($revision,1);
            if (cms_query($db,'SELECT 1'.$from.' AND e.entry_id=? AND e.revision=?',[...$args,$id,$rev])->fetchColumn()===false)
                throw new DomainException(cms_t('editor_revision_changed'));
            $changed=$operation==='add'?
                cms_query($db,'INSERT INTO core_content_members(set_key,entry_id) VALUES(?,?) ON CONFLICT DO NOTHING',[$group,$id]):
                cms_query($db,'DELETE FROM core_content_members WHERE set_key=? AND entry_id=?',[$group,$id]);
            if ($changed->rowCount()) {
                cms_query($db,'UPDATE core_content_entries SET updated_at=?,revision=revision+1 WHERE entry_id=?',[time(),$id]);
                cms_content_history_append($db,$id);
            }
        }
        return ['ctype'=>$type,'cset'=>$source];
    });
}
function cms_content_admin_action(PDO $db,string $view,string $act,array $post): array {
    if (($post['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete form.');
    switch($view.':'.$act) {
        case 'content_types:save_type':
            if (!array_key_exists('author_profile',$post)) throw new InvalidArgumentException('Incomplete system parameters.');
            return ['ctype'=>cms_content_type_save($db,$post)];
        case 'content_types:attach_parameter':
            cms_content_parameter_attach($db,$post);return ['ctype'=>cms_content_key($post['type_key']??null)];
        case 'content_types:save_field':
            cms_content_field_save($db,$post);return ['ctype'=>cms_content_key($post['type_key']??null)];
        case 'content_groups:save_set':
            return ['cset'=>cms_content_set_save($db,$post)];
        case 'content_groups:delete_set':
            cms_content_set_delete($db,$post);return [];
        case 'content_records:group_selection': return cms_editor_group_selection($db,$post);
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
        case 'content_records:delete_entry':
            return ['ctype'=>cms_content_delete($db,$post)];
        case 'content_records:save_component':
            return cms_component_save($db,$post);
        case 'content_records:remove_page':
            $entry=cms_content_page_remove($db,$post);
            return ['ctype'=>$entry['type_key'],'entry_id'=>$entry['entry_id'],'cset'=>is_string($post['cset']??null)?$post['cset']:''];
        case 'content_records:save_translation':
            $id=cms_content_translation_save($db,$post);
            $entry=cms_content_entry($db,$id);
            return ['ctype'=>$entry['type_key'],'entry_id'=>$id,'cset'=>is_string($post['cset']??null)?$post['cset']:'',
                'translation_locale'=>cms_language($post['translation_locale'])];
        default: throw new InvalidArgumentException('Unknown content action.');
    }
}
// Owner-only read model. Source field, target type and exclusions come from
// the database, not from a browser-provided target type or SQL expression.
function cms_content_reference_choices(PDO $db,array $query): array {
    $type=cms_content_key($query['ctype']??null);$key=cms_content_key($query['field']??null);
    $field=cms_content_fields($db,$type)[$key]??null;
    if (!$field||(int)$field['archived']||!cms_content_reference_type($field['field_type']))
        throw new InvalidArgumentException('Reference field unavailable.');
    $self=$query['entry_id']??'';if ($self!=='') {
        $entry=cms_content_entry($db,cms_content_id($self));
        if (!$entry||$entry['type_key']!==$type) throw new InvalidArgumentException('Invalid source object.');
    }
    $q=cms_plain_text($query['q']??'',16384,true);$number=cms_content_revision($query['p']??1,1);
    $size=30;$where=['e.thread_id IS NULL','e.entry_id<>?'];$args=[$self];
    if ($field['target_type']!==null) {$where[]='e.type_key=?';$args[]=$field['target_type'];}
    if ($q!=='') {
        [$match,$bind]=cms_editor_title_match($db,$q);
        $where[]=$match;array_push($args,...$bind);
    }
    $from=' FROM core_content_entries e WHERE '.implode(' AND ',$where);
    $total=(int)cms_query($db,'SELECT count(*)'.$from,$args)->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));$number=min($pages,$number);
    $items=cms_query($db,'SELECT e.entry_id,e.type_key,e.title,e.state'.$from.' ORDER BY e.title COLLATE NOCASE,e.entry_id LIMIT ? OFFSET ?',[...$args,$size,($number-1)*$size])->fetchAll();
    return compact('items','total','pages','number');
}
function cms_content_incoming_model(PDO $db,string $id,int $number): array {
    $id=cms_content_id($id);$size=30;
    $from=' FROM core_content_links l JOIN core_content_entries e ON e.entry_id=l.entry_id JOIN core_content_fields f ON f.type_key=l.type_key AND f.field_key=l.field_key LEFT JOIN core_content_entries root ON root.entry_id=e.thread_id WHERE l.target_id=?';
    $total=(int)cms_query($db,'SELECT count(*)'.$from,[$id])->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));$number=max(1,min($pages,$number));
    $items=cms_query($db,'SELECT coalesce(e.thread_id,l.entry_id) AS entry_id,l.type_key,l.field_key,coalesce(root.title,e.title) AS title,e.reply_no,e.state,f.title AS field_title,f.archived'.$from.' ORDER BY l.type_key,l.field_key,l.entry_id LIMIT ? OFFSET ?',[$id,$size,($number-1)*$size])->fetchAll();
    return compact('items','total','pages','number');
}
// These parameters only control the owner's record list and PRG return path.
function cms_editor_list_context(array $query): array {
    $out=[];
    $status=$query['record_status']??'';
    if (in_array($status,['draft','pending','published','scheduled','archived'],true)) $out['record_status']=$status;
    $q=is_string($query['record_q']??null)?trim($query['record_q']):'';
    if ($q!==''&&preg_match('//u',$q)&&!preg_match('/[\x00-\x1f\x7f]/',$q)) $out['record_q']=$q;
    $page=filter_var($query['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($page>1) $out['p']=$page;
    return $out;
}
function cms_editor_fold(string $text): string {
    return sps_search_fold(function_exists('mb_convert_case')?mb_convert_case($text,MB_CASE_FOLD,'UTF-8'):$text);
}
function cms_editor_title_match(PDO $db,string $q): array {
    static $connections=null;
    $connections??=new WeakMap();
    if (!isset($connections[$db])) {
        $db->sqliteCreateFunction('cms_editor_fold','cms_editor_fold',1);
        $connections[$db]=true;
    }
    $folded=cms_editor_fold($q);
    return ['(instr(cms_editor_fold(e.title),?)>0 OR instr(e.entry_id,?)>0 OR EXISTS
        (SELECT 1 FROM core_content_translations tr WHERE tr.entry_id=e.entry_id AND instr(cms_editor_fold(tr.title),?)>0))',
        [$folded,$folded,$folded]];
}
function cms_editor_record_page(PDO $db,string $type,string $group,array $context): array {
    [$from,$args]=cms_content_from($db,['type'=>$type,'set'=>$group],false);
    $now=time();$status=$context['record_status']??'';
    if (in_array($status,['scheduled','published'],true)) {
        $from.=" AND e.state='published' AND e.publish_at".($status==='scheduled'?'>?':'<=?');$args[]=$now;
    } elseif ($status!=='') {$from.=' AND e.state=?';$args[]=$status;}
    if (isset($context['record_q'])) {
        [$where,$bind]=cms_editor_title_match($db,$context['record_q']);
        $from.=' AND '.$where;array_push($args,...$bind);
    }
    $size=12;$total=(int)cms_query($db,'SELECT count(*)'.$from,$args)->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));$number=min($context['p']??1,$pages);
    [$order]=cms_content_order_clause([],false);
    $items=cms_query($db,'SELECT e.entry_id,e.title,e.state,e.publish_at,e.revision'.$from.' ORDER BY '.$order.' LIMIT ? OFFSET ?',
        [...$args,$size,($number-1)*$size])->fetchAll();
    $published=[];
    foreach($items as &$row) {
        if ($row['state']==='published'&&(int)$row['publish_at']>$now) $row['state']='scheduled';
        if ($row['state']==='published') $published[]=$row['entry_id'];
    }
    unset($row);
    if ($published) {
        $locale=cms_locale();
        $locations=cms_content_public_locations($db,$published,$locale,false,null,false,true);
        foreach($items as &$row) if (isset($locations[$row['entry_id']]))
            $row['public_href']=cms_content_location_href($locations[$row['entry_id']],$row['entry_id'],$locale);
        unset($row);
    }
    return compact('items','total','pages','number');
}
function cms_content_admin_model(PDO $db,string $view,array $query): array {
    $types=cms_content_types($db);

    $sets=cms_content_sets($db);
    $key=$query['ctype']??$query['type_key']??'';
    $key=is_string($key)&&isset($types[$key])?$key:(array_key_first($types)??'');
    $type=$types[$key]??null;
    $out=['types'=>$types,'type'=>$type,'sets'=>$sets,'key'=>$key];
    if ($view==='content_types') {
        $out['fields']=$type?cms_content_fields($db,$key):[];
        $out['field_types']=cms_content_field_types();
        $out['parameters']=cms_content_parameters($db);
        return $out;
    }
    if ($view==='content_groups') {
        $set=$query['cset']??$query['set_key']??'';
        $out['set']=is_string($set)?($sets[$set]??null):null;return $out;
    }
    if (!$type) return $out+['entries'=>null,'entry'=>null];
    $group=$query['cset']??'';$group=is_string($group)&&isset($sets[$group])?$group:'';
    $out['group']=$group;
    $out['list_context']=cms_editor_list_context($query);
    $out['entries']=cms_editor_record_page($db,$key,$group,$out['list_context']);
    if (isset($out['list_context']['p'])) $out['list_context']['p']=$out['entries']['number'];
    $out['fields']=array_filter(cms_content_fields($db,$key),static fn($f)=>!(int)$f['archived']);
    $id=$query['entry_id']??'';$entry=null;
    if (is_string($id)&&preg_match('/^c-[a-f0-9]{32}$/D',$id)) $entry=cms_content_entry($db,$id);
    if ($entry&&$entry['type_key']!==$key) $entry=null;
    $out['page']=cms_content_page_admin_model($db,$entry,$key,($query['create_page']??null)==='1');
    $out['entry']=$entry;$out['values']=$entry?array_column(cms_content_values($db,$key,$entry['entry_id']),'value','field_key'):[];
    $out['members']=$entry?cms_content_members($db,$entry['entry_id']):($group!==''?[$group]:[]);
    if ($entry) {
        $id=$entry['entry_id'];
        $out['import_receipt']=cms_content_import_for_entry($db,$id);
        $out['component_layout']=cms_component_decode($entry['component_json']);
        $out['component_fields']=cms_component_fields($db,$key);
        $out['incoming']=cms_content_incoming_model($db,$id,filter_var($query['rp']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1);
        $lang=$query['translation_locale']??'';
        $out['translation_locale']=is_string($lang)&&isset(cms_languages()[$lang])&&$lang!==$entry['locale']?$lang:'';
        $out['translation']=$out['translation_locale']!==''?cms_content_translation($db,$id,$out['translation_locale']):null;
        $out['translation_fields']=cms_content_translatable_projection($out['fields'],$out['values']);
        $historySize=30;
        $historyTotal=(int)cms_query($db,'SELECT count(*) FROM core_content_history WHERE entry_id=?',[$id])->fetchColumn();
        $historyPages=max(1,(int)ceil($historyTotal/$historySize));
        $historyPage=min($historyPages,filter_var($query['hp']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1);
        $out['history_page']=$historyPage;$out['history_pages']=$historyPages;$out['history_total']=$historyTotal;
        $out['history']=cms_query($db,'SELECT revision,created_at FROM core_content_history WHERE entry_id=? ORDER BY revision DESC LIMIT ? OFFSET ?',[$id,$historySize,($historyPage-1)*$historySize])->fetchAll();
        $rev=filter_var($query['hr']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $out['revision_text']=null;$out['revision_number']=$rev;$out['revision_loaded']=false;
        $out['revision_stale']=false;$out['comparison']=null;$out['material_loaded']=false;$out['material_unavailable']=false;
        $target=$query['compare_revision']??'';
        $target=$target===''?(int)$entry['revision']:($target==='previous'?'previous':filter_var($target,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]));
        $pair=cms_content_history_pair($db,$id,$rev?:0,$target);
        $out['snapshot']=$pair['snapshot'];$target=$pair['target'];
        $out['comparison_target']=$target;$out['comparison_requested']=array_key_exists('hr',$query);
        $left=$out['snapshot']!==false?cms_content_history_decode($out['snapshot'],$id,$rev):null;
        if ($left!==null&&$target!==false) {
            $right=is_string($pair['other'])?cms_content_history_decode($pair['other'],$id,$target):null;
            if ($right!==null) $out['comparison']=cms_content_history_changes($left,$right);
        }
        if ($left!==null) {
            $saved=$left['entry'];
            if (($saved['entry_id']??null)===$id&&($saved['locale']??null)===$entry['locale']) {
                $out['revision_text']=array_intersect_key($saved,array_flip(['title','summary','body']));
                if (isset($query['edit_version'])) {
                    $out['revision_stale']=(string)$entry['revision']!==$query['edit_version'];
                    if (!$out['revision_stale']) {
                        if (($query['restore_scope']??null)==='material') {
                            $out['revision_stale']=(string)$type['revision']!==($query['restore_schema']??null);
                            if (!$out['revision_stale']) {
                                try {
                                    $stage=cms_content_history_stage_fields($left,$entry,$out['fields'],$sets);
                                    cms_content_validate_values($db,$out['fields'],$stage['values'],$entry['state']==='published',$id);
                                    $out['revision_text']=cms_content_editor_record($out['revision_text']);
                                    $out['values']=$stage['values'];$out['members']=$stage['members'];
                                    $out['material_loaded']=$out['revision_loaded']=true;
                                } catch (DomainException|InvalidArgumentException $e) {$out['material_unavailable']=true;}
                            }
                        } else {
                            $out['revision_text']=cms_content_editor_record($out['revision_text']);
                            $out['revision_loaded']=true;
                        }
                    }
                }
            }
        }
    }
    return $out;
}
