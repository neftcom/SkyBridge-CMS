<?php
// SPDX-License-Identifier: MIT

// Numeric usage only; never record a prompt, response body, credential,
// destination URL or raw HTTP headers. Provider-native counts are normalized.
function cms_ai_usage_metrics(array $result): array {
    $usage=$result['usage']??null;if (!is_array($usage)) return [];
    $fields=['prompt_tokens'=>$usage['prompt_tokens']??$usage['input_tokens']??null,
        'completion_tokens'=>$usage['completion_tokens']??$usage['output_tokens']??null,
        'reasoning_tokens'=>$usage['completion_tokens_details']['reasoning_tokens']??$usage['reasoning_tokens']??null,
        'total_tokens'=>$usage['total_tokens']??null];
    return array_filter($fields,static fn($v)=>is_int($v)&&$v>=0);
}

// Usage is a provider report, not a quotation, invoice or measured charge.
// Null denotes missing or malformed data; zero is retained only if reported.
// In particular, OpenAI cached input is included in prompt_tokens, whereas
// Anthropic reports cache-read and cache-creation counts separately.
function cms_ai_usage_count($value): ?int {
    return is_int($value)&&$value>=0?$value:null;
}
function cms_ai_usage_report_state(array $counts): string {
    if ($counts['input_tokens']!==null&&$counts['output_tokens']!==null) return 'reported';
    foreach($counts as $value) if ($value!==null) return 'partial';
    return 'unknown';
}
function cms_ai_usage_report(array $reply,string $protocol): array {
    if (!in_array($protocol,['openai','anthropic'],true)) throw new InvalidArgumentException('Unsupported usage protocol.');
    $u=$reply['usage']??null;if (!is_array($u)) $u=[];
    $input=$u['prompt_tokens_details']??null;if (!is_array($input)) $input=[];
    $output=$u['completion_tokens_details']??null;if (!is_array($output)) $output=[];
    $counts=$protocol==='openai'?[
        'input_tokens'=>$u['prompt_tokens']??null,'output_tokens'=>$u['completion_tokens']??null,
        'cached_input_tokens'=>$input['cached_tokens']??null,'cache_creation_input_tokens'=>null,
        'reasoning_tokens'=>$output['reasoning_tokens']??null,'total_tokens'=>$u['total_tokens']??null
    ]:[
        'input_tokens'=>$u['input_tokens']??null,'output_tokens'=>$u['output_tokens']??null,
        'cached_input_tokens'=>$u['cache_read_input_tokens']??null,'cache_creation_input_tokens'=>$u['cache_creation_input_tokens']??null,
        'reasoning_tokens'=>null,'total_tokens'=>null
    ];
    $counts=array_map('cms_ai_usage_count',$counts);
    return ['schema'=>1,'protocol'=>$protocol,'state'=>cms_ai_usage_report_state($counts),'counts'=>$counts];
}
function cms_ai_usage_report_validate($report): array {
    $keys=['input_tokens','output_tokens','cached_input_tokens','cache_creation_input_tokens','reasoning_tokens','total_tokens'];
    if (!is_array($report)||count($report)!==4||array_diff(array_keys($report),['schema','protocol','state','counts'])||
        ($report['schema']??null)!==1||!in_array($report['protocol']??null,['openai','anthropic'],true)||
        !is_array($report['counts']??null)||count($report['counts'])!==count($keys)||array_diff(array_keys($report['counts']),$keys))
        throw new InvalidArgumentException('Invalid provider usage observation.');
    $counts=[];foreach($keys as $key) {
        $value=$report['counts'][$key];
        if ($value!==null&&cms_ai_usage_count($value)===null) throw new InvalidArgumentException('Invalid provider usage count.');
        $counts[$key]=$value;
    }
    $protocol=$report['protocol'];$state=cms_ai_usage_report_state($counts);
    if ($state!==($report['state']??null)||($protocol==='openai'&&$counts['cache_creation_input_tokens']!==null)||
        ($protocol==='anthropic'&&($counts['reasoning_tokens']!==null||$counts['total_tokens']!==null)))
        throw new InvalidArgumentException('Inconsistent provider usage observation.');
    return ['schema'=>1,'protocol'=>$protocol,'state'=>$state,'counts'=>$counts];
}
