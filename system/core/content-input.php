<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/plain-text.php';

// Stable system parameter identifiers. Author input is a projection, not
// permission to set the author, dates, status, type or object identity.
function cms_content_input_fields(int $mask=7): array {
    $out=[];
    foreach([
        'title'=>['bit'=>1,'label'=>'title','type'=>'text','max_bytes'=>4096,'required'=>true],
        'summary'=>['bit'=>2,'label'=>'description','type'=>'textarea','rows'=>2,'max_bytes'=>16384,'required'=>false],
        'body'=>['bit'=>4,'label'=>'message','type'=>'textarea','rows'=>5,'max_bytes'=>65536,'required'=>true]
    ] as $key=>$field) if ($mask&$field['bit']) $out[$key]=$field;
    return $out;
}
function cms_content_input_mask($input): int {
    if (!is_array($input)||!array_is_list($input)) throw new InvalidArgumentException('Invalid system parameters.');
    $fields=cms_content_input_fields();$mask=0;
    foreach($input as $key) {
        if (!is_string($key)||!isset($fields[$key])) throw new InvalidArgumentException('Unknown system parameter.');
        $mask|=$fields[$key]['bit'];
    }
    return $mask;
}
function cms_content_plain_input(array $fields,array $input): array {
    $out=[];
    foreach(cms_content_input_fields() as $key=>$field) {
        if (!isset($fields[$key])) {
            if (array_key_exists($key,$input)) throw new InvalidArgumentException('System parameter unavailable: '.$key);
            continue;
        }
        $out[$key]=cms_plain_text($input[$key]??($field['required']?null:''),$field['max_bytes'],!$field['required']);
    }
    return $out;
}
// Editors can still access existing data that is no longer author-editable.
function cms_content_editor_fields(bool $owner): array {
    $fields=cms_content_input_fields();
    if ($owner) $fields['summary']['rows']=3;else unset($fields['summary']['rows']);
    $fields['body']=array_replace($fields['body'],['label'=>'body','required'=>false,'rows'=>$owner?12:10]);
    if ($owner) $fields['body']['class']='editor';else $fields['body']['suffix']=' (HTML)';
    return $fields;
}
