<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/content-conditions.php';
require_once __DIR__.'/localized-text.php';
require_once __DIR__.'/content-language.php';
require_once __DIR__.'/content-discussion.php';
require_once __DIR__.'/content-access.php';
require_once __DIR__.'/content-order.php';
require_once __DIR__.'/content-parameters.php';
require_once __DIR__.'/content-input.php';

// Trusted core API. HTTP controllers authenticate and authorize before writes.
function cms_content_key($value): string {return cms_material_field_key($value);}
function cms_content_revision($value,int $min=0): int {
    $n=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min]]);
    if ($n===false) throw new InvalidArgumentException('Invalid revision.');
    return $n;
}
// Four installation directions. Pages and custom structures remain generic.
function cms_content_presets(): array {return ['news'=>'feed','forum'=>'forum','gallery'=>'gallery','blog'=>'blog'];}
function cms_content_preset_keys(): array {return array_keys(cms_content_presets());}
function cms_content_field_types(): array {return [...cms_material_field_types(),'file','image','reference','references','choice','choices'];}
function cms_content_media_type(string $type): bool {return in_array($type,['file','image'],true);}
function cms_content_reference_type(string $type): bool {return in_array($type,['reference','references'],true);}
function cms_content_reference_ids(string $type,$value): array {
    if (!cms_content_reference_type($type)||!is_string($value)||!preg_match('//u',$value))
        throw new InvalidArgumentException('Invalid content references.');
    if ($value==='') return [];
    $ids=$type==='reference'?[$value]:preg_split('/\R/u',$value,-1,PREG_SPLIT_NO_EMPTY);
    $out=[];
    foreach($ids as $id) {
        $id=cms_content_id(trim($id));
        if (isset($out[$id])) throw new InvalidArgumentException('Duplicate content reference.');
        $out[$id]=true;
    }
    return array_keys($out);
}
function cms_content_field_value(string $type,$value): string {
    if (cms_content_reference_type($type)) return implode("\n",cms_content_reference_ids($type,$value));
    if (cms_content_choice_type($type)) return implode("\n",cms_content_choice_ids($type,$value));
    if (!cms_content_media_type($type)) return cms_material_value($type,$value);
    if ($value==='') return '';
    require_once __DIR__.'/file-references.php';
    return cms_file_reference($value,$type);
}
function cms_content_initialize(PDO $db): void {
    require_once __DIR__.'/content-pages.php';
    foreach([...cms_content_preset_keys(),...cms_content_page_type_keys()] as $key) {
        $labels=[];
        foreach(cms_languages() as $locale=>$name) $labels[$locale]=cms_t('ctype_'.$key,$locale);
        cms_query($db,'INSERT INTO core_content_types(type_key,title,title_i18n,comments,allow_create) VALUES(?,?,?,?,?)',
            [$key,$labels['en'],cms_text_versions_encode($labels,4096),in_array($key,['blog','forum'],true)?1:0,$key==='forum'?1:0]);
    }
    // A gallery item is an ordinary content entry, an album an ordinary group.
    // These are schema definitions only, not demo records or bundled pictures.
    $labels=[];
    foreach(cms_languages() as $locale=>$name) $labels[$locale]=cms_t('material_type_image',$locale);
    $imageParameter='p-00000000000000000000000000000001';
    $translations=cms_text_versions_encode($labels,4096);
    cms_query($db,"INSERT INTO core_content_parameters(parameter_key,suggested_key,title,title_i18n,field_type) VALUES(?,'image',?,?,'image')",[$imageParameter,$labels['en'],$translations]);
    cms_query($db,"INSERT INTO core_content_fields(type_key,field_key,title,title_i18n,field_type,required,public,parameter_key) VALUES('gallery','image',?,?,'image',1,1,?)",
        [$labels['en'],$translations,$imageParameter]);
}
function cms_content_type(PDO $db,string $key): ?array {
    return cms_query($db,'SELECT * FROM core_content_types WHERE type_key=?',[cms_content_key($key)])->fetch()?:null;
}
function cms_content_type_title(array $row,?string $locale=null): string {
    return cms_text_version($row['title'],$row['title_i18n'],$locale??cms_locale(),4096);
}
function cms_content_types(PDO $db,bool $enabled=false): array {
    $out=[];
    foreach($db->query('SELECT * FROM core_content_types'.($enabled?' WHERE enabled=1':'').' ORDER BY type_key') as $row)
        $out[$row['type_key']]=$row;
    return $out;
}
function cms_content_type_save(PDO $db,array $post): string {
    $key=cms_content_key($post['type_key']??null);
    $title=cms_plain_text($post['title']??null,4096);
    $revision=cms_content_revision($post['revision']??null);
    $enabled=isset($post['enabled'])?1:0;$comments=isset($post['comments'])?1:0;$moderated=isset($post['moderated'])?1:0;
    $allowCreate=isset($post['allow_create'])?1:0;$submitModerated=isset($post['submit_moderated'])?1:0;
    if (isset($post['author_fields_present'])&&$post['author_fields_present']!=='1') throw new InvalidArgumentException('Invalid system parameter form.');
    $mask=array_key_exists('author_fields',$post)||isset($post['author_fields_present'])?cms_content_input_mask($post['author_fields']??[]):null;
    return cms_transaction($db,static function(PDO $db) use($key,$title,$revision,$enabled,$comments,$moderated,$allowCreate,$submitModerated,$post,$mask) {
        $old=cms_content_type($db,$key);$mask??=(int)($old['author_fields']??7);
        if ($revision===0) {
            if ($old) throw new DomainException('Content type already exists.');
            $translations=cms_text_versions_encode($post['translations']??[],4096);
            cms_query($db,'INSERT INTO core_content_types(type_key,title,title_i18n,enabled,comments,moderated,allow_create,submit_moderated,author_fields) VALUES(?,?,?,?,?,?,?,?,?)',
                [$key,$title,$translations,$enabled,$comments,$moderated,$allowCreate,$submitModerated,$mask]);
        } else {
            if (!$old||(int)$old['revision']!==$revision) throw new DomainException('Content type changed.');
            $translations=array_key_exists('translations',$post)?cms_text_versions_encode($post['translations'],4096):$old['title_i18n'];
            if (cms_query($db,'UPDATE core_content_types SET title=?,title_i18n=?,enabled=?,comments=?,moderated=?,allow_create=?,submit_moderated=?,author_fields=?,revision=revision+1 WHERE type_key=? AND revision=?',
                [$title,$translations,$enabled,$comments,$moderated,$allowCreate,$submitModerated,$mask,$key,$revision])->rowCount()!==1) throw new DomainException('Content type changed.');
        }
        return $key;
    });
}
function cms_content_fields(PDO $db,string $key): array {
    $rows=array_column(cms_query($db,'SELECT * FROM core_content_fields WHERE type_key=? ORDER BY position,field_key',[cms_content_key($key)])->fetchAll(),null,'field_key');
    $choices=array_filter($rows,static fn($f)=>cms_content_choice_type($f['field_type']));
    if ($choices) {
        foreach($choices as $field=>$f) $rows[$field]['options']=[];
        foreach(cms_query($db,'SELECT field_key,option_key,title,title_i18n,position FROM core_content_choice_options WHERE type_key=? ORDER BY field_key,position,option_key',[$key]) as $o)
            $rows[$o['field_key']]['options'][$o['option_key']]=$o;
    }
    return $rows;
}
function cms_content_field_save(PDO $db,array $post): string {
    $key=cms_content_key($post['type_key']??null);$field=cms_content_key($post['field_key']??null);
    $revision=cms_content_revision($post['type_revision']??null,1);
    $title=cms_plain_text($post['title']??null,4096);$type=$post['field_type']??null;
    $parameter=isset($post['parameter_key'])?cms_content_parameter_key($post['parameter_key']):null;
    $position=cms_content_revision($post['position']??0);
    $required=isset($post['required'])?1:0;$public=isset($post['public'])?1:0;
    $searchable=isset($post['searchable'])?1:0;$archived=isset($post['archived'])?1:0;$authorInput=isset($post['author_input'])?1:0;
    $replyInput=cms_content_revision($post['reply_input']??0);
    if ($replyInput>2||!in_array($type,cms_content_field_types(),true)||(($searchable||$authorInput||$replyInput)&&(!$public||cms_content_media_type($type)||cms_content_reference_type($type)))) throw new InvalidArgumentException('Invalid field definition.');
    $target=$post['target_type']??'';
    $target=$target===''?null:cms_content_key($target);
    if ($target!==null&&!cms_content_reference_type($type)) throw new InvalidArgumentException('Target type requires a reference field.');
    return cms_transaction($db,static function(PDO $db) use($key,$field,$revision,$title,$type,$position,$required,$public,$searchable,$archived,$authorInput,$target,$post,$parameter,$replyInput) {
        if ($target!==null&&!cms_content_type($db,$target)) throw new DomainException('Target type unavailable.');
        if ($target!==null&&cms_query($db,'SELECT 1 FROM core_content_links v JOIN core_content_entries e ON e.entry_id=v.target_id
            WHERE v.type_key=? AND v.field_key=? AND e.type_key<>? LIMIT 1',[$key,$field,$target])->fetchColumn()!==false)
            throw new DomainException('Existing references have a different type.');
        if (cms_query($db,'UPDATE core_content_types SET revision=revision+1 WHERE type_key=? AND revision=?',[$key,$revision])->rowCount()!==1)
            throw new DomainException('Content type changed.');
        $old=cms_content_fields($db,$key)[$field]??null;
        if ($parameter!==null) {
            if ($old) throw new DomainException('Field key already assigned.');
            if (cms_content_parameter($db,$parameter)['field_type']!==$type)
                throw new InvalidArgumentException('Parameter kind mismatch.');
            if (cms_query($db,'SELECT 1 FROM core_content_fields WHERE type_key=? AND parameter_key=?',[$key,$parameter])->fetchColumn()!==false)
                throw new DomainException('Parameter already assigned to this type.');
        }
        $binding=$old['parameter_key']??$parameter;
        $labels=array_key_exists('translations',$post)?cms_text_versions_encode($post['translations'],4096):($old['title_i18n']??'{}');
        if ($old&&$old['field_type']!==$type) throw new DomainException('Create a new field for a different data type.');
        if ($required&&!$archived&&cms_query($db,"SELECT 1 FROM core_content_entries e WHERE e.type_key=? AND e.thread_id IS NULL AND e.state='published'
            AND NOT EXISTS(SELECT 1 FROM core_content_values v WHERE v.type_key=e.type_key AND v.entry_id=e.entry_id AND v.field_key=?)
            AND NOT EXISTS(SELECT 1 FROM core_content_links l WHERE l.type_key=e.type_key AND l.entry_id=e.entry_id AND l.field_key=?)
            AND NOT EXISTS(SELECT 1 FROM core_content_choice_values cv WHERE cv.type_key=e.type_key AND cv.entry_id=e.entry_id AND cv.field_key=?) LIMIT 1",[$key,$field,$field,$field])->fetchColumn()!==false)
            throw new DomainException('Populate this field before making it required.');
        cms_query($db,'INSERT INTO core_content_fields(type_key,field_key,title,field_type,required,public,searchable,archived,position,author_input,target_type,title_i18n,parameter_key,reply_input) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ON CONFLICT(type_key,field_key) DO UPDATE SET title=excluded.title,required=excluded.required,public=excluded.public,
            searchable=excluded.searchable,archived=excluded.archived,position=excluded.position,author_input=excluded.author_input,target_type=excluded.target_type,title_i18n=excluded.title_i18n,reply_input=excluded.reply_input',
            [$key,$field,$title,$type,$required,$public,$searchable,$archived,$position,$authorInput,$target,$labels,$binding,$replyInput]);
        if (cms_content_choice_type($type)) {
            $options=array_key_exists('options_text',$post)?cms_content_choice_parse($post['options_text']):($old['options']??[]);
            if (!$options) throw new InvalidArgumentException('Define at least one choice option.');
            foreach($old['options']??[] as $option=>$o) if (!isset($options[$option])) {
                if (cms_query($db,'SELECT 1 FROM core_content_choice_values WHERE type_key=? AND field_key=? AND option_key=? LIMIT 1',[$key,$field,$option])->fetchColumn()!==false)
                    throw new DomainException('Choice option is in use: '.$option);
                cms_query($db,'DELETE FROM core_content_choice_options WHERE type_key=? AND field_key=? AND option_key=?',[$key,$field,$option]);
            }
            $pos=0;
            foreach($options as $option=>$o)
                cms_query($db,'INSERT INTO core_content_choice_options(type_key,field_key,option_key,title,title_i18n,position) VALUES(?,?,?,?,?,?)
                    ON CONFLICT(type_key,field_key,option_key) DO UPDATE SET title=excluded.title,title_i18n=excluded.title_i18n,position=excluded.position',
                    [$key,$field,$option,$o['title'],$o['title_i18n'],$pos++]);
        } elseif (cms_plain_text($post['options_text']??'',262144,true)!=='') throw new InvalidArgumentException('Options require a choice field.');
        return $field;
    });
}
function cms_content_sets(PDO $db): array {
    return array_column($db->query('SELECT * FROM core_content_sets ORDER BY title,set_key')->fetchAll(),null,'set_key');
}
function cms_content_set_save(PDO $db,array $post): string {
    $key=cms_content_key($post['set_key']??null);$title=cms_plain_text($post['title']??null,4096);
    $revision=cms_content_revision($post['revision']??null);$parent=$post['parent_key']??'';
    $parent=$parent===''?null:cms_content_key($parent);$kind=$post['kind']??null;
    if (!in_array($kind,['catalog','category'],true)) throw new InvalidArgumentException('Invalid grouping.');
    return cms_transaction($db,static function(PDO $db) use($key,$title,$revision,$parent,$kind,$post) {
        $sets=cms_content_sets($db);$old=$sets[$key]??null;
        $labels=array_key_exists('translations',$post)?cms_text_versions_encode($post['translations'],4096):($old['title_i18n']??'{}');
        cms_material_parent_valid(array_column($sets,'parent_key','set_key'),$key,$parent);
        if ($parent!==null&&$sets[$parent]['kind']!==$kind) throw new DomainException('Grouping kinds cannot be mixed.');
        if ($revision===0) {
            if ($old) throw new DomainException('Grouping already exists.');
            cms_query($db,'INSERT INTO core_content_sets(set_key,title,kind,parent_key,title_i18n) VALUES(?,?,?,?,?)',[$key,$title,$kind,$parent,$labels]);
        } else {
            if (!$old||$old['kind']!==$kind) throw new DomainException('Grouping kind cannot be changed.');
            if (cms_query($db,'UPDATE core_content_sets SET title=?,parent_key=?,title_i18n=?,revision=revision+1 WHERE set_key=? AND revision=?',
                [$title,$parent,$labels,$key,$revision])->rowCount()!==1) throw new DomainException('Grouping changed.');
        }
        return $key;
    });
}
// Root editors never obtain a reply merely by guessing its object ID.
function cms_content_object(PDO $db,string $id,bool $rootOnly=false): ?array {
    return cms_query($db,'SELECT * FROM core_content_entries WHERE entry_id=?'.($rootOnly?' AND thread_id IS NULL':''),[cms_content_id($id)])->fetch()?:null;
}
function cms_content_entry(PDO $db,string $id): ?array {return cms_content_object($db,$id,true);}
function cms_content_values(PDO $db,string $key,string $id,bool $public=false,bool $search=false,?string $locale=null): array {
    $args=[];$value='v.value';$join='';
    if ($locale!==null) {
        $args[]=cms_language($locale);$value='coalesce(tr.value,v.value)';
        $join=' LEFT JOIN core_content_value_translations tr ON tr.type_key=v.type_key AND tr.entry_id=v.entry_id AND tr.field_key=v.field_key AND tr.locale=?';
    }
    $sql='SELECT v.field_key,'.$value.' AS value,f.title,f.title_i18n,f.field_type,f.position,f.parameter_key FROM core_content_values v JOIN core_content_fields f
          ON f.type_key=v.type_key AND f.field_key=v.field_key'.$join.' WHERE v.type_key=? AND v.entry_id=?';
    if ($public||$search) $sql.=' AND f.public=1 AND f.archived=0';
    if ($search) $sql.=' AND f.searchable=1';
    $rows=cms_query($db,$sql.' ORDER BY f.position,f.field_key',[...$args,$key,$id])->fetchAll();
    if (!$search) {
        $links=[];
        $sql='SELECT l.field_key,l.target_id,f.title,f.title_i18n,f.field_type,f.position,f.parameter_key FROM core_content_links l
            JOIN core_content_fields f USING(type_key,field_key) WHERE l.type_key=? AND l.entry_id=?';
        if ($public) $sql.=' AND f.public=1 AND f.archived=0';
        foreach(cms_query($db,$sql.' ORDER BY f.position,l.field_key,l.position',[$key,$id]) as $link) {
            $field=$link['field_key'];$target=$link['target_id'];unset($link['target_id']);
            if (!isset($links[$field])) $links[$field]=$link+['value'=>$target];
            else $links[$field]['value'].="\n".$target;
        }
        $rows=array_merge($rows,array_values($links));
    }
    $choices=[];
    $sql='SELECT v.field_key,v.option_key,o.title AS option_title,o.title_i18n AS option_i18n,f.title,f.title_i18n,f.field_type,f.position,f.parameter_key
        FROM core_content_choice_values v JOIN core_content_choice_options o USING(type_key,field_key,option_key)
        JOIN core_content_fields f USING(type_key,field_key) WHERE v.type_key=? AND v.entry_id=?';
    if ($public||$search) $sql.=' AND f.public=1 AND f.archived=0';
    if ($search) $sql.=' AND f.searchable=1';
    foreach(cms_query($db,$sql.' ORDER BY f.position,v.field_key,v.position',[$key,$id]) as $o) {
        $field=$o['field_key'];$option=$o['option_key'];
        $label=$locale===null?$o['option_title']:cms_text_version($o['option_title'],$o['option_i18n'],$locale,4096);
        unset($o['option_title'],$o['option_i18n'],$o['option_key']);
        if (!isset($choices[$field])) $choices[$field]=$o+['value'=>'','choice_labels'=>[]];
        $choices[$field]['value'].=($choices[$field]['value']===''?'':"\n").($search?$label:$option);
        $choices[$field]['choice_labels'][]=$label;
    }
    $rows=array_merge($rows,array_values($choices));
    usort($rows,static fn($a,$b)=>((int)$a['position']<=>(int)$b['position'])?:strcmp($a['field_key'],$b['field_key']));
    foreach($rows as &$f) {
        if ($locale!==null) $f['title']=cms_text_version($f['title'],$f['title_i18n'],$locale,4096);
        unset($f['title_i18n'],$f['position']);
    }
    unset($f);
    return array_column($rows,null,'field_key');
}
function cms_content_members(PDO $db,string $id): array {
    return cms_query($db,'SELECT set_key FROM core_content_members WHERE entry_id=? ORDER BY set_key',[cms_content_id($id)])->fetchAll(PDO::FETCH_COLUMN);
}
// One definition and validation path for creating, editing and publishing.
function cms_content_active_fields(PDO $db,string $key): array {
    return array_filter(cms_content_fields($db,$key),static fn($f)=>!(int)$f['archived']);
}
function cms_content_validate_values(PDO $db,array $fields,array $values,bool $published,string $id='',bool $complete=true): array {
    if (array_diff_key($values,$fields)||($complete&&array_diff_key($fields,$values)))
        throw new InvalidArgumentException('Incomplete content form.');
    $normalized=[];
    foreach($fields as $key=>$f) {
        $kind=$f['field_type'];$value=cms_content_field_value($kind,array_key_exists($key,$values)?$values[$key]:'');
        if ($value===''&&(int)$f['required']&&$published) throw new InvalidArgumentException('Missing required field: '.$key);
        if (cms_content_choice_type($kind)) cms_content_choice_validate($f,$value);
        if (cms_content_reference_type($kind)) foreach(cms_content_reference_ids($kind,$value) as $related) {
            $target=cms_content_entry($db,$related);
            if (!$target||$related===$id||($f['target_type']!==null&&$target['type_key']!==$f['target_type']))
                throw new DomainException('Invalid related object.');
        }
        if ($value!=='') $normalized[$key]=$value;
    }
    return $normalized;
}
// A single typed value writer serves materials and replies.
function cms_content_write_values(PDO $db,string $key,string $id,array $active,array $normalized): void {
    if (!$db->inTransaction()) throw new LogicException('Material transaction required.');
    foreach($active as $field=>$f) {
        if (cms_content_reference_type($f['field_type'])) {
            $next=cms_content_reference_ids($f['field_type'],$normalized[$field]??'');
            $before=cms_query($db,'SELECT target_id FROM core_content_links WHERE type_key=? AND entry_id=? AND field_key=? ORDER BY position',[$key,$id,$field])->fetchAll(PDO::FETCH_COLUMN);
            if ($before!==$next) {
                cms_query($db,'DELETE FROM core_content_links WHERE type_key=? AND entry_id=? AND field_key=?',[$key,$id,$field]);
                foreach($next as $pos=>$target) cms_query($db,'INSERT INTO core_content_links(type_key,entry_id,field_key,target_id,position) VALUES(?,?,?,?,?)',[$key,$id,$field,$target,$pos]);
            }
        } elseif (cms_content_choice_type($f['field_type'])) {
            $next=cms_content_choice_ids($f['field_type'],$normalized[$field]??'');
            $before=cms_query($db,'SELECT option_key FROM core_content_choice_values WHERE type_key=? AND entry_id=? AND field_key=? ORDER BY position',[$key,$id,$field])->fetchAll(PDO::FETCH_COLUMN);
            if ($before!==$next) {
                cms_query($db,'DELETE FROM core_content_choice_values WHERE type_key=? AND entry_id=? AND field_key=?',[$key,$id,$field]);
                foreach($next as $pos=>$option) cms_query($db,'INSERT INTO core_content_choice_values(type_key,entry_id,field_key,option_key,position) VALUES(?,?,?,?,?)',[$key,$id,$field,$option,$pos]);
            }
        } elseif (isset($normalized[$field]))
            cms_query($db,'INSERT INTO core_content_values(type_key,entry_id,field_key,value,order_key) VALUES(?,?,?,?,?)
                ON CONFLICT(type_key,entry_id,field_key) DO UPDATE SET value=excluded.value,order_key=excluded.order_key',
                [$key,$id,$field,$normalized[$field],cms_content_order_key($f['field_type'],$normalized[$field])]);
        else cms_query($db,'DELETE FROM core_content_values WHERE type_key=? AND entry_id=? AND field_key=?',[$key,$id,$field]);
    }
}
function cms_content_author_fields(array $fields,bool $reply=false): array {
    $out=[];
    foreach($fields as $key=>$f) {
        $mode=(int)$f[$reply?'reply_input':'author_input'];
        if (!$mode||!(int)$f['public']||(int)$f['archived']||cms_content_media_type($f['field_type'])||cms_content_reference_type($f['field_type'])) continue;
        if ($reply) $f['required']=$mode===2?1:0;
        $out[$key]=$f;
    }
    return $out;
}
function cms_content_reply_fields(PDO $db,string $type): array {
    return cms_content_author_fields(cms_content_active_fields($db,$type),true);
}
function cms_content_author_values(array $fields,$input): array {
    if (!is_array($input)||array_diff_key($input,$fields)||array_diff_key($fields,$input))
        throw new InvalidArgumentException('Incomplete author fields.');
    $values=[];foreach($fields as $key=>$f) $values[$key]=cms_content_field_value($f['field_type'],$input[$key]);
    return $values;
}
// The same physical insertion path sets identity, author, state and times
// for root materials and replies. Only trusted, validated core callers use it.
function cms_content_insert_object(PDO $db,string $key,?int $author,array $row): string {
    if (!$db->inTransaction()) throw new LogicException('Material transaction required.');
    $id='c-'.bin2hex(random_bytes(16));$now=time();
    cms_query($db,'INSERT INTO core_content_entries(entry_id,type_key,title,body,summary,locale,author_id,state,publish_at,created_at,updated_at,discussion_closed,position,thread_id,reply_no,parent_reply)
        VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$id,$key,$row['title']??'',$row['body']??'',$row['summary']??'',$row['locale'],$author,$row['state'],$row['publish_at']??0,$now,$now,$row['discussion_closed']??0,$row['position']??0,$row['thread_id']??null,$row['reply_no']??null,$row['parent_reply']??null]);
    return $id;
}
// Trusted creation callers supply only their validated values; the selected
// type owns identity and schema revision. Editing remains a complete form.
function cms_content_create(PDO $db,array $type,array $input,?int $author=null): string {
    return cms_content_save($db,['type_key'=>$type['type_key'],'type_revision'=>$type['revision'],'entry_id'=>'','revision'=>0]+$input+['state'=>'draft'],$author,true);
}
function cms_content_save(PDO $db,array $post,?int $author=null,bool $sparse=false): string {
    $key=cms_content_key($post['type_key']??null);$id=$post['entry_id']??'';
    $revision=cms_content_revision($post['revision']??null);$schema=cms_content_revision($post['type_revision']??null,1);
    if ($revision===0&&$id!=='') throw new InvalidArgumentException('Invalid new entry identity.');
    if ($revision!==0) {
        if ($sparse) throw new InvalidArgumentException('Sparse values are creation only.');
        cms_content_id($id);
    }
    $title=cms_plain_text($post['title']??null,4096);$body=$post['body']??'';
    require_once dirname(__DIR__).'/editor-html.php';
    sps_editor_html_validate($body);
    $summary=cms_plain_text($post['summary']??'',16384,true);$locale=cms_language($post['locale']??null);
    $state=$post['state']??null;$date=cms_content_revision($post['publish_at']??0);$position=cms_content_revision($post['position']??0);$closed=isset($post['discussion_closed'])?1:0;
    $values=$post['values']??[];$sets=$post['sets']??[];
    if (!is_array($values)||!is_array($sets)||!array_is_list($sets)||!in_array($state,['draft','pending','published','archived'],true))
        throw new InvalidArgumentException('Invalid content data.');
    $sets=array_values(array_unique(array_map('cms_content_key',$sets)));
    $write=static function(PDO $db) use($key,$id,$revision,$schema,$title,$body,$summary,$locale,$state,$date,$values,$author,$sets,$closed,$position,$sparse) {
        $type=cms_content_type($db,$key);
        if (!$type||(int)$type['revision']!==$schema) throw new DomainException('Content type changed. Reopen editor.');
        if (array_diff($sets,array_keys(cms_content_sets($db)))) throw new DomainException('Grouping no longer exists.');
        $active=cms_content_active_fields($db,$key);
        $normalized=cms_content_validate_values($db,$active,$values,$state==='published',$id,!$sparse);
        if ($revision!==0&&cms_query($db,'SELECT 1 FROM core_content_translations WHERE entry_id=? AND locale=?',[$id,$locale])->fetchColumn()!==false)
            throw new DomainException('Clear the translation before changing the source language.');
        $now=time();
        if ($revision===0) {
            $id=cms_content_insert_object($db,$key,$author,compact('title','body','summary','locale','state','position')+['publish_at'=>$date,'discussion_closed'=>$closed]);
        } elseif (cms_query($db,'UPDATE core_content_entries SET title=?,body=?,summary=?,locale=?,state=?,publish_at=?,updated_at=?,discussion_closed=?,position=?,revision=revision+1 WHERE entry_id=? AND type_key=? AND revision=? AND thread_id IS NULL',
            [$title,$body,$summary,$locale,$state,$date,$now,$closed,$position,$id,$key,$revision])->rowCount()!==1) throw new DomainException('Content changed.');
        cms_content_write_values($db,$key,$id,$active,$normalized);
        $old=cms_content_members($db,$id);
        foreach(array_diff($old,$sets) as $set) cms_query($db,'DELETE FROM core_content_members WHERE entry_id=? AND set_key=?',[$id,$set]);
        foreach(array_diff($sets,$old) as $set) cms_query($db,'INSERT INTO core_content_members(set_key,entry_id) VALUES(?,?)',[$set,$id]);
        require_once __DIR__.'/content-media.php';
        cms_content_media_sync($db,$id,$body,$key);
        cms_content_history_append($db,$id);
        return $id;
    };
    return $db->inTransaction()?$write($db):cms_transaction($db,$write);
}
// Count visible threads in one query for an entire result page.
function cms_content_reply_stats(PDO $db,array $ids): array {
    if (!$ids) return [];
    $ids=array_map('cms_content_id',array_values(array_unique($ids)));
    $bind=implode(',',array_fill(0,count($ids),'?'));
    $sql='WITH RECURSIVE '.cms_content_comment_tree(cms_content_comment_root("entry_id IN ($bind)")).
        ', ranked AS (SELECT v.entry_id,c.created_at,a.login AS author,
        count(*) OVER(PARTITION BY v.entry_id) AS total,
        row_number() OVER(PARTITION BY v.entry_id ORDER BY c.created_at DESC,c.id DESC) AS rank
        FROM visible v JOIN core_content_replies c ON c.entry_id=v.entry_id AND c.id=v.id
        LEFT JOIN core_accounts a ON a.id=c.author_id)
        SELECT entry_id,created_at,author,total FROM ranked WHERE rank=1';
    return array_column(cms_query($db,$sql,$ids)->fetchAll(),null,'entry_id');
}
function cms_content_reply_counts(PDO $db,array $ids): array {
    return array_map(static fn(array $r)=>(int)$r['total'],cms_content_reply_stats($db,$ids));
}
function cms_content_visible_comments(PDO $db,string $id,int $number=1,int $size=30): array {
    if ($size<1) throw new InvalidArgumentException('Invalid page size.');
    $id=cms_content_id($id);
    $cte='WITH RECURSIVE '.cms_content_comment_tree(cms_content_comment_root('entry_id=?')).' ';
    $args=[$id];$total=(int)cms_query($db,$cte.'SELECT count(*) FROM visible',$args)->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));$number=max(1,min($number,$pages));
    $items=cms_query($db,cms_content_comment_list_sql(),[...$args,$size,($number-1)*$size])->fetchAll();
    return compact('items','total','pages','number');
}
function cms_content_comment_inside(PDO $db,array $selection,string $id,int $actor,?int $parent,$body,?string $locale=null,array $input=[],?int $schema=null): int {
    if (!$db->inTransaction()) throw new LogicException('Comment transaction required.');
    require_once __DIR__.'/content-query.php';
    $body=cms_content_plain_input(cms_content_input_fields(4),['body'=>$body])['body'];
    $entry=cms_content_public_entry($db,$selection,$id,$actor);
    if (!$entry||!(int)$entry['comments']||(int)$entry['discussion_closed']) throw new DomainException('Discussion unavailable.');
    $key=$entry['type_key'];cms_content_access_require($db,$actor,$key,'comment');
    if ($schema!==null&&(int)cms_content_type($db,$key)['revision']!==$schema) throw new DomainException('Reply form changed.');
    $fields=cms_content_reply_fields($db,$key);
    $values=cms_content_validate_values($db,$fields,cms_content_author_values($fields,$input),true);
    if ($parent!==null&&cms_query($db,"WITH RECURSIVE ancestors(id,parent_id,state) AS (
        SELECT id,parent_id,state FROM core_content_replies WHERE id=? AND entry_id=?
        UNION ALL SELECT c.id,c.parent_id,c.state FROM core_content_replies c JOIN ancestors a ON a.parent_id=c.id WHERE c.entry_id=?
        ) SELECT count(*)>0 AND min(state='published')=1 FROM ancestors",[$parent,$id,$id])->fetchColumn()!=1)
        throw new DomainException('Parent comment unavailable.');
    $number=(int)$db->query('UPDATE core_content_reply_counter SET last_no=last_no+1 WHERE singleton=1 RETURNING last_no')->fetchColumn();
    $object=cms_content_insert_object($db,$entry['type_key'],$actor,[
        'body'=>$body,'locale'=>cms_language($locale??$entry['locale']),'state'=>(int)$entry['moderated']?'pending':'published',
        'thread_id'=>$id,'reply_no'=>$number,'parent_reply'=>$parent]);
    cms_content_write_values($db,$key,$object,$fields,$values);
    cms_content_history_append($db,$object);
    return $number;
}
