<?php
// SPDX-License-Identifier: MIT
// Owner-only reviewed DEM preview. Position computes terrain values; the
// common visualizer renders those values without an independent sampler.
require_once dirname(__DIR__).'/block-datasets.php';
require_once __DIR__.'/browser-panel.php';
require_once __DIR__.'/table.php';
require_once __DIR__.'/camera-surface.php';
require_once __DIR__.'/terrain-site-map.php';

function cms_visualizer_terrain_request(array $post): array {
    $mode=$post['terrain_mode']??null;$digest=$post['terrain_sha256']??null;
    $operations=['route'=>'block.position.terrain_route_section',
        'cross'=>'block.position.terrain_cross_sections','mesh'=>'block.position.terrain_local_mesh'];
    if(!is_string($mode)||!isset($operations[$mode])||!is_string($digest))
        throw new InvalidArgumentException('visualizer_terrain_request');
    cms_block_dataset_digest($digest);
    $decimal=static function(string $key,float $min,float $max)use($post):string {
        return cms_visualizer_number($post['terrain_'.$key]??null,$min,$max);
    };
    $display=[];
    if($mode==='mesh') {
        $input=['origin'=>['latitude'=>$decimal('latitude',-90,90),
            'longitude'=>$decimal('longitude',-180,180),'height_m'=>$decimal('height_m',-10000,100000)]];
        $display=['azimuth_degrees'=>$decimal('azimuth',-360,360),'elevation_degrees'=>$decimal('elevation',0,90),
            'vertical_scale'=>$decimal('scale',0.1,50)];
    } else {
        [$input,$display]=cms_visualizer_terrain_profile_request($post,$mode);
    }
    return ['mode'=>$mode,'operation'=>$operations[$mode],'sha256'=>$digest,'input'=>$input,'display'=>$display,
        'map'=>cms_visualizer_terrain_map_request($post,$mode)];
}

// The same route/cross-section input boundary for single and regional views.
function cms_visualizer_terrain_profile_request(array $post,string $mode): array {
    if(!in_array($mode,['route','cross'],true)) throw new InvalidArgumentException('visualizer_terrain_request');
    $decimal=static function(string $key,float $min,float $max)use($post):string {
        return cms_visualizer_number($post['terrain_'.$key]??null,$min,$max);
    };
    $integer=static function(string $key,int $min,int $max)use($post):int {
        $raw=$post['terrain_'.$key]??null;
        if(!is_string($raw)||!preg_match('/^[1-9][0-9]{0,2}$/D',$raw)||(int)$raw<$min||(int)$raw>$max)
            throw new InvalidArgumentException('visualizer_terrain_integer');
        return (int)$raw;
    };
    $display=[];
    $raw=$post['terrain_waypoints']??null;
    if(!is_string($raw)||strlen($raw)>4096) throw new InvalidArgumentException('visualizer_terrain_waypoints');
    $lines=preg_split('/\r\n|\r|\n/',trim($raw));
    if(count($lines)<2||count($lines)>32) throw new InvalidArgumentException('visualizer_terrain_waypoints');
    $points=[];
    foreach($lines as $line) {
        $xy=explode(',',$line);
        if(count($xy)!==2) throw new InvalidArgumentException('visualizer_terrain_waypoints');
        $points[]=['latitude'=>cms_visualizer_number(trim($xy[0]),-90,90),
            'longitude'=>cms_visualizer_number(trim($xy[1]),-180,180)];
    }
    $input=['waypoints'=>$points];
    if($mode==='route') $input['max_step_m']=$decimal('step',1,500000);
    else {
        $input+=['station_step_m'=>$decimal('step',1,500000),
            'half_width_m'=>$decimal('half_width',1,50000),'samples_per_side'=>$integer('side',1,128)];
        $display['section_index']=$integer('section',1,32)-1;
    }
    return [$input,$display];
}

// Select exact samples and preserve missing values, original datum and row
// identities. Axis padding is display-only, never an elevation sample.
function cms_visualizer_terrain_profile(array $samples,array $labels): array {
    $columns=[['id'=>'distance','label'=>$labels['distance'],'kind'=>'number','field'=>'distance_m'],
        ['id'=>'height','label'=>$labels['height'],'kind'=>'number','field'=>'height_m'],
        ['id'=>'latitude','label'=>$labels['latitude'],'kind'=>'number','field'=>'latitude'],
        ['id'=>'longitude','label'=>$labels['longitude'],'kind'=>'number','field'=>'longitude'],
        ['id'=>'state','label'=>$labels['state'],'kind'=>'text','field'=>'state']];
    $data=cms_visualizer_project_rows(['rows'=>$samples,'columns'=>$columns]);
    $heights=[];$xs=[];$last=null;
    foreach($data['dataset']['rows'] as $row) {
        if($row[0]===null||($last!==null&&(float)$row[0]<=$last)||
            (($row[4]==='ok')!==($row[1]!==null)))
            throw new LogicException('Invalid terrain sample sequence.');
        $last=(float)$row[0];$xs[]=$row[0];if($row[1]!==null) $heights[]=(float)$row[1];
    }
    $chart=null;
    if($heights) {
        if(count($xs)<2) throw new LogicException('Terrain profile requires two stations.');
        $lo=min($heights);$hi=max($heights);
        if($lo===$hi) {$pad=max(1.0,abs($lo)*0.01);$lo-=$pad;$hi+=$pad;}
        $chart=cms_visualizer_chart_scene(['dataset'=>$data['dataset'],'kind'=>'line','x_column'=>'distance',
            'series'=>[['column'=>'height','color'=>'#165da8']],'width'=>720,'height'=>360,
            'title'=>$labels['title'],'description'=>$labels['description'],'axis_color'=>'#243642',
            'x_bounds'=>['min'=>$xs[0],'max'=>$xs[count($xs)-1]],
            'y_bounds'=>['min'=>sprintf('%.17H',$lo),'max'=>sprintf('%.17H',$hi)],'ticks'=>4],true);
    }
    return $data+['chart'=>$chart,'available'=>count($heights),'total'=>count($xs),
        'table'=>cms_visualizer_table(['dataset'=>$data['dataset'],'title'=>$labels['title'],
            'missing_label'=>'—','row_header'=>'distance'])['html']];
}
function cms_visualizer_terrain_elevation_bands(): array {
    $bands=[];
    foreach(['-1000'=>'#405d87','0'=>'#4a83a1','100'=>'#6b9875','500'=>'#97aa70',
        '1500'=>'#b9a36d','3000'=>'#ae8b68','6000'=>'#b2a7a0','12000'=>'#e7e8e9'] as $v=>$color)
        $bands[]=['upper'=>(string)$v,'color'=>$color];
    return $bands;
}
function cms_visualizer_terrain_mesh(array $mesh,array $display,array $labels,CmsCoreApiContext $context,
    array $markers=[]): array {
    $vertices=$mesh['vertices'];$values=$mesh['values'];$count=count($vertices);
    foreach($markers as $m) {$vertices[]=$m['vector_m'];$values[]=$m['height_m'];}
    $camera=cms_core_api_call('block.geometry.mesh_camera',[
        'vertices'=>$vertices,'faces'=>$mesh['faces'],'values'=>$values,
        'light_direction'=>['1','1','2'],'ambient'=>'0.25']+$display,$context,1);
    // Fixed elevation bands (metres) give stable colours between views.
    // The local ENU surface is not a continuous terrain certificate.
    $bands=cms_visualizer_terrain_elevation_bands();$projected=[];
    foreach(array_keys($markers) as $i=>$id) $projected[$id]=$camera['vertices'][$count+$i];
    return cms_visualizer_camera_surface_scene(['title'=>$labels['title'],'description'=>$labels['description'],
        'width'=>720,'height'=>480,'projection'=>'WGS84-local-ENU-camera','vertices'=>array_slice($camera['vertices'],0,$count),
        'faces'=>$camera['faces'],'bands'=>$bands,'stroke'=>'none','illumination'=>$camera['illumination']],$projected);
}
// The installed envelope, operation execution, camera projection and
// source receipt belong to one coherent database snapshot. No grid from
// the browser, network request, model grant, or write to the dataset.
function cms_visualizer_terrain_owner_model(PDO $db,array $request,array $labels): array {
    return cms_transaction($db,static function(PDO $db)use($request,$labels):array {
        $review=cms_block_dataset_load($db,$request['operation'],$request['sha256']);
        $result=cms_block_dataset_execute($db,$review['record'],$request['input']);
        $model=['dataset'=>$review['receipt'],'reference'=>$result['reference'],
            'result_sha256'=>cms_calculation_digest($result),'state'=>$result['state'],
            'profile'=>null,'surface'=>null,'station_m'=>null,'section_count'=>null,'map'=>null];
        if($request['mode']==='mesh') {
            $model['surface']=cms_visualizer_terrain_mesh($result,$request['display'],$labels,CmsCoreApiContext::session($db));
            $model['missing_cells']=$result['missing_cells'];
        } else {
            $samples=$result['samples']??null;
            if($request['mode']==='cross') {
                $sections=$result['sections'];$index=$request['display']['section_index'];
                if(!isset($sections[$index])) throw new InvalidArgumentException('visualizer_terrain_section');
                $selected=$sections[$index];$model['section_count']=count($sections);
                $model['station_m']=$selected['station_m'];$model['state']=$selected['state'];
                $samples=$selected['samples'];
            }
            $model['profile']=cms_visualizer_terrain_profile($samples,$labels);
            if(($request['map']??null)!==null)
                $model['map']=cms_visualizer_terrain_map_inside($db,$request['map'],$review['record']['data']['terrain'],
                    $result['reference'],$samples,$model['profile'],time());
        }
        $scene=$model['profile']['chart']['scene']??$model['surface']['scene']??null;
        $model['browser']=$model['map']!==null?null:($scene===null?null:cms_visualizer_browser_model($scene,array_column($scene['layers'],'id')));
        return $model;
    });
}
