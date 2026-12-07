<?php
// SPDX-License-Identifier: MIT
// Preview an explicit owner-selected snapshot. Only an independently
// authenticated public account may receive it in its own private workspace.
// The existing evidence broker rechecks account, immutable version and digest.
// No DEM dataset, operation capability or automatic provider call is granted.
require_once dirname(__DIR__).'/evidence-sources.php';
require_once dirname(__DIR__).'/workspaces.php';
require_once dirname(__DIR__).'/account-session.php';
require_once __DIR__.'/terrain-region-metric-view.php';

function cms_visualizer_region_profile_identity(array $model): string {
    $p=$model['profile']??throw new InvalidArgumentException('visualizer_region_profile');
    $datasets=[];
    foreach($model['datasets'] as $d) $datasets[]=['index'=>$d['index'],'sha256'=>$d['dataset']['sha256']];
    return cms_calculation_digest(['operation'=>$p['operation'],'result_sha256'=>$p['result_sha256'],
        'section_index'=>$p['section_index'],'datasets'=>$datasets]);
}
function cms_visualizer_region_evidence_packet(array $model,string $expected,string $rows): array {
    $p=$model['profile']??throw new InvalidArgumentException('visualizer_region_profile');
    $identity=cms_visualizer_region_profile_identity($model);
    if(!preg_match('/^[a-f0-9]{64}$/D',$expected)||!hash_equals($identity,$expected))
        throw new DomainException('Regional profile selection changed.');
    $selected=cms_visualizer_region_evidence_rows($rows,$p['samples'],'sample_index');
    [$reference,$sources]=cms_visualizer_region_evidence_sources($model,$p['references']);
    $packet=['format'=>1,'kind'=>'selected-regional-terrain-profile','operation'=>$p['operation'],
        'operation_version'=>1,'profile_result_sha256'=>$p['result_sha256'],'selection_source_sha256'=>$identity,
        'section_index'=>$p['section_index'],'station_m'=>$p['station_m'],'profile_state'=>$p['state'],
        'coverage'=>'sampled-points-only; unsampled intervals and missing heights are not certified',
        'units'=>['distance'=>'m','height'=>'m','latitude'=>'degrees','longitude'=>'degrees'],
        'reference'=>$reference,'sources'=>$sources,'full_profile_sample_metrics'=>$p['metrics'],
        'selected_samples'=>array_values($selected)];
    if(strlen(cms_calculation_json($packet))>CMS_SELECTED_FILE_BYTES)
        throw new LengthException('Selected terrain evidence exceeds the private text evidence budget.');
    return $packet;
}
// Same bounded source ordinals and provenance for every regional selection.
function cms_visualizer_region_evidence_rows(string $rows,array $values,string $indexKey): array {
    if(strlen($rows)>160||trim($rows)==='') throw new InvalidArgumentException('visualizer_region_evidence_rows');
    $selected=[];
    foreach(explode(',',$rows) as $raw) {
        if(!preg_match('/^\s*([1-9][0-9]{0,2})\s*$/D',$raw,$m))
            throw new InvalidArgumentException('visualizer_region_evidence_rows');
        $i=(int)$m[1]-1;
        if(!isset($values[$i])||isset($selected[$i])||count($selected)>=32)
            throw new InvalidArgumentException('visualizer_region_evidence_rows');
        $selected[$i]=[$indexKey=>$i]+$values[$i];
    }
    ksort($selected,SORT_NUMERIC);return array_values($selected);
}
function cms_visualizer_region_evidence_sources(array $model,array $references): array {
    $datasets=[];
    foreach($model['datasets'] as $d) $datasets[$d['index']]=$d['dataset']['sha256'];
    $sources=[];$reference=null;
    foreach($references as $row) {
        $r=$row['reference'];$id=$row['index'];
        if(!isset($datasets[$id])) throw new LogicException('Missing installed window receipt.');
        $reference??=array_intersect_key($r,array_fill_keys(['model_id','source_kind','horizontal_frame',
            'vertical_reference','vertical_datum'],true));
        $sources[]=['window_index'=>$id,'dataset_sha256'=>$datasets[$id],'source_sha256'=>$r['source_sha256'],
            'revision'=>$r['revision'],'vertical_accuracy_m'=>$r['vertical_accuracy_m']];
    }
    return [$reference,$sources];
}
function cms_visualizer_region_surface_identity(array $model): string {
    $a=$model['analysis']??null;
    if(!is_array($a)||!is_array($a['result']??null)) throw new DomainException('Native surface analysis unavailable.');
    $datasets=[];foreach($model['datasets'] as $d) $datasets[]=['index'=>$d['index'],'sha256'=>$d['dataset']['sha256']];
    $operation=cms_visualizer_region_metric_operation($a['metric']??'slope');
    $identity=['operation'=>$operation,'result_sha256'=>$a['result_sha256'],'datasets'=>$datasets];
    if(cms_visualizer_region_metric_solar($a['metric']??'slope')) $identity['solar_request']=$a['solar_request'];
    return cms_calculation_digest($identity);
}
function cms_visualizer_region_surface_packet(array $model,string $expected,string $rows): array {
    $identity=cms_visualizer_region_surface_identity($model);
    if(!preg_match('/^[a-f0-9]{64}$/D',$expected)||!hash_equals($identity,$expected))
        throw new DomainException('Regional surface selection changed.');
    $a=$model['analysis'];$r=$a['result'];
    if(cms_visualizer_region_metric_solar($a['metric']??'slope'))
        return cms_visualizer_region_solar_packet($model,$identity,$rows);
    $selected=cms_visualizer_region_evidence_rows($rows,$r['cells'],'cell_index');
    [$reference,$sources]=cms_visualizer_region_evidence_sources($model,$r['references']);
    $summary=array_intersect_key($r,array_fill_keys(['total_cells','available_cells','flat_cells','minimum_slope_degrees',
        'maximum_slope_degrees','state'],true));
    $packet=['format'=>1,'kind'=>'selected-regional-terrain-surface','operation'=>'block.position.terrain_region_surface_metrics',
        'operation_version'=>1,'surface_result_sha256'=>$a['result_sha256'],'selection_source_sha256'=>$identity,
        'algorithm'=>$r['algorithm'],'coverage'=>$r['coverage'],'aspect_reference'=>$r['aspect_reference'],
        'viewport'=>$r['viewport'],'units'=>['height'=>'m','latitude'=>'degrees','longitude'=>'degrees',
            'slope'=>'degrees','aspect'=>'degrees','gradient'=>'m/m'],
        'reference'=>$reference,'sources'=>$sources,'viewport_metrics'=>$summary,'selected_cells'=>$selected];
    if(strlen(cms_calculation_json($packet))>CMS_SELECTED_FILE_BYTES)
        throw new LengthException('Selected terrain evidence exceeds the private text evidence budget.');
    return $packet;
}

// Preserve the exact Astronomy result identity, observation instant, source
// provenance, and explicit sampling configuration. The selected rows are
// numerical evidence, not an irradiance estimate or a continuous ray trace.
function cms_visualizer_region_solar_packet(array $model,string $identity,string $rows): array {
    $a=$model['analysis'];$r=$a['result'];
    $selected=cms_visualizer_region_evidence_rows($rows,$r['cells'],'cell_index');
    [$reference,$sources]=cms_visualizer_region_evidence_sources($model,$r['references']);
    $summary=array_intersect_key($r,array_fill_keys(['total_cells','available_cells','state','sampled_clear_cells',
        'sampled_obstructed_cells','back_facing_cells','unknown_cells','requested_radial_samples',
        'total_cell_bins','known_cell_bins'],true));
    $packet=['format'=>1,'kind'=>'selected-regional-terrain-surface',
        'operation'=>cms_visualizer_region_metric_operation($a['metric']),'operation_version'=>1,
        'surface_result_sha256'=>$a['result_sha256'],'selection_source_sha256'=>$identity,
        'algorithm'=>$r['algorithm'],'coverage'=>$r['coverage'],'shadow_model'=>$r['shadow_model'],
        'engine'=>$r['engine'],'solar_request'=>$a['solar_request'],
        'viewport'=>$r['viewport'],'units'=>['height'=>'m','latitude'=>'degrees','longitude'=>'degrees',
            'slope'=>'degrees','aspect'=>'degrees','solar_angles'=>'degrees','direct_factor'=>'dimensionless','distance'=>'m'],
        'reference'=>$reference,'sources'=>$sources,'viewport_metrics'=>$summary,'selected_cells'=>$selected];
    if($a['metric']==='solar-duration') {
        $packet+=array_intersect_key($r,array_fill_keys(['start_utc','end_utc_exclusive','step_seconds','duration_seconds','time_bins'],true));
        $packet['units']['time']='seconds; midpoint bin estimates, not continuous exposure';
        $packet=cms_visualizer_region_solar_compact_series($packet);
    } else $packet['utc']=$r['utc'];
    if(in_array($a['metric'],['solar-shadow','solar-duration'],true)) $packet+=['observer_offset_m'=>$r['observer_offset_m'],
        'maximum_distance_m'=>$r['maximum_distance_m']];
    if(strlen(cms_calculation_json($packet))>CMS_SELECTED_FILE_BYTES)
        throw new LengthException('Selected terrain evidence exceeds the private text evidence budget.');
    return $packet;
}

// Lossless positional rows in private temporal evidence. Field names occur
// once, in explicit order; the immutable result digest remains unchanged.
// This does not compress, truncate or raise the common evidence byte budget.
function cms_visualizer_region_solar_compact_series(array $packet): array {
    $binFields=['start_utc','end_utc_exclusive','sample_utc'];
    $sampleFields=['solar_altitude_degrees','solar_azimuth_degrees','shadow_state','sampled_direct_factor',
        'sampled_clearance_degrees','maximum_sampled_altitude_degrees','peak_distance_m','peak_window_indices',
        'available_radial_samples'];
    $row=static function(array $v,array $fields):array {
        if(count($v)!==count($fields)||array_diff($fields,array_keys($v)))
            throw new LogicException('Solar evidence row differs from declared fields.');
        return array_map(static fn(string $k)=>$v[$k],$fields);
    };
    $packet['series_encoding']='ordered-field-rows-v1';
    $packet['time_bin_fields']=$binFields;$packet['sample_fields']=$sampleFields;
    $packet['time_bins']=array_map(static fn(array $v):array=>$row($v,$binFields),$packet['time_bins']);
    foreach($packet['selected_cells'] as &$cell) {
        if(count($cell['samples'])!==count($packet['time_bins']))
            throw new LogicException('Solar evidence sample count differs.');
        $cell['samples']=array_map(static fn(array $v):array=>$row($v,$sampleFields),$cell['samples']);
    }
    unset($cell);
    return $packet;
}

// The site owner is deliberately excluded from the public-account actor
// policy. Never bridge the admin session into that policy or write on
// behalf of a nominated account. The separate public cookie must be live.
function cms_visualizer_region_evidence_destination(PDO $db): ?array {
    if(!$db->inTransaction()) return cms_transaction($db,'cms_visualizer_region_evidence_destination');
    $actor=cms_account_session_actor($db);
    if($actor===null||in_array(false,cms_access_allowed_many($db,$actor,['files.private','files.upload']),true))
        return null;
    $login=cms_query($db,'SELECT login FROM core_accounts WHERE id=?',[$actor])->fetchColumn();
    return is_string($login)?['actor'=>$actor,'login'=>$login]:null;
}
function cms_visualizer_region_evidence_save_inside(PDO $db,int $actor,array $packet): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if(!$db->inTransaction()||$actor<1) throw new DomainException('Public account snapshot required.');
    $destination=cms_visualizer_region_evidence_destination($db);
    if($destination===null||$destination['actor']!==$actor)
        throw new DomainException('Signed-in private workspace account required.');
    $text=cms_calculation_json($packet);
    if(strlen($text)>CMS_SELECTED_FILE_BYTES) throw new LengthException('Selected terrain evidence exceeds budget.');
    $root=cms_query($db,"SELECT workspace_id,revision FROM core_workspaces WHERE owner_account_id=? AND state='active'",[$actor])->fetch();
    $prefix=($packet['kind']??null)==='selected-regional-terrain-surface'?'terrain-surface-':'terrain-profile-';
    $name=$prefix.substr(hash('sha256',$text),0,16).'-'.bin2hex(random_bytes(4)).'.txt';
    $stream=cms_workspace_text_stream($text);
    try {
        $file=cms_workspace_insert_node_inside($db,$actor,$root['workspace_id']??'',(int)($root['revision']??1),
            '',$name,'file',$stream,'text/plain');
    } finally {fclose($stream);}
    // The existing creation path gives the new root item a private policy.
    $meta=cms_workspace_metadata($db,$actor,$file['workspace_id'],$file['node_id']);
    $input=cms_selected_file_input($meta);$result=cms_selected_file_read($db,$actor,$input);
    if(!hash_equals(hash('sha256',$text),$input['sha256'])||$result['text']!==$text)
        throw new LogicException('Regional evidence workspace readback mismatch.');
    return ['name'=>$name,'text'=>$text,'receipt'=>cms_selected_evidence_receipt('workspace.file_text',1,$input,$result)];
}
function cms_visualizer_region_owner_evidence(PDO $db,array $model,string $expected,string $rows,
    string $action,?string $packetExpected=null,?string $actorExpected=null,string $kind='profile'): array {
    if(!cms_module_owner_session($db)) throw new DomainException('Owner administration session required.');
    if(!in_array($action,['preview','save'],true)) throw new InvalidArgumentException('visualizer_region_evidence_action');
    $packet=match($kind) {
        'profile'=>cms_visualizer_region_evidence_packet($model,$expected,$rows),
        'surface'=>cms_visualizer_region_surface_packet($model,$expected,$rows),
        default=>throw new InvalidArgumentException('visualizer_region_evidence_kind')
    };
    $text=cms_calculation_json($packet);$digest=hash('sha256',$text);
    if($action==='preview') return ['name'=>null,'text'=>$text,'receipt'=>null,'packet_sha256'=>$digest];
    // Preview and separate save submit are distinct. Bind both exact bytes
    // and the displayed destination to the second explicit action.
    if($packetExpected===null||!hash_equals($digest,$packetExpected)||
        $actorExpected===null||!preg_match('/^[1-9][0-9]{0,17}$/D',$actorExpected))
        throw new DomainException('Selected preview or destination changed.');
    return cms_transaction($db,static function(PDO $db)use($packet,$actorExpected,$digest):array {
        if(!cms_module_owner_session($db)) throw new DomainException('Owner administration session required.');
        $destination=cms_visualizer_region_evidence_destination($db);
        if($destination===null||(string)$destination['actor']!==$actorExpected)
            throw new DomainException('Selected destination changed.');
        return cms_visualizer_region_evidence_save_inside($db,$destination['actor'],$packet)+['packet_sha256'=>$digest];
    });
}
