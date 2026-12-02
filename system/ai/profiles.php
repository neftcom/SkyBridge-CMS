<?php
require_once __DIR__.'/connection.php';
function sps_ai_profile_model($model): string {
    if (!is_string($model)||!preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._:/-]{0,191}$~D',$model)) throw new InvalidArgumentException(cms_t('ai_model_id'));
    return $model;
}
function sps_ai_profile_key($key): string {
    if (!is_string($key)||!preg_match('/^[!-~]{1,512}$/D',trim($key))) throw new InvalidArgumentException(cms_t('ai_key_format'));
    return trim($key);
}
// Hosting is a profile credential source, never a fallback to a locally saved key.
function sps_ai_host_settings(): ?array {
    // Do not mix a key from one environment namespace with another URL.
    $url=getenv('SPS_AI_URL');$model=getenv('SPS_AI_MODEL');$key=getenv('SPS_AI_KEY');
    $modern=$url!==false||$model!==false||$key!==false;
    if (!$modern) {
        $url=getenv('SPS_NEWS_AI_URL');$model=getenv('SPS_NEWS_AI_MODEL');$key=getenv('SPS_NEWS_AI_KEY');
    }
    if ($url===false&&$model===false&&$key===false) return null;
    $url=$url?:($modern?'':sps_ai_profile_providers()['deepseek']['url']);$provider=cms_ai_provider_for_url($url);
    return ['provider'=>$provider,'url'=>$url,'model'=>$model?:(!$modern&&$provider==='deepseek'?'deepseek-flash':''),'key'=>$key?:''];
}
function sps_ai_profile_connection(array $profile,bool $host=false): array {
    $allowed=$host?['enabled','verified','options']:['provider','model','key','enabled','verified','options','url','label'];
    if (array_diff(array_keys($profile),$allowed)||!is_bool($profile['enabled']??null)||
        (array_key_exists('verified',$profile)&&!cms_ai_hex($profile['verified'],64))) throw new RuntimeException(cms_t('ai_config_invalid'));
    $providers=sps_ai_profile_providers();
    if ($host) {
        $destination=sps_ai_host_settings();
        $c=($destination??['provider'=>'compatible','url'=>'','model'=>'','key'=>''])+['server_key'=>true];
        $c['configured']=cms_ai_adapter($c)!==null&&$c['model']!==''&&($c['provider']==='compatible'||$c['key']!=='');
        if ($c['configured']) try {sps_ai_profile_model($c['model']);if ($c['key']!=='') $c['key']=sps_ai_profile_key($c['key']);}
        catch(InvalidArgumentException $e) {$c['configured']=false;}
        $c['label']=$providers[$c['provider']]['label']??'Compatible API';
    } else {
        $provider=$profile['provider']??null;
        if (!is_string($provider)||(!isset($providers[$provider])&&$provider!=='compatible')) throw new RuntimeException(cms_t('ai_config_invalid'));
        if ($provider==='compatible') {
            $url=$profile['url']??null;
            if (!cms_ai_custom_url($url)) throw new InvalidArgumentException(cms_t('ai_endpoint_invalid'));
            $label=sps_ai_profile_label($profile['label']??null);
        } else {
            if (isset($profile['url'])||isset($profile['label'])) throw new InvalidArgumentException(cms_t('ai_config_invalid'));
            $url=$providers[$provider]['url'];$label=$providers[$provider]['label'];
        }
        $c=['provider'=>$provider,'label'=>$label,'url'=>$url,
            'model'=>sps_ai_profile_model($profile['model']??null),'key'=>sps_ai_profile_key($profile['key']??null),'server_key'=>false,'configured'=>true];
    }
    $c['enabled']=$profile['enabled'];
    // Host environment can change independently. Unsupported old options suspend that profile only.
    try {$c['options']=cms_ai_profile_options($c,array_key_exists('options',$profile)?$profile['options']:[]);}
    catch(InvalidArgumentException $e) {if (!$host) throw $e;$c['configured']=false;$c['options']=[];$c['option_conflict']=true;}
    $c['verified']=$c['configured']&&hash_equals($profile['verified']??'',sps_ai_fingerprint($c));
    $c['ready']=$c['enabled']&&$c['verified'];
    return $c;
}
function sps_ai_profile_state(?array $saved=null): array {
    $saved??=sps_ai_saved();sps_ai_record_validate($saved);$raw=$saved['profiles'];
    if (!array_key_exists('host',$raw)&&sps_ai_host_settings()!==null) $raw['host']=['enabled'=>true];
    $profiles=[];
    foreach($raw as $id=>$entry) {
        if (!cms_ai_profile_id($id)||!is_array($entry)) throw new RuntimeException(cms_t('ai_connection_id'));
        $profiles[$id]=sps_ai_profile_connection($entry,$id==='host');
    }
    $active=$saved['active'];
    if ($active!=='none'&&!isset($profiles[$active])) throw new RuntimeException(cms_t('ai_selected_missing'));
    return ['profiles'=>$profiles,'active'=>$active];
}
function sps_ai_active_connection(?array $saved=null): array {
    $s=sps_ai_profile_state($saved);
    return $s['profiles'][$s['active']]??['configured'=>false,'enabled'=>false,'ready'=>false,'verified'=>false];
}
function sps_ai_profile_label($label): string {
    if (!is_string($label)||!preg_match('/\A[^\x00-\x1f\x7f<>]{1,80}\z/u',$label)||trim($label)==='')
        throw new InvalidArgumentException(cms_t('ai_config_invalid'));
    return trim($label);
}
function sps_ai_post_model(array $post): string {
    $choice=$post['model_choice']??'';
    return sps_ai_profile_model(is_string($choice)&&$choice!==''&&$choice!=='other'?$choice:($post['model']??null));
}
function sps_ai_profile_input(array $post,bool $modelsOnly=false): array {
    $provider=$post['provider']??null;
    $entry=['provider'=>$provider,'model'=>$modelsOnly?'model-probe':sps_ai_post_model($post),
        'key'=>sps_ai_profile_key($post['api_key']??null),'enabled'=>true];
    if ($provider==='compatible') {
        $entry['url']=$post['api_url']??null;$entry['label']=sps_ai_profile_label($post['provider_label']??null);
    }
    return $entry;
}
function sps_ai_profile_edit(array $saved,string $action,array $post,callable $verify): array {
    $state=sps_ai_profile_state($saved);$entries=$saved['profiles'];$active=$state['active'];$id=$post['connection_id']??'';
    if ($action==='profile-add') {
        $entry=sps_ai_profile_input($post);
        $candidate=sps_ai_profile_connection($entry);$verify($candidate);$entry['verified']=sps_ai_fingerprint($candidate);
        do {$id='ai-'.bin2hex(random_bytes(12));} while(isset($entries[$id]));
        $entries[$id]=$entry;if ($active==='none'&&!$state['profiles']) $active=$id;
    } elseif ($action==='profile-select') {
        if (!is_string($id)||empty($state['profiles'][$id]['ready'])) throw new InvalidArgumentException(cms_t('ai_select_enabled'));
        $active=$id;
    } else {
        if (!is_string($id)||!isset($state['profiles'][$id])) throw new InvalidArgumentException(cms_t('ai_connection_missing'));
        $host=$id==='host';$entry=$entries[$id]??['enabled'=>true];
        if ($action==='profile-remove') {
            if ($host&&sps_ai_host_settings()!==null) throw new DomainException(cms_t('ai_host_key'));
            unset($entries[$id]);if ($active===$id) $active='none';
        } else {
            if ($action==='profile-toggle') {
                if (!in_array($post['enabled']??null,['0','1'],true)) throw new InvalidArgumentException(cms_t('form_invalid'));
                $entry['enabled']=$post['enabled']==='1';
            } elseif (in_array($action,['profile-replace','profile-model','profile-test','profile-options','profile-destination'],true)) {
                if ($host&&in_array($action,['profile-replace','profile-model','profile-destination'],true)) throw new DomainException(cms_t('ai_host_key'));
                if ($action==='profile-replace') $entry['key']=sps_ai_profile_key($post['api_key']??null);
                if ($action==='profile-model') {$entry['model']=sps_ai_post_model($post);unset($entry['options']);}
                if ($action==='profile-destination') {
                    if (($entry['provider']??null)!=='compatible') throw new DomainException(cms_t('ai_config_invalid'));
                    // Require a freshly supplied credential when choosing a new destination.
                    $entry['url']=$post['api_url']??null;$entry['label']=sps_ai_profile_label($post['provider_label']??null);
                    $entry['key']=sps_ai_profile_key($post['api_key']??null);
                }
                if ($action==='profile-options') {
                    $entry['options']=cms_ai_profile_options($state['profiles'][$id],($post['reset_options']??null)==='1'?[]:($post['options']??null));
                }
                $candidate=sps_ai_profile_connection($entry,$host);
                if (!$candidate['configured']) throw new DomainException(cms_t('ai_save_model_key'));
                $verify($candidate);$entry['verified']=sps_ai_fingerprint($candidate);
            } else throw new InvalidArgumentException(cms_t('request_rejected'));
            $entries[$id]=$entry;
        }
    }
    $saved['profiles']=$entries;$saved['active']=$active;return $saved;
}
function sps_ai_profile_change(string $action,array $post,callable $verify): void {
    sps_ai_write(static fn($saved)=>sps_ai_profile_edit($saved,$action,$post,$verify));
}
