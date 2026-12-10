<?php
// SPDX-License-Identifier: MIT
// Read-only scheduler projections: no payloads, leases or task mutation.
function cms_scheduler_metadata_rows(PDO $db,int $actor,array $ids=[],int $limit=0): array {
    if(!$db->inTransaction()||$actor<1||$limit<0||$limit>12)
        throw new DomainException('Scheduler snapshot unavailable.');
    $sql="SELECT job_id,operation,state,paused,execute_at,available_at,attempts,revision,repeat_seconds,occurrence_at,
        CASE WHEN operation='calculation.batch' AND last_result_json='{\"payload_purged\":true}' THEN 1 ELSE 0 END AS purged,
        CASE WHEN last_result_json IS NULL THEN 0 ELSE 1 END AS retained
        FROM core_scheduled_operations WHERE actor_id=? AND operation NOT IN ('document.pdf.prepare','document.pdf.inspect')";
    $args=[$actor];
    if($ids) {
        if(count($ids)>12||!array_is_list($ids)) throw new InvalidArgumentException('Scheduler selection budget.');
        foreach($ids as $id) if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new InvalidArgumentException('Invalid task identity.');
        $sql.=' AND job_id IN ('.implode(',',array_fill(0,count($ids),'?')).')';
        $args=array_merge($args,$ids);
    }
    $sql.=' ORDER BY created_at DESC,job_id';
    if($limit) {$sql.=' LIMIT ?';$args[]=$limit;}
    $out=[];
    foreach(cms_query($db,$sql,$args) as $row) $out[$row['job_id']]=$row;
    return $out;
}
function cms_scheduler_metadata_projection(array $row): array {
    return ['job_id'=>$row['job_id'],'operation'=>$row['operation'],
        'state'=>(int)$row['purged']===1?'purged':((int)$row['paused']===1?'paused':$row['state']),
        'execute_at'=>(int)$row['execute_at'],'available_at'=>(int)$row['available_at'],
        'attempts'=>(int)$row['attempts'],'revision'=>(int)$row['revision'],
        'repeat_seconds'=>(int)$row['repeat_seconds'],'occurrence_at'=>(int)($row['occurrence_at']??$row['execute_at'])];
}
function cms_scheduler_analysis_input(array $input): array {
    cms_core_api_input_definition(cms_selected_evidence_core_sources()['scheduler.task_analysis'],$input);
    $n=count($input['tasks']);
    if($n<1||$n>12||count($input['dependencies'])>24) throw new InvalidArgumentException('Scheduler analysis budget.');
    $ids=[];
    foreach($input['tasks'] as $task) {
        $id=$task['job_id'];
        if(!preg_match('/^[a-f0-9]{32}$/D',$id)||isset($ids[$id])) throw new InvalidArgumentException('Invalid or duplicate task.');
        $ids[$id]=true;
    }
    $parents=array_fill(0,$n,[]);$children=$parents;$degree=array_fill(0,$n,0);$seen=[];$edges=[];
    foreach($input['dependencies'] as $edge) {
        $a=$edge['before'];$b=$edge['after'];
        if($a<0||$a>=$n||$b<0||$b>=$n||$a===$b||isset($seen[$a.':'.$b]))
            throw new InvalidArgumentException('Invalid task dependency.');
        $seen[$a.':'.$b]=true;$children[$a][]=$b;$parents[$b][]=$a;++$degree[$b];
        $edges[]=['before'=>$a,'after'=>$b];
    }
    $order=[];
    while(count($order)<$n) {
        $i=array_search(0,$degree,true);
        if($i===false) throw new InvalidArgumentException('Cyclic task dependencies.');
        $order[]=$i;$degree[$i]=-1;
        foreach($children[$i] as $j) --$degree[$j];
    }
    return ['ids'=>array_keys($ids),'order'=>$order,'parents'=>$parents,'edges'=>$edges];
}
function cms_scheduler_analysis_counts(PDO $db,array $rows): array {
    $ids=[];
    foreach($rows as $id=>$row) if($row['operation']==='calculation.batch'&&(int)$row['purged']===0) $ids[]=$id;
    if(!$ids) return [];
    $sql='SELECT job_id,count(*) AS total,count(result_sha256) AS recorded FROM core_calculation_items WHERE job_id IN ('.
        implode(',',array_fill(0,count($ids),'?')).') GROUP BY job_id';
    $out=[];
    foreach(cms_query($db,$sql,$ids) as $row) $out[$row['job_id']]=['total'=>(int)$row['total'],'recorded'=>(int)$row['recorded']];
    return $out;
}
function cms_scheduler_analysis_project(array $input,array $rows,array $counts): array {
    $graph=cms_scheduler_analysis_input($input);$tasks=[];
    foreach($input['tasks'] as $i=>$ref) {
        $id=$ref['job_id'];$row=$rows[$id]??null;
        if(!$row||(int)$row['revision']!==$ref['revision']) throw new DomainException('Selected task unavailable or changed.');
        $m=cms_scheduler_metadata_projection($row);unset($m['job_id']);
        $total=null;$recorded=null;$result='not_retained';
        if($m['state']==='purged') $result='purged';
        elseif($m['operation']==='calculation.batch') {
            $total=$counts[$id]['total']??0;$recorded=$counts[$id]['recorded']??0;
            $result=$total===0||$recorded>$total||($m['state']==='completed'&&$recorded!==$total)?'inconsistent':
                ($recorded===0?'none':($recorded===$total?'recorded_complete':'recorded_partial'));
        } elseif((int)$row['retained']===1) $result='retained';
        $tasks[$i]=['index'=>$i]+$m+['result_state'=>$result,'total_items'=>$total,'recorded_items'=>$recorded];
    }
    // A recurring occurrence, cancelled/denied/purged job or partial result
    // is not a terminal prerequisite. Propagate unmet ancestors explicitly.
    foreach($graph['order'] as $i) {
        $waiting=[];
        foreach($graph['parents'][$i] as $p) {
            $t=$tasks[$p];$done=$t['state']==='completed'&&$t['repeat_seconds']===0&&
                ($t['operation']!=='calculation.batch'||$t['result_state']==='recorded_complete');
            if(!$done) $waiting[$p]=true;
            foreach($t['waiting_for'] as $ancestor) $waiting[$ancestor]=true;
        }
        $indices=array_keys($waiting);sort($indices,SORT_NUMERIC);
        $tasks[$i]['waiting_for']=$indices;$tasks[$i]['prerequisites_satisfied']=!$indices;
    }
    return ['graph_kind'=>'user_declared_advisory','tasks'=>$tasks,
        'dependencies'=>$graph['edges'],'topological_order'=>$graph['order']];
}
function cms_scheduler_analysis_read(PDO $db,int $actor,array $input): array {
    $graph=cms_scheduler_analysis_input($input);
    $rows=cms_scheduler_metadata_rows($db,$actor,$graph['ids']);
    return cms_scheduler_analysis_project($input,$rows,cms_scheduler_analysis_counts($db,$rows));
}
function cms_selected_scheduler_source(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_core_api_require_context($context,$db,$actor,false,true);
    return cms_scheduler_analysis_read($db,$actor,$input);
}
// The private composer previews at most 12 jobs in two bounded queries.
// Each option is an exact single-task receipt, not a read grant.
function cms_scheduler_analysis_browser_actor(PDO $db,int $actor): void {
    require_once __DIR__.'/content-access.php';
    if(!$db->inTransaction()||$actor<1||cms_account_session_actor($db)!==$actor)
        throw new DomainException('Scheduler selection unavailable.');
}
function cms_scheduler_analysis_candidates(PDO $db,int $actor): array {
    cms_scheduler_analysis_browser_actor($db,$actor);
    $rows=cms_scheduler_metadata_rows($db,$actor,[],12);$counts=cms_scheduler_analysis_counts($db,$rows);$out=[];
    foreach($rows as $id=>$row) {
        $input=['tasks'=>[['job_id'=>$id,'revision'=>(int)$row['revision']]],'dependencies'=>[]];
        $result=cms_scheduler_analysis_project($input,$rows,$counts);
        $out[]=['task'=>$result['tasks'][0],'receipt'=>cms_selected_evidence_receipt('scheduler.task_analysis',1,$input,$result)];
    }
    return $out;
}
// Dependency text is 1-based positions in the chosen options' display
// order (not a model-generated graph). No implicit sequencing or execution.
function cms_scheduler_analysis_edges(string $raw,int $n): array {
    if(strlen($raw)>512) throw new InvalidArgumentException('Scheduler dependency budget.');
    if(trim($raw)==='') return [];
    $edges=[];
    foreach(explode(',',$raw) as $part) {
        if(!preg_match('/^\s*([1-9][0-9]?)\s*>\s*([1-9][0-9]?)\s*$/D',$part,$m)||
            (int)$m[1]>$n||(int)$m[2]>$n||count($edges)>=24)
            throw new InvalidArgumentException('Invalid scheduler dependency.');
        $edges[]=['before'=>(int)$m[1]-1,'after'=>(int)$m[2]-1];
    }
    return $edges;
}
function cms_scheduler_analysis_merge(PDO $db,int $actor,array $raw,string $edges): array {
    cms_scheduler_analysis_browser_actor($db,$actor);
    if(!array_is_list($raw)||count($raw)<1||count($raw)>12) throw new InvalidArgumentException('Scheduler selection budget.');
    $refs=[];$tasks=[];
    foreach($raw as $value) {
        if(!is_string($value)||strlen($value)>2048) throw new InvalidArgumentException('Invalid task receipt.');
        $decoded=json_decode($value,true,16,JSON_THROW_ON_ERROR);
        if(!is_array($decoded)||array_is_list($decoded)) throw new InvalidArgumentException('Invalid task receipt.');
        $ref=cms_selected_evidence_ref($decoded);
        if($ref['operation']!=='scheduler.task_analysis'||$ref['operation_version']!==1)
            throw new InvalidArgumentException('Invalid task source.');
        cms_selected_evidence_definition($ref);$in=$ref['input'];
        if(count($in['tasks'])!==1||$in['dependencies']!==[]) throw new InvalidArgumentException('Single task receipt required.');
        $refs[]=$ref;$tasks[]=$in['tasks'][0];
    }
    $input=['tasks'=>$tasks,'dependencies'=>cms_scheduler_analysis_edges($edges,count($tasks))];
    $graph=cms_scheduler_analysis_input($input);
    $rows=cms_scheduler_metadata_rows($db,$actor,$graph['ids']);$counts=cms_scheduler_analysis_counts($db,$rows);
    foreach($refs as $ref) {
        $preview=cms_scheduler_analysis_project($ref['input'],$rows,$counts);
        if(!hash_equals($ref['result_sha256'],cms_calculation_digest($preview))) throw new DomainException('Selected task changed.');
    }
    $result=cms_scheduler_analysis_project($input,$rows,$counts);
    return cms_selected_evidence_receipt('scheduler.task_analysis',1,$input,$result);
}
