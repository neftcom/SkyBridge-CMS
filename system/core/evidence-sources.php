<?php
// SPDX-License-Identifier: MIT
// The same read-only projections serve browser preview and the AI broker.
require_once __DIR__.'/module-evidence.php';
require_once __DIR__.'/scheduler-analysis.php';
require_once __DIR__.'/spatial-evidence.php';
const CMS_SELECTED_FILE_BYTES=12000;
function cms_selected_file_input(array $node): array {
    return ['workspace_id'=>$node['workspace_id'],'node_id'=>$node['node_id'],
        'node_revision'=>$node['revision'],'version'=>$node['head_version'],'sha256'=>$node['sha256']];
}
function cms_selected_file_candidate(array $node): bool {
    return $node['kind']==='file'&&!$node['deleted']&&$node['mime']==='text/plain'&&
        $node['head_version']>0&&$node['bytes']<=CMS_SELECTED_FILE_BYTES&&
        ($node['mask']&CMS_WS_READ)!==0;
}
function cms_selected_file_read(PDO $db,int $actor,array $input): array {
    require_once __DIR__.'/workspaces.php';
    cms_core_api_input_definition(cms_selected_evidence_core_sources()['workspace.file_text'],$input);
    if(!$db->inTransaction()||$actor<1||!preg_match('/^[a-f0-9]{64}$/D',$input['sha256']))
        throw new DomainException('Selected file unavailable.');
    $ctx=cms_workspace_context($db,$input['workspace_id'],$actor);
    if(!$ctx['owner']) throw new DomainException('Selected file unavailable.');
    $row=cms_workspace_path($db,$ctx,$input['node_id']);
    $node=cms_workspace_node_model($row,$row['mask'],$row['scope_id']);
    if(!cms_selected_file_candidate($node)||cms_calculation_canonical(cms_selected_file_input($node))!==cms_calculation_canonical($input))
        throw new DomainException('Selected file unavailable.');
    // Check metadata before opening the stream and verify its current
    // immutable version with the existing file record reader.
    $r=cms_workspace_text($db,$actor,$input['workspace_id'],$input['node_id']);
    if($r['version']!==$input['version']||!hash_equals($input['sha256'],$r['sha256'])||
        strlen($r['text'])!==$node['bytes']||hash('sha256',$r['text'])!==$r['sha256'])
        throw new DomainException('Selected file unavailable.');
    return ['text'=>$r['text'],'version'=>$r['version']];
}
function cms_selected_file_source(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_core_api_require_context($context,$db,$actor,false,true);
    return cms_selected_file_read($db,$actor,$input);
}
function cms_selected_type_read(PDO $db,int $actor,array $input): array {
    require_once __DIR__.'/content.php';
    cms_core_api_input_definition(cms_selected_evidence_core_sources()['structures.type_schema'],$input);
    if(!$db->inTransaction()||$actor<1) throw new DomainException('Selected type unavailable.');
    $key=cms_content_key($input['type_key']);
    if((cms_content_access_effective($db,$actor,$key)&48)!==48) throw new DomainException('Selected type unavailable.');
    $type=cms_content_type($db,$key);
    if(!$type||(int)$type['enabled']!==1||(int)$type['revision']!==$input['revision'])
        throw new DomainException('Selected type unavailable.');
    $fields=[];$bytes=0;
    foreach(cms_query($db,'SELECT field_key,title,field_type,required,searchable,author_input FROM core_content_fields
        WHERE type_key=? AND public=1 AND archived=0 ORDER BY position,field_key LIMIT 257',[$key]) as $f) {
        $row=['key'=>$f['field_key'],'title'=>cms_plain_text($f['title'],4096,true),'kind'=>$f['field_type'],
            'required'=>(int)$f['required'],'searchable'=>(int)$f['searchable'],'author_input'=>(int)$f['author_input']];
        $bytes+=strlen(cms_calculation_json($row));
        if(count($fields)>=256||$bytes>CMS_SELECTED_EVIDENCE_BYTES) throw new DomainException('Selected type exceeds evidence budget.');
        $fields[]=$row;
    }
    return ['title'=>cms_plain_text($type['title'],4096,true),'fields'=>$fields];
}
function cms_selected_type_source(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_core_api_require_context($context,$db,$actor,false,true);
    return cms_selected_type_read($db,$actor,$input);
}
