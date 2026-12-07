<?php
// SPDX-License-Identifier: MIT
// Included by the shared visualizer regression entrypoint.
if(PHP_SAPI!=='cli'||!function_exists('visual_check')) exit(2);
$project=['columns'=>[
    ['id'=>'x','label'=>'Time','kind'=>'number','field'=>'time'],
    ['id'=>'y','label'=>'Height','kind'=>'number','field'=>'height'],
    ['id'=>'label','label'=>'Category','kind'=>'text','field'=>'label'],
    ['id'=>'flag','label'=>'Flag','kind'=>'boolean','field'=>'flag']],
    'rows'=>[
        ['time'=>0,'height'=>'-10','label'=>'A','flag'=>true,'secret'=>'omit'],
        ['time'=>1,'height'=>'0','label'=>'<script>alert(1)</script>','flag'=>false],
        ['time'=>2,'height'=>null,'label'=>'C','flag'=>true],
        ['time'=>3,'height'=>'1e1','label'=>'D','flag'=>null]]];
$chart=['kind'=>'line','x_column'=>'x','series'=>[['column'=>'y','color'=>'#0066aa']],
    'width'=>640,'height'=>360,'title'=>'Height','description'=>'Explicit missing value','axis_color'=>'#334155',
    'x_bounds'=>['min'=>'0','max'=>'3'],'y_bounds'=>['min'=>'-10','max'=>'10'],'ticks'=>4];
$table=['title'=>'Height','missing_label'=>'Missing','row_header'=>'label'];
$graph=['project'=>['operation'=>'visualizer.project_rows','input'=>$project],
    'chart'=>['operation'=>'visualizer.chart_scene','input'=>$chart,
        'bindings'=>['dataset'=>['request'=>'project','field'=>'dataset']]],
    'svg'=>['operation'=>'visualizer.svg','input'=>[],'bindings'=>['scene'=>['request'=>'chart','field'=>'scene']]],
    'table'=>['operation'=>'visualizer.table','input'=>$table,
        'bindings'=>['dataset'=>['request'=>'project','field'=>'dataset']]]];
$run=cms_core_api_read_jobs(['view'=>$graph]);
visual_check(empty($run['failed']),'Data projection, chart, SVG and table graph');
$v=$run['results']['view'];$dataset=$v['project']['dataset'];$hash=$v['project']['dataset_sha256'];
visual_check($dataset['rows'][2][1]===null&&$dataset['rows'][3][1]==='1e1'&&
    $dataset['rows'][0][3]==='true'&&!str_contains(json_encode($dataset),'secret'),'Exact display data and selected fields');
visual_check($v['chart']['dataset_sha256']===$hash&&$v['table']['dataset_sha256']===$hash&&
    $v['chart']['plotted']===3&&$v['chart']['missing']===1,'Common data receipt and missing count');
$series=$v['chart']['scene']['layers'][1]['objects'];
visual_check(array_column($series,'type')===['polyline','circle'],'Line gaps are never bridged');
visual_check($series[0]['points'][0]===['x'=>'88','y'=>'298']&&
    $series[1]['cx']==='474'&&$series[1]['cy']==='32','Explicit display projection endpoints');
visual_check(str_contains($v['table']['html'],'&lt;script&gt;')&&!str_contains($v['table']['html'],'<script>')&&
    str_contains($v['table']['html'],'data-missing="true">Missing')&&
    hash('sha256',$v['table']['html'])===$v['table']['sha256'],'Safe table and explicit missing marker');
$scatter=cms_core_api_call('visualizer.chart_scene',array_replace($chart,['kind'=>'scatter','dataset'=>$dataset]),null,1);
visual_check(count($scatter['scene']['layers'][1]['objects'])===3&&$scatter['missing']===1,'Scatter preserves gaps');
$bar=cms_core_api_call('visualizer.chart_scene',array_replace($chart,
    ['kind'=>'bar','dataset'=>$dataset,'x_column'=>'label','x_bounds'=>null]),null,1);
$bars=$bar['scene']['layers'][2]['objects'];
visual_check(count($bars)===3&&$bars[0]['y']==='165'&&$bars[0]['height']==='133'&&
    $bars[2]['y']==='32'&&$bars[2]['height']==='133','Positive and negative bars use zero baseline');
visual_check($bar['missing']===1,'Bar missing value is not zero');
foreach([
    ['y_bounds'=>['min'=>'-1','max'=>'1']],
    ['series'=>[['column'=>'y','color'=>'url(https://invalid.example/)']]],
    ['series'=>[['column'=>'y','color'=>'#000000'],['column'=>'y','color'=>'#111111']]],
    ['x_bounds'=>['min'=>'0','max'=>'0']],
    ['width'=>100]
] as $patch) visual_reject(fn()=>cms_core_api_call('visualizer.chart_scene',array_replace($chart,['dataset'=>$dataset],$patch),null,1));
$bad=$project;unset($bad['rows'][1]['height']);
visual_reject(fn()=>cms_core_api_call('visualizer.project_rows',$bad,null,1));
$bad=$project;$bad['rows'][1]['height']='1e-999';
visual_reject(fn()=>cms_core_api_call('visualizer.project_rows',$bad,null,1));
$bad=$project;$bad['rows'][1]['flag']='false';
visual_reject(fn()=>cms_core_api_call('visualizer.project_rows',$bad,null,1));
$bad=$project;$bad['columns'][0]['field']='time.value';
visual_reject(fn()=>cms_core_api_call('visualizer.project_rows',$bad,null,1));
$defs=cms_core_api_definitions();
$typed=['source'=>['operation'=>'public_addresses.page','input'=>['number'=>1,'size'=>1]],
    'projection'=>['operation'=>'visualizer.project_rows','input'=>['columns'=>[
        ['id'=>'path','label'=>'Path','kind'=>'text','field'=>'url']]],
        'bindings'=>['rows'=>['request'=>'source','field'=>'items']]]];
visual_check(cms_read_job_compile($typed,$defs,'cms_core_api_type')['layers']===[['source'],['projection']],
    'Registered typed list of records binds to the checked projection');
$typed['source']=['operation'=>'content.placement.read',
    'input'=>['block_id'=>1,'revision'=>1,'number'=>1,'size'=>1]];
visual_reject(fn()=>cms_read_job_compile($typed,$defs,'cms_core_api_type'));
$typed['projection']['operation']='visualizer.project_rows_private';
visual_check(cms_read_job_compile($typed,$defs,'cms_core_api_type')['layers']===[['source'],['projection']],
    'Account source needs account projection');
$graph['project']['operation']='visualizer.project_rows_private';
visual_reject(fn()=>cms_read_job_compile($graph,$defs,'cms_core_api_type'));
$graph['chart']['operation']='visualizer.chart_scene_private';$graph['table']['operation']='visualizer.table_private';
visual_reject(fn()=>cms_read_job_compile($graph,$defs,'cms_core_api_type'));
$graph['svg']['operation']='visualizer.svg_private';
visual_check(count(cms_read_job_compile($graph,$defs,'cms_core_api_type')['layers'])===3,
    'Private graph preserves its authorization rank through rendering');
visual_check(!cms_core_api_binding_compatible(['$list'=>'string'],'record_rows')&&
    !cms_core_api_binding_compatible(['x'=>'string'],'record_rows')&&
    !cms_core_api_binding_compatible(['$list'=>['x'=>'string']],'array'),
    'No unrelated array widening');
$selection=['dataset'=>$dataset,'dataset_sha256'=>$hash,'columns'=>['y','x'],'rows'=>[0,2,3]];
$selected=cms_core_api_call('visualizer.select_data',$selection,null,1);
visual_check($selected['dataset']['rows']===[['-10','0'],[null,'2'],['1e1','3']]&&
    array_column($selected['dataset']['columns'],'id')===['y','x']&&$selected['source_rows']===[0,2,3],
    'Exact selected cells, missing value, selected columns and row order');
visual_check($selected['source_sha256']===$hash&&$selected['dataset_sha256']===hash('sha256',cms_visualizer_dataset_bytes($selected['dataset']))&&
    !str_contains(json_encode($selected,JSON_THROW_ON_ERROR),'secret'),'Source and selection digests; no omitted data');
foreach([['dataset_sha256'=>str_repeat('0',64)],['columns'=>['y','y']],['columns'=>['unknown']],['columns'=>[]],
    ['rows'=>[2,0]],['rows'=>[0,0]],['rows'=>[4]],['rows'=>[-1]]] as $patch)
    visual_reject(fn()=>cms_core_api_call('visualizer.select_data',array_replace($selection,$patch),null,1));
$selectionJob=['source'=>$typed['source'],'project'=>$typed['projection'],
    'slice'=>['operation'=>'visualizer.select_data','input'=>['columns'=>['path'],'rows'=>[0]],
        'bindings'=>['dataset'=>['request'=>'project','field'=>'dataset'],'dataset_sha256'=>['request'=>'project','field'=>'dataset_sha256']]]];
visual_reject(fn()=>cms_read_job_compile($selectionJob,$defs,'cms_core_api_type'));
$selectionJob['slice']['operation']='visualizer.select_data_private';
visual_check(count(cms_read_job_compile($selectionJob,$defs,'cms_core_api_type')['layers'])===3,
    'Private source selection cannot downgrade its access rank');
foreach(['visualizer.select_data','visualizer.select_data_private'] as $name)
    visual_check(!isset($defs[$name]['ai_account'])&&!isset($defs[$name]['ai_public']),'Selection is not a direct AI grant');
echo "CORE_VISUALIZER_DATA=PASS\n";
