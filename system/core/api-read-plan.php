<?php
// Compile the finite request graph before any read. The only dependencies
// are named top-level result fields of another request in the same job.
function cms_read_job_compile(array $requests,array $defs,callable $type): array {
    if (!$requests) throw new InvalidArgumentException('Empty read job.');
    $rank=['public'=>0,'viewer'=>1,'account'=>2,'owner'=>3];$edges=[];$degree=[];$layers=[];
    foreach($requests as $key=>$node) {
        if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_]*$/D',$key)||!is_array($node)||
            array_diff(array_keys($node),['operation','input','bindings'])||!is_string($node['operation']??null)||
            !is_array($node['input']??null)||!is_array($node['bindings']??[])) throw new InvalidArgumentException('Invalid read node.');
        $def=$defs[$node['operation']]??null;
        if (!$def||$def['effect']!=='read'||!isset($rank[$def['access']])) throw new InvalidArgumentException('Unknown read operation.');
        $bindings=$node['bindings']??[];$input=$node['input'];
        if (array_intersect_key($bindings,$input)||array_diff_key($bindings+$input,$def['fields'])||
            array_diff($def['required'],array_keys($bindings+$input))) throw new InvalidArgumentException('Invalid read arguments.');
        foreach($input as $field=>$value) if (!$type($value,$def['fields'][$field])) throw new InvalidArgumentException('Invalid literal type.');
        $degree[$key]=0;
    }
    foreach($requests as $key=>$node) {
        $def=$defs[$node['operation']];$seen=[];
        foreach($node['bindings']??[] as $arg=>$binding) {
            if (!is_array($binding)||count($binding)!==2||!is_string($binding['request']??null)||!is_string($binding['field']??null)||
                !isset($requests[$binding['request']])) throw new InvalidArgumentException('Invalid local result binding.');
            $source=$binding['request'];$from=$defs[$requests[$source]['operation']];$field=$binding['field'];
            // Browser projections contain CSRF and other internal state. They
            // cannot be used as input or output bindings. Never downgrade ACL.
            if (($def['transport']??null)==='page_render'||($from['transport']??null)==='page_render'||
                $rank[$from['access']]>$rank[$def['access']]||!array_key_exists($field,$from['result']))
                throw new InvalidArgumentException('Forbidden result binding.');
            $a=$from['result'][$field];$b=$def['fields'][$arg];
            if ($a!==$b&&!(in_array($a,['integer','positive','flag'],true)&&in_array($b,['integer','positive','flag'],true)))
                throw new InvalidArgumentException('Incompatible result binding type.');
            if (!isset($seen[$source])) {$seen[$source]=true;$edges[$source][]=$key;++$degree[$key];}
        }
    }
    $ready=[];foreach($degree as $key=>$n) if ($n===0) $ready[]=$key;
    $visited=0;
    while($ready) {
        $layers[]=$ready;$next=[];
        foreach($ready as $key) {
            ++$visited;
            foreach($edges[$key]??[] as $target) if (--$degree[$target]===0) $next[]=$target;
        }
        $ready=$next;
    }
    if ($visited!==count($requests)) throw new InvalidArgumentException('Cyclic read dependencies.');
    return compact('requests','layers');
}
// All jobs use the same operation dispatcher and snapshot. Ready requests
// across jobs are batched by operation; results never cross a job boundary.
function cms_read_jobs_execute(array $jobs,callable $execute,callable $validate): array {
    $waves=[];$results=[];$failed=[];
    foreach($jobs as $id=>$job) {
        $results[$id]=[];
        foreach($job['layers'] as $stage=>$keys) foreach($keys as $key) $waves[$stage][]=[$id,$key];
    }
    ksort($waves);
    foreach($waves as $wave) {
        $groups=[];
        foreach($wave as [$id,$key]) {
            if (isset($failed[$id])) continue;
            $node=$jobs[$id]['requests'][$key];$input=$node['input'];$operation=$node['operation'];
            try {
                foreach($node['bindings']??[] as $arg=>$binding) {
                    $source=$results[$id][$binding['request']]??null;
                    if (!is_array($source)||!array_key_exists($binding['field'],$source)) throw new LogicException('Missing dependency result.');
                    $input[$arg]=$source[$binding['field']];
                }
                $validate($operation,$input);
                $groups[$operation][]=[$id,$key,$input];
            } catch(Throwable $e) {$failed[$id]=$e;}
        }
        foreach($groups as $operation=>$group) {
            $group=array_values(array_filter($group,static fn(array $row): bool=>!isset($failed[$row[0]])));
            if (!$group) continue;
            try {
                $values=$execute($operation,array_column($group,2));
                if (!is_array($values)||!array_is_list($values)||count($values)!==count($group)) throw new LogicException('Invalid read wave result.');
                foreach($values as $value) if (!is_array($value)) throw new LogicException('Invalid read node result.');
                foreach($group as $i=>[$id,$key]) $results[$id][$key]=$values[$i];
            } catch(Throwable $e) {foreach($group as [$id]) $failed[$id]=$e;}
        }
    }
    foreach($jobs as $id=>$job) {
        if (isset($failed[$id])) unset($results[$id]);
        else {
            $ordered=[];foreach($job['requests'] as $key=>$node) $ordered[$key]=$results[$id][$key];
            $results[$id]=$ordered;
        }
    }
    return compact('results','failed');
}
