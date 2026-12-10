<?php
require_once __DIR__.'/providers.php';
// Declarative requests are not grants. No provider credentials or executable
// parameters are accepted from a package manifest.
function sps_ai_fingerprint(array $c): string {
    return hash('sha256',json_encode([$c['provider'],$c['url'],$c['model'],$c['key'],$c['options']??[]],JSON_THROW_ON_ERROR));
}
function cms_ai_task_key($key): bool {
    return is_string($key)&&preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D',$key)===1;
}
function cms_ai_data_classes(): array {
    return ['editorial','public-source','licensed-source','private-own','explicit-message','diagnostic-summary'];
}
function cms_ai_declaration($raw): array {
    if (!is_array($raw)||array_diff(array_keys($raw),['api','tasks'])||($raw['api']??null)!==1||
        !is_array($raw['tasks']??null)||!$raw['tasks']||array_is_list($raw['tasks']))
        throw new InvalidArgumentException(cms_t('ai_request_invalid'));
    $tasks=[];
    foreach($raw['tasks'] as $key=>$task) {
        if (!cms_ai_task_key($key)||!is_array($task)||array_diff(array_keys($task),['data','description','operations','capability'])||
            !in_array($task['data']??null,cms_ai_data_classes(),true)||!is_string($task['description']??null)||
            trim($task['description'])===''||!preg_match('//u',$task['description'])||
            preg_match('/[\\x00-\\x1f\\x7f]/',$task['description']))
            throw new InvalidArgumentException(cms_t('ai_request_invalid'));
        $tasks[$key]=['data'=>$task['data'],'description'=>trim($task['description'])];
        $cap=cms_ai_task_capability($key,$task);
        if (array_key_exists('capability',$task)) $tasks[$key]['capability']=$cap;
        if (array_key_exists('operations',$task)) {
            if ($cap!=='json-text') throw new InvalidArgumentException(cms_t('ai_request_invalid'));
            $ops=$task['operations'];
            // The input data class and accessible API results are separate.
            // Account-scoped reads also require a separate user-selected scope.
            if (!in_array($task['data'],['public-source','private-own','licensed-source'],true)||!is_array($ops)||!$ops||array_is_list($ops))
                throw new InvalidArgumentException(cms_t('ai_request_invalid'));
            foreach($ops as $name=>$version)
                if (!is_string($name)||!preg_match('/^(?:[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+|module\.[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*\.[a-z][a-z0-9_]*)$/D',$name)||!is_int($version)||$version<1)
                    throw new InvalidArgumentException(cms_t('ai_request_invalid'));
            ksort($ops,SORT_STRING);$tasks[$key]['operations']=$ops;
        }
    }
    ksort($tasks,SORT_STRING);return ['api'=>1,'tasks'=>$tasks];
}
// Only explicitly reviewed public or account-scoped reads are eligible.
// A module dependency is not permission; account reads also need user consent.
// Licensed reads are explicitly marked exports of the declaring module.
 // Do not expand the registry to other modules or permit generic public
 // operations under a licensed-source task.
function cms_ai_task_definitions(array $package): array {
    $defs=cms_core_builtin_api_definitions();
    if(!empty($package['provides_operations'])) $defs+=cms_module_api_definitions([$package['id']=>$package]);
    return $defs;
}
function cms_ai_task_operation_contracts(array $task,array $requires,array $definitions,?string $owner=null): array {
    $out=[];
    foreach($task['operations']??[] as $name=>$version) {
        $def=$definitions[$name]??null;
        $own=isset($def['module_owner'])&&$owner!==null&&$def['module_owner']===$owner&&$name==='module.'.$owner.'.'.($def['module_operation']??'');
        $licensed=$own&&($def['ai_licensed']??false)===true&&($def['access']??null)==='account'&&($task['data']??null)==='licensed-source';
        $public=!isset($def['module_owner'])&&($def['ai_public']??false)===true&&($def['access']??null)==='public'&&in_array($task['data']??null,['public-source','private-own'],true);
        $account=!isset($def['module_owner'])&&($def['ai_account']??false)===true&&($def['access']??null)==='account'&&($task['data']??null)==='private-own';
        if (($requires[$name]??null)!==$version||($def['version']??null)!==$version||(!$public&&!$account&&!$licensed)||
            ($def['effect']??null)!=='read'||isset($def['transport']))
            throw new InvalidArgumentException('Operation is not available to the declared AI task.');
        // Never expose handlers, connection data, or internal execution flags.
        $out[$name]=array_intersect_key($def,array_fill_keys(['version','description','fields','required','result'],true));
        if ($account||$licensed) $out[$name]['scope']='account';
    }
    return $out;
}
// The selection comes from the authenticated conversation form, never the
// model. Absent selection grants no account-scoped operations.
function cms_ai_read_scope(array $contracts,array $selected): array {
    if (!array_is_list($selected)) throw new InvalidArgumentException('Invalid delegated operation selection.');
    $allowed=[];
    foreach($selected as $name) {
        if (!is_string($name)||isset($allowed[$name])||($contracts[$name]['scope']??null)!=='account')
            throw new DomainException('Unknown or duplicate delegated operation.');
        $allowed[$name]=true;
    }
    return array_filter($contracts,static fn(array $c,string $name)=>($c['scope']??null)!=='account'||isset($allowed[$name]),ARRAY_FILTER_USE_BOTH);
}
// Bind the execution epoch to the actual typed operation contract, not just
// the declared operation name/version. No credentials enter this digest.
function cms_ai_contract_revision(array $contracts): string {
    $normalize=static function(array $value) use (&$normalize): array {
        if (!array_is_list($value)) ksort($value,SORT_STRING);
        foreach($value as &$item) if (is_array($item)) $item=$normalize($item);
        unset($item);return $value;
    };
    return hash('sha256',json_encode($normalize($contracts),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function cms_ai_evidence_grant_catalogue(?array $decl): array {
    if(!isset($decl['operations']['evidence.read'])) return [];
    require_once dirname(__DIR__).'/core/module-evidence.php';
    return cms_selected_evidence_catalogue(cms_module_discovery()['packages']);
}
function cms_ai_declaration_hash(string $module,string $task,array $decl): string {
    $data=[$module,$task,$decl];
    // Version explicit capability contracts independently of legacy text grants.
    if (isset($decl['capability'])) $data[]=['capability_api'=>1];
    if(isset($decl['operations']['evidence.read'])) $data[]=cms_ai_evidence_grant_catalogue($decl);
    return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function cms_ai_profile_id($id): bool {
    return is_string($id)&&($id==='host'||preg_match('/^ai-[a-f0-9]{24}$/D',$id)===1);
}
function cms_ai_hex($value,int $length): bool {
    return is_string($value)&&strlen($value)===$length&&preg_match('/^[a-f0-9]+$/D',$value)===1;
}
function cms_ai_grants(array $saved): array {
    $raw=array_key_exists('grants',$saved)?$saved['grants']:[];
    if (!is_array($raw)||($raw&&array_is_list($raw))) throw new RuntimeException(cms_t('ai_request_invalid'));
    foreach($raw as $module=>$tasks) {
        if (!is_string($module)||!preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D',$module)||
            !is_array($tasks)||($tasks&&array_is_list($tasks))) throw new RuntimeException(cms_t('ai_request_invalid'));
        foreach($tasks as $task=>$g) {
            if (!cms_ai_task_key($task)||!is_array($g)||array_diff(array_keys($g),['profile','declaration','destination','generation'])||
                !cms_ai_profile_id($g['profile']??null)||!cms_ai_hex($g['declaration']??null,64)||
                !cms_ai_hex($g['destination']??null,64)||!cms_ai_hex($g['generation']??null,32))
                throw new RuntimeException(cms_t('ai_request_invalid'));
        }
        ksort($raw[$module],SORT_STRING);
    }
    ksort($raw,SORT_STRING);return $raw;
}
function cms_ai_permission_revision(?array $grant): string {
    return hash('sha256',json_encode($grant,JSON_THROW_ON_ERROR));
}
// Binding to the exact provider/model/key avoids silently sending the same
// data to another destination after a profile or primary-model change.
function cms_ai_binding(string $module,string $task,?array $decl,?array $grant,array $connections,bool $active): ?array {
    if (!$active||$decl===null||$grant===null||
        !hash_equals($grant['declaration'],cms_ai_declaration_hash($module,$task,$decl))) return null;
    $profile=$grant['profile'];$c=$connections[$profile]??null;
    if (!is_array($c)||empty($c['ready'])||!cms_ai_task_supported($c,$task,$decl)||!hash_equals($grant['destination'],sps_ai_fingerprint($c))) return null;
    return ['connection'=>$c,'stamp'=>cms_ai_permission_revision($grant),'capability'=>cms_ai_task_capability($task,$decl)];
}
// The common execution boundary applies to inference and external tools.
function cms_ai_authorized_call(callable $resolve,callable $call,?string $expected=null): array {
    $before=$resolve();
    if ($before===null||($expected!==null&&!hash_equals($expected,$before['stamp'])))
        throw new DomainException(cms_t('ai_not_approved'));
    $c=$before['connection'];$result=$call($c);
    $after=$resolve();
    if ($after===null||!hash_equals($before['stamp'],$after['stamp'])||
        !hash_equals(sps_ai_fingerprint($c),sps_ai_fingerprint($after['connection'])))
        throw new DomainException(cms_t('ai_permission_changed'));
    return $result;
}
function cms_ai_exchange(array $messages,callable $resolve,callable $send,?string $expected=null,?callable $guard=null): string {
    if ($expected!==null&&!cms_ai_hex($expected,64)) throw new DomainException(cms_t('ai_permission_changed'));
    // Freeze the original live grant across the one possible blank JSON retry.
    $initial=null;
    $sameGrant=static function() use($resolve,&$initial) {
        $binding=$resolve();
        if ($binding===null) return null;
        if ($initial===null) {$initial=$binding;return $binding;}
        return hash_equals($initial['stamp'],$binding['stamp'])&&
            hash_equals(sps_ai_fingerprint($initial['connection']),sps_ai_fingerprint($binding['connection']))?$binding:null;
    };
    $call=static function($c) use($messages,$send,$guard) {
        $payload=cms_ai_payload($c,$messages);
        // Optional trusted source guard: reauthorize before every attempt,
        // including a provider's explicitly permitted blank completion retry.
        if($guard!==null) $guard();
        $reply=$send($c,$c['url'],$payload);
        if($guard!==null) $guard();
        $content=cms_ai_response_content($c,$reply);
        $retry=$c['provider']==='deepseek'&&($payload['response_format']['type']??null)==='json_object'&&
            ($reply['choices'][0]['finish_reason']??null)==='stop'&&is_string($content)&&trim($content)==='';
        return ['content'=>$content,'blank_retry'=>$retry];
    };
    $result=cms_ai_authorized_call($sameGrant,$call,$expected);
    // A confirmed but blank completion may already be billed.
    if ($result['blank_retry']) $result=cms_ai_authorized_call($sameGrant,$call,$initial['stamp']);
    $content=$result['content']??null;
    if (!is_string($content)||trim($content)==='') throw new RuntimeException(cms_t('ai_response_empty'));
    return $content;
}

// Every successful edit changes the execution epoch. A revoke/re-enable
// invalidates a reply even if the final settings equal the previous ones.
function cms_ai_epoch(array $saved): string {
    $v=$saved['execution_epoch']??'';
    if ($v!==''&&!cms_ai_hex($v,32)) throw new RuntimeException(cms_t('ai_settings_changed'));
    return $v;
}
function cms_ai_master_enabled(array $saved): bool {
    $value=array_key_exists('master_enabled',$saved)?$saved['master_enabled']:false;
    if (!is_bool($value)) throw new RuntimeException(cms_t('form_invalid'));
    return $value;
}
function cms_ai_choice_revision(?array $decl,array $connections): string {
    $map=[];
    foreach($connections as $id=>$connection)
        $map[$id]=[!empty($connection['ready']),sps_ai_fingerprint($connection),cms_ai_capability_status($connection)];
    ksort($map,SORT_STRING);
    $data=[$decl,$map];
    if(isset($decl['operations']['evidence.read'])) $data[]=cms_ai_evidence_grant_catalogue($decl);
    return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}

// The primary connection is an administration shortcut, not an implicit
// grant or runtime fallback. Freeze the reviewed catalog and destination.
function cms_ai_primary_revision(array $requests,array $connections,string $profile,string $epoch): string {
    ksort($requests,SORT_STRING);
    foreach($requests as &$tasks) ksort($tasks,SORT_STRING);
    unset($tasks);
    $data=[$requests,$profile,$epoch,cms_ai_choice_revision(null,$connections)];
    foreach($requests as $tasks) foreach($tasks as $decl)
        if(isset($decl['operations']['evidence.read'])) {$data[]=cms_ai_evidence_grant_catalogue($decl);break 2;}
    return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));
}
function cms_ai_primary_grants(array $requests,array $connections,string $profile): array {
    $c=$connections[$profile]??null;
    if (!$requests||!cms_ai_profile_id($profile)||!is_array($c)||empty($c['ready'])||empty($c['verified']))
        throw new DomainException(cms_t('ai_primary_verify'));
    $destination=sps_ai_fingerprint($c);$grants=[];
    foreach($requests as $module=>$tasks) foreach($tasks as $task=>$decl) if (cms_ai_task_supported($c,$task,$decl))
        $grants[$module][$task]=['profile'=>$profile,'declaration'=>cms_ai_declaration_hash($module,$task,$decl),
            'destination'=>$destination,'generation'=>bin2hex(random_bytes(16))];
    if (!$grants) throw new DomainException(cms_t('ai_no_tasks'));
    return cms_ai_grants(['grants'=>$grants]);
}
