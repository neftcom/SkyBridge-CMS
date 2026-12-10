<?php
// SPDX-License-Identifier: MIT
// The catalogue describes implemented CMS adapters, not vendor marketing or
// a successful inference probe. Never infer multimodal support from model IDs.
function cms_ai_capability_catalog(): array {
    return ['json-text'=>'JSON / Text','vision-json'=>'Vision / JSON','web-search'=>'Web Search',
        'web-fetch'=>'Web Fetch','ocr'=>'OCR','files'=>'Files API','asr'=>'ASR','tts'=>'TTS',
        'embeddings'=>'Embeddings','image-generation'=>'Image Generation'];
}
function cms_ai_task_capability(string $task,array $decl=[]): string {
    $legacy=isset(cms_ai_capability_catalog()[$task])?$task:'json-text';
    $cap=array_key_exists('capability',$decl)?$decl['capability']:$legacy;
    if (!is_string($cap)||!isset(cms_ai_capability_catalog()[$cap])||
        ($legacy!=='json-text'&&$cap!==$legacy)||
        (in_array($cap,['web-search','web-fetch'],true)&&$cap!==$task))
        throw new InvalidArgumentException(cms_t('ai_request_invalid'));
    return $cap;
}
function cms_ai_vision_adapter(array $c): ?string {
    $spec=cms_ai_adapter($c)['vision']??null;
    // Exact, reviewed model IDs; newly discovered models require adapter review.
    if (!is_array($spec)||!in_array($c['model']??null,$spec['models'],true)||
        !in_array($spec['protocol'],['openai','anthropic'],true)) return null;
    return $spec['protocol'];
}
function cms_ai_capability_supported(array $c,string $cap): bool {
    $a=cms_ai_adapter($c);
    if ($a===null||!is_string($c['model']??null)||$c['model']==='') return false;
    return match ($cap) {
        'json-text'=>true,
        'vision-json'=>cms_ai_vision_adapter($c)!==null,
        'web-search','web-fetch'=>isset($a['web'][$cap])&&!empty($c['key']),
        default=>false
    };
}
function cms_ai_capability_status(array $c): array {
    $out=[];foreach(cms_ai_capability_catalog() as $cap=>$label) $out[$cap]=cms_ai_capability_supported($c,$cap);
    return $out;
}
function cms_ai_binding_for_capability(?array $binding,string $cap): ?array {
    return $binding!==null&&($binding['capability']??null)===$cap&&
        cms_ai_capability_supported($binding['connection'],$cap)?$binding:null;
}
