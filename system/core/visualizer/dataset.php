<?php
// SPDX-License-Identifier: MIT
// Neutral display data, not a second store, query engine or domain calculator.
require_once __DIR__.'/scene.php';

function cms_visualizer_dataset_number($v): string {
    if(is_int($v)) $v=(string)$v;
    if(!is_string($v)||strlen($v)>64||
        !preg_match('/^[+-]?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]{1,3})?$/D',$v)||
        !is_finite((float)$v)||abs((float)$v)>1e100)
        throw new InvalidArgumentException('visualizer_dataset_number');
    // Keep the source's exact decimal representation for the table and
    // receipt. Charts use a documented display-only linear projection.
    if((float)$v===0.0&&preg_match('/[1-9]/',preg_split('/[eE]/',$v,2)[0]))
        throw new InvalidArgumentException('visualizer_dataset_underflow');
    return $v;
}
function cms_visualizer_dataset_kind($kind): string {
    if(!in_array($kind,['text','number','boolean'],true))
        throw new InvalidArgumentException('visualizer_dataset_kind');
    return $kind;
}
function cms_visualizer_dataset_cell($v,string $kind,bool $source=false): ?string {
    if($v===null) return null;
    return match($kind) {
        'text'=>cms_plain_text($v,1024,true),
        'number'=>cms_visualizer_dataset_number($v),
        'boolean'=>$source?(is_bool($v)?($v?'true':'false'):throw new InvalidArgumentException('visualizer_dataset_boolean')):
            (in_array($v,['true','false'],true)?$v:throw new InvalidArgumentException('visualizer_dataset_boolean')),
        default=>throw new InvalidArgumentException('visualizer_dataset_kind')
    };
}
function cms_visualizer_dataset_columns(array $columns): array {
    $out=[];$ids=[];
    foreach(cms_visualizer_list($columns,16) as $column) {
        if(!is_array($column)) throw new InvalidArgumentException('visualizer_dataset_column');
        cms_visualizer_keys($column,['id','label','kind']);
        $out[]=['id'=>cms_visualizer_id($column['id'],$ids),
            'label'=>cms_plain_text($column['label'],128),'kind'=>cms_visualizer_dataset_kind($column['kind'])];
    }
    if(!$out) throw new InvalidArgumentException('visualizer_dataset_column');
    return $out;
}
function cms_visualizer_dataset_bytes(array $canonical): string {
    return json_encode($canonical,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}
// Inert HTML template text only: protect the HTML tokenizer from tags and
// entities, without expanding every JSON quote into an HTML character reference.
// This is a presentation transport, not canonical bytes for hashing.
function cms_visualizer_template_json(array $model): string {
    return json_encode($model,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP);
}
function cms_visualizer_dataset(array $data): array {
    cms_visualizer_keys($data,['format','columns','rows']);
    if($data['format']!==1||!is_array($data['columns']))
        throw new InvalidArgumentException('visualizer_dataset_format');
    $columns=cms_visualizer_dataset_columns($data['columns']);$rows=cms_visualizer_list($data['rows'],2048);
    $n=count($columns);
    if(count($rows)*$n>16384) throw new InvalidArgumentException('visualizer_dataset_budget');
    $out=['format'=>1,'columns'=>$columns,'rows'=>[]];$bytes=0;
    foreach($rows as $row) {
        $cells=cms_visualizer_list($row,$n);
        if(count($cells)!==$n) throw new InvalidArgumentException('visualizer_dataset_row');
        $line=[];
        foreach($cells as $i=>$v) {
            if($v!==null&&!is_string($v)) throw new InvalidArgumentException('visualizer_dataset_cell');
            $v=cms_visualizer_dataset_cell($v,$columns[$i]['kind']);
            $bytes+=$v===null?4:strlen($v);
            if($bytes>1048576) throw new InvalidArgumentException('visualizer_dataset_budget');
            $line[]=$v;
        }
        $out['rows'][]=$line;
    }
    if(strlen(cms_visualizer_dataset_bytes($out))>1048576)
        throw new InvalidArgumentException('visualizer_dataset_budget');
    return $out;
}
function cms_visualizer_project_rows(array $in): array {
    // The core read graph has already authorized the source operation.
    // A selector is one literal top-level field, never an expression/path.
    $columns=[];$fields=[];
    foreach(cms_visualizer_list($in['columns'],16) as $c) {
        if(!is_array($c)) throw new InvalidArgumentException('visualizer_dataset_column');
        cms_visualizer_keys($c,['id','label','kind','field']);
        if(!is_string($c['field'])||!preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]{0,63}$/D',$c['field']))
            throw new InvalidArgumentException('visualizer_dataset_field');
        $fields[]=$c['field'];unset($c['field']);$columns[]=$c;
    }
    $columns=cms_visualizer_dataset_columns($columns);$rows=cms_visualizer_list($in['rows'],2048);
    if(count($rows)*count($columns)>16384) throw new InvalidArgumentException('visualizer_dataset_budget');
    $out=[];$bytes=0;
    foreach($rows as $row) {
        if(!is_array($row)||array_is_list($row)||count($row)>256)
            throw new InvalidArgumentException('visualizer_dataset_row');
        $line=[];
        foreach($fields as $i=>$field) {
            if(!array_key_exists($field,$row)) throw new InvalidArgumentException('visualizer_dataset_field_missing');
            $v=cms_visualizer_dataset_cell($row[$field],$columns[$i]['kind'],true);
            $bytes+=$v===null?4:strlen($v);
            if($bytes>1048576) throw new InvalidArgumentException('visualizer_dataset_budget');
            $line[]=$v;
        }
        $out[]=$line;
    }
    $data=cms_visualizer_dataset(['format'=>1,'columns'=>$columns,'rows'=>$out]);
    return ['dataset'=>$data,'dataset_sha256'=>hash('sha256',cms_visualizer_dataset_bytes($data))];
}
function cms_visualizer_dataset_index(array $data,string $id): int {
    foreach($data['columns'] as $i=>$column) if($column['id']===$id) return $i;
    throw new InvalidArgumentException('visualizer_dataset_unknown_column');
}
