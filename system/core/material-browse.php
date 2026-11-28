<?php
require_once __DIR__.'/catalogs.php';
require_once dirname(__DIR__).'/content-visibility.php';

// No classification setting grants publication. The caller has already
// selected a live public catalog and applies the record visibility rules.
function cms_meta_public_values(PDO $db,string $module,array $ids): array {
    if (!$ids||!cms_catalog_ready($db,$module)) return [];
    $p=cms_catalog_prefix($module);$locale=cms_content_locale();$out=[];
    foreach(array_chunk(array_values(array_unique($ids)),400) as $chunk) {
        $bind=implode(',',array_fill(0,count($chunk),'?'));
        $sql='SELECT v.item_id,v.value,f.field_key,f.title,f.title_i18n,f.field_type
              FROM '.$p.'material_values v JOIN '.$p.'material_fields f ON f.field_key=v.field_key
              WHERE f.public=1 AND f.archived=0 AND v.item_id IN ('.$bind.') ORDER BY f.position,f.field_key';
        foreach(cms_query($db,$sql,$chunk) as $row) {
            try {$value=cms_material_value($row['field_type'],$row['value']);}
            catch(InvalidArgumentException $e) {continue;}
            if ($value==='') continue;
            $href=$row['field_type']==='url'?$value:null;
            if ($row['field_type']==='boolean') $value=cms_t($value==='1'?'yes':'no',$locale);
            $out[$row['item_id']][]=['label'=>cms_meta_label($row,$locale),'value'=>$value,'type'=>$row['field_type'],'href'=>$href];
        }
    }
    return $out;
}
// Include only categories used by visible records of this catalog and
// their ancestors. Labels of unrelated/private-only assignments are absent.
function cms_meta_browse_categories(PDO $db,string $module,string $scope): array {
    if (!cms_catalog_ready($db,$module)) return [];
    $p=cms_catalog_prefix($module);
    $categories=cms_meta_categories($db,$module,cms_content_locale());
    if (!$categories) return [];
    $where='c.scope_key=? AND c.public=1';
    if (($col=sps_content_visibility_column($module))!==null)
        $where.=" AND coalesce(trim(json_extract(r.fields_json,'$[".$col."]')),'')<>'hidden'";
    $sql='WITH RECURSIVE visible(key) AS (
        SELECT l.category_key FROM '.$p.'catalogs c JOIN '.$p.'catalog_members m ON m.scope_key=c.scope_key
        JOIN '.$p.'record_rows r ON r.space=m.space AND r.record_key=m.record_key AND r.item_id=m.item_id
        JOIN '.$p.'material_category_links l ON l.space=r.space AND l.record_key=r.record_key AND l.item_id=r.item_id
        WHERE '.$where.'
        UNION SELECT c.parent_key FROM '.$p.'material_categories c JOIN visible v ON v.key=c.category_key WHERE c.parent_key IS NOT NULL
    ) SELECT key FROM visible';
    $used=array_fill_keys(cms_query($db,$sql,[cms_catalog_scope($scope)])->fetchAll(PDO::FETCH_COLUMN),true);
    $out=[];
    foreach($categories as $key=>$row)
        if (isset($used[$key])) $out[$key]=$row['label'];
    return $out;
}
function cms_meta_browse_model(PDO $db,string $module,string $scope,int $block,array $query): array {
    $categories=cms_meta_browse_categories($db,$module,$scope);
    $fields=array_filter(cms_meta_fields($db,$module,cms_content_locale()),static fn($f)=>(int)$f['public']&&(int)$f['filterable']&&!(int)$f['archived']);
    $category=$query['mc_'.$block]??'';$field=$query['mf_'.$block]??'';$value=$query['mv_'.$block]??'';
    $invalid=false;
    try {
        if (!is_string($category)||($category!==''&&!isset($categories[$category]))) throw new InvalidArgumentException('Invalid category.');
        if (!is_string($field)||!is_string($value)||strlen($value)>1024||preg_match('/[\x00-\x1f\x7f]/',$value)||($field==='')!==($value==='')||
            ($field!==''&&!isset($fields[$field]))) throw new InvalidArgumentException('Invalid field filter.');
        if ($field!=='') {
            $value=cms_material_value($fields[$field]['field_type'],$value);
            if ($value==='') throw new InvalidArgumentException('Empty field filter.');
        }
    } catch(InvalidArgumentException $e) {$category=$field=$value='';$invalid=true;}
    return ['category'=>$category,'field'=>$field,'value'=>$value,'invalid'=>$invalid,
        'categories'=>$categories,'fields'=>array_column($fields,'label','field_key')];
}
function cms_meta_browse_predicate(string $module,array $filter): array {
    if (!empty($filter['invalid'])) return ['0',[]];
    $p=cms_catalog_prefix($module);$where=[];$args=[];
    if (($filter['category']??'')!=='') {
        $where[]='EXISTS (WITH RECURSIVE tree(key) AS (
            SELECT category_key FROM '.$p.'material_categories WHERE category_key=?
            UNION SELECT c.category_key FROM '.$p.'material_categories c JOIN tree t ON c.parent_key=t.key
        ) SELECT 1 FROM '.$p.'material_category_links l JOIN tree t ON t.key=l.category_key
           WHERE l.item_id=r.item_id AND l.space=r.space AND l.record_key=r.record_key)';
        $args[]=cms_material_category_key($filter['category']);
    }
    if (($filter['field']??'')!=='') {
        $where[]="EXISTS (SELECT 1 FROM ".$p."material_values v JOIN ".$p."material_fields f ON f.field_key=v.field_key
            WHERE v.item_id=r.item_id AND v.space=r.space AND v.record_key=r.record_key AND v.field_key=?
            AND f.public=1 AND f.archived=0 AND f.filterable=1
            AND CASE WHEN f.field_type IN ('text','textarea') THEN instr(v.value,?)>0 ELSE v.value=? END)";
        $args[]=cms_material_field_key($filter['field']);$args[]=$filter['value'];$args[]=$filter['value'];
    }
    return [$where?implode(' AND ',$where):'1',$args];
}
