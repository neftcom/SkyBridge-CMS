<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/plain-text.php';
require_once __DIR__.'/presentation-functions.php';

// Three base-3 digits: 0 hidden, 1 optional, 2 required. One canonical
// author profile; privileged editors retain access to all existing content.
define('CMS_CONTENT_AUTHOR_PROFILE',cms_presentation_catalog()['input_profiles']['author']);
define('CMS_CONTENT_REPLY_PROFILE',cms_presentation_catalog()['input_profiles']['reply']);
// The matrix, constructor and specialized forms own the same type rules.
function cms_content_rule_labels(): array {
    return array_map(static fn($rule)=>$rule[0],cms_presentation_catalog()['type_rules']);
}
function cms_content_rule_values(array $input,bool $checkbox=false): array {
    $rules=[];
    foreach(cms_content_rule_labels() as $key=>$label) {
        if ($checkbox) $rules[$key]=(int)isset($input[$key]);
        else {
            $value=$input[$key]??null;
            if (!in_array($value,[0,1,'0','1'],true)) throw new InvalidArgumentException('Invalid content rule.');
            $rules[$key]=(int)$value;
        }
    }
    return $rules;
}
function cms_structure_rule_defaults(string $preset): array {
    $catalog=cms_presentation_catalog();
    return array_replace(array_map(static fn($rule)=>$rule[1],$catalog['type_rules']),$catalog['presets'][$preset]['rules']??[]);
}
function cms_content_typical_input(string $preset): int {return cms_presentation_catalog()['presets'][$preset]['author_profile']??CMS_CONTENT_AUTHOR_PROFILE;}
function cms_content_system_fields(): array {return cms_presentation_catalog()['system_input'];}
function cms_content_input_modes(int $profile): array {
    if ($profile<0||$profile>26) throw new InvalidArgumentException('Invalid system parameters.');
    return array_map(static fn($field)=>intdiv($profile,$field['weight'])%3,cms_content_system_fields());
}
function cms_content_input_profile($input): int {
    $fields=cms_content_system_fields();
    if (!is_array($input)||array_diff_key($input,$fields)||array_diff_key($fields,$input))
        throw new InvalidArgumentException('Incomplete system parameters.');
    $profile=0;
    foreach($fields as $key=>$field) {
        if (!in_array($input[$key],[0,1,2,'0','1','2'],true)) throw new InvalidArgumentException('Invalid system parameter mode.');
        $profile+=(int)$input[$key]*$field['weight'];
    }
    return $profile;
}
// Only active public field bindings can be edited in the author input profile.
function cms_content_input_editable_fields(array $fields): array {
    return array_filter($fields,static fn(array $f): bool=>!(int)$f['archived']&&(int)$f['public']===1);
}
function cms_content_input_field_profile(array $fields,$input): array {
    $editable=cms_content_input_editable_fields($fields);
    if (!is_array($input)||array_diff_key($editable,$input)||array_diff_key($input,$editable))
        throw new InvalidArgumentException('Incomplete additional input parameters.');
    $out=[];
    foreach($editable as $key=>$f) {
        $mode=$input[$key];
        if (!is_array($mode)||count($mode)!==2||
            !in_array($mode['author_input']??null,[0,1,'0','1'],true)||
            !in_array($mode['reply_input']??null,[0,1,2,'0','1','2'],true))
            throw new InvalidArgumentException('Invalid additional input parameter mode.');
        $out[$key]=['author_input'=>(int)$mode['author_input'],'reply_input'=>(int)$mode['reply_input']];
    }
    return $out;
}
// Same opt-in defaults as a newly defined additional field.
function cms_content_input_default_field_modes(): array {
    return ['author_input'=>0,'reply_input'=>0];
}
function cms_content_input_fields(int $profile=CMS_CONTENT_AUTHOR_PROFILE): array {
    $out=[];$modes=cms_content_input_modes($profile);
    foreach(cms_content_system_fields() as $key=>$field) if ($modes[$key]) {
        unset($field['weight']);$out[$key]=$field+['required'=>$modes[$key]===2];
    }
    return $out;
}
function cms_content_plain_input(array $fields,array $input): array {
    $out=[];
    foreach(cms_content_system_fields() as $key=>$field) {
        if (!isset($fields[$key])) {
            if (array_key_exists($key,$input)) throw new InvalidArgumentException('System parameter unavailable: '.$key);
            continue;
        }
        $required=$fields[$key]['required'];
        $out[$key]=cms_plain_text(array_key_exists($key,$input)?$input[$key]:($required?null:''),$field['max_bytes'],!$required);
    }
    return $out;
}
function cms_content_author_record(array $fields,array $input,string $fallback): array {
    $system=cms_content_plain_input($fields,$input);
    $title=$system['title']??'';$body=$system['body']??'';
    return ['title'=>$title===''?$fallback:$title,'summary'=>$system['summary']??'',
        'body'=>$body===''?'':'<p>'.nl2br(htmlspecialchars($body,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),false).'</p>'];
}
// Editors can still access existing data that is no longer author-editable.
function cms_content_editor_record(array $input,bool $translation=false): array {
    $fields=cms_content_system_fields();
    $title=cms_plain_text($input['title']??($translation?'':null),$fields['title']['max_bytes'],$translation);
    $summary=cms_plain_text($input['summary']??'',$fields['summary']['max_bytes'],true);
    $body=$input['body']??'';
    require_once dirname(__DIR__).'/editor-html.php';
    sps_editor_html_validate($body);
    return compact('title','summary','body');
}
function cms_content_editor_fields(bool $owner,bool $translation=false): array {
    $fields=cms_content_input_fields();
    if ($owner) $fields['summary']['rows']=3;else unset($fields['summary']['rows']);
    $fields['body']=array_replace($fields['body'],['label'=>'body','required'=>false,'rows'=>$owner&&!$translation?12:10]);
    if ($translation) $fields['title']['required']=false;
    if ($owner) $fields['body']['class']='editor';else $fields['body']['suffix']=' (HTML)';
    return $fields;
}
