<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/prompts.php';

// Modules select computed fields explicitly. Form inputs and account records are outside this contract.
function cms_reading_sections(array $reading,array $fieldsByEntry,callable $lookup,string $locale): array {
    $sections=[];
    foreach($fieldsByEntry as $id=>$keys) {
        $facts=[];
        foreach($keys as $key) {
            if(!array_key_exists($key,$reading)) throw new LogicException('Missing calculated reading field.');
            $facts[$key]=$reading[$key];
        }
        $entry=$lookup($id,$locale);
        if($entry['id']!==$id) throw new LogicException('Incorrect handbook entry.');
        $sections[]=['reference'=>$entry,'facts'=>$facts];
    }
    return $sections;
}

function cms_reading_report_messages(array $sections,string $locale): array {
    if(!$sections) throw new LogicException('Missing report evidence.');
    $instruction='Write a detailed symbolic interpretation in the requested language, using only the supplied reference entries and their calculated facts. '
        .'For each entry cite its supplied id and explain the actual values for this chart in 2–4 sentences. Preserve ties, distinguish missing contacts and shared roles, and label partial measures. '
        .'Then synthesize the connections and state what the evidence leaves open. Do not invent personal details, diagnoses, forecasts, additional sources or dates. '
        .'Return only a JSON object with sections (an array with exactly one object per supplied reference, fields id and text), synthesis and limits (two plain text strings).';
    return [['role'=>'system','content'=>$instruction],
        ['role'=>'user','content'=>json_encode(['language'=>$locale,'sections'=>$sections],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]];
}

function cms_reading_report_result(string $raw,array $sections): array {
    $answer=sps_ai_result_object($raw,['sections','synthesis','limits']);
    $rows=$answer['sections'];
    if(!is_array($rows)||!array_is_list($rows)||count($rows)!==count($sections)||!$sections)
        throw new RuntimeException(cms_t('ai_response_format'));
    $expected=array_column(array_column($sections,'reference'),'id');
    $texts=[];
    foreach($rows as $row) {
        if(!is_array($row)||count($row)!==2||!isset($row['id'],$row['text'])||!in_array($row['id'],$expected,true)||isset($texts[$row['id']]))
            throw new RuntimeException(cms_t('ai_response_format'));
        $texts[$row['id']]=sps_ai_result_text($row['text'],1600,false);
    }
    return ['texts'=>$texts,'synthesis'=>sps_ai_result_text($answer['synthesis'],1600,false),
        'limits'=>sps_ai_result_text($answer['limits'],900,false)];
}
