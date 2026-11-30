<?php
require_once __DIR__.'/material-value.php';

// Stable keys are independent of labels, language, and presentation.
function cms_content_choice_type(string $type): bool {return cms_presentation_material_kind($type)==='choice';}
function cms_content_choice_languages(): array {return ['ru','en','de','fr','it','be'];}
function cms_content_choice_parse($text): array {
    $text=cms_plain_text($text,262144,true);$out=[];$languages=cms_content_choice_languages();
    foreach(preg_split('/\R/u',$text,-1,PREG_SPLIT_NO_EMPTY) as $line) {
        if (trim($line)==='') continue;
        $parts=array_map('trim',explode('|',$line));
        if (count($parts)<2||count($parts)>8) throw new InvalidArgumentException('Invalid choice option.');
        $key=cms_material_field_key($parts[0]);$title=cms_plain_text($parts[1],4096);
        if (isset($out[$key])) throw new InvalidArgumentException('Duplicate choice option.');
        $labels=[];
        foreach($languages as $i=>$locale) {
            $label=cms_plain_text($parts[$i+2]??'',4096,true);
            if ($label!=='') $labels[$locale]=$label;
        }
        $out[$key]=['title'=>$title,'title_i18n'=>json_encode((object)$labels,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)];
    }
    return $out;
}
function cms_content_choice_text(array $options): string {
    $out=[];
    foreach($options as $key=>$option) {
        $labels=json_decode($option['title_i18n'],true,16,JSON_THROW_ON_ERROR);
        $parts=[$key,$option['title']];
        foreach(cms_content_choice_languages() as $locale) $parts[]=$labels[$locale]??'';
        while(count($parts)>2&&end($parts)==='') array_pop($parts);
        $out[]=implode(' | ',$parts);
    }
    return implode("\n",$out);
}
function cms_content_choice_ids(string $type,$value): array {
    if (!cms_content_choice_type($type)) throw new InvalidArgumentException('Invalid choice field.');
    if (is_string($value)) {
        if (!preg_match('//u',$value)) throw new InvalidArgumentException('Invalid choice value.');
        if ($value==='') return [];
        $items=$type==='choice'?[$value]:preg_split('/\R/u',$value,-1,PREG_SPLIT_NO_EMPTY);
    } elseif ($type==='choices'&&is_array($value)&&array_is_list($value)) {
        $items=$value;
        if (($items[0]??null)==='') array_shift($items); // empty HTML form sentinel
    } else throw new InvalidArgumentException('Invalid choice value.');
    $out=[];
    foreach($items as $item) {
        $key=cms_material_field_key($item);
        if (isset($out[$key])) throw new InvalidArgumentException('Duplicate choice value.');
        $out[$key]=true;
    }
    return array_keys($out);
}
function cms_content_choice_validate(array $field,$value): array {
    $ids=cms_content_choice_ids($field['field_type'],$value);
    foreach($ids as $key) if (!isset($field['options'][$key])) throw new InvalidArgumentException('Unknown choice option.');
    return $ids;
}
