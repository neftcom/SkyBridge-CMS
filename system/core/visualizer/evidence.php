<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/dataset.php';

// A selection of ALREADY authorized neutral display data. This never opens
// a source or grants access. The caller must re-read its live source before
// issuing evidence; the source digest prevents silently substituting data.
function cms_visualizer_select_data(array $in): array {
    cms_visualizer_keys($in,['dataset','dataset_sha256','columns','rows']);
    $source=cms_visualizer_dataset($in['dataset']);
    $hash=hash('sha256',cms_visualizer_dataset_bytes($source));
    if(!is_string($in['dataset_sha256'])||!hash_equals($hash,$in['dataset_sha256']))
        throw new InvalidArgumentException('visualizer_evidence_revision');
    $columns=[];$indexes=[];$seen=[];
    foreach(cms_visualizer_list($in['columns'],16) as $id) {
        cms_visualizer_id($id,$seen);
        $i=cms_visualizer_dataset_index($source,$id);
        $indexes[]=$i;$columns[]=$source['columns'][$i];
    }
    if(!$columns) throw new InvalidArgumentException('visualizer_evidence_columns');
    $rows=[];$seen=[];$previous=-1;
    // Preserve original source order and missing cells. No inferred values,
    // implicit inclusion of neighboring rows, or hidden column metadata.
    foreach(cms_visualizer_list($in['rows'],2048) as $i) {
        if(!is_int($i)||$i<0||$i<= $previous||!isset($source['rows'][$i]))
            throw new InvalidArgumentException('visualizer_evidence_rows');
        $previous=$i;$row=[];
        foreach($indexes as $j) $row[]=$source['rows'][$i][$j];
        $rows[]=$row;
    }
    $data=cms_visualizer_dataset(['format'=>1,'columns'=>$columns,'rows'=>$rows]);
    $bytes=cms_visualizer_dataset_bytes($data);
    if(strlen($bytes)>16384) throw new InvalidArgumentException('visualizer_evidence_budget');
    return ['dataset'=>$data,'dataset_sha256'=>hash('sha256',$bytes),
        'source_sha256'=>$hash,'source_rows'=>$in['rows']];
}
