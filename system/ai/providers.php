<?php
require_once dirname(__DIR__).'/core/locale.php';
// Reviewed provider contracts. No endpoint or executable adapter comes from a form or module.
function sps_ai_profile_providers(): array {
    return [
        'deepseek'=>['label'=>'DeepSeek','url'=>'https://api.deepseek.com/chat/completions','models'=>['deepseek-flash','deepseek-v4-pro'],
            'aliases'=>['https://api.deepseek.com/v1/chat/completions'],
            'options'=>['reasoning'=>['models'=>['deepseek-flash','deepseek-v4-pro'],'values'=>['off','low','high','max'],'default'=>'off','label'=>'Режим рассуждения']],
            'completion_payload'=>'cms_ai_deepseek_payload','web'=>[
                'web-search'=>'https://api.deepseek.com/v1/tools/search','web-fetch'=>'https://api.deepseek.com/v1/tools/fetch'],
            'web_limits'=>['query_chars'=>128,'count'=>50],
            'web_payload'=>'cms_ai_deepseek_web_payload','web_result'=>'cms_ai_deepseek_web_result'],
        'openai'=>['label'=>'OpenAI','url'=>'https://api.openai.com/v1/chat/completions','models'=>[]],
        'mistral'=>['label'=>'Mistral AI','url'=>'https://api.mistral.ai/v1/chat/completions','models'=>[]]
    ];
}
function cms_ai_endpoint_url($value): bool {
    if (!is_string($value)||$value===''||preg_match('~[\x00-\x20\x7f\\\\<>"\x27]~',$value)) return false;
    $p=parse_url($value);
    return is_array($p)&&!empty($p['host'])&&!isset($p['user'])&&!isset($p['pass'])&&!isset($p['query'])&&!isset($p['fragment'])&&
        (($p['scheme']??'')==='https'||(($p['scheme']??'')==='http'&&in_array($p['host'],['localhost','127.0.0.1','[::1]'],true)));
}
function cms_ai_provider_for_url(string $url): string {
    foreach(sps_ai_profile_providers() as $id=>$p) if ($p['url']===$url||in_array($url,$p['aliases']??[],true)) return $id;
    return 'compatible';
}
function cms_ai_adapter(array $c): ?array {
    $provider=$c['provider']??null;$url=$c['url']??null;
    if (!is_string($provider)||!cms_ai_endpoint_url($url)||!str_ends_with($url,'/chat/completions')||cms_ai_provider_for_url($url)!==$provider) return null;
    $a=sps_ai_profile_providers()[$provider]??null;
    if ($a===null&&($provider!=='compatible'||empty($c['server_key']))) return null;
    return ($a??['label'=>'Compatible API','models'=>[]])+['options'=>[],'web'=>[]];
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
    $payload=['model'=>$c['model'],'messages'=>$messages,'response_format'=>['type'=>'json_object']];
    return isset($a['completion_payload'])?($a['completion_payload'])($payload,$options):$payload;
}
function cms_ai_deepseek_payload(array $payload,array $options): array {
    if (!isset($options['reasoning'])) return $payload;
    $effort=$options['reasoning'];
    $payload['thinking']=['type'=>$effort==='off'?'disabled':'enabled'];
    if ($effort!=='off') $payload['reasoning_effort']=$effort;
    return $payload;
}
function cms_ai_task_supported(array $c,string $task): bool {
    $a=cms_ai_adapter($c);
    if ($a===null) return false;
    return in_array($task,['web-search','web-fetch'],true)?isset($a['web'][$task])&&!empty($c['key']):true;
}
function cms_ai_models_endpoint(array $c): string {
    if (cms_ai_adapter($c)===null) throw new DomainException(cms_t('ai_verify_endpoint'));
    return substr($c['url'],0,-strlen('/chat/completions')).'/models';
}
function cms_ai_transport_url(array $c,string $url): bool {
    $a=cms_ai_adapter($c);
    return $a!==null&&in_array($url,[$c['url'],cms_ai_models_endpoint($c),...array_values($a['web'])],true);
}
