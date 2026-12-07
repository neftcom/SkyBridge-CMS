<?php
require_once __DIR__.'/providers.php';
require_once __DIR__.'/sitemap.php';
require_once __DIR__.'/dispatch-policy.php';
require_once dirname(__DIR__,2).'/system/core/private-connections.php';
require_once dirname(__DIR__,2).'/system/core/external-receipts.php';

function mod_sitemap__scope(string $provider,string $origin): string {
    mod_sitemap__property($provider,$origin);
    return hash('sha256',$provider."\0".$origin);
}
function mod_sitemap__int($raw,int $min,int $max=PHP_INT_MAX): int {
    if ((!is_int($raw)&&!is_string($raw))||!preg_match('/^(?:0|[1-9][0-9]*)$/D',(string)$raw)||
        ($n=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]))===false)
        throw new InvalidArgumentException('Invalid numeric setting.');
    return $n;
}
function mod_sitemap__interval($raw): int {return 60*mod_sitemap__int($raw,0,intdiv(PHP_INT_MAX-2147483648,60));}
function mod_sitemap__flag($raw): bool {
    if (!in_array($raw,[0,1,'0','1'],true)) throw new InvalidArgumentException('Invalid setting.');
    return (bool)$raw;
}
function mod_sitemap__registered(PDO $db,string $origin): void {
    mod_sitemap__origin($origin);
    if (!isset(cms_active_site_hosts($db)[$origin])) throw new DomainException('Site origin unavailable.');
}
function mod_sitemap__connection(PDO $db,string $scope): ?array {
    return cms_query($db,'SELECT * FROM mod_sitemap__connections WHERE scope=?',[$scope])->fetch()?:null;
}
function mod_sitemap__decode_result($raw): ?array {
    if ($raw===null) return null;
    $v=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($v)||!is_string($v['state']??null)||!is_int($v['http']??null)) throw new RuntimeException('Invalid observation.');
    return mod_sitemap__result($v['state'],$v['http'],$v);
}
function mod_sitemap__complete_inside(PDO $db,string $id,array $result,int $now): void {
    if (!$db->inTransaction()) throw new LogicException('Sitemap transaction required.');
    $safe=mod_sitemap__result($result['state'],$result['http'],$result);
    if (cms_query($db,"UPDATE mod_sitemap__attempts SET state='done',completed_at=CASE WHEN created_at>=? THEN created_at ELSE ? END,result_json=? WHERE attempt_id=? AND state IN ('queued','running')",
        [$now,$now,mod_sitemap__json($safe),$id])->rowCount()!==1) throw new DomainException('Sitemap attempt changed.');
}
function mod_sitemap__save(PDO $db,string $origin,string $provider,array $post): void {
    if (!$db->inTransaction()) throw new LogicException('Sitemap transaction required.');
    cms_store_reserve_inside($db);
    mod_sitemap__registered($db,$origin);$scope=mod_sitemap__scope($provider,$origin);
    $old=mod_sitemap__connection($db,$scope);
    $revision=mod_sitemap__int($post['revision']??null,0);
    if ((int)($old['revision']??0)!==$revision) throw new DomainException('Connection changed.');
    $property=mod_sitemap__property($provider,$origin,is_string($post['property']??null)?$post['property']:throw new InvalidArgumentException('Invalid property.'));
    $enabled=mod_sitemap__flag($post['enabled']??'0');
    $monitor=mod_sitemap__interval($post['monitor_minutes']??null);$submit=mod_sitemap__interval($post['submit_minutes']??null);
    if ($provider==='indexnow'&&$monitor!==0) throw new InvalidArgumentException('IndexNow has no monitoring operation.');
    $remove=mod_sitemap__flag($post['remove']??'0');
    $previousSecrets=cms_private_connection_read($db,'sitemap',$scope);$secrets=$previousSecrets;$replacement=[];
    foreach(mod_sitemap__secret_fields($provider) as $field) {
        $raw=$post[$field]??'';
        if (!is_string($raw)) throw new InvalidArgumentException('Invalid credential input.');
        if ($raw!=='') $replacement[$field]=$raw;
    }
    if ($remove) {
        if ($replacement) throw new InvalidArgumentException('Conflicting credential change.');
        $secrets=[];$enabled=false;
    } elseif ($replacement) $secrets=mod_sitemap__secrets($provider,$replacement);
    elseif ($provider==='indexnow'&&$enabled&&!$secrets) $secrets=$replacement=['key'=>bin2hex(random_bytes(16))];
    if ($enabled) mod_sitemap__secrets($provider,$secrets);
    $now=time();
    $credentialsChanged=$secrets!==$previousSecrets;
    if ($old===null) {
        cms_query($db,'INSERT INTO mod_sitemap__connections(scope,origin,provider,property,revision,enabled,monitor_seconds,submit_seconds,monitor_due,submit_due,updated_at)
            VALUES(?,?,?,?,1,?,?,?,?,?,?)',[$scope,$origin,$provider,$property,(int)$enabled,$monitor,$submit,$now,$now,$now]);
    } else {
        $identityChanged=$credentialsChanged||$old['property']!==$property||(bool)$old['enabled']!==$enabled;
        $monitorChanged=(int)$old['monitor_seconds']!==$monitor;$submitChanged=(int)$old['submit_seconds']!==$submit;
        // An identical save must not cancel work, invalidate observations or
        // restart the schedule. A timing edit is not a new destination/grant.
        if (!$identityChanged&&!$monitorChanged&&!$submitChanged) return;
        if (!$identityChanged&&cms_query($db,"SELECT 1 FROM mod_sitemap__attempts WHERE scope=? AND state='running' LIMIT 1",[$scope])->fetchColumn()!==false)
            throw new DomainException('Wait for the current attempt before changing its schedule.');
        if (cms_query($db,'UPDATE mod_sitemap__connections SET property=?,revision=revision+1,enabled=?,monitor_seconds=?,submit_seconds=?,monitor_due=?,submit_due=?,attempted_hash=?,updated_at=? WHERE scope=? AND revision=?',
            [$property,(int)$enabled,$monitor,$submit,$identityChanged||$monitorChanged?$now:(int)$old['monitor_due'],
                $identityChanged||$submitChanged?$now:(int)$old['submit_due'],
                ($credentialsChanged||$old['property']!==$property)?'':$old['attempted_hash'],$now,$scope,$revision])->rowCount()!==1)
            throw new DomainException('Connection changed.');
        if (!$identityChanged) {
            // No effect has started for queued rows. Keep their IDs, request
            // keys and target URLs; bind them to the new schedule revision.
            // The common journal remains authoritative for running attempts.
            cms_query($db,"UPDATE mod_sitemap__attempts SET connection_revision=? WHERE scope=? AND connection_revision=? AND state='queued'",[$revision+1,$scope,$revision]);
        } else {
            // Revocation or replacement cancels unsent work. Never silently
            // dispatch under a new grant or erase historical receipts.
            $cancelled=mod_sitemap__json(mod_sitemap__result('cancelled'));
            cms_query($db,"UPDATE mod_sitemap__attempts SET state='done',completed_at=CASE WHEN created_at>=? THEN created_at ELSE ? END,result_json=? WHERE scope=? AND state='queued'",[$now,$now,$cancelled,$scope]);
        }
    }
    if ($credentialsChanged) cms_private_connection_write_inside($db,'sitemap',$scope,$secrets);
    if ($provider==='indexnow'&&$credentialsChanged) cms_query($db,'DELETE FROM mod_sitemap__indexnow_catalog WHERE scope=?',[$scope]);
}
function mod_sitemap__insert_attempt(PDO $db,array $connection,string $action,string $source,string $key,int $now,string $target=''): bool {
    mod_sitemap__validate_action($connection['provider'],$action,$target);
    if (($action==='inspect'&&$source!=='manual')||!in_array($source,['manual','automatic'],true)||!preg_match('/^[a-f0-9]{32}$/D',$key))
        throw new InvalidArgumentException('Invalid operation.');
    if ($target!=='') mod_sitemap__target($connection['origin'],$target);
    $id=bin2hex(random_bytes(16));
    // Both same-form replay and a second currently pending request coalesce.
    return cms_query($db,'INSERT INTO mod_sitemap__attempts(attempt_id,scope,connection_revision,action,source,request_key,created_at,target_url)
        VALUES(?,?,?,?,?,?,?,?) ON CONFLICT DO NOTHING',[$id,$connection['scope'],(int)$connection['revision'],$action,$source,$key,$now,$target])->rowCount()===1;
}
// Validate against the same discoverable canonical catalog used for the map.
function mod_sitemap__public_target(PDO $db,string $origin,string $target): void {
    mod_sitemap__target($origin,$target);
    $found=cms_with_public_host($db,$origin,static function(PDO $db) use($target): bool {
        foreach(cms_public_address_rows() as $row) if ($row['url']===$target) return true;
        return false;
    });
    if (!$found) throw new DomainException('URL is not in the current public catalog.');
}
function mod_sitemap__enqueue(PDO $db,string $origin,array $providers,string $action,string $key,string $target=''): int {
    if (!$db->inTransaction()||!array_is_list($providers)||!$providers||
        array_filter($providers,static fn($p)=>!is_string($p))||count($providers)!==count(array_unique($providers))||
        array_diff($providers,mod_sitemap__providers())) throw new InvalidArgumentException('Invalid provider selection.');
    cms_store_reserve_inside($db);mod_sitemap__registered($db,$origin);
    foreach($providers as $provider) mod_sitemap__validate_action($provider,$action,$target);
    if ($action==='inspect') mod_sitemap__public_target($db,$origin,$target);
    elseif ($action==='notify') mod_sitemap__notification_target($db,$origin,$target);
    $rows=cms_query($db,'SELECT * FROM mod_sitemap__connections WHERE origin=? AND enabled=1 ORDER BY provider',[$origin])->fetchAll();
    $by=array_column($rows,null,'provider');$now=time();$n=0;
    foreach($providers as $provider) {
        $row=$by[$provider]??throw new DomainException('Provider not configured.');
        mod_sitemap__secrets($provider,cms_private_connection_read($db,'sitemap',$row['scope']));
        if (mod_sitemap__insert_attempt($db,$row,$action,'manual',$key,$now,$target)) ++$n;
    }
    return $n;
}
function mod_sitemap__cancel(PDO $db,string $origin,string $id): void {
    if (!$db->inTransaction()||!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new InvalidArgumentException('Invalid attempt.');
    cms_store_reserve_inside($db);mod_sitemap__registered($db,$origin);
    if (!cms_query($db,"SELECT 1 FROM mod_sitemap__attempts a JOIN mod_sitemap__connections c ON c.scope=a.scope WHERE a.attempt_id=? AND c.origin=? AND a.state='queued'",[$id,$origin])->fetchColumn())
        throw new DomainException('Queued attempt unavailable.');
    mod_sitemap__complete_inside($db,$id,mod_sitemap__result('cancelled'),time());
}
// A sitemap index's XML can stay byte-identical while one of its parts
// changes. Fingerprint the entire ordered public URL/lastmod projection.
function mod_sitemap__map(PDO $db,string $origin): array {
    return cms_with_public_host($db,$origin,static function(PDO $db): array {
        return cms_sitemap_summary(cms_public_address_rows(),cms_current_origin().cms_local_path('/sitemap.xml'));
    });
}
function mod_sitemap__connections_view(PDO $db,string $origin): array {
    $out=[];
    foreach(mod_sitemap__providers() as $provider) $out[$provider]=[
        'provider'=>$provider,'origin'=>$origin,'property'=>$origin.'/','enabled'=>0,'revision'=>0,
        'monitor_seconds'=>0,'submit_seconds'=>0,'configured'=>false,'submit'=>null,'monitor'=>null,'pending'=>0
    ];
    if (!cms_module_installed($db,'sitemap')) return $out;
    $stateSql=cms_database_json_text_sql($db,'a.result_json','state');
    foreach(cms_query($db,'SELECT c.*,
        (SELECT a.result_json FROM mod_sitemap__attempts a WHERE a.scope=c.scope AND a.connection_revision=c.revision AND a.action IN (\'submit\',\'notify\') AND a.state=\'done\' AND '.$stateSql.'<>\'unchanged\' ORDER BY a.completed_at DESC,a.sequence DESC LIMIT 1) AS submit,
        (SELECT a.result_json FROM mod_sitemap__attempts a WHERE a.scope=c.scope AND a.connection_revision=c.revision AND a.action=\'monitor\' AND a.state=\'done\' ORDER BY a.completed_at DESC,a.sequence DESC LIMIT 1) AS monitor,
        (SELECT max(a.completed_at) FROM mod_sitemap__attempts a WHERE a.scope=c.scope AND a.connection_revision=c.revision AND a.action=\'monitor\' AND a.state=\'done\') AS observed_at,
        (SELECT count(*) FROM mod_sitemap__attempts a WHERE a.scope=c.scope AND a.state IN (\'queued\',\'running\')) AS pending
        FROM mod_sitemap__connections c WHERE c.origin=?',[$origin]) as $r) {
        $r['submit']=mod_sitemap__decode_result($r['submit']);$r['monitor']=mod_sitemap__decode_result($r['monitor']);
        $r['configured']=false;
        try {mod_sitemap__secrets($r['provider'],cms_private_connection_read($db,'sitemap',$r['scope']));$r['configured']=true;}
        catch(InvalidArgumentException $e) {}
        $out[$r['provider']]=$r;
    }
    return $out;
}
function mod_sitemap__clear_notifications(PDO $db,string $origin): int {
    if (!$db->inTransaction()) throw new LogicException('Sitemap transaction required.');
    cms_store_reserve_inside($db);mod_sitemap__registered($db,$origin);
    return cms_query($db,"UPDATE mod_sitemap__attempts SET history_hidden=1 WHERE scope=? AND action='notify' AND state='done' AND history_hidden=0",[mod_sitemap__scope('indexnow',$origin)])->rowCount();
}
function mod_sitemap__history(PDO $db,string $origin,int $page=1,int $size=30,string $filter='all',bool $includeHidden=false): array {
    require_once dirname(__DIR__,2).'/system/core/query-page.php';
    if (!cms_module_installed($db,'sitemap')) return ['items'=>[],'total'=>0,'number'=>1,'pages'=>1];
    $from=' FROM mod_sitemap__attempts a JOIN mod_sitemap__connections c ON c.scope=a.scope WHERE c.origin=?';
    if (!in_array($filter,['all','notify','accepted','rejected'],true)) throw new InvalidArgumentException('Invalid history filter.');
    if (!$includeHidden) $from.=' AND a.history_hidden=0';
    if ($filter!=='all') $from.=" AND a.action='notify'";
    $stateSql=cms_database_json_text_sql($db,'a.result_json','state');
    if ($filter==='accepted') $from.=" AND a.state='done' AND $stateSql='accepted'";
    if ($filter==='rejected') $from.=" AND a.state='done' AND $stateSql IN ('rejected','authorization','quota')";
    $out=cms_query_page($db,'SELECT count(*)'.$from,'SELECT a.*,c.provider,c.origin,c.revision AS current_revision'.$from.' ORDER BY a.created_at DESC,a.sequence DESC LIMIT ? OFFSET ?',[$origin],$page,$size);
    foreach($out['items'] as &$row) {$row['result']=mod_sitemap__decode_result($row['result_json']);unset($row['result_json']);}unset($row);
    return $out;
}

// Private read-only projection of existing observations. No fresh transport,
// credentials, configuration payloads or diagnostic report generation.
function mod_sitemap__observations(PDO $db,string $origin,int $number,int $size): array {
    if (!$db->inTransaction()) throw new LogicException('Observation snapshot required.');
    mod_sitemap__registered($db,$origin);
    if ($number<1||$size<1||$size>200) throw new InvalidArgumentException('Invalid observation page.');
    $history=mod_sitemap__history($db,$origin,$number,$size,'all',true);
    $items=[];
    foreach($history['items'] as $r) {
        $facts=$r['result']??mod_sitemap__result('unknown');
        $items[]=['attempt_id'=>$r['attempt_id'],'provider'=>$r['provider'],'action'=>$r['action'],
            'source'=>$r['source'],'target_url'=>$r['target_url'],'execution_state'=>$r['state'],
            'created_at'=>(int)$r['created_at'],'completed_at'=>$r['completed_at']===null?null:(int)$r['completed_at'],
            'current_connection'=>(int)$r['connection_revision']===(int)$r['current_revision'],
            'fingerprint'=>$r['fingerprint'],'observation'=>$facts['state']==='unknown'&&$r['result']===null?null:$facts['state']]
            +array_diff_key($facts,['state'=>true]);
    }
    return ['origin'=>$origin,'items'=>$items,'number'=>$history['number'],'pages'=>$history['pages'],'total'=>$history['total']];
}
