<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/dataset.php';
require_once dirname(__DIR__).'/output-format.php';

function cms_visualizer_table(array $in): array {
    $data=cms_visualizer_dataset($in['dataset']);
    $title=cms_plain_text($in['title'],512);$empty=cms_plain_text($in['missing_label'],128);
    $header=$in['row_header']===null?null:cms_visualizer_dataset_index($data,$in['row_header']);
    $html='<table><caption>'.cms_xml_escape($title).'</caption><thead><tr>';
    foreach($data['columns'] as $c) $html.='<th scope="col">'.cms_xml_escape($c['label']).'</th>';
    $html.='</tr></thead><tbody>';
    foreach($data['rows'] as $row) {
        $html.='<tr>';
        foreach($row as $i=>$v) {
            $tag=$i===$header?'th':'td';
            $html.='<'.$tag.($tag==='th'?' scope="row"':'').($v===null?' data-missing="true"':'').'>';
            $html.=cms_xml_escape($v===null?$empty:$v).'</'.$tag.'>';
        }
        $html.='</tr>';
        if(strlen($html)>2097152) throw new InvalidArgumentException('visualizer_output_budget');
    }
    $html.='</tbody></table>';
    if(strlen($html)>2097152) throw new InvalidArgumentException('visualizer_output_budget');
    return ['renderer'=>'neutral-table-v1','format'=>'text/html','html'=>$html,'sha256'=>hash('sha256',$html),
        'dataset_sha256'=>hash('sha256',cms_visualizer_dataset_bytes($data))];
}
