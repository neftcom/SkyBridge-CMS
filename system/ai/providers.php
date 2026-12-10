<?php
require_once dirname(__DIR__).'/core/locale.php';
require_once dirname(__DIR__).'/network/transport.php';
require_once __DIR__.'/capabilities.php';
// Reviewed provider contracts. A custom owner-selected destination is restricted to public HTTPS and the OpenAI-compatible protocol. Executable adapter names never come from a form.
// Model identifiers retain their original case.
function cms_ai_model_compare(string $a,string $b): int {return strcasecmp($a,$b)?:strcmp($a,$b);}
function cms_ai_sorted_model_ids(array $ids): array {
    $ids=array_values(array_unique($ids,SORT_STRING));
    usort($ids,'cms_ai_model_compare');return $ids;
}
function sps_ai_profile_providers(): array {
    static $catalog=null;
    if ($catalog!==null) return $catalog;
    $providers=[
        'claude'=>['label'=>'Claude','url'=>'https://api.anthropic.com/v1/messages','models_url'=>'https://api.anthropic.com/v1/models?limit=1000',
            'models'=>['claude-sonnet-4-6','claude-opus-5-5'],
            'vision'=>['models'=>['claude-sonnet-4-6','claude-opus-5-5'],'protocol'=>'anthropic'],'completion_payload'=>'cms_ai_claude_payload','protocol'=>'anthropic'],
        'openai'=>['label'=>'ChatGPT / OpenAI','url'=>'https://api.openai.com/v1/chat/completions','models'=>['gpt-4.1','gpt-4.1-mini'],
            'vision'=>['models'=>['gpt-4.1','gpt-4.1-mini'],'protocol'=>'openai']],
        'kimi'=>['label'=>'Kimi','url'=>'https://api.moonshot.ai/v1/chat/completions','models'=>['kimi-k3','kimi-k2.6','kimi-k2.5'],
            'options'=>['reasoning'=>['models'=>['kimi-k3'],'values'=>['low','high','max'],'default'=>'max','label'=>'ai_reasoning']],
            'completion_payload'=>'cms_ai_kimi_payload'],
        'mistral'=>['label'=>'Mistral AI','url'=>'https://api.mistral.ai/v1/chat/completions','models'=>['mistral-large-latest','mistral-small-latest']],
        // deepseek-flash is the current Flash identifier; do not restore obsolete aliases.
        'deepseek'=>['label'=>'DeepSeek','url'=>'https://api.deepseek.com/chat/completions','models'=>['deepseek-flash','deepseek-v4-pro'],
            'aliases'=>['https://api.deepseek.com/v1/chat/completions'],
            'options'=>['reasoning'=>['models'=>['deepseek-flash','deepseek-v4-pro'],'values'=>['off','low','high','max'],'default'=>'off','label'=>'ai_reasoning']],
            'completion_payload'=>'cms_ai_deepseek_payload','web'=>[
                'web-search'=>'https://api.deepseek.com/v1/tools/search','web-fetch'=>'https://api.deepseek.com/v1/tools/fetch'],
            'web_limits'=>['query_chars'=>128,'count'=>50],
            'web_payload'=>'cms_ai_deepseek_web_payload','web_result'=>'cms_ai_deepseek_web_result']
    ];
    foreach($providers as &$provider) $provider['models']=cms_ai_sorted_model_ids($provider['models']);
    unset($provider);
    uasort($providers,static fn($a,$b)=>cms_ai_model_compare($a['label'],$b['label']));
    return $catalog=$providers;
}
function cms_ai_endpoint_url($value): bool {
    if (!is_string($value)) return false;
    try {$p=cms_net_url_parts($value,true);return !isset($p['query']);}
    catch(InvalidArgumentException $e) {return false;}
}
function cms_ai_provider_for_url(string $url): string {
    foreach(sps_ai_profile_providers() as $id=>$p) if ($p['url']===$url||in_array($url,$p['aliases']??[],true)) return $id;
    return 'compatible';
}
// UI-configured external compatible endpoints must not turn PHP into an
// internal-network proxy. Server-environment endpoints keep their separate
// operator-managed contract. The transport pins a validated public DNS answer.
function cms_ai_custom_url($value): bool {
    if (!cms_ai_endpoint_url($value)||!str_ends_with($value,'/chat/completions')) return false;
    try {$host=strtolower(cms_net_public_host($value));}
    catch(InvalidArgumentException $e) {return false;}
    $parts=parse_url($value);
    return !preg_match('/(?:^|\.)(?:localhost|local|internal|test|invalid|example|lan|onion|arpa)$/D',$host)
        &&preg_match('~\A/(?:[A-Za-z0-9_-]+/)*chat/completions\z~D',$parts['path']??'')===1
        &&cms_ai_provider_for_url($value)==='compatible';
}
function cms_ai_adapter(array $c): ?array {
    $provider=$c['provider']??null;$url=$c['url']??null;
    if (!is_string($provider)||!cms_ai_endpoint_url($url)||cms_ai_provider_for_url($url)!==$provider) return null;
    $a=sps_ai_profile_providers()[$provider]??null;
    if ($a===null&&($provider!=='compatible'||!str_ends_with($url,'/chat/completions')||
        (empty($c['server_key'])&&!cms_ai_custom_url($url)))) return null;
    return ($a??['label'=>'Compatible API','models'=>[]])+['options'=>[],'web'=>[],'protocol'=>'openai'];
}
function cms_ai_option_schema(array $c): array {
    $a=cms_ai_adapter($c);$out=[];
    foreach($a['options']??[] as $name=>$spec)
        if (!isset($spec['models'])||in_array($c['model']??null,$spec['models'],true)) $out[$name]=$spec;
    return $out;
}
function cms_ai_profile_options(array $c,$options): array {
    $schema=cms_ai_option_schema($c);
    if (!is_array($options)||array_diff(array_keys($options),array_keys($schema))) throw new InvalidArgumentException(cms_t('ai_config_invalid'));
    $out=[];
    foreach($schema as $name=>$spec) {
        $value=array_key_exists($name,$options)?$options[$name]:$spec['default'];
        if (!in_array($value,$spec['values'],true)) throw new InvalidArgumentException(cms_t('ai_config_invalid'));
        $out[$name]=$value;
    }
    return $out;
}
function cms_ai_payload(array $c,array $messages): array {
    $a=cms_ai_adapter($c)??throw new DomainException(cms_t('ai_config_invalid'));
    $options=cms_ai_profile_options($c,$c['options']??[]);
    if (!array_is_list($messages)) throw new InvalidArgumentException(cms_t('ai_config_invalid'));
    foreach($messages as $m) if (!is_array($m)||array_diff(array_keys($m),['role','content'])||
        !in_array($m['role']??null,['system','developer','user','assistant'],true)||!is_string($m['content']??null))
        throw new InvalidArgumentException(cms_t('ai_config_invalid'));
    $payload=['model'=>$c['model'],'messages'=>$messages,'response_format'=>['type'=>'json_object']];
    return isset($a['completion_payload'])?($a['completion_payload'])($payload,$options):$payload;
}
function cms_ai_deepseek_payload(array $payload,array $options): array {
    // Thinking mode ignores temperature, presence_penalty and frequency_penalty.
    // Standalone search/fetch use their own payload and no thinking field.
    if (!isset($options['reasoning'])) return $payload;
    $effort=$options['reasoning'];
    $payload['thinking']=['type'=>$effort==='off'?'disabled':'enabled'];
    if ($effort!=='off') $payload['reasoning_effort']=$effort;
    return $payload;
}
function cms_ai_kimi_payload(array $payload,array $options): array {
    if (isset($options['reasoning'])) $payload['reasoning_effort']=$options['reasoning'];
    return $payload;
}
// Anthropic's native Messages protocol is not Chat Completions. Existing CMS
// tasks already demand/validate a JSON object; do not send unsupported
// response_format=json_object or pretend a model listing proves JSON quality.
function cms_ai_claude_payload(array $payload,array $options): array {
    $system=[];$messages=[];
    foreach($payload['messages'] as $message) {
        $role=$message['role']??null;$content=$message['content']??null;
        if (!is_string($content)||!in_array($role,['system','developer','user','assistant'],true))
            throw new InvalidArgumentException(cms_t('ai_config_invalid'));
        if (in_array($role,['system','developer'],true)) $system[]=$content;
        else $messages[]=['role'=>$role,'content'=>$content];
    }
    $system[]='Return exactly one valid JSON object, without Markdown fences or surrounding prose.';
    return ['model'=>$payload['model'],'max_tokens'=>8192,'system'=>implode("\n\n",$system),'messages'=>$messages];
}
function cms_ai_response_content(array $c,array $result): ?string {
    if (isset($result['error'])) return null;
    if ((cms_ai_adapter($c)['protocol']??null)!=='anthropic') {
        $reason=$result['choices'][0]['finish_reason']??null;
        if ($reason!==null&&$reason!=='stop') return null;
        $content=$result['choices'][0]['message']['content']??null;
        return is_string($content)?$content:null;
    }
    if (!in_array($result['stop_reason']??null,['end_turn','stop_sequence'],true)||!is_array($result['content']??null)) return null;
    $parts=[];
    foreach($result['content'] as $part) {
        if (!is_array($part)||!is_string($part['type']??null)) return null;
        if ($part['type']==='text') {
            if (!is_string($part['text']??null)) return null;
            $parts[]=$part['text'];
        } elseif (!in_array($part['type'],['thinking','redacted_thinking'],true)) return null;
    }
    return implode('',$parts);
}
function cms_ai_task_supported(array $c,string $task,array $decl=[]): bool {
    return cms_ai_capability_supported($c,cms_ai_task_capability($task,$decl));
}
function cms_ai_models_endpoint(array $c): string {
    $a=cms_ai_adapter($c)??throw new DomainException(cms_t('ai_verify_endpoint'));
    return $a['models_url']??substr($c['url'],0,-strlen('/chat/completions')).'/models';
}
function cms_ai_transport_url(array $c,string $url): bool {
    $a=cms_ai_adapter($c);
    return $a!==null&&in_array($url,[$c['url'],cms_ai_models_endpoint($c),...array_values($a['web'])],true);
}
