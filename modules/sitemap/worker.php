<?php
require_once __DIR__.'/indexnow.php';
// Domain jobs share the kernel delivery poller, its per-provider lock,
// maintenance boundary and durable external reservation/claim journal.
function mod_sitemap__reserve(PDO $db,int $now): ?array {
    if (!$db->inTransaction()) throw new LogicException('Sitemap transaction required.');
    cms_store_reserve_inside($db);
    $old=cms_query($db,"SELECT * FROM mod_sitemap__attempts WHERE state='running' ORDER BY started_at,sequence LIMIT 1")->fetch();
    if ($old) {
        // Called only under the common worker lock: no second live worker.
        $phase=cms_external_attempt_phase($db,'sitemap.search-engine',$old['scope'],$old['attempt_id']);
        if ($phase==='started') {
            if (!cms_external_expire_unclaimed_inside($db,'sitemap.search-engine',$old['scope'],$old['attempt_id'],null,$now,$now))
                throw new DomainException('Reservation changed.');
            $state='unavailable';
        } elseif ($phase==='claimed') {
            cms_external_receipt_inside($db,'sitemap.search-engine',$old['scope'],$old['attempt_id'],null,'abandoned',$now);
            $state='unknown';
        } else throw new RuntimeException('Inconsistent sitemap receipt.');
        mod_sitemap__complete_inside($db,$old['attempt_id'],mod_sitemap__result($state),$now);
        return ['consumed'=>true];
    }
    // Periodic comparison also catches scheduled publication, not just event hints.
    $scan=cms_query($db,"SELECT * FROM mod_sitemap__connections WHERE provider='indexnow' AND enabled=1 AND submit_seconds>0 AND submit_due<=? AND blocked_until<=? ORDER BY submit_due,scope LIMIT 1",[$now,$now])->fetch();
    if ($scan) {
        $valid=true;
        try {mod_sitemap__registered($db,$scan['origin']);mod_sitemap__secrets('indexnow',cms_private_connection_read($db,'sitemap',$scan['scope']));}
        catch(InvalidArgumentException|DomainException $e) {$valid=false;}
        if ($valid) {
            $db->exec('SAVEPOINT mod_sitemap_indexnow_scan');
            try {mod_sitemap__indexnow_scan($db,$scan,$now);$db->exec('RELEASE mod_sitemap_indexnow_scan');}
            catch(Throwable $e) {
                $db->exec('ROLLBACK TO mod_sitemap_indexnow_scan');$db->exec('RELEASE mod_sitemap_indexnow_scan');
                $valid=false;error_log('CMS: IndexNow catalog scan unavailable: '.get_class($e));
            }
        }
        if (!$valid) cms_query($db,'UPDATE mod_sitemap__connections SET blocked_until=? WHERE scope=?',[$now+3600,$scan['scope']]);
    }
    $a=cms_query($db,"SELECT a.* FROM mod_sitemap__attempts a JOIN mod_sitemap__connections c ON c.scope=a.scope
        WHERE a.state='queued' AND c.blocked_until<=? ORDER BY a.created_at,a.sequence LIMIT 1",[$now])->fetch();
    if (!$a) {
        // A periodic fingerprint read is needed even without an event:
        // scheduled publication and host/language policy can change the map.
        $c=cms_query($db,"SELECT *,CASE WHEN submit_seconds>0 AND submit_due<=? AND
            (monitor_seconds=0 OR monitor_due>? OR submit_due<=monitor_due) THEN 'submit' ELSE 'monitor' END AS due_action
            FROM mod_sitemap__connections WHERE provider<>'indexnow' AND enabled=1 AND blocked_until<=? AND ((submit_seconds>0 AND submit_due<=?) OR (monitor_seconds>0 AND monitor_due<=?))
            ORDER BY CASE WHEN submit_seconds=0 THEN monitor_due WHEN monitor_seconds=0 THEN submit_due
                WHEN submit_due<=monitor_due THEN submit_due ELSE monitor_due END,scope LIMIT 1",[$now,$now,$now,$now,$now])->fetch();
        if (!$c) return $scan?['consumed'=>true]:null;
        $key=bin2hex(random_bytes(16));
        if (!mod_sitemap__insert_attempt($db,$c,$c['due_action'],'automatic',$key,$now)) throw new DomainException('Automatic attempt changed.');
        $a=cms_query($db,'SELECT * FROM mod_sitemap__attempts WHERE scope=? AND action=? AND request_key=?',[$c['scope'],$c['due_action'],$key])->fetch();
    }
    $c=mod_sitemap__connection($db,$a['scope']);
    if (!$c||(int)$c['revision']!==(int)$a['connection_revision']||!(int)$c['enabled']) {
        mod_sitemap__complete_inside($db,$a['attempt_id'],mod_sitemap__result('cancelled'),$now);
        return ['consumed'=>true];
    }
    // Move the deadline before dispatch. Interrupted/ambiguous writes never
    // cause immediate automatic replay. Manual retry is a distinct action.
    if (in_array($a['action'],['submit','monitor'],true)) {
        $field=$a['action'];$seconds=(int)$c[$field.'_seconds'];
        $due=$seconds>0?min(PHP_INT_MAX-$seconds,$now)+$seconds:0;
        cms_query($db,'UPDATE mod_sitemap__connections SET '.$field.'_due=? WHERE scope=?',[$due,$c['scope']]);
    }
    try {
        mod_sitemap__registered($db,$c['origin']);
        mod_sitemap__secrets($c['provider'],cms_private_connection_read($db,'sitemap',$c['scope']));
        if ($a['action']==='inspect') mod_sitemap__public_target($db,$c['origin'],$a['target_url']);
        elseif ($a['action']==='notify'&&$a['source']==='manual') mod_sitemap__notification_target($db,$c['origin'],$a['target_url']);
    }
    catch(InvalidArgumentException|DomainException $e) {
        mod_sitemap__complete_inside($db,$a['attempt_id'],mod_sitemap__result('authorization'),$now);
        return ['consumed'=>true];
    }
    if (cms_query($db,"UPDATE mod_sitemap__attempts SET state='running',started_at=? WHERE attempt_id=? AND state='queued'",[$now,$a['attempt_id']])->rowCount()!==1)
        throw new DomainException('Sitemap attempt changed.');
    cms_external_receipt_inside($db,'sitemap.search-engine',$a['scope'],$a['attempt_id'],null,'started',$now);
    return ['attempt'=>$a,'connection'=>$c];
}
function mod_sitemap__work(PDO $db,?callable $request=null): ?string {
    if ($db->inTransaction()) throw new LogicException('External transport requires idle database.');
    if (!cms_module_installed($db,'sitemap')||!Module::enabled('sitemap')) return null;
    $reserved=cms_transaction($db,static fn(PDO $db)=>mod_sitemap__reserve($db,time()));
    if ($reserved===null) return null;
    if (isset($reserved['consumed'])) return 'sent';
    $a=$reserved['attempt'];$c=$reserved['connection'];$scope=$a['scope'];$id=$a['attempt_id'];
    $guard=static function()use($db,$c,$scope,$id): void {
        if (!Module::enabled('sitemap')) throw new DomainException('Module disabled.');
        $live=mod_sitemap__connection($db,$scope);
        if (!$live||(int)$live['revision']!==(int)$c['revision']||!(int)$live['enabled']||
            cms_query($db,"SELECT 1 FROM mod_sitemap__attempts WHERE attempt_id=? AND state='running'",[$id])->fetchColumn()===false)
            throw new DomainException('Sitemap connection changed.');
        mod_sitemap__registered($db,$live['origin']);
    };
    $prepare=static function()use($db,$a,$c,$scope,$id): array {
        return cms_transaction($db,static function(PDO $db)use($a,$c,$scope,$id): array {
            $secret=mod_sitemap__secrets($c['provider'],cms_private_connection_read($db,'sitemap',$scope));
            if ($a['action']==='inspect') mod_sitemap__public_target($db,$c['origin'],$a['target_url']);
            elseif ($a['action']==='notify') mod_sitemap__target($c['origin'],$a['target_url']);
            if ($a['action']!=='submit') return ['secret'=>$secret,'unchanged'=>false];
            $map=mod_sitemap__map($db,$c['origin']);
            if ($map['xml']==='error') throw new RuntimeException('Invalid sitemap XML.');
            $hash=$map['fingerprint'];
            $generation=cms_module_event_inbox($db,'sitemap')['public.catalog.changed']['generation'];
            $unchanged=$a['source']==='automatic'&&hash_equals($c['attempted_hash'],$hash);
            if (cms_query($db,'UPDATE mod_sitemap__connections SET attempted_hash=?,catalog_seen=? WHERE scope=? AND revision=?',
                [$hash,$generation,$scope,(int)$c['revision']])->rowCount()!==1) throw new DomainException('Connection changed.');
            cms_query($db,'UPDATE mod_sitemap__attempts SET generation=?,fingerprint=? WHERE attempt_id=?',[$generation,$hash,$id]);
            return ['secret'=>$secret,'unchanged'=>$unchanged];
        });
    };
    $transport=static function(array $input)use($db,$a,$c,$request): array {
        if ($input['unchanged']) return mod_sitemap__result('unchanged');
        // Recheck manual targets just before disclosure, outside provider I/O.
        if ($a['action']==='inspect'||($a['action']==='notify'&&$a['source']==='manual')) {
            try {cms_transaction($db,static function(PDO $db)use($a,$c): void {
                if ($a['action']==='inspect') mod_sitemap__public_target($db,$c['origin'],$a['target_url']);
                else mod_sitemap__notification_target($db,$c['origin'],$a['target_url']);
            });}
            catch(InvalidArgumentException|DomainException $e) {return mod_sitemap__result('cancelled');}
        }
        return mod_sitemap__execute($c['provider'],$c['origin'],$c['property'],$input['secret'],$a['action'],$request,$a['target_url']);
    };
    $finish=static function(array $result)use($db,$scope,$id,$c,$a): void {
        $now=time();mod_sitemap__complete_inside($db,$id,$result,$now);
        if (mod_sitemap__backoff_result($a['action'],$result['state'])) {
            // A confirmed rejection or an unavailable read-only submit
            // prerequisite cannot be an ambiguous write. Retry after backoff;
            // unknown effects remain fingerprinted.
            cms_query($db,'UPDATE mod_sitemap__connections SET blocked_until=CASE WHEN blocked_until>=? THEN blocked_until ELSE ? END,attempted_hash=CASE WHEN ?=\'submit\' THEN \'\' ELSE attempted_hash END WHERE scope=? AND revision=?',
                [$now+3600,$now+3600,$a['action'],$scope,(int)$c['revision']]);
        }
        $phase=in_array($result['state'],['accepted','observed','not_found','partial','unchanged'],true)?'completed':'failed';
        cms_external_receipt_inside($db,'sitemap.search-engine',$scope,$id,null,$phase,$now);
    };
    $fail=static function()use($db,$scope,$id): void {
        cms_transaction($db,static function(PDO $db)use($scope,$id): void {
            if (cms_external_attempt_phase($db,'sitemap.search-engine',$scope,$id)!=='claimed') return;
            mod_sitemap__complete_inside($db,$id,mod_sitemap__result('unknown'),time());
            cms_external_receipt_inside($db,'sitemap.search-engine',$scope,$id,null,'failed',time());
        });
    };
    try {cms_external_run_reserved($db,'sitemap.search-engine',$scope,$id,null,$guard,$prepare,$transport,$finish,$fail);}
    catch(Throwable $e) {error_log('CMS: sitemap operation not confirmed');}
    return 'sent';
}
