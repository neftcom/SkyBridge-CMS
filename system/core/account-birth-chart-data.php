<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/account-lifecycle.php';
require_once __DIR__.'/query-page.php';

function cms_birth_chart_empty_inputs(): array {
    return ['birth_date'=>'','birth_time'=>'','place'=>'','zone'=>'','offset'=>'','latitude'=>'','longitude'=>''];
}
function cms_birth_chart_fields(array $source): array {
    $out=[];
    foreach(cms_birth_chart_empty_inputs() as $key=>$unused) {
        $raw=$source[$key]??'';
        if(!is_string($raw)||strlen($raw)>240) throw new InvalidArgumentException('Invalid birth field.');
        $out[$key]=trim($raw);
    }
    if($out['birth_date']!=='') cms_account_birthday($out['birth_date']);
    if($out['birth_time']!==''&&!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/D',$out['birth_time']))
        throw new InvalidArgumentException('Invalid birth time.');
    if($out['zone']!=='') cms_account_timezone($out['zone']);
    if($out['offset']!==''&&!preg_match('/^[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00)$/D',$out['offset']))
        throw new InvalidArgumentException('Invalid UTC offset.');
    foreach(['latitude'=>90,'longitude'=>180] as $k=>$max) {
        if($out[$k]!==''&&(!preg_match('/^[+-]?(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,14})?$/D',$out[$k])||abs((float)$out[$k])>$max))
            throw new InvalidArgumentException('Invalid coordinate.');
    }
    $out['place']=cms_plain_text($out['place'],120,true);
    if(preg_match('/\R/u',$out['place'])) throw new InvalidArgumentException('Invalid birthplace.');
    return $out;
}
function cms_birth_chart_mine(PDO $db,string $module,int $actor): array {
    $r=cms_query($db,'SELECT data_json,revision FROM '.cms_module_prefix($module).'inputs WHERE account_id=?',[$actor])->fetch();
    $inputs=$r?json_decode($r['data_json'],true,16,JSON_THROW_ON_ERROR):cms_birth_chart_empty_inputs();
    if(!$r) {
        $profile=cms_account_self_profile(cms_account_self_row($db,$actor,false));
        $inputs['birth_date']=is_string($profile['birthday']??null)?$profile['birthday']:'';
    }
    return ['inputs'=>$inputs,'revision'=>$r?(int)$r['revision']:0];
}
function cms_birth_chart_save_inputs(PDO $db,string $module,int $actor,int $revision,array $inputs): bool {
    $json=json_encode($inputs,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    if($revision===0) return cms_query($db,'INSERT INTO '.cms_module_prefix($module).'inputs(account_id,data_json,revision) VALUES(?,?,1)
        ON CONFLICT(account_id) DO NOTHING',[$actor,$json])->rowCount()===1;
    return cms_query($db,'UPDATE '.cms_module_prefix($module).'inputs SET data_json=?,revision=revision+1 WHERE account_id=? AND revision=?',
        [$json,$actor,$revision])->rowCount()===1;
}
function cms_birth_chart_remember(PDO $db,string $module,int $actor,array $inputs,array $figure): string {
    $json=json_encode(['format'=>1,'inputs'=>$inputs,'figure'=>$figure],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    $digest=hash('sha256',$json);
    cms_query($db,'INSERT INTO '.cms_module_prefix($module).'history(id,account_id,digest,created_at,moment,snapshot_json)
        VALUES(?,?,?,?,?,?) ON CONFLICT(account_id,digest) DO NOTHING',
        [bin2hex(random_bytes(16)),$actor,$digest,time(),$figure['utc'],$json]);
    return (string)cms_query($db,'SELECT id FROM '.cms_module_prefix($module).'history WHERE account_id=? AND digest=?',[$actor,$digest])->fetchColumn();
}
function cms_birth_chart_saved(PDO $db,string $module,int $actor,$id): ?array {
    if(!is_string($id)||!preg_match('/^[0-9a-f]{32}$/D',$id)) return null;
    $row=cms_query($db,'SELECT digest,snapshot_json FROM '.cms_module_prefix($module).'history WHERE account_id=? AND id=?',[$actor,$id])->fetch();
    if(!$row||!hash_equals($row['digest'],hash('sha256',$row['snapshot_json']))) return null;
    try {$snapshot=json_decode($row['snapshot_json'],true,48,JSON_THROW_ON_ERROR);}
    catch(JsonException $e) {return null;}
    return ($snapshot['format']??null)===1&&is_array($snapshot['inputs']??null)&&is_array($snapshot['figure']??null)?$snapshot:null;
}
function cms_birth_chart_history(PDO $db,string $module,int $actor,int $page): array {
    return cms_query_page($db,'SELECT count(*) FROM '.cms_module_prefix($module).'history WHERE account_id=?',
        'SELECT id,moment,created_at FROM '.cms_module_prefix($module).'history WHERE account_id=? ORDER BY created_at DESC,id LIMIT ? OFFSET ?',
        [$actor],$page,20);
}

function cms_birth_chart_changes(array $first,array $second,callable $normalize): array {
    $next=array_column($second['chart']['positions'],null,'body');$rows=[];
    foreach($first['chart']['positions'] as $a) {
        $b=$next[$a['body']];
        $delta=$normalize(number_format((float)$b['longitude']-(float)$a['longitude'],10,'.',''));
        $rows[]=['body'=>$a['body'],'before'=>$a,'after'=>$b,'delta'=>$delta['signed']];
    }
    return $rows;
}
