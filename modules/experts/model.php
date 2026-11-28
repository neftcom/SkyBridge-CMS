<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
require_once dirname(__DIR__,2).'/system/core/db.php';
require_once dirname(__DIR__,2).'/system/core/locale.php';
require_once dirname(__DIR__,2).'/system/core/translations.php';
require_once dirname(__DIR__,2).'/system/public-media.php';
require_once dirname(__DIR__,2).'/system/core/file-references.php';

// Stable type names and storage IDs are not translated. Labels are authored
// independently of the public interface language.
function cms_profile_types(): array {
    return ['text','textarea','number','date','boolean','email','url','file','image','select'];
}
function cms_profile_id($value,bool $new=false): int {
    $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$new?0:1]]);
    if ($id===false) throw new InvalidArgumentException('Invalid record ID.');
    return $id;
}
function cms_profile_labels($value): array {
    if (!is_array($value)) throw new InvalidArgumentException('Invalid labels.');
    $labels=[];
    foreach($value as $lang=>$text) {
        $lang=cms_language($lang);
        $text=cms_plain_text($text,1024,true);
        if ($text!=='') $labels[$lang]=$text;
    }
    if (!$labels) throw new InvalidArgumentException('Specify at least one label.');
    return $labels;
}
function cms_profile_label(string $raw,?string $locale=null): string {
    $labels=cms_profile_labels(json_decode($raw,true,32,JSON_THROW_ON_ERROR));
    $locale ??=cms_locale();
    return $labels[$locale] ?? $labels['ru'] ?? $labels['en'] ?? reset($labels);
}
function cms_profiles_db(): PDO {
    return cms_module_db('experts');
}
function cms_profile_collections(): array {
    if (!cms_db_exists()) return [];
    $db=cms_profiles_db();
    $rows=$db->query('SELECT * FROM mod_experts__collections ORDER BY id')->fetchAll();
    foreach($rows as &$row) {
        $row['labels']=json_decode($row['labels_json'],true,32,JSON_THROW_ON_ERROR);
        $row['label']=cms_profile_label($row['labels_json']);
    }
    unset($row);return $rows;
}
function cms_profile_collection(PDO $db,int $id): array {
    return cms_query($db,'SELECT * FROM mod_experts__collections WHERE id=?',[$id])->fetch()
        ?:throw new InvalidArgumentException('Collection not found.');
}
function cms_profile_fields(PDO $db,int $collection,bool $includeArchived=false): array {
    $sql='SELECT * FROM mod_experts__fields WHERE collection_id=?'.($includeArchived?'':' AND archived=0').' ORDER BY position,id';
    $rows=cms_query($db,$sql,[$collection])->fetchAll();
    foreach($rows as &$row) {
        $row['labels']=json_decode($row['labels_json'],true,32,JSON_THROW_ON_ERROR);
        $row['label']=cms_profile_label($row['labels_json']);
        $row['options']=json_decode($row['options_json'],true,32,JSON_THROW_ON_ERROR);
    }
    unset($row);return $rows;
}
function cms_profile_save_collection(array $post): int {
    $id=cms_profile_id($post['collection'] ?? 0,true);
    $revision=cms_profile_id($post['revision'] ?? 0,true);
    $labels=json_encode(cms_profile_labels($post['labels'] ?? null),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    $db=cms_profiles_db();
    if (!$id) {
        if ($revision!==0) throw new InvalidArgumentException('Invalid revision.');
        cms_query($db,'INSERT INTO mod_experts__collections(labels_json) VALUES(?)',[$labels]);
        return (int)$db->lastInsertId();
    }
    if (cms_query($db,'UPDATE mod_experts__collections SET labels_json=?,revision=revision+1 WHERE id=? AND revision=?',[$labels,$id,$revision])->rowCount()!==1)
        throw new DomainException('Collection changed.');
    return $id;
}
function cms_profile_options($value,string $type): array {
    if ($type!=='select') return [];
    if (!is_string($value) || !preg_match('//u',$value)) throw new InvalidArgumentException('Invalid choices.');
    $out=[];
    foreach(preg_split('/\R/u',$value) as $line) {
        $line=cms_plain_text($line,1024,true);
        if ($line!==''&&!in_array($line,$out,true)) $out[]=$line;
    }
    if (!$out) throw new InvalidArgumentException('Specify choices.');
    return $out;
}
function cms_profile_save_field(array $post): int {
    $db=cms_profiles_db();$collection=cms_profile_id($post['collection'] ?? null);
    $id=cms_profile_id($post['field'] ?? 0,true);$revision=cms_profile_id($post['revision'] ?? 0,true);
    $labels=json_encode(cms_profile_labels($post['labels'] ?? null),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    $position=filter_var($post['position'] ?? 0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if ($position===false) throw new InvalidArgumentException('Invalid field order.');
    $public=isset($post['public'])?1:0;$required=isset($post['required'])?1:0;$archived=isset($post['archived'])?1:0;
    return cms_transaction($db,static function(PDO $db) use($collection,$id,$revision,$labels,$position,$public,$required,$archived,$post) {
        cms_profile_collection($db,$collection);
        if (!$id) {
            $key=$post['field_key'] ?? null;$type=$post['field_type'] ?? null;
            if ($revision!==0 || !is_string($key) || !preg_match('/^[a-z][a-z0-9_-]{0,62}$/D',$key) || !in_array($type,cms_profile_types(),true))
                throw new InvalidArgumentException('Invalid field definition.');
            $options=json_encode(cms_profile_options($post['options'] ?? '',$type),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            cms_query($db,'INSERT INTO mod_experts__fields(collection_id,field_key,labels_json,field_type,options_json,required,public,position,archived) VALUES(?,?,?,?,?,?,?,?,?)',
                [$collection,$key,$labels,$type,$options,$required,$public,$position,$archived]);
            $id=(int)$db->lastInsertId();
        } else {
            $old=cms_query($db,'SELECT * FROM mod_experts__fields WHERE collection_id=? AND id=? AND revision=?',[$collection,$id,$revision])->fetch();
            if (!$old) throw new DomainException('Field changed.');
            // Existing select values may not be invalidated by a schema edit.
            $options=cms_profile_options($post['options'] ?? '',$old['field_type']);
            if ($old['field_type']==='select') {
                $values=cms_query($db,'SELECT DISTINCT value FROM mod_experts__values WHERE field_id=?',[$id])->fetchAll(PDO::FETCH_COLUMN);
                foreach($values as $v) if ($v!==''&&!in_array($v,$options,true)) throw new InvalidArgumentException('A used choice cannot be removed.');
            }
            $q=cms_query($db,'UPDATE mod_experts__fields SET labels_json=?,options_json=?,required=?,public=?,position=?,archived=?,revision=revision+1 WHERE collection_id=? AND id=? AND revision=?',
                [$labels,json_encode($options,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$required,$public,$position,$archived,$collection,$id,$revision]);
            if ($q->rowCount()!==1) throw new DomainException('Field changed.');
        }
        foreach(cms_query($db,'SELECT profile_id FROM mod_experts__values WHERE field_id=?',[$id])->fetchAll(PDO::FETCH_COLUMN) as $profileId)
            cms_profile_sync_media($db,$collection,(int)$profileId);
        // Every schema change invalidates all open record editors.
        cms_query($db,'UPDATE mod_experts__collections SET revision=revision+1 WHERE id=?',[$collection]);
        return $id;
    });
}
function cms_profile_file_value(string $value,string $kind): string {return cms_file_reference($value,$kind);}
function cms_profile_value(array $field,$value): string {
    $v=cms_plain_text($value,$field['field_type']==='textarea'?262144:16384,true);
    if ($v==='') {
        if ((int)$field['required']===1) throw new InvalidArgumentException('Required field: '.$field['label']);
        return '';
    }
    $type=$field['field_type'];
    switch($type) {
        case 'text': case 'textarea': return $v;
        case 'number':
            if (!preg_match('/^-?(?:0|[1-9]\d*)(?:\.\d+)?$/D',$v)) throw new InvalidArgumentException('Invalid number.');
            return $v;
        case 'date':
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$v,$m) || !checkdate((int)$m[2],(int)$m[3],(int)$m[1])) throw new InvalidArgumentException('Invalid date.');
            return $v;
        case 'boolean':
            if (!in_array($v,['0','1'],true)) throw new InvalidArgumentException('Invalid boolean.');
            return $v;
        case 'email':
            if (!filter_var($v,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Invalid email.');
            return $v;
        case 'url':
            $u=parse_url($v);
            if (!is_array($u)||!in_array(strtolower($u['scheme']??''),['http','https'],true)||empty($u['host'])||isset($u['user'])||isset($u['pass'])||!filter_var($v,FILTER_VALIDATE_URL))
                throw new InvalidArgumentException('Invalid URL.');
            return $v;
        case 'file': case 'image': return cms_profile_file_value($v,$type);
        case 'select':
            if (!in_array($v,$field['options'],true)) throw new InvalidArgumentException('Invalid choice.');
            return $v;
    }
    throw new InvalidArgumentException('Invalid field type.');
}
function cms_profile_get(PDO $db,int $collection,int $id): array {
    $record=cms_query($db,'SELECT * FROM mod_experts__profiles WHERE collection_id=? AND id=?',[$collection,$id])->fetch();
    if (!$record) throw new InvalidArgumentException('Profile not found.');
    $record['values']=array_column(cms_query($db,'SELECT field_id,value FROM mod_experts__values WHERE collection_id=? AND profile_id=?',[$collection,$id])->fetchAll(),'value','field_id');
    return $record;
}
function cms_profile_save(array $post): int {
    $db=cms_profiles_db();$collection=cms_profile_id($post['collection'] ?? null);
    $id=cms_profile_id($post['profile'] ?? 0,true);$revision=cms_profile_id($post['revision'] ?? 0,true);
    $schemaRevision=cms_profile_id($post['schema_revision'] ?? null);
    $title=cms_plain_text($post['title'] ?? null,4096);$description=cms_plain_text($post['description'] ?? '',262144,true);
    $public=isset($post['public'])?1:0;$input=$post['values'] ?? [];
    if (!is_array($input)) throw new InvalidArgumentException('Invalid profile values.');
    return cms_transaction($db,static function(PDO $db) use($collection,$id,$revision,$schemaRevision,$title,$description,$public,$input) {
        $schema=cms_profile_collection($db,$collection);
        if ((int)$schema['revision']!==$schemaRevision) throw new DomainException('Profile fields changed. Reopen the form.');
        $fields=cms_profile_fields($db,$collection);$allowed=array_fill_keys(array_column($fields,'id'),true);
        foreach($input as $key=>$v) if (!isset($allowed[$key])) throw new InvalidArgumentException('Unknown or archived field.');
        $values=[];
        foreach($fields as $field) $values[$field['id']]=cms_profile_value($field,$input[$field['id']] ?? '');
        if (!$id) {
            if ($revision!==0) throw new InvalidArgumentException('Invalid profile revision.');
            cms_query($db,'INSERT INTO mod_experts__profiles(collection_id,title,description,public,created_at,updated_at) VALUES(?,?,?,?,?,?)',[$collection,$title,$description,$public,time(),time()]);
            $id=(int)$db->lastInsertId();
        } elseif (cms_query($db,'UPDATE mod_experts__profiles SET title=?,description=?,public=?,updated_at=?,revision=revision+1 WHERE collection_id=? AND id=? AND revision=?',
            [$title,$description,$public,time(),$collection,$id,$revision])->rowCount()!==1) throw new DomainException('Profile changed.');
        foreach($values as $field=>$value) {
            if ($value==='') cms_query($db,'DELETE FROM mod_experts__values WHERE profile_id=? AND field_id=?',[$id,$field]);
            else cms_query($db,'INSERT INTO mod_experts__values(collection_id,profile_id,field_id,value) VALUES(?,?,?,?) ON CONFLICT(profile_id,field_id) DO UPDATE SET value=excluded.value',[$collection,$id,$field,$value]);
        }
        cms_profile_sync_media($db,$collection,$id);
        return $id;
    });
}
function cms_profile_sync_media(PDO $db,int $collection,int $id): void {
    $refs=[];
    $sql="SELECT v.field_id,v.value,f.public,f.archived,p.public AS record_public FROM mod_experts__values v JOIN mod_experts__fields f ON f.collection_id=v.collection_id AND f.id=v.field_id JOIN mod_experts__profiles p ON p.collection_id=v.collection_id AND p.id=v.profile_id WHERE v.collection_id=? AND v.profile_id=? AND f.field_type IN ('file','image')";
    foreach(cms_query($db,$sql,[$collection,$id]) as $r) $refs[$r['field_id']]=['path'=>$r['value'],'public'=>(int)$r['public']===1&&(int)$r['archived']===0&&(int)$r['record_public']===1];
    cms_media_ref_replace($db,'experts',(string)$collection,(string)$id,$refs);
}
function cms_profile_delete(int $collection,int $id,int $revision): void {
    cms_transaction(cms_profiles_db(),static function(PDO $db) use($collection,$id,$revision) {
        if (cms_query($db,'DELETE FROM mod_experts__profiles WHERE collection_id=? AND id=? AND revision=?',[$collection,$id,$revision])->rowCount()!==1)
            throw new DomainException('Profile changed.');
        cms_media_ref_replace($db,'experts',(string)$collection,(string)$id,[]);
    });
}
function cms_profiles_page(PDO $db,int $collection,int $number,int $size,bool $public=false,?int $selected=null): array {
    $where='collection_id=?'.($public?' AND public=1':'').($selected!==null?' AND id=?':'');
    $args=$selected===null?[$collection]:[$collection,$selected];
    $total=(int)cms_query($db,'SELECT count(*) FROM mod_experts__profiles WHERE '.$where,$args)->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));$number=max(1,min($number,$pages));
    $rows=cms_query($db,'SELECT * FROM mod_experts__profiles WHERE '.$where.' ORDER BY id DESC LIMIT ? OFFSET ?',[...$args,$size,($number-1)*$size])->fetchAll();
    return ['items'=>$rows,'total'=>$total,'number'=>$number,'pages'=>$pages];
}

function cms_profile_search(PDO $db,array $block,string $kind): iterable {
    if (!in_array($kind,['all','experts'],true)) return;
    $collection=cms_profile_id($block['config']['collection']??null);
    $sql="SELECT p.id,p.title,p.description,p.updated_at,f.labels_json,f.field_type,f.value
          FROM mod_experts__profiles p LEFT JOIN (
            SELECT v.profile_id,v.collection_id,f.id,f.position,f.labels_json,f.field_type,v.value
            FROM mod_experts__values v JOIN mod_experts__fields f
            ON f.id=v.field_id AND f.collection_id=v.collection_id
            WHERE f.public=1 AND f.archived=0 AND f.field_type<>'image'
          ) f ON f.profile_id=p.id AND f.collection_id=p.collection_id
          WHERE p.collection_id=? AND p.public=1 ORDER BY p.id,f.position,f.id";
    $item=null;$id=null;
    foreach(cms_query($db,$sql,[$collection]) as $r) {
        if ($id!==$r['id']) {
            if ($item!==null) yield $item;
            $id=$r['id'];$item=['kind'=>'experts','params'=>['pi'=>(string)$id],
                'title'=>$r['title'],'summary'=>$r['description'],'text'=>'','files'=>[],'modified'=>(int)$r['updated_at']];
        }
        if ($r['labels_json']!==null&&$r['value']!=='') {
            $label=cms_profile_label($r['labels_json'],cms_content_locale());
            if ($r['field_type']==='file') $item['files'][]=['url'=>$r['value'],'label'=>$label];
            else $item['text'].=$label.': '.$r['value']."\n";
        }
    }
    if ($item!==null) yield $item;
}
