<?php
// Internal companion of crawl.php; loaded by its existing entry.
function cms_diag_crawl_change(PDO $db,string $origin,string $action,string $revision,array $input=[]): array {
    if ($db->inTransaction()) throw new LogicException('Diagnostic control requires idle database.');
    $guard=sps_storage_lock(sps_data_path('config/module-state.lock'),false,false,true,true);
    if ($guard===null) throw new DomainException('Module state busy.');
    $lock=null;try {
        if (!Module::enabled('site-diagnostics')) throw new DomainException('Diagnostic module unavailable.');
        $lock=cms_diag_lock();$p=cms_diag_crawl_profile($origin);if (!hash_equals($p['revision'],$revision)) throw new DomainException('Diagnostic profile changed.');
        if ($action!=='cancel'&&!isset(cms_diag_crawl_hosts($db)[$origin])) throw new DomainException('Diagnostic origin unavailable.');
        if ($action==='start') return cms_diag_crawl_start($db,$p,time());
        if ($action==='settings') {
            if ($p['run']!==null) throw new DomainException('Finish or cancel the current diagnostic run before changing its scope.');
            $scope=$input['scope']??null;$period=filter_var($input['interval']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>intdiv(PHP_INT_MAX,60)]]);
            if (!is_string($scope)||$period===false||!in_array($input['external']??'0',['0','1'],true)||!in_array($input['alerts']??'0',['0','1'],true)||!in_array($input['browser_mode']??'off',['off','mobile','desktop','both'],true)) throw new InvalidArgumentException('Invalid diagnostic profile settings.');
            $scope=cms_diag_crawl_scope($scope);if($p['scope']!==$scope) $p['browser_job']=null;$p['scope']=$scope;$p['interval']=$period;$p['external']=($input['external']??'0')==='1';$p['alerts']=($input['alerts']??'0')==='1';
            $mode=$input['browser_mode']??'off';if($mode!==$p['browser_mode']) $p['browser_job']=null;$p['browser_mode']=$mode;
        } else {
            if ($p['run']===null) throw new DomainException('No active diagnostic run.');
            if ($action==='pause') $p['run']['paused']=true;
            elseif ($action==='resume') $p['run']['paused']=false;
            elseif ($action==='cancel') {
                $p['run']['outcome']='cancelled';$p['run']['phase']='finish';$p['run']['paused']=false;cms_diag_crawl_save($p);return cms_diag_crawl_finish($p);
            } else throw new InvalidArgumentException('Unknown diagnostic action.');
        }
        $p['revision']=bin2hex(random_bytes(16));cms_diag_crawl_save($p);return $p;
    } finally {if (is_resource($lock)) fclose($lock);fclose($guard);}
}
function cms_diag_crawl_due(array $p,int $now): bool {
    if ($p['run']!==null) return !$p['run']['paused'];
    return $p['interval']>0&&($p['last_finished']===null||$now<$p['last_finished']||$now-$p['last_finished']>=$p['interval']*60);
}
// Scheduler and explicit owner "next step" share the same single step.
// A checkpoint file is committed after its evidence, so a crash after a
// successful probe does not repeat it. No network inside a DB transaction.
function cms_diag_crawl_poll(PDO $db,?string $only=null,?string $revision=null,?callable $request=null): array {
    if ($db->inTransaction()) throw new LogicException('Diagnostic transport requires idle database.');
    $guard=sps_storage_lock(sps_data_path('config/module-state.lock'),false,false,true,true);
    if ($guard===null) return ['more'=>false,'result'=>['outcome'=>'busy']];
    $lock=null;try {
        if (!Module::enabled('site-diagnostics')) return ['more'=>false,'result'=>['outcome'=>'disabled']];
        $lock=cms_diag_lock();$profiles=cms_diag_crawl_profiles();cms_diag_crawl_prune($profiles);$now=time();
        if ($only!==null) {
            $p=$profiles[$only]??null;if ($p===null||$revision===null||!hash_equals($p['revision'],$revision)||$p['run']===null||$p['run']['paused']) throw new DomainException('Diagnostic run changed or paused.');
            $candidates=[$p];
        } else {
            $candidates=array_values(array_filter($profiles,static fn($p)=>cms_diag_crawl_due($p,$now)));
            usort($candidates,static fn($a,$b)=>($a['run']['touched']??$a['last_finished']??0)<=>($b['run']['touched']??$b['last_finished']??0)?:strcmp($a['origin'],$b['origin']));
        }
        if (!$candidates) return ['more'=>false,'result'=>['outcome'=>'idle']];
        $p=$candidates[0];$origin=$p['origin'];
        $stamp=cms_transaction($db,static fn(PDO $db)=>cms_diag_crawl_stamp($db,$origin));
        if ($p['run']===null) {
            if ($stamp===null) {$p['last_finished']=$now;cms_diag_crawl_save($p);return ['more'=>false,'result'=>['outcome'=>'origin-unavailable']];}
            $p=cms_diag_crawl_start($db,$p,$now);
        }
        $r=$p['run'];$dir=cms_diag_crawl_work($r['id']);
        if ($r['phase']!=='finish'&&($stamp===null||!hash_equals($r['stamp'],$stamp))) {
            $r['phase']='finish';$r['outcome']=$stamp===null?'origin-unavailable':'catalog-changed';$p['run']=$r;cms_diag_crawl_save($p);
        }
        if ($r['phase']==='finish') {cms_diag_crawl_finish($p);return ['more'=>count($candidates)>1,'result'=>['outcome'=>$r['outcome']]];}
        return cms_diag_crawl_step($p,count($candidates)>1,$request);
    } finally {if (is_resource($lock)) fclose($lock);fclose($guard);}
}

// Internal step on a validated, locked profile. The scheduler owns selection,
// active module checks and catalogue stamp; this function never opens SQLite.
function cms_diag_crawl_step(array $p,bool $otherDue,?callable $request=null): array {
    $r=$p['run'];$origin=$p['origin'];$dir=cms_diag_crawl_work($r['id']);
    if ($r['phase']==='pages'&&$r['page_done']===$r['page_total']) {
        $r['link_total']=cms_diag_crawl_link_plan($dir,$r['page_done']);$r['phase']='links';$r['offset']=0;
    }
    if ($r['phase']==='links'&&$r['link_done']===$r['link_total']) {
        $r['phase']='finish';$p['run']=$r;cms_diag_crawl_save($p);cms_diag_crawl_finish($p);
        return ['more'=>$otherDue,'result'=>['outcome'=>'complete']];
    }
    $phase=$r['phase'];$key=$phase==='pages'?'page_done':'link_done';
    [$item,$next]=cms_diag_crawl_read_plan($dir,$phase,$r['offset']);$path=cms_diag_crawl_result_path($dir,$phase,$r[$key]);
    $known=static fn(string $url)=>cms_diag_crawl_known($dir,$url);
    if (is_file($path)) {
        $row=sps_storage_json_read($path);
        if (($row['url']??null)!==$item['url']||($row['kind']??null)!==$item['kind']) throw new RuntimeException('Diagnostic checkpoint mismatch.');
    } else {
        $kind=$item['kind'];$url=$item['url'];
        if (!in_array($kind,['link','image','asset'],true)&&cms_security_origin($url,true)!==$origin) throw new RuntimeException('Foreign document target.');
        if (cms_security_origin($url,true)!==$origin&&!$p['external']) throw new RuntimeException('External link check not enabled.');
        $probe=cms_diag_http_probe($url,in_array($kind,['link','image','asset'],true)?'HEAD':'GET',$known,$request);
        $row=cms_diag_document_facts($probe,$kind,$known,$p['external'])+['checked_at'=>time()];sps_storage_json_write($path,$row);
    }
    ++$r[$key];$r['offset']=$next;$r['touched']=time();$p['run']=$r;cms_diag_crawl_save($p);
    return ['more'=>true,'result'=>['outcome'=>'progress','pages'=>$r['page_done'],'links'=>$r['link_done']]];
}
