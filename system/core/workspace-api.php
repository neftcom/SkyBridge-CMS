<?php
// One typed API for the shared file service. A caller never supplies an actor,
// disk path, SQL, executable MIME or an arbitrary historical file version.
function cms_workspace_api_definitions(): array {
    return [
        'workspace.root'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'read','coalesce'=>true,'description'=>'List one authorized root tree across all owners.','required'=>['trash'],'fields'=>['trash'=>'boolean'],'result'=>['workspace_id'=>'string','revision'=>'positive','title'=>'string','can_create'=>'boolean','can_write_content'=>'boolean','items'=>'array','used'=>'integer','quota'=>'integer'],'handler'=>'cms_core_api_workspace_root'],
        'workspace.children'=>['service'=>'files','version'=>1,'access'=>'viewer','effect'=>'read','coalesce'=>true,'description'=>'List authorized children or recoverable deleted nodes.','required'=>['workspace_id','parent_id','trash'],'fields'=>['workspace_id'=>'string','parent_id'=>'string','trash'=>'boolean'],'result'=>['workspace_id'=>'string','title'=>'string','revision'=>'positive','can_create'=>'boolean','can_write_content'=>'boolean','items'=>'array'],'handler'=>'cms_core_api_workspace_children'],
        'workspace.node.read'=>['service'=>'files','version'=>1,'access'=>'viewer','effect'=>'read','coalesce'=>true,'description'=>'Read the current authorized file or folder metadata.','required'=>['workspace_id','node_id'],'fields'=>['workspace_id'=>'string','node_id'=>'string'],'result'=>['node'=>'array'],'handler'=>'cms_core_api_workspace_node_read'],
        'workspace.file.text'=>['service'=>'files','version'=>1,'access'=>'viewer','effect'=>'read','coalesce'=>true,'description'=>'Read current UTF-8 source as data, never historical or executable HTML.','required'=>['workspace_id','node_id'],'fields'=>['workspace_id'=>'string','node_id'=>'string'],'result'=>['text'=>'string','version'=>'positive','sha256'=>'string'],'handler'=>'cms_core_api_workspace_file_text'],
        'workspace.policy.read'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'read','coalesce'=>true,'description'=>'Read a first-level policy under its resource share permission.','required'=>['workspace_id','scope_id'],'fields'=>['workspace_id'=>'string','scope_id'=>'string'],'result'=>['scope_id'=>'string','revision'=>'positive','mask'=>'integer','policy'=>'array','targets'=>'array'],'handler'=>'cms_core_api_workspace_policy_read'],
        'workspace.folder.create'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Create a folder under the current resource policy.','required'=>['workspace_id','revision','parent_id','name'],'fields'=>['workspace_id'=>'string','revision'=>'positive','parent_id'=>'string','name'=>'string'],'result'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string','node_revision'=>'positive'],'handler'=>'cms_core_api_workspace_folder_create'],
        'workspace.file.create_text'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Create a private or explicitly shared UTF-8 file.','required'=>['workspace_id','revision','parent_id','name','text'],'fields'=>['workspace_id'=>'string','revision'=>'positive','parent_id'=>'string','name'=>'string','text'=>'string'],'result'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string','node_revision'=>'positive'],'handler'=>'cms_core_api_workspace_file_create_text'],
        'workspace.file.save_text'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Append a content version at the expected revisions.','required'=>['workspace_id','revision','node_id','node_revision','text'],'fields'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string','node_revision'=>'positive','text'=>'string'],'result'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string','node_revision'=>'positive'],'handler'=>'cms_core_api_workspace_file_save_text'],
        'workspace.copy.destinations'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'read','coalesce'=>true,'description'=>'List authorized copy destinations across owner namespaces.','required'=>['workspace_id','node_id'],'fields'=>['workspace_id'=>'string','node_id'=>'string'],'result'=>['items'=>'array'],'handler'=>'cms_core_api_workspace_copy_destinations'],
        'workspace.node.copy'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Copy the current live subtree to an authorized folder with independent identities and explicit audience confirmation.','required'=>['workspace_id','revision','node_id','node_revision','destination_workspace_id','destination_revision','parent_id','name','confirm'],'fields'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string','node_revision'=>'positive','destination_workspace_id'=>'string','destination_revision'=>'positive','parent_id'=>'string','name'=>'string','confirm'=>'boolean'],'result'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string','node_revision'=>'positive'],'handler'=>'cms_core_api_workspace_node_copy'],
        'workspace.node.move'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Rename or move a node; changing inherited scope requires explicit confirmation.','required'=>['workspace_id','revision','node_id','node_revision','parent_id','name','confirm'],'fields'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string','node_revision'=>'positive','parent_id'=>'string','name'=>'string','confirm'=>'boolean'],'result'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string','node_revision'=>'positive'],'handler'=>'cms_core_api_workspace_node_move'],
        'workspace.node.delete'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Soft-delete a node and hide its descendants.','required'=>['workspace_id','revision','node_id','node_revision'],'fields'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string','node_revision'=>'positive'],'result'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string','node_revision'=>'positive'],'handler'=>'cms_core_api_workspace_node_delete'],
        'workspace.node.restore'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Restore a node without changing its identity or history.','required'=>['workspace_id','revision','node_id','node_revision'],'fields'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string','node_revision'=>'positive'],'result'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string','node_revision'=>'positive'],'handler'=>'cms_core_api_workspace_node_restore'],
        'workspace.node.purge'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Permanently remove a confirmed trash subtree and its versions as owner.','required'=>['workspace_id','revision','node_id','node_revision','confirm'],'fields'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string','node_revision'=>'positive','confirm'=>'boolean'],'result'=>['workspace_id'=>'string','revision'=>'positive','node_id'=>'string'],'handler'=>'cms_core_api_workspace_node_purge'],
        'workspace.policy.write'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Replace first-level resource grants within the current delegation ceiling.','required'=>['workspace_id','revision','scope_id','public_mask','registered_mask','grants'],'fields'=>['workspace_id'=>'string','revision'=>'positive','scope_id'=>'string','public_mask'=>'integer','registered_mask'=>'integer','grants'=>['$list'=>['principal'=>'string','account_id'=>'integer','site_group_id'=>'string','project_group_id'=>'string','role_id'=>'string','mask'=>'positive']]],'result'=>['workspace_id'=>'string','revision'=>'positive','scope_id'=>'string'],'handler'=>'cms_core_api_workspace_policy_write'],
        'workspace.destinations'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'read','coalesce'=>true,'description'=>'List current permitted move destinations.','required'=>['workspace_id','node_id'],'fields'=>['workspace_id'=>'string','node_id'=>'string'],'result'=>['items'=>'array'],'handler'=>'cms_core_api_workspace_destinations'],
        'workspace.policy.audience'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Change default audiences without discarding explicit grants.','required'=>['workspace_id','revision','scope_id','public_mask','registered_mask'],'fields'=>['workspace_id'=>'string','revision'=>'positive','scope_id'=>'string','public_mask'=>'integer','registered_mask'=>'integer'],'result'=>['workspace_id'=>'string','revision'=>'positive','scope_id'=>'string'],'handler'=>'cms_core_api_workspace_policy_audience'],
        'workspace.policy.grant'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Add, change or remove a scoped explicit grant.','required'=>['workspace_id','revision','scope_id','grant','remove'],'fields'=>['workspace_id'=>'string','revision'=>'positive','scope_id'=>'string','grant'=>['principal'=>'string','account_id'=>'integer','site_group_id'=>'string','project_group_id'=>'string','role_id'=>'string','mask'=>'positive'],'remove'=>'boolean'],'result'=>['workspace_id'=>'string','revision'=>'positive','scope_id'=>'string'],'handler'=>'cms_core_api_workspace_policy_grant'],
        'workspace.policy.grant_login'=>['service'=>'files','version'=>1,'access'=>'account','effect'=>'write','transport'=>'browser_post','description'=>'Grant to a verified account by exact login.','required'=>['workspace_id','revision','scope_id','login','mask'],'fields'=>['workspace_id'=>'string','revision'=>'positive','scope_id'=>'string','login'=>'string','mask'=>'positive'],'result'=>['workspace_id'=>'string','revision'=>'positive','scope_id'=>'string'],'handler'=>'cms_core_api_workspace_policy_grant_login'],
    ];
}
function cms_workspace_api_guard(CmsCoreApiContext $context,?PDO $db,?int $actor,bool $write=false): void {
    cms_core_api_require_context($context,$db,$actor,$write,false);
    require_once __DIR__.'/workspaces.php';
}
function cms_core_api_workspace_root(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor);
    return cms_workspace_root($db,$actor,$input['trash']);
}
function cms_core_api_workspace_children(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor);
    return cms_workspace_children($db,$actor,$input['workspace_id'],$input['parent_id'],$input['trash']);
}
function cms_core_api_workspace_node_read(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor);
    return ['node'=>cms_workspace_metadata($db,$actor,$input['workspace_id'],$input['node_id'])];
}
function cms_core_api_workspace_file_text(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor);
    return cms_workspace_text($db,$actor,$input['workspace_id'],$input['node_id']);
}
function cms_core_api_workspace_policy_read(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor);
    return cms_workspace_policy_read($db,$actor,$input['workspace_id'],$input['scope_id']);
}

function cms_core_api_workspace_folder_create(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor,true);
    return cms_workspace_insert_node_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['parent_id'],$input['name'],'folder');
}
function cms_core_api_workspace_file_create_text(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor,true);$stream=cms_workspace_text_stream($input['text']);
    try {return cms_workspace_insert_node_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['parent_id'],$input['name'],'file',$stream,'text/plain');}
    finally {fclose($stream);}
}
function cms_core_api_workspace_file_save_text(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor,true);$stream=cms_workspace_text_stream($input['text']);
    try {return cms_workspace_save_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['node_id'],$input['node_revision'],$stream,'text/plain');}
    finally {fclose($stream);}
}
function cms_core_api_workspace_copy_destinations(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor);
    require_once __DIR__.'/workspace-copy.php';
    return ['items'=>cms_workspace_copy_destinations($db,$actor,$input['workspace_id'],$input['node_id'])];
}
function cms_core_api_workspace_node_copy(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor,true);
    require_once __DIR__.'/workspace-copy.php';
    return cms_workspace_copy_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['node_id'],$input['node_revision'],
        $input['destination_workspace_id'],$input['destination_revision'],$input['parent_id'],$input['name'],$input['confirm']);
}
function cms_core_api_workspace_node_move(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor,true);
    return cms_workspace_move_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['node_id'],$input['node_revision'],$input['parent_id'],$input['name'],$input['confirm']);
}
function cms_core_api_workspace_node_delete(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor,true);
    return cms_workspace_delete_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['node_id'],$input['node_revision'],false);
}
function cms_core_api_workspace_node_restore(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor,true);
    return cms_workspace_delete_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['node_id'],$input['node_revision'],true);
}
function cms_core_api_workspace_node_purge(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor,true);
    if (!$input['confirm']) throw new DomainException('Permanent deletion must be confirmed.');
    return cms_workspace_purge_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['node_id'],$input['node_revision']);
}
function cms_core_api_workspace_policy_write(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor,true);
    return cms_workspace_policy_write_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['scope_id'],
        array_intersect_key($input,array_flip(['public_mask','registered_mask','grants'])));
}

function cms_core_api_workspace_destinations(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor);
    return ['items'=>cms_workspace_destinations($db,$actor,$input['workspace_id'],$input['node_id'])];
}
function cms_core_api_workspace_policy_audience(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor,true);
    return cms_workspace_audience_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['scope_id'],$input['public_mask'],$input['registered_mask']);
}
function cms_core_api_workspace_policy_grant(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor,true);
    return cms_workspace_grant_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['scope_id'],$input['grant'],$input['remove']);
}
function cms_core_api_workspace_policy_grant_login(array $input,CmsCoreApiContext $context,?PDO $db,?int $actor): array {
    cms_workspace_api_guard($context,$db,$actor,true);
    return cms_workspace_grant_login_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['scope_id'],$input['login'],$input['mask']);
}
