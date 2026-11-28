<?php
require_once __DIR__.'/connection.php';
// Additional connections share the existing private atomic settings record.
// URLs are bound to providers; keys are never sent to arbitrary addresses.
function sps_ai_profile_providers(): array {
    return [
        'deepseek'=>['label'=>'DeepSeek','url'=>SPS_DEEPSEEK_URL],
        'openai'=>['label'=>'OpenAI','url'=>'https://api.openai.com/v1/chat/completions'],
        'mistral'=>['label'=>'Mistral AI','url'=>'https://api.mistral.ai/v1/chat/completions']
    ];
}
function sps_ai_profile_model($model): string {
    if (!is_string($model) || !preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._:/-]{0,191}$~D',$model))
        throw new InvalidArgumentException('Укажите точный идентификатор модели API.');
    return $model;
}
function sps_ai_profile_key($key): string {
    if (!is_string($key) || !preg_match('/^[!-~]{1,512}$/D',trim($key)))
        throw new InvalidArgumentException('Проверьте формат API-ключа.');
    return trim($key);
}
function sps_ai_profile_connection(array $profile): array {
    $provider=$profile['provider'] ?? '';
    $providers=sps_ai_profile_providers();
    if (!is_string($provider) || !isset($providers[$provider]) || !is_bool($profile['enabled'] ?? null))
        throw new RuntimeException('Некорректная сохраненная конфигурация ИИ.');
    $model=sps_ai_profile_model($profile['model'] ?? null);
    $key=sps_ai_profile_key($profile['key'] ?? null);
    $c=['provider'=>$provider,'label'=>$providers[$provider]['label'],'url'=>$providers[$provider]['url'],
        'model'=>$model,'key'=>$key,'deepseek'=>$provider==='deepseek','server_key'=>false,
        'enabled'=>$profile['enabled'],'configured'=>true];
    $c['verified']=is_string($profile['verified'] ?? null) && hash_equals($profile['verified'],sps_ai_fingerprint($c));
    $c['ready']=$c['enabled'] && $c['verified'];
    return $c;
}
function sps_ai_profile_state(?array $saved=null): array {
    $saved ??=sps_ai_saved();
    $raw=$saved['profiles'] ?? [];
    if (!is_array($raw)) throw new RuntimeException('Не удалось прочитать список подключений.');
    $legacy=sps_ai_connection($saved);
    $legacy['label']=$legacy['deepseek']?'DeepSeek':(string)parse_url($legacy['url'],PHP_URL_HOST);
    $profiles=[];
    foreach ($raw as $id=>$entry) {
        if (!is_string($id) || !preg_match('/^ai-[0-9a-f]{24}$/D',$id) || !is_array($entry))
            throw new RuntimeException('Некорректный идентификатор подключения.');
        $profiles[$id]=sps_ai_profile_connection($entry);
    }
    $active=$saved['active'] ?? 'legacy';
    if (!is_string($active) || (!in_array($active,['legacy','none'],true) && !isset($profiles[$active])))
        throw new RuntimeException('Не удалось определить выбранное подключение.');
    return ['legacy'=>$legacy,'profiles'=>$profiles,'active'=>$active];
}
function sps_ai_active_connection(?array $saved=null): array {
    $state=sps_ai_profile_state($saved);
    if ($state['active']==='legacy') return $state['legacy'];
    if ($state['active']==='none') return array_replace($state['legacy'],['enabled'=>false,'ready'=>false]);
    return $state['profiles'][$state['active']];
}
function sps_ai_profile_change(string $action,array $post,callable $verify): void {
    sps_ai_write(static function($saved) use($action,$post,$verify) {
        $state=sps_ai_profile_state($saved);
        $entries=$saved['profiles'] ?? [];
        $active=$state['active'];
        $id=$post['connection_id'] ?? '';
        if ($action==='profile-add') {
            $provider=$post['provider'] ?? null;
            if (!is_string($provider) || !isset(sps_ai_profile_providers()[$provider]))
                throw new InvalidArgumentException('Выберите сервис ИИ.');
            $entry=['provider'=>$provider,'model'=>sps_ai_profile_model($post['model'] ?? null),
                'key'=>sps_ai_profile_key($post['api_key'] ?? null),'enabled'=>true];
            $candidate=sps_ai_profile_connection($entry);
            $verify($candidate);
            $entry['verified']=sps_ai_fingerprint($candidate);
            do {$id='ai-'.bin2hex(random_bytes(12));} while (isset($entries[$id]));
            $entries[$id]=$entry;
            // Preserve an existing selected destination; only a first connection
            // with no working legacy configuration becomes selected automatically.
            if ($active==='legacy' && !$state['legacy']['configured'] && count($entries)===1) $active=$id;
        } elseif ($action==='profile-select') {
            $choices=['legacy'=>$state['legacy']]+$state['profiles'];
            if (!is_string($id) || !isset($choices[$id]) || !$choices[$id]['ready'])
                throw new InvalidArgumentException('Выберите подключенное и включенное ИИ.');
            $active=$id;
        } else {
            if (!is_string($id) || !isset($entries[$id])) throw new InvalidArgumentException('Подключение не найдено.');
            $entry=$entries[$id];
            if ($action==='profile-toggle') {
                if (!in_array($post['enabled'] ?? null,['0','1'],true)) throw new InvalidArgumentException('Некорректное состояние.');
                $entry['enabled']=$post['enabled']==='1';
                $entries[$id]=$entry;
            } elseif (in_array($action,['profile-replace','profile-model','profile-test'],true)) {
                if ($action==='profile-replace') $entry['key']=sps_ai_profile_key($post['api_key'] ?? null);
                if ($action==='profile-model') $entry['model']=sps_ai_profile_model($post['model'] ?? null);
                $candidate=sps_ai_profile_connection($entry);
                $verify($candidate);
                $entry['verified']=sps_ai_fingerprint($candidate);
                $entries[$id]=$entry;
            } elseif ($action==='profile-remove') {
                unset($entries[$id]);
                if ($active===$id) $active='none';
            } else throw new InvalidArgumentException('Неизвестное действие.');
        }
        $saved['profiles']=$entries;
        $saved['active']=$active;
        return $saved;
    });
}
