<?php
// Internal, request-local dependencies of already authorized content models.
// Keys and source identities never come from the HTTP request or a manifest.
function cms_content_render_demands(array $demands,callable $read): array {
    $groups=[];$results=[];$failed=[];
    foreach($demands as $job=>$requests) {
        $results[$job]=[];
        foreach($requests as $kind=>$request) {
            if (!in_array($kind,['stats','counts','fields'],true)) throw new LogicException('Unknown content render demand.');
            $order=$kind==='fields'?$request['order']:'';
            $key=serialize([$kind,$order]);
            if (!isset($groups[$key])) $groups[$key]=['kind'=>$kind,'order'=>$order,'inputs'=>[],'targets'=>[]];
            $g=&$groups[$key];$target=[];
            if ($kind==='fields') {
                foreach($request['entries'] as $entry) {
                    $type=$entry['type_key'];$id=$entry['entry_id'];
                    $g['inputs'][$type][$id]=['type_key'=>$type,'entry_id'=>$id];$target[$type][$id]=true;
                }
            } else foreach($request['ids'] as $id) {$g['inputs'][$id]=$id;$target[$id]=true;}
            $g['targets'][$job]=$target;
            unset($g);
        }
    }
    foreach($groups as $g) {
        $kind=$g['kind'];$inputs=[];
        if ($kind==='fields') foreach($g['inputs'] as $entries) foreach($entries as $entry) $inputs[]=$entry;
        else $inputs=array_values($g['inputs']);
        try {$data=$inputs?$read($kind,$inputs,$g['order']):[];}
        catch(Throwable $e) {foreach($g['targets'] as $job=>$target) if ($target) $failed[$job]=$e;$data=[];}
        foreach($g['targets'] as $job=>$target) {
            if ($kind!=='fields') {$results[$job][$kind]=array_intersect_key($data,$target);continue;}
            $projection=[];
            foreach($target as $type=>$ids) if (isset($data[$type])) {
                $records=array_intersect_key($data[$type],$ids);
                if ($records) $projection[$type]=$records;
            }
            $results[$job][$kind]=$projection;
        }
    }
    return compact('results','failed');
}
// Each model advances only after its current dependencies have been resolved.
// A failed model is never retried via a separate read path; unrelated models
// continue. The caller owns the database snapshot and authenticated actor.
function cms_content_render_schedule(array $jobs,callable $read): array {
    $out=array_fill(0,count($jobs),['model'=>null,'failed'=>0]);$waiting=[];
    $fail=static function(int $i,Throwable $e) use(&$out,&$waiting): void {
        error_log('CMS: content render unavailable: '.get_class($e));
        $out[$i]=['model'=>null,'failed'=>1];unset($waiting[$i]);
    };
    $advance=static function(int $i,Generator $job) use(&$out,&$waiting): void {
        if ($job->valid()) $waiting[$i]=$job;
        else {$out[$i]=['model'=>$job->getReturn(),'failed'=>0];unset($waiting[$i]);}
    };
    foreach($jobs as $i=>$job) if ($job!==null) {
        try {$advance($i,$job);} catch(Throwable $e) {$fail($i,$e);}
    }
    while($waiting) {
        $demands=[];foreach($waiting as $i=>$job) $demands[$i]=$job->current();
        $batch=cms_content_render_demands($demands,$read);
        foreach($waiting as $i=>$job) {
            if (isset($batch['failed'][$i])) {$fail($i,$batch['failed'][$i]);continue;}
            try {$job->send($batch['results'][$i]);$advance($i,$job);} catch(Throwable $e) {$fail($i,$e);}
        }
    }
    return $out;
}
