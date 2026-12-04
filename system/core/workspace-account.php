<?php
require_once __DIR__.'/workspace-http.php';

function cms_workspace_account_operations(): array {
    return ['workspace.create','workspace.folder.create','workspace.file.create_text','workspace.file.save_text',
        'workspace.node.move','workspace.node.delete','workspace.node.restore','workspace.policy.audience',
        'workspace.policy.grant','workspace.policy.grant_login'];
}
function cms_workspace_account_mask($values,int $allowed=CMS_WS_ALL): int {
    if (!is_array($values)||!array_is_list($values)) throw new InvalidArgumentException('Invalid permission selection.');
    $mask=0;
    foreach($values as $v) {
        if (!in_array($v,['1','2','4','8','16','32','64'],true)||(((int)$v&$allowed)!==(int)$v))
            throw new InvalidArgumentException('Invalid permission bit.');
        $mask|=(int)$v;
    }
    return $mask;
}
function cms_workspace_account_grant(array $post): array {
    $grant=$post['grant']??null;
    if (!is_array($grant)||array_diff_key($grant,array_flip(['principal','account_id','site_group_id','project_group_id','role_id'])))
        throw new InvalidArgumentException('Invalid grant fields.');
    foreach($grant as $value) if (!is_string($value)) throw new InvalidArgumentException('Invalid grant target.');
    $principal=$grant['principal']??'';
    $a=$grant['account_id']??'0';$site=$grant['site_group_id']??'';$project=$grant['project_group_id']??'';$role=$grant['role_id']??'';
    if ($a!=='0') $a=cms_workspace_http_revision($a);else $a=0;
    if (isset($post['target_role'])) {
        if ($principal!=='project_role'||$project!==''||$role!==''||!is_string($post['target_role'])) throw new InvalidArgumentException('Ambiguous project role.');
        $parts=explode(':',$post['target_role']);
        if (count($parts)!==2) throw new InvalidArgumentException('Invalid project role.');
        [$project,$role]=$parts;
    }
    if ($project!=='') cms_workspace_http_id($project);
    $remove=$post['remove']??'0';
    if (!in_array($remove,['0','1'],true)) throw new InvalidArgumentException('Invalid grant action.');
    return ['grant'=>['principal'=>$principal,'account_id'=>$a,'site_group_id'=>$site,'project_group_id'=>$project,'role_id'=>$role,
        'mask'=>$remove==='1'?1:cms_workspace_account_mask($post['bits']??[])],'remove'=>$remove==='1'];
}
function cms_workspace_account_form(array $post): array {
    $op=$post['operation']??null;
    if (($post['act']??null)!=='workspace_action'||($post['complete']??null)!=='1'||!is_string($op)||!in_array($op,cms_workspace_account_operations(),true))
        throw new InvalidArgumentException('Invalid or incomplete workspace form.');
    $common=array_flip(['act','operation','csrf','complete','return_parent','return_trash']);
    $def=cms_workspace_api_definitions()[$op];$fields=$def['fields'];$allowed=$common+$fields;
    if ($op==='workspace.policy.audience') $allowed+=array_flip(['public_bits','registered_bits','member_bits']);
    elseif ($op==='workspace.policy.grant') $allowed+=array_flip(['bits','target_role']);
    elseif ($op==='workspace.policy.grant_login') $allowed['bits']=true;
    elseif (in_array($op,['workspace.node.delete','workspace.node.restore'],true)) {
        $allowed['confirm']=true;
        if (($post['confirm']??null)!=='1') throw new InvalidArgumentException('Confirmation required.');
    }
    if (array_diff_key($post,$allowed)) throw new InvalidArgumentException('Unexpected workspace form field.');
    $input=[];
    foreach($fields as $key=>$type) {
        $v=$post[$key]??null;
        if ($op==='workspace.policy.grant'&&in_array($key,['grant','remove'],true)) {
            if ($key==='grant') $input+=cms_workspace_account_grant($post);
            continue;
        }
        if ($op==='workspace.policy.audience'&&in_array($key,['public_mask','registered_mask','member_mask'],true)) {
            [$name,$max]=match($key) {'public_mask'=>['public_bits',3],'registered_mask'=>['registered_bits',63],default=>['member_bits',127]};
            if (array_key_exists($key,$post)) throw new InvalidArgumentException('Use permission selections.');
            $input[$key]=cms_workspace_account_mask($post[$name]??[],$max);continue;
        }
        if ($op==='workspace.policy.grant_login'&&$key==='mask') {
            if (array_key_exists('mask',$post)) throw new InvalidArgumentException('Use permission selections.');
            $input[$key]=cms_workspace_account_mask($post['bits']??[]);continue;
        }
        if ($type==='positive') $v=cms_workspace_http_revision($v);
        elseif ($type==='boolean') {
            $v??='0';if (!in_array($v,['0','1'],true)) throw new InvalidArgumentException('Invalid confirmation.');
            $v=$v==='1';
        } elseif (!is_string($v)) throw new InvalidArgumentException('Missing workspace field.');
        if (in_array($key,['workspace_id','group_id','node_id','scope_id','parent_id'],true)) $v=cms_workspace_http_id($v,$key==='parent_id');
        // Browser text forms have an LF editing contract; binary transport
        // preserves the exact original bytes, including CRLF and mixed EOL.
        if ($key==='text') $v=str_replace(["\r\n","\r"],"\n",$v);
        $input[$key]=$v;
    }
    $parent=cms_workspace_http_id($post['return_parent']??'',true);
    $trash=$post['return_trash']??'0';
    if (!in_array($trash,['0','1'],true)) throw new InvalidArgumentException('Invalid workspace view.');
    return ['operation'=>$op,'input'=>cms_core_api_input($op,$input),'return_parent'=>$parent,'return_trash'=>$trash==='1'];
}
function cms_workspace_account_submit(array $post,CmsCoreApiContext $context): array {
    $form=cms_workspace_account_form($post);
    $op=$form['operation'];$input=$form['input'];
    $result=cms_core_api_call($op,$input,$context,1);
    $params=['tab'=>'files','space'=>$result['workspace_id'],'parent'=>$form['return_parent'],'saved'=>1];
    if ($op==='workspace.create') $params['parent']='';
    elseif ($op==='workspace.node.move') $params['parent']=$input['parent_id'];
    elseif (str_starts_with($op,'workspace.policy.')) {$params['panel']='policy';$params['node']=$input['scope_id'];}
    if ($form['return_trash']) $params['trash']='1';
    return $params;
}
function cms_workspace_account_read(array $query,CmsCoreApiContext $context): array {
    $space=isset($query['space'])?cms_workspace_http_id($query['space'],true):'';
    $parent=cms_workspace_http_id($query['parent']??'',true);
    $node=cms_workspace_http_id($query['node']??'',true);
    $panel=$query['panel']??'browse';$trash=$query['trash']??'0';
    if (!in_array($panel,['browse','edit','policy','move'],true)||!in_array($trash,['0','1'],true)||
        ($panel!=='browse'&&($space===''||$node===''||$trash==='1'))||
        ($space===''&&($parent!==''||$node!==''||$trash==='1')))
        throw new InvalidArgumentException('Invalid workspace view.');
    $requests=['workspace.catalog'=>[[]]];
    if ($space!=='') {
        $requests['workspace.children']=[['workspace_id'=>$space,'parent_id'=>$parent,'trash'=>$trash==='1']];
        if ($parent!=='') $requests['workspace.node.read'][]=['workspace_id'=>$space,'node_id'=>$parent];
        if ($panel!=='browse') {
            $requests['workspace.node.read'][]=['workspace_id'=>$space,'node_id'=>$node];
            if ($panel==='edit') $requests['workspace.file.text']=[['workspace_id'=>$space,'node_id'=>$node]];
            if ($panel==='move') $requests['workspace.destinations']=[['workspace_id'=>$space,'node_id'=>$node]];
            if ($panel==='policy') $requests['workspace.policy.read']=[['workspace_id'=>$space,'scope_id'=>$node]];
        }
    }
    $plan=cms_core_api_read_plan($requests,$context);
    if ($plan['failed']) throw reset($plan['failed']);
    $results=$plan['results'];$catalog=$results['workspace.catalog'][0];
    $model=$catalog+['space'=>$space,'parent'=>$parent,'panel'=>$panel,'trash'=>$trash==='1','listing'=>null,'folder'=>null,
        'selected'=>null,'text'=>null,'policy'=>null,'destinations'=>[]];
    if ($space==='') return $model;
    $model['listing']=$results['workspace.children'][0];
    if ($parent!=='') $model['folder']=$results['workspace.node.read'][0]['node'];
    if ($panel!=='browse') {
        $selected=$results['workspace.node.read'][$parent===''?0:1]['node'];
        if ($selected['parent_id']!==$parent) throw new DomainException('Workspace item moved.');
        $model['selected']=$selected;
        if ($panel==='edit') {
            cms_workspace_require($selected['mask'],CMS_WS_READ|CMS_WS_EDIT);
            if (!$model['listing']['can_write_content']) throw new DomainException('Workspace content write unavailable.');
            $model['text']=$results['workspace.file.text'][0]['text'];
        } elseif ($panel==='move') $model['destinations']=$results['workspace.destinations'][0]['items'];
        else $model['policy']=$results['workspace.policy.read'][0];
    }
    return $model;
}
function cms_workspace_account_href(array $params=[]): string {
    return cms_local_path('/account.php?'.http_build_query(['tab'=>'files']+$params));
}
function cms_workspace_account_file_href(string $space,string $node,string $mode): string {
    return '/workspace-file.php?'.http_build_query(['workspace'=>$space,'node'=>$node,'mode'=>$mode]);
}
function cms_workspace_account_permission_labels(): array {
    return [CMS_WS_READ=>'project_files_read',CMS_WS_DOWNLOAD=>'project_files_download',CMS_WS_CREATE=>'project_files_create',
        CMS_WS_EDIT=>'project_files_edit',CMS_WS_MOVE=>'project_files_rename',CMS_WS_DELETE=>'project_files_delete',CMS_WS_SHARE=>'project_files_share'];
}
