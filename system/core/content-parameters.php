<?php
// SPDX-License-Identifier: MIT
// Shared definitions are independent of type-local labels, requirements,
// options, reference targets, public visibility and author permissions.
function cms_content_parameter_key($value): string {
    if (!is_string($value)||!preg_match('/^p-[a-f0-9]{32}$/D',$value)) throw new InvalidArgumentException('Invalid parameter identity.');
    return $value;
}
function cms_content_parameters(PDO $db): array {
    return array_column($db->query('SELECT p.*,(SELECT count(*) FROM core_content_fields f WHERE f.parameter_key=p.parameter_key) AS uses
        FROM core_content_parameters p ORDER BY p.title,p.suggested_key,p.parameter_key')->fetchAll(),null,'parameter_key');
}
function cms_content_parameter(PDO $db,string $id): array {
    $row=cms_query($db,'SELECT * FROM core_content_parameters WHERE parameter_key=?',[cms_content_parameter_key($id)])->fetch();
    if (!$row) throw new DomainException('Parameter unavailable.');
    return $row;
}
// Attach through the same field validator used for creating and editing a
// field. The client cannot change the kind or borrow another type's rights.
function cms_content_parameter_attach(PDO $db,array $post): string {
    $id=cms_content_parameter_key($post['parameter_key']??null);
    $p=cms_content_parameter($db,$id);
    $key=$post['field_key']??'';
    $field=cms_content_key($key===''?$p['suggested_key']:$key);
    $input=['type_key'=>$post['type_key']??null,'type_revision'=>$post['type_revision']??null,
        'field_key'=>$field,'parameter_key'=>$id,'title'=>$p['title'],'field_type'=>$p['field_type'],
        'translations'=>cms_text_versions_read($p['title_i18n'],4096),'position'=>$post['position']??0,
        'options_text'=>$post['options_text']??'','target_type'=>$post['target_type']??'','reply_input'=>$post['reply_input']??0];
    foreach(['required','public','searchable','author_input'] as $flag) if (isset($post[$flag])) $input[$flag]=1;
    return cms_content_field_save($db,$input);
}

// Resolve shared filters to the union of eligible type-local assignments.
// Public eligibility is checked again inside each correlated SQL predicate.
function cms_content_filter_fields(PDO $db,string $type,array $conditions,bool $public=true): array {
    $fields=$type===''?[]:cms_content_fields($db,$type);
    foreach($conditions as $c) {
        $key=$c['field'];
        if (!str_starts_with($key,'@')||isset($fields[$key])) continue;
        $id=cms_content_parameter_key(substr($key,1));
        $sql='SELECT f.* FROM core_content_fields f WHERE f.parameter_key=? AND f.archived=0';
        $args=[$id];
        if ($type!=='') {$sql.=' AND f.type_key=?';$args[]=$type;}
        if ($public) $sql.=' AND f.public=1 AND f.searchable=1';
        $rows=cms_query($db,$sql.' ORDER BY f.type_key,f.field_key',$args)->fetchAll();
        if (!$rows) continue;
        $field=$rows[0];
        if (cms_content_choice_type($field['field_type'])) {
            $field['options']=[];
            foreach($rows as $r) foreach(cms_query($db,'SELECT option_key FROM core_content_choice_options WHERE type_key=? AND field_key=?',[$r['type_key'],$r['field_key']])->fetchAll(PDO::FETCH_COLUMN) as $option)
                $field['options'][$option]=true;
        }
        $fields[$key]=$field;
    }
    return $fields;
}

// Shared selectors use the catalog's label and kind, but their presence
// and visibility come from the individual type assignments.
function cms_content_layout_parameters(PDO $db,string $type,bool $public=false): array {
    $where=[];$args=[];
    if ($type!=='') {$where[]='f.type_key=?';$args[]=$type;}
    if ($public) $where[]='f.public=1 AND f.archived=0 AND t.enabled=1';
    $sql="SELECT DISTINCT '@'||p.parameter_key AS selector,p.* FROM core_content_parameters p
        JOIN core_content_fields f USING(parameter_key) JOIN core_content_types t USING(type_key)";
    return array_column(cms_query($db,$sql.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY p.parameter_key',$args)->fetchAll(),null,'selector');
}
function cms_content_layout_columns(PDO $db,string $type,string $order,string $locale): array {
    $parameters=cms_content_layout_parameters($db,$type,true);
    if ($type==='') {
        // Mixed collections can align fields only by the common identity,
        // never by a coincidentally identical local spelling.
        if (in_array($order,['*','-'],true)) return [];
        foreach(explode("\n",$order) as $key) if (!str_starts_with($key,'@')) return [];
        $fields=$parameters;
    } else $fields=array_filter(cms_content_fields($db,$type),static fn($f)=>(int)$f['public']&&!(int)$f['archived']);
    $out=[];
    foreach(cms_content_layout_select($fields,$order) as $key=>$f) {
        if (isset($parameters[$key])) $f=$parameters[$key];
        $out[$key]=cms_text_version($f['title'],$f['title_i18n'],$locale,4096);
    }
    return $out;
}
