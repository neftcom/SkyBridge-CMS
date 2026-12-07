<?php
require_once __DIR__.'/workspace-http.php';

function cms_workspace_account_operations(): array {
    return ['workspace.folder.create','workspace.file.create_text','workspace.file.save_text',
        'workspace.node.move','workspace.node.copy','workspace.node.delete','workspace.node.restore','workspace.node.purge','workspace.policy.audience',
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
    if ($a!=='0') $a=cms_api_form_positive($a);else $a=0;
    if (isset($post['target_role'])) {
        if ($principal!=='project_role'||$project!==''||$role!==''||!is_string($post['target_role'])) throw new InvalidArgumentException('Ambiguous project role.');
        $parts=explode(':',$post['target_role']);
        if (count($parts)!==2) throw new InvalidArgumentException('Invalid project role.');
        [$project,$role]=$parts;
    }
    if ($project!=='') cms_api_form_id($project);
    $remove=$post['remove']??'0';
    if (!in_array($remove,['0','1'],true)) throw new InvalidArgumentException('Invalid grant action.');
    return ['grant'=>['principal'=>$principal,'account_id'=>$a,'site_group_id'=>$site,'project_group_id'=>$project,'role_id'=>$role,
        'mask'=>$remove==='1'?1:cms_workspace_account_mask($post['bits']??[])],'remove'=>$remove==='1'];
}
function cms_workspace_account_form(array $post): array {
    $contract=cms_api_form_contract($post,'workspace_action',cms_workspace_account_operations());
    $op=$contract['operation'];$fields=$contract['fields'];
    if ($op==='workspace.node.copy') {
        $target=$post['copy_target']??null;
        if (!is_string($target)||array_intersect_key($post,array_flip(['destination_workspace_id','destination_revision','parent_id'])))
            throw new InvalidArgumentException('Invalid copy destination.');
        $parts=explode(':',$target);
        if (count($parts)!==3) throw new InvalidArgumentException('Invalid copy destination.');
        [$post['destination_workspace_id'],$post['destination_revision'],$post['parent_id']]=$parts;
        unset($post['copy_target']);
        if ($post['destination_workspace_id']===''&&$post['parent_id']!=='') throw new InvalidArgumentException('Invalid copy root.');
    }
    $extra=['return_parent','return_trash'];
    if ($op==='workspace.policy.audience') $extra=array_merge($extra,['public_bits','registered_bits']);
    elseif ($op==='workspace.policy.grant') $extra=array_merge($extra,['bits','target_role']);
    elseif ($op==='workspace.policy.grant_login') $extra[]='bits';
    cms_api_form_fields($post,$fields,$extra,in_array($op,['workspace.node.delete','workspace.node.restore','workspace.node.purge'],true));
    $input=[];
    foreach($fields as $key=>$type) {
        $v=$post[$key]??null;
        if ($op==='workspace.policy.grant'&&in_array($key,['grant','remove'],true)) {
            if ($key==='grant') $input+=cms_workspace_account_grant($post);
            continue;
        }
        if ($op==='workspace.policy.audience'&&in_array($key,['public_mask','registered_mask'],true)) {
            [$name,$max]=match($key) {'public_mask'=>['public_bits',3],'registered_mask'=>['registered_bits',63]};
            if (array_key_exists($key,$post)) throw new InvalidArgumentException('Use permission selections.');
            $input[$key]=cms_workspace_account_mask($post[$name]??[],$max);continue;
        }
        if ($op==='workspace.policy.grant_login'&&$key==='mask') {
            if (array_key_exists('mask',$post)) throw new InvalidArgumentException('Use permission selections.');
            $input[$key]=cms_workspace_account_mask($post['bits']??[]);continue;
        }
        $v=cms_api_form_value($v,$type,true);
        if (in_array($key,['workspace_id','destination_workspace_id','group_id','node_id','scope_id','parent_id'],true)) $v=cms_api_form_id($v,$key==='parent_id'||($key==='destination_workspace_id'&&($post['parent_id']??null)==='')||($key==='workspace_id'&&in_array($op,['workspace.folder.create','workspace.file.create_text'],true)&&($post['parent_id']??null)===''));
        // Browser text forms have an LF editing contract; binary transport
        // preserves the exact original bytes, including CRLF and mixed EOL.
        if ($key==='text') $v=str_replace(["\r\n","\r"],"\n",$v);
        $input[$key]=$v;
    }
    $parent=cms_api_form_id($post['return_parent']??'',true);
    $trash=$post['return_trash']??'0';
    if (!in_array($trash,['0','1'],true)) throw new InvalidArgumentException('Invalid workspace view.');
    return ['operation'=>$op,'input'=>cms_core_api_input($op,$input),'return_parent'=>$parent,'return_trash'=>$trash==='1'];
}
function cms_workspace_account_submit(array $post,CmsCoreApiContext $context): array {
    $form=cms_workspace_account_form($post);
    $op=$form['operation'];$input=$form['input'];
    $result=cms_core_api_call($op,$input,$context,1);
    $params=['tab'=>'files','space'=>$result['workspace_id'],'parent'=>$form['return_parent'],'saved'=>1];
    if (in_array($op,['workspace.node.move','workspace.node.copy'],true)) $params['parent']=$input['parent_id'];
    elseif (str_starts_with($op,'workspace.policy.')) {$params['panel']='policy';$params['node']=$input['scope_id'];}
    if ($params['parent']===''&&!isset($params['panel'])) unset($params['space']);
    if ($form['return_trash']) $params['trash']='1';
    return $params;
}
function cms_workspace_account_read(array $query,CmsCoreApiContext $context): array {
    $db=$context->database();
    if ($db!==null&&!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_workspace_account_read($query,$context));
    $space=cms_api_form_id($query['space']??'',true);$parent=cms_api_form_id($query['parent']??'',true);
    $node=cms_api_form_id($query['node']??'',true);$panel=$query['panel']??'browse';$trash=$query['trash']??'0';
    if (!in_array($panel,['browse','edit','policy','move','copy','ai'],true)||!in_array($trash,['0','1'],true)||
        ($panel!=='browse'&&($space===''||$node===''||$trash==='1'))||($parent!==''&&$space==='')) throw new InvalidArgumentException('Invalid file view.');
    $requests=$parent===''?['workspace.root'=>[['trash'=>$trash==='1']]]:['workspace.children'=>[['workspace_id'=>$space,'parent_id'=>$parent,'trash'=>$trash==='1']]];
    if ($parent!=='') $requests['workspace.node.read'][]=['workspace_id'=>$space,'node_id'=>$parent];
    if ($panel!=='browse') {
        $requests['workspace.node.read'][]=['workspace_id'=>$space,'node_id'=>$node];
        if ($panel==='edit') $requests['workspace.file.text']=[['workspace_id'=>$space,'node_id'=>$node]];
        if ($panel==='move') $requests['workspace.destinations']=[['workspace_id'=>$space,'node_id'=>$node]];
        if ($panel==='copy') $requests['workspace.copy.destinations']=[['workspace_id'=>$space,'node_id'=>$node]];
        if ($panel==='policy') $requests['workspace.policy.read']=[['workspace_id'=>$space,'scope_id'=>$node]];
    }
    $plan=cms_core_api_read_plan($requests,$context);
    if ($plan['failed']) throw reset($plan['failed']);
    $results=$plan['results'];$listing=$results[$parent===''?'workspace.root':'workspace.children'][0];
    $model=['space'=>$space,'parent'=>$parent,'panel'=>$panel,'trash'=>$trash==='1','listing'=>$listing,'folder'=>null,
        'selected'=>null,'text'=>null,'policy'=>null,'destinations'=>[],'ai_evidence'=>null,'ai_owner_space'=>''];
    if ($parent!=='') $model['folder']=$results['workspace.node.read'][0]['node'];
    require_once __DIR__.'/evidence-sources.php';
    // Resolve ownership once for the current browser scope, never for each row.
    $actor=$db===null?null:cms_account_session_actor($db);
    if($actor!==null) {
        if($parent==='') $model['ai_owner_space']=$listing['workspace_id'];
        elseif(cms_workspace_context($db,$space,$actor)['owner']) $model['ai_owner_space']=$space;
    }
    if ($panel!=='browse') {
        $selected=$results['workspace.node.read'][$parent===''?0:1]['node'];
        if ($selected['parent_id']!==$parent) throw new DomainException('File moved.');
        $model['selected']=$selected;
        if ($panel==='edit') {
            cms_workspace_require($selected['mask'],CMS_WS_READ|CMS_WS_EDIT);
            $allowed=false;foreach($listing['items'] as $item) if ($item['workspace_id']===$space&&$item['node_id']===$node&&$item['can_write_content']) {$allowed=true;break;}
            if (!$allowed) throw new DomainException('File content write unavailable.');
            $model['text']=$results['workspace.file.text'][0]['text'];
        } elseif ($panel==='ai') {
            if($actor===null||$db===null) throw new DomainException('Selected file unavailable.');
            $input=cms_selected_file_input($selected);
            $result=cms_selected_file_read($db,$actor,$input);
            $model['ai_evidence']=['result'=>$result,'receipt'=>cms_selected_evidence_receipt('workspace.file_text',1,$input,$result)];
        } elseif ($panel==='move') $model['destinations']=$results['workspace.destinations'][0]['items'];
        elseif ($panel==='copy') $model['destinations']=$results['workspace.copy.destinations'][0]['items'];
        else $model['policy']=$results['workspace.policy.read'][0];
    }
    // A selected file/folder or the currently browsed folder is already
    // authorized by the shared workspace.node.read operation. Never use
    // the raw node parameter to create a module action context.
    $object=$model['selected']??$model['folder'];$surfaces=[];
    if ($db!==null&&$object!==null&&!$object['deleted']&&!$model['trash']) {
        require_once __DIR__.'/ui-surfaces.php';
        $surfaces=cms_ui_surface_optional($db,$context,['file'=>['public'=>false,'input'=>[
            'workspace_id'=>$object['workspace_id'],'node_id'=>$object['node_id'],'revision'=>(int)$object['revision']]]])['file']??[];
    }
    $model['ui_surfaces']=$surfaces;return $model;
}
function cms_workspace_account_href(array $params=[]): string {
    return cms_ui_path('/account.php?'.http_build_query(['tab'=>'files']+$params));
}
function cms_workspace_account_file_href(string $space,string $node,string $mode): string {
    return '/workspace-file.php?'.http_build_query(['workspace'=>$space,'node'=>$node,'mode'=>$mode]);
}
function cms_workspace_account_permission_labels(): array {
    return [CMS_WS_READ=>'project_files_read',CMS_WS_DOWNLOAD=>'project_files_download',CMS_WS_CREATE=>'project_files_create',
        CMS_WS_EDIT=>'project_files_edit',CMS_WS_MOVE=>'project_files_rename',CMS_WS_DELETE=>'project_files_delete',CMS_WS_SHARE=>'project_files_share'];
}
