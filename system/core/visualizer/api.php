<?php
// SPDX-License-Identifier: MIT
// Common core, not an optional block or a browser/native/AI grant.
function cms_visualizer_api_definitions(): array {
    $scene=['scene'=>'array'];$result=['renderer'=>'string','format'=>'string','scene_sha256'=>'string','sha256'=>'string','svg'=>'string'];
    $render=['service'=>'visualizer','version'=>1,'effect'=>'read',
        'description'=>'Render a validated neutral scene as inert SVG.',
        'required'=>['scene'],'fields'=>$scene,'result'=>$result,'batch_handler'=>'cms_visualizer_api_svg'];
    $line=['title'=>'string','description'=>'string','width'=>'positive','height'=>'positive','color'=>'string',
        'points'=>['$list'=>['x'=>'string','y'=>'nullable_string']]];
    $columns=['$list'=>['id'=>'string','label'=>'string','kind'=>'string']];
    $dataset=['format'=>'positive','columns'=>$columns,'rows'=>['$list'=>['$list'=>'nullable_string']]];
    $projection=['rows'=>'record_rows','columns'=>['$list'=>['id'=>'string','label'=>'string','kind'=>'string','field'=>'string']]];
    $select=['dataset'=>$dataset,'dataset_sha256'=>'string','columns'=>['$list'=>'string'],'rows'=>['$list'=>'integer']];
    $selectSpec=['service'=>'visualizer','version'=>1,'effect'=>'read',
        'description'=>'Select exact rows and columns of an already authorized revision-bound neutral dataset.',
        'required'=>array_keys($select),'fields'=>$select,
        'result'=>['dataset'=>$dataset,'dataset_sha256'=>'string','source_sha256'=>'string','source_rows'=>['$list'=>'integer']],
        'batch_handler'=>'cms_visualizer_api_select_data'];
    $chart=['dataset'=>$dataset,'kind'=>'string','x_column'=>'string',
        'series'=>['$list'=>['column'=>'string','color'=>'string']],
        'width'=>'positive','height'=>'positive','title'=>'string','description'=>'string','axis_color'=>'string',
        'x_bounds'=>'nullable_array','y_bounds'=>['min'=>'string','max'=>'string'],'ticks'=>'positive'];
    $table=['dataset'=>$dataset,'title'=>'string','missing_label'=>'string','row_header'=>'nullable_string'];
    $projectSpec=['service'=>'visualizer','version'=>1,'effect'=>'read',
        'description'=>'Project authorized record rows into bounded neutral display data.',
        'required'=>array_keys($projection),'fields'=>$projection,
        'result'=>['dataset'=>$dataset,'dataset_sha256'=>'string'],'batch_handler'=>'cms_visualizer_api_project'];
    $chartSpec=['service'=>'visualizer','version'=>1,'effect'=>'read',
        'description'=>'Build a bounded line, scatter or grouped bar scene from neutral display data.',
        'required'=>array_keys($chart),'fields'=>$chart,'result'=>['scene'=>'array','dataset_sha256'=>'string',
            'chart_kind'=>'string','projection'=>'string','plotted'=>'integer','missing'=>'integer'],
        'batch_handler'=>'cms_visualizer_api_chart'];
    $tableSpec=['service'=>'visualizer','version'=>1,'effect'=>'read',
        'description'=>'Render neutral display data as a safe accessible HTML table.',
        'required'=>array_keys($table),'fields'=>$table,'result'=>['renderer'=>'string','format'=>'string','html'=>'string',
            'sha256'=>'string','dataset_sha256'=>'string'],'batch_handler'=>'cms_visualizer_api_table'];
    $view=['x'=>'string','y'=>'string','width'=>'string','height'=>'string',
        'visible_layers'=>['$list'=>'string'],'selected'=>'nullable_string','selection_scene_sha256'=>'nullable_string'];
    $viewSpec=['service'=>'visualizer','version'=>1,'effect'=>'read',
        'description'=>'Render a selected viewport and layers of an authorized neutral scene.',
        'required'=>['scene','view'],'fields'=>['scene'=>'array','view'=>$view],
        'result'=>$result+['view'=>$view,'view_sha256'=>'string'],'batch_handler'=>'cms_visualizer_api_view'];
    $map=['title'=>'string','description'=>'string','width'=>'positive','height'=>'positive',
        'projection'=>'string','layers'=>'array'];
    $mapSpec=['service'=>'visualizer','version'=>1,'effect'=>'read',
        'description'=>'Build a neutral scene from already projected geographic features and relief contours.',
        'required'=>array_keys($map),'fields'=>$map,'result'=>['scene'=>'array','projection'=>'string',
            'layer_roles'=>['$list'=>['id'=>'string','role'=>'string']],'map_sha256'=>'string'],
        'batch_handler'=>'cms_visualizer_api_map'];
    $linkedChart=array_replace($chartSpec,['description'=>'Build a chart with row-to-object links.',
        'result'=>$chartSpec['result']+['links'=>['$list'=>['row'=>'integer','column'=>'string','object_id'=>'string']],
            'scene_sha256'=>'string'],'batch_handler'=>'cms_visualizer_api_linked_chart']);
    $binding=['source_sha256'=>'string','target_sha256'=>'string',
        'links'=>['$list'=>['key'=>'string','source_id'=>'string','target_id'=>'string']]];
    $link=['source_scene'=>'array','target_scene'=>'array','source_view'=>$view,'target_view'=>$view,'binding'=>$binding];
    $linkSpec=['service'=>'visualizer','version'=>1,'effect'=>'read',
        'description'=>'Synchronize a selection between two authorized revision-bound scenes.',
        'required'=>array_keys($link),'fields'=>$link,'result'=>['target_view'=>$view,'state'=>'string',
            'key'=>'nullable_string','source_sha256'=>'string','target_sha256'=>'string'],
        'batch_handler'=>'cms_visualizer_api_link'];
    $surface=['title'=>'string','description'=>'string','width'=>'positive','height'=>'positive',
        'projection'=>'string','mode'=>'string','x_bounds'=>['min'=>'string','max'=>'string'],
        'y_bounds'=>['min'=>'string','max'=>'string'],'vertices'=>['$list'=>['x'=>'string','y'=>'string',
            'depth'=>'nullable_string','value'=>'nullable_string']],
        'faces'=>['$list'=>['a'=>'integer','b'=>'integer','c'=>'integer']],
        'bands'=>['$list'=>['upper'=>'string','color'=>'string']],'stroke'=>'string'];
    $surfaceSpec=['service'=>'visualizer','version'=>1,'effect'=>'read',
        'description'=>'Display projected triangle surfaces with explicit scalar bands and optional depth order.',
        'required'=>array_keys($surface),'fields'=>$surface,'result'=>['scene'=>'array','projection'=>'string',
            'mode'=>'string','drawn'=>'integer','missing'=>'integer','degenerate'=>'integer','scene_sha256'=>'string'],
        'batch_handler'=>'cms_visualizer_api_surface'];
    $cameraSurface=array_diff_key($surface,array_fill_keys(['mode','x_bounds','y_bounds'],true))+
        ['illumination'=>['$list'=>'nullable_string']];
    $cameraSurfaceSpec=array_replace($surfaceSpec,['description'=>'Fit an orthographic mesh and apply source-calculated face lighting.',
        'required'=>array_keys($cameraSurface),'fields'=>$cameraSurface,'batch_handler'=>'cms_visualizer_api_camera_surface']);
    return [
        'visualizer.validate'=>['service'=>'visualizer','version'=>1,'access'=>'viewer','effect'=>'read',
            'description'=>'Normalize a neutral visual document without querying a data source.',
            'required'=>['scene'],'fields'=>$scene,'result'=>['scene'=>'array','scene_sha256'=>'string'],
            'batch_handler'=>'cms_visualizer_api_validate'],
        'visualizer.line_scene'=>['service'=>'visualizer','version'=>1,'access'=>'viewer','effect'=>'read',
            'description'=>'Build a neutral scene from ordered display coordinates with explicit missing points.',
            'required'=>array_keys($line),'fields'=>$line,'result'=>['scene'=>'array'],
            'batch_handler'=>'cms_visualizer_api_line'],
        'visualizer.svg'=>$render+['access'=>'viewer'],
        // Same renderer, distinct authorization rank. The existing read graph
        // refuses binding account/owner results to a lower-ranked operation.
        'visualizer.svg_private'=>$render+['access'=>'account'],
        'visualizer.line_scene_private'=>['service'=>'visualizer','version'=>1,'access'=>'account','effect'=>'read',
            'description'=>'Build a private neutral scene in the authorized account read graph.',
            'required'=>array_keys($line),'fields'=>$line,'result'=>['scene'=>'array'],
            'batch_handler'=>'cms_visualizer_api_line'],
        'visualizer.project_rows'=>$projectSpec+['access'=>'viewer'],
        'visualizer.project_rows_private'=>$projectSpec+['access'=>'account'],
        'visualizer.select_data'=>$selectSpec+['access'=>'viewer'],
        'visualizer.select_data_private'=>$selectSpec+['access'=>'account'],
        'visualizer.chart_scene'=>$chartSpec+['access'=>'viewer'],
        'visualizer.chart_scene_private'=>$chartSpec+['access'=>'account'],
        'visualizer.table'=>$tableSpec+['access'=>'viewer'],
        'visualizer.table_private'=>$tableSpec+['access'=>'account'],
        'visualizer.view_svg'=>$viewSpec+['access'=>'viewer'],
        'visualizer.view_svg_private'=>$viewSpec+['access'=>'account'],
        'visualizer.map_scene'=>$mapSpec+['access'=>'viewer'],
        'visualizer.map_scene_private'=>$mapSpec+['access'=>'account'],
        'visualizer.chart_link_scene'=>$linkedChart+['access'=>'viewer'],
        'visualizer.chart_link_scene_private'=>$linkedChart+['access'=>'account'],
        'visualizer.link_views'=>$linkSpec+['access'=>'viewer'],
        'visualizer.link_views_private'=>$linkSpec+['access'=>'account'],
        'visualizer.surface_scene'=>$surfaceSpec+['access'=>'viewer'],
        'visualizer.surface_scene_private'=>$surfaceSpec+['access'=>'account'],
        'visualizer.camera_surface_scene'=>$cameraSurfaceSpec+['access'=>'viewer'],
        'visualizer.camera_surface_scene_private'=>$cameraSurfaceSpec+['access'=>'account']
    ];
}
function cms_visualizer_api_batch(array $inputs,callable $read): array {
    if(!$inputs||count($inputs)>16) throw new InvalidArgumentException('visualizer_batch_budget');
    $out=[];$bytes=0;
    foreach($inputs as $in) {
        $r=$read($in);
        $bytes+=strlen(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        if($bytes>4194304) throw new InvalidArgumentException('visualizer_batch_budget');
        $out[]=$r;
    }
    return $out;
}
function cms_visualizer_api_validate(array $inputs): array {
    require_once __DIR__.'/scene.php';
    return cms_visualizer_api_batch($inputs,static function(array $in):array {
        $s=cms_visualizer_scene($in['scene']);return ['scene'=>$s,'scene_sha256'=>hash('sha256',cms_visualizer_scene_bytes($s))];
    });
}
function cms_visualizer_api_line(array $inputs): array {
    require_once __DIR__.'/scene.php';
    return cms_visualizer_api_batch($inputs,static fn(array $in):array=>['scene'=>cms_visualizer_line_scene($in)]);
}
function cms_visualizer_api_svg(array $inputs): array {
    require_once __DIR__.'/svg.php';
    return cms_visualizer_api_batch($inputs,static fn(array $in):array=>cms_visualizer_svg($in['scene']));
}

function cms_visualizer_api_project(array $inputs): array {
    require_once __DIR__.'/dataset.php';
    return cms_visualizer_api_batch($inputs,'cms_visualizer_project_rows');
}
function cms_visualizer_api_chart(array $inputs): array {
    require_once __DIR__.'/chart.php';
    return cms_visualizer_api_batch($inputs,'cms_visualizer_chart_scene');
}
function cms_visualizer_api_table(array $inputs): array {
    require_once __DIR__.'/table.php';
    return cms_visualizer_api_batch($inputs,'cms_visualizer_table');
}

function cms_visualizer_api_view(array $inputs): array {
    require_once __DIR__.'/view.php';
    return cms_visualizer_api_batch($inputs,static fn(array $in):array=>cms_visualizer_view_svg($in['scene'],$in['view']));
}
function cms_visualizer_api_map(array $inputs): array {
    require_once __DIR__.'/map.php';
    return cms_visualizer_api_batch($inputs,'cms_visualizer_map_scene');
}

function cms_visualizer_api_linked_chart(array $inputs): array {
    require_once __DIR__.'/chart.php';
    return cms_visualizer_api_batch($inputs,static fn(array $in):array=>cms_visualizer_chart_scene($in,true));
}
function cms_visualizer_api_link(array $inputs): array {
    require_once __DIR__.'/link.php';
    return cms_visualizer_api_batch($inputs,'cms_visualizer_link_views');
}
function cms_visualizer_api_surface(array $inputs): array {
    require_once __DIR__.'/surface.php';
    return cms_visualizer_api_batch($inputs,'cms_visualizer_surface_scene');
}

function cms_visualizer_api_camera_surface(array $inputs): array {
    require_once __DIR__.'/camera-surface.php';
    return cms_visualizer_api_batch($inputs,'cms_visualizer_camera_surface_scene');
}

function cms_visualizer_api_select_data(array $inputs): array {
    require_once __DIR__.'/evidence.php';
    return cms_visualizer_api_batch($inputs,'cms_visualizer_select_data');
}
