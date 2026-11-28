<?php
require_once __DIR__.'/material-value.php';
require_once __DIR__.'/localized-text.php';

// Classification is orthogonal to catalog membership. Categories and
// attributes belong to the material module; neither grants access.
function cms_meta_label(array $row,?string $locale=null): string {
    return cms_text_version($row['title'],$row['title_i18n'],$locale??cms_locale(),4096);
}
function cms_meta_categories(PDO $db,string $module,?string $locale=null): array {
    $p=cms_catalog_prefix($module);$rows=[];$children=[];
    if (!cms_catalog_ready($db,$module)) return [];
    foreach($db->query('SELECT * FROM '.$p.'material_categories ORDER BY title,category_key') as $row) {
        $key=$row['category_key'];$rows[$key]=$row;$children[$row['parent_key']??''][]=$key;
    }
    $stack=[];$out=[];
    foreach(array_reverse($children['']??[]) as $key) $stack[]=[$key,''];
    while($stack) {
        [$key,$path]=array_pop($stack);
        if (isset($out[$key])) throw new RuntimeException('Invalid category tree.');
        $row=$rows[$key];$row['label']=$path.cms_meta_label($row,$locale);
        $row['translations']=cms_text_versions_read($row['title_i18n'],4096);
        $out[$key]=$row;
        foreach(array_reverse($children[$key]??[]) as $child) $stack[]=[$child,$row['label'].' / '];
    }
    if (count($out)!==count($rows)) throw new RuntimeException('Invalid category tree.');
    return $out;
}
function cms_meta_fields(PDO $db,string $module,?string $locale=null): array {
    $p=cms_catalog_prefix($module);$out=[];
    if (!cms_catalog_ready($db,$module)) return [];
    foreach($db->query('SELECT * FROM '.$p.'material_fields ORDER BY position,field_key') as $row) {
        $row['label']=cms_meta_label($row,$locale);
        $row['translations']=cms_text_versions_read($row['title_i18n'],4096);
        $out[$row['field_key']]=$row;
    }
    return $out;
}
function cms_meta_record_exists(PDO $db,string $module,string $id): bool {
    if (!sps_content_id_valid($id)||!cms_catalog_ready($db,$module)) return false;
    return cms_query($db,'SELECT 1 FROM '.cms_catalog_prefix($module).'record_rows WHERE space=? AND record_key=? AND item_id=?',
        ['module:'.$module,'list.dat',$id])->fetchColumn()!==false;
}
function cms_meta_snapshot(PDO $db,string $module,string $id): array {
    $p=cms_catalog_prefix($module);
    if (!cms_catalog_ready($db,$module)) return ['categories'=>[],'values'=>[]];
    $categories=cms_query($db,'SELECT category_key FROM '.$p.'material_category_links WHERE item_id=? ORDER BY category_key',[$id])->fetchAll(PDO::FETCH_COLUMN);
    $values=array_column(cms_query($db,'SELECT field_key,value FROM '.$p.'material_values WHERE item_id=? ORDER BY field_key',[$id])->fetchAll(),'value','field_key');
    return cms_material_metadata_normalize(compact('categories','values'));
}
function cms_meta_apply_inside(PDO $db,string $module,string $id,array $snapshot): void {
    if (!$db->inTransaction()) throw new LogicException('Metadata transaction required.');
    if (!cms_meta_record_exists($db,$module,$id)) throw new DomainException('Material not found.');
    $p=cms_catalog_prefix($module);$space='module:'.$module;
    $next=cms_material_metadata_normalize($snapshot);$old=cms_meta_snapshot($db,$module,$id);
    $fields=array_column($db->query('SELECT field_key,field_type FROM '.$p.'material_fields')->fetchAll(),'field_type','field_key');
    $categories=array_fill_keys($db->query('SELECT category_key FROM '.$p.'material_categories')->fetchAll(PDO::FETCH_COLUMN),true);
    foreach($next['categories'] as $key) if (!isset($categories[$key])) throw new DomainException('Category no longer exists.');
    foreach($next['values'] as $key=>&$value) {
        if (!isset($fields[$key])) throw new DomainException('Field no longer exists.');
        $value=cms_material_value($fields[$key],$value);
        if ($value==='') throw new InvalidArgumentException('Empty metadata value.');
    }
    unset($value);
    foreach(array_diff($old['categories'],$next['categories']) as $key)
        cms_query($db,'DELETE FROM '.$p.'material_category_links WHERE item_id=? AND category_key=?',[$id,$key]);
    foreach(array_diff($next['categories'],$old['categories']) as $key)
        cms_query($db,'INSERT INTO '.$p.'material_category_links(category_key,space,record_key,item_id) VALUES(?,?,?,?)',[$key,$space,'list.dat',$id]);
    foreach(array_diff_key($old['values'],$next['values']) as $key=>$value)
        cms_query($db,'DELETE FROM '.$p.'material_values WHERE item_id=? AND field_key=?',[$id,$key]);
    foreach($next['values'] as $key=>$value) if (($old['values'][$key]??null)!==$value)
        cms_query($db,'INSERT INTO '.$p.'material_values(field_key,space,record_key,item_id,value) VALUES(?,?,?,?,?)
            ON CONFLICT(field_key,item_id) DO UPDATE SET value=excluded.value',[$key,$space,'list.dat',$id,$value]);
}
function cms_meta_revision(string $module,string $id,array $state,array $categories,array $fields): string {
    // Revisions bind to stable definitions and values, not the current locale.
    $a=array_column($categories,'revision','category_key');$b=array_column($fields,'revision','field_key');
    ksort($a);ksort($b);
    return hash('sha256',json_encode([$module,$id,$state,$a,$b],JSON_THROW_ON_ERROR));
}
function cms_meta_editor(PDO $db,string $module,string $id): array {
    if (!cms_meta_record_exists($db,$module,$id)) throw new InvalidArgumentException('Material not found.');
    $state=cms_meta_snapshot($db,$module,$id);$categories=cms_meta_categories($db,$module);$fields=cms_meta_fields($db,$module);
    return ['id'=>$id,'categories'=>$categories,'fields'=>$fields,'state'=>$state,
        'revision'=>cms_meta_revision($module,$id,$state,$categories,$fields)];
}
function cms_meta_save_record(string $module,array $post): string {
    $id=$post['id']??null;$revision=$post['metadata_revision']??null;
    if (!sps_content_id_valid($id)||!is_string($revision)||($post['metadata_complete']??null)!=='1')
        throw new InvalidArgumentException('Incomplete metadata form.');
    $categories=cms_material_category_keys($post['categories']??[]);
    $input=$post['values']??[];
    if (!is_array($input)) throw new InvalidArgumentException('Invalid values.');
    cms_transaction(cms_db(),static function(PDO $db) use($module,$id,$revision,$categories,$input) {
        $model=cms_meta_editor($db,$module,$id);
        if (!hash_equals($model['revision'],$revision)) throw new DomainException('Material classification changed. Reopen the form.');
        $active=array_filter($model['fields'],static fn($f)=>!(int)$f['archived']);
        if (array_diff_key($active,$input)||array_diff_key($input,$active)) throw new InvalidArgumentException('Incomplete field values.');
        $values=$model['state']['values'];
        foreach($active as $key=>$field) {
            $value=cms_material_value($field['field_type'],$input[$key]);
            if ($value==='') unset($values[$key]);else $values[$key]=$value;
        }
        cms_meta_apply_inside($db,$module,$id,compact('categories','values'));
    });
    return $id;
}
function cms_meta_save_category(string $module,array $post): string {
    $key=$post['category_key']??'';if ($key!=='') cms_material_category_key($key);
    $parent=$post['parent_key']??'';$parent=$parent===''?null:cms_material_category_key($parent);
    $title=cms_plain_text($post['title']??null,4096);$translations=cms_text_versions_encode($post['translations']??[],4096);
    $rev=filter_var($post['revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if ($rev===false) throw new InvalidArgumentException('Invalid revision.');
    return cms_transaction(cms_db(),static function(PDO $db) use($module,$key,$parent,$title,$translations,$rev) {
        $p=cms_catalog_prepare($db,$module);
        $parents=array_column($db->query('SELECT category_key,parent_key FROM '.$p.'material_categories')->fetchAll(),'parent_key','category_key');
        $new=$key==='';$key=$new?'k-'.bin2hex(random_bytes(16)):$key;
        cms_material_parent_valid($parents,$key,$parent);
        if ($new) {
            if ($rev!==0) throw new InvalidArgumentException('Invalid revision.');
            cms_query($db,'INSERT INTO '.$p.'material_categories(category_key,parent_key,title,title_i18n) VALUES(?,?,?,?)',[$key,$parent,$title,$translations]);
        } elseif (cms_query($db,'UPDATE '.$p.'material_categories SET parent_key=?,title=?,title_i18n=?,revision=revision+1 WHERE category_key=? AND revision=?',
            [$parent,$title,$translations,$key,$rev])->rowCount()!==1) throw new DomainException('Category changed.');
        return $key;
    });
}
function cms_meta_save_field(string $module,array $post): string {
    $key=cms_material_field_key($post['field_key']??null);
    $title=cms_plain_text($post['title']??null,4096);$translations=cms_text_versions_encode($post['translations']??[],4096);
    $revision=filter_var($post['revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    $position=filter_var($post['position']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if ($revision===false||$position===false) throw new InvalidArgumentException('Invalid field revision or order.');
    $public=isset($post['public'])?1:0;$filterable=isset($post['filterable'])?1:0;$archived=isset($post['archived'])?1:0;
    if ($filterable&&!$public) throw new InvalidArgumentException('Only a public field can be filtered.');
    return cms_transaction(cms_db(),static function(PDO $db) use($module,$key,$title,$translations,$revision,$position,$public,$filterable,$archived,$post) {
        $p=cms_catalog_prepare($db,$module);
        if ($revision===0) {
            $type=$post['field_type']??null;
            if (!in_array($type,cms_material_field_types(),true)) throw new InvalidArgumentException('Invalid field type.');
            cms_query($db,'INSERT INTO '.$p.'material_fields(field_key,title,title_i18n,field_type,public,filterable,archived,position) VALUES(?,?,?,?,?,?,?,?)',
                [$key,$title,$translations,$type,$public,$filterable,$archived,$position]);
        } elseif (cms_query($db,'UPDATE '.$p.'material_fields SET title=?,title_i18n=?,public=?,filterable=?,archived=?,position=?,revision=revision+1 WHERE field_key=? AND revision=?',
            [$title,$translations,$public,$filterable,$archived,$position,$key,$revision])->rowCount()!==1) throw new DomainException('Field changed.');
        return $key;
    });
}
function cms_meta_delete_definition(string $module,string $kind,array $post): void {
    if (!in_array($kind,['category','field'],true)) throw new LogicException('Unknown definition.');
    $isCategory=$kind==='category';$key=$isCategory?cms_material_category_key($post['category_key']??null):cms_material_field_key($post['field_key']??null);
    $revision=filter_var($post['revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($revision===false) throw new InvalidArgumentException('Invalid revision.');
    cms_transaction(cms_db(),static function(PDO $db) use($module,$isCategory,$key,$revision) {
        $p=cms_catalog_prepare($db,$module);
        $column=$isCategory?'category_key':'field_key';
        $table=$p.($isCategory?'material_categories':'material_fields');
        $links=$p.($isCategory?'material_category_links':'material_values');
        if (cms_query($db,'SELECT 1 FROM '.$links.' WHERE '.$column.'=? LIMIT 1',[$key])->fetchColumn()!==false||
            ($isCategory&&cms_query($db,'SELECT 1 FROM '.$table.' WHERE parent_key=? LIMIT 1',[$key])->fetchColumn()!==false))
            throw new DomainException('Definition is in use.');
        $path=$isCategory?'$.metadata.categories':'$.metadata.values';$match=$isCategory?'j.value':'j.key';
        if (cms_query($db,"SELECT 1 FROM ".$p."records r,json_each(r.payload,?) j WHERE r.space=? AND r.record_key LIKE 'trash/%.json' AND r.format='json' AND ".$match."=? LIMIT 1",
            [$path,'module:'.$module,$key])->fetchColumn()!==false) throw new DomainException('Definition belongs to a restorable material.');
        if (cms_query($db,'DELETE FROM '.$table.' WHERE '.$column.'=? AND revision=?',[$key,$revision])->rowCount()!==1)
            throw new DomainException('Definition changed.');
    });
}
