<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/api.php';
require_once __DIR__.'/scene.php';

// Trusted core/application configuration compiles to the normal typed read
// job. Never execute a source through this helper: the caller passes the job
// to the shared dispatcher itself, keeping its caller/context/ACL boundary.
function cms_visualizer_read_plan(array $config): array {
    cms_visualizer_keys($config,['format','access','source','projection','kind','options','view']);
    if($config['format']!==1||!in_array($config['access'],['viewer','account'],true)||
        !in_array($config['kind'],['chart','chart-linked','table','map'],true)||
        !is_array($config['source'])||!is_array($config['options']))
        throw new InvalidArgumentException('visualizer_plan');
    $source=$config['source'];
    cms_visualizer_keys($source,['operation','version','input','field']);
    if(!is_string($source['operation'])||!is_int($source['version'])||
        !is_array($source['input'])||!is_string($source['field']))
        throw new InvalidArgumentException('visualizer_plan_source');
    $defs=cms_core_api_definitions();$def=$defs[$source['operation']]??null;
    $rank=['public'=>0,'viewer'=>1,'account'=>2];
    if(!$def||$def['effect']!=='read'||$def['version']!==$source['version']||
        !isset($rank[$def['access']])||$rank[$def['access']]>$rank[$config['access']]||
        isset($def['transport'])||!array_key_exists($source['field'],$def['result']))
        throw new InvalidArgumentException('visualizer_plan_source');
    $suffix=$config['access']==='account'?'_private':'';
    $job=['source'=>['operation'=>$source['operation'],'input'=>$source['input']]];
    $binding=['request'=>'source','field'=>$source['field']];
    $target=$config['kind']==='map'?'layers':'dataset';
    if($config['projection']!==null) {
        if($config['kind']==='map'||!is_array($config['projection']))
            throw new InvalidArgumentException('visualizer_plan_projection');
        $job['project']=['operation'=>'visualizer.project_rows'.$suffix,
            'input'=>['columns'=>$config['projection']],'bindings'=>['rows'=>$binding]];
        $binding=['request'=>'project','field'=>'dataset'];
    }
    $op=match($config['kind']) {
        'chart'=>'visualizer.chart_scene','chart-linked'=>'visualizer.chart_link_scene','table'=>'visualizer.table','map'=>'visualizer.map_scene'
    };
    $job['display']=['operation'=>$op.$suffix,'input'=>$config['options'],'bindings'=>[$target=>$binding]];
    if($config['kind']==='table') {
        if($config['view']!==null) throw new InvalidArgumentException('visualizer_plan_view');
    } else {
        if($config['view']!==null&&!is_array($config['view']))
            throw new InvalidArgumentException('visualizer_plan_view');
        $job['render']=['operation'=>'visualizer.'.($config['view']===null?'svg':'view_svg').$suffix,
            'input'=>$config['view']===null?[]:['view'=>$config['view']],
            'bindings'=>['scene'=>['request'=>'display','field'=>'scene']]];
    }
    cms_read_job_compile($job,$defs,'cms_core_api_type');
    return $job;
}
