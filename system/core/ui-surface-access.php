<?php
require_once __DIR__.'/ui-surface-contract.php';
// Guard contextual exports even when invoked directly via the core API.
// A visible tab or the presence of a typed ID is not a resource permission.
function cms_ui_surface_export_contexts(array $package,string $operation): array {
    $out=[];
    foreach($package['ui_surfaces']??[] as $s)
        if ($s['operation']===$operation) $out[$s['context']]=true;
    foreach($package['profile_sections']??[] as $s)
        if ($s['operation']===$operation) $out['profile']=true;
    return array_keys($out);
}
function cms_ui_surface_page_allowed(PDO $db,string $uid,?int $actor): bool {
    if (!preg_match('/^[a-f0-9]{32}$/D',$uid)) return false;
    require_once __DIR__.'/site-section-routes.php';
    $access=cms_query($db,'SELECT access FROM core_pages WHERE uid=? AND published=1',[$uid])->fetchColumn();
    return ((int)$access===1||((int)$access===2&&$actor!==null&&cms_access_allowed($db,$actor,'page.restricted')))&&
        cms_site_section_page_allowed($db,$uid)&&cms_content_page_scope_allowed($db,$uid,$actor,cms_site_section_host_key());
}
function cms_ui_surface_material_allowed(PDO $db,array $input,?int $actor): bool {
    $uid=$input['page_uid'];$block=$input['block_id'];$entry=$input['entry_id'];$revision=$input['revision'];
    if ($block<0||!preg_match('/^c-[a-f0-9]{32}$/D',$entry)||!cms_ui_surface_page_allowed($db,$uid,$actor)) return false;
    require_once __DIR__.'/content-pages.php';
    require_once __DIR__.'/content-query.php';
    if ($block===0) {
        $row=cms_content_page_entry($db,$uid,cms_content_locale(),$actor);
        return $row!==null&&$row['entry_id']===$entry&&(int)$row['revision']===$revision;
    }
    if ($actor===null) {
        $row=cms_content_public_placements($db,[$block],true)[$block]??null;
        $selection=$row===null?null:cms_content_placed_selection($row);
    } else {
        require_once __DIR__.'/content-api-read.php';
        $row=null;foreach(cms_content_api_placement_rows($db,$actor,$block) as $r) {$row=$r;break;}
        $selection=$row['selection']??null;
    }
    if ($row===null||$row['page_uid']!==$uid||$selection===null) return false;
    [$from,$args]=cms_content_union_from($db,[$selection],true,$entry,null,$actor);
    $actual=cms_query($db,'SELECT e.revision'.$from,$args)->fetchColumn();
    return $actual!==false&&(int)$actual===$revision;
}
function cms_ui_surface_export_guard(PDO $db,array $package,string $operation,array $inputs,?int $actor): void {
    $contexts=cms_ui_surface_export_contexts($package,$operation);
    if (!$contexts) return;
    if (!$db->inTransaction()) throw new LogicException('UI context snapshot required.');
    $groups=null;$checks=[];
    foreach($contexts as $context) foreach($inputs as $input) {
        if (!cms_core_api_type($input,cms_ui_surface_contexts()[$context]['fields'])) throw new DomainException('UI context unavailable.');
        $key=$context.':'.hash('sha256',serialize($input));
        if (isset($checks[$key])) continue;
        $ok=false;
        switch($context) {
            case 'site':$ok=true;break;
            case 'profile':$ok=$actor!==null;break;
            case 'page':$ok=cms_ui_surface_page_allowed($db,$input['page_uid'],$actor);break;
            case 'material':$ok=cms_ui_surface_material_allowed($db,$input,$actor);break;
            case 'project':
                if ($actor===null) break;
                require_once __DIR__.'/project-groups.php';
                $groups??=array_column(cms_project_my_groups($db,$actor),null,'group_id');
                $g=$groups[$input['group_id']]??null;
                $ok=$g!==null&&($g['membership']==='active'||!empty($g['is_owner']))&&(int)$g['revision']===$input['revision'];
                break;
            case 'file':
                if ($actor===null) break;
                require_once __DIR__.'/workspaces.php';
                $node=cms_workspace_metadata($db,$actor,$input['workspace_id'],$input['node_id']);
                $ok=!$node['deleted']&&(int)$node['revision']===$input['revision'];
                break;
        }
        if (!$ok) throw new DomainException('UI context unavailable.');
        $checks[$key]=true;
    }
}
