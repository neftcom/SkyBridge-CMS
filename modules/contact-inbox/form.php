<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__,2).'/system/core/form-values.php';
require_once __DIR__.'/public.php';
function cms_contact_form_fields(array $channels): array {
    $labels=static fn($key)=>cms_mt('contact-inbox',$key);
    return [
        'name'=>['type'=>'text','label'=>$labels('name'),'required'=>true,'max_bytes'=>480,'max_chars'=>120,'autocomplete'=>'name'],
        'email'=>['type'=>'email','label'=>$labels('email'),'required'=>true,'max_bytes'=>254,'max_chars'=>254,'autocomplete'=>'email'],
        'phone'=>['type'=>'phone','label'=>$labels('phone'),'required'=>true,'max_bytes'=>40,'max_chars'=>40,'autocomplete'=>'tel'],
        'channel'=>['type'=>'choice','label'=>$labels('delivery'),'required'=>true,'max_bytes'=>32,'options'=>$channels],
        'message'=>['type'=>'textarea','label'=>$labels('message'),'required'=>true,'max_bytes'=>32000,'max_chars'=>32000]
    ];
}
function cms_contact_form_message(array $fields,array $values): string {
    $lines=[];
    foreach($fields as $key=>$field) if (!in_array($key,['channel','message'],true))
        $lines[]=$field['label'].': '.$values[$key];
    return implode("\n",$lines)."\n\n".$values['message'];
}
