<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/form-values.php';
require_once __DIR__.'/content-layout.php';
require_once __DIR__.'/content-conditions.php';

// Input configuration projects the canonical content schema. No separate
// contact schema, executable validator, destination URL or client-supplied
// storage identifier is accepted.
function cms_form_input_kind(string $kind): bool {
    return in_array($kind,[...cms_material_field_types(),'choice','choices'],true);
}
function cms_form_definition(array $config,array $all): array {
    $available=array_filter($all,static fn($f)=>!(int)$f['archived']&&cms_form_input_kind($f['field_type']));
    $order=cms_content_layout_order($config['form_fields']??'-',$available);
    if ($order==='*') {
        // Expand only fields explicitly designated as author input; persist
        // their concrete keys, so a later private field is never exposed.
        $keys=array_keys(array_filter($available,static fn($f)=>(int)$f['author_input']));
        $order=$keys?implode("\n",$keys):'-';
    }
    if ($order==='-') throw new InvalidArgumentException('Select input fields.');
    $selected=cms_content_layout_select($available,$order);
    $phones=cms_content_layout_order($config['form_phone_fields']??'-',$selected);
    if ($phones==='*') throw new InvalidArgumentException('Choose specific phone fields.');
    $phoneKeys=$phones==='-'?[]:explode("\n",$phones);
    foreach($phoneKeys as $key) if ($selected[$key]['field_type']!=='text')
        throw new InvalidArgumentException('Phone validation requires a text field.');
    $audience=$config['form_audience']??'registered';$action=$config['form_action']??'store';
    if (!in_array($audience,['public','registered'],true)||!in_array($action,['store','deliver'],true))
        throw new InvalidArgumentException('Invalid form audience or action.');
    $channel=$action==='deliver'?($config['form_channel']??'choose'):'choose';
    $reply=$action==='deliver'?($config['form_reply_field']??''):'';
    if (!in_array($channel,['choose','mail','telegram','max'],true)||!is_string($reply)||
        ($reply!==''&&($selected[$reply]['field_type']??null)!=='email'))
        throw new InvalidArgumentException('Invalid delivery projection.');
    $raw=$config['filter_text']??'';
    if (!is_string($raw)) throw new InvalidArgumentException('Invalid validation conditions.');
    $conditions=[];
    foreach(cms_content_conditions($raw) as $condition)
        $conditions[]=cms_content_condition_normalize($condition,$selected,false);
    $normalized=['form_fields'=>$order,'form_phone_fields'=>$phones,'form_audience'=>$audience,
        'form_action'=>$action,'form_channel'=>$channel,'form_reply_field'=>$reply,
        'filter_text'=>cms_content_condition_text(cms_content_conditions(cms_content_condition_text($conditions)))];
    $fields=[];
    foreach($selected as $key=>$f) {
        $kind=in_array($key,$phoneKeys,true)?'phone':$f['field_type'];
        $fields[$key]=['type'=>$kind,'required'=>(bool)$f['required'],
            'max_bytes'=>$kind==='textarea'?262144:16384,'label'=>$f['title']];
        if (cms_content_choice_type($kind)) {
            if (!$f['options']) throw new InvalidArgumentException('Choice field has no options.');
            $fields[$key]['options']=array_column($f['options'],'title','option_key');
        }
    }
    return ['config'=>$normalized,'fields'=>$fields,'selected'=>$selected,'conditions'=>$conditions];
}
function cms_form_checked_values(array $definition,$input): array {
    $values=cms_form_values($definition['fields'],$input);
    foreach($definition['conditions'] as $condition) {
        $key=$condition['field'];
        if (!cms_content_condition_match($condition,$definition['selected'][$key]['field_type'],$values[$key]))
            throw new InvalidArgumentException('Form condition not satisfied: '.$key);
    }
    return $values;
}
function cms_form_submission_scope(int $id,int $revision,int $schema): string {
    if (min($id,$revision,$schema)<1) throw new InvalidArgumentException('Invalid form revision.');
    return 'content-form:'.$id.':'.$revision.':'.$schema;
}
