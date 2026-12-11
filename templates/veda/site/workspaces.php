<?php
// SPDX-License-Identifier: MIT
// Veda presentation only. The common page router, module placement and
// visualizer own authorization, data, calculations and browser rendering.
if (!defined('DR')) {http_response_code(404);exit;}
function veda_workspace_mode($raw): ?string {
    // Old bookmarks share the same authorized observation page.
    return is_string($raw)&&in_array($raw,['visualizer','astronomy','astrology'],true)?'astrology':null;
}
function veda_workspace_url(string $mode): string {
    if(veda_workspace_mode($mode)===null) throw new InvalidArgumentException('Unknown Veda workspace.');
    return cms_primary_origin().cms_ui_path('/?veda_tool=astrology');
}
function veda_workspace_text(string $key): string {
    return cms_h(cms_tt('veda','veda_workspace_'.$key));
}
function veda_workspace_nav(): void {
    // Primary site tools are normal site links. Never expose an admin
    // controller as a guest-facing calculation or dataset endpoint.
    if(!Module::enabled('veda'))return;
    echo '<a class="veda-home-astrology" data-veda-home-astrology href="'.cms_h(veda_workspace_url('astrology')).'">'.
        '<strong>'.veda_workspace_text('astrology').'</strong><span>'.veda_workspace_text('sky_help').'</span><span aria-hidden="true">→</span></a>';
}
function veda_workspace_primary_home(object $page,object $config): bool {
    return !empty($GLOBALS['cms_host']['primary'])&&isset($page->id)&&$page->id===$config->indexPage&&
        parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)==='/';
}
function veda_workspace_placement(PDO $db): ?array {
    if(!Module::enabled('astro-calculations')) return null;
    // Do not link or bind an unrelated page at a conflicting address.
    $rows=cms_query($db,"SELECT b.* FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        WHERE p.slug=? AND p.published=1 AND b.module_id=? AND b.enabled=1
        AND NOT EXISTS(SELECT 1 FROM core_site_sections s WHERE s.page_uid=p.uid)
        ORDER BY b.id LIMIT 2",['astrology','astro-calculations'])->fetchAll();
    if(count($rows)!==1) return null;
    $row=$rows[0];$row['config']=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
    $row['requested_action']='astro_create';
    return $row;
}
// Reference observation is a distinct capability, not a personal
// chart placement, experimental flag, private source or admin session.
function veda_workspace_sky_actor(PDO $db,object $user): ?array {
    if(!defined('HTTPS')||!HTTPS||empty($GLOBALS['cms_host']['primary'])||!Module::enabled('veda')) return null;
    require_once DR.'/system/core/module-api.php';
    require_once DR.'/system/core/account-session.php';
    $permissions=['view'=>'module.veda.view_3d','calculate'=>'module.veda.calculate_sky','astrology'=>'module.veda.calculate_astrology'];
    if(cms_module_owner_session($db)) return ['owner'=>true,'id'=>'owner','rights'=>array_fill_keys(array_keys($permissions),true)];
    $account=cms_account_session_actor($db);
    if(($user->authorized??false)&&($account===null||($user->id??null)!==$account))return null;
    $allowed=cms_access_features($db,$account,array_values($permissions));$rights=[];
    foreach($permissions as $key=>$permission)$rights[$key]=$allowed[$permission]??false;
    if(!$rights['view']&&!$rights['calculate'])return null;
    // Do not store a raw guest IP or construct a synthetic account.
    $id=$account===null?'guest:'.hash('sha256',(string)IP):'account:'.$account;
    return ['owner'=>false,'id'=>$id,'rights'=>$rights];
}
function veda_workspace_owner_links(): void {
    if(($GLOBALS['status']??'')!=='admin') return;
    require_once DR.'/system/core/module-api.php';
    if(!cms_module_owner_session(cms_db())) return;
    echo '<details class="veda-workspace-links"><summary>'.cms_h(cms_t('settings')).'</summary><nav>';
    $links=[
        'visualizer'=>'/vid/module.php?module=veda',
        'terrain'=>'/vid/core.php?view=visualizer&demo=terrain-region',
        'configure'=>'/vid/core.php?view=theme_manifest&theme=veda'
    ];
    foreach(['astro-calculations'=>'charts_admin','astro-calendar'=>'calendar_admin','astro-interpretation'=>'rules_admin'] as $id=>$key)
        if(Module::enabled($id)) $links[$key]='/vid/module.php?module='.$id;
    if(Module::enabled('astro-calendar')) $links['panchang']='/vid/module.php?module=astro-calendar';
    if(!Module::enabled('veda'))unset($links['visualizer']);
    foreach($links as $key=>$url) echo '<a href="'.cms_h($url).'">'.veda_workspace_text($key).'</a> ';
    echo '</nav></details>';
}
function veda_workspace_astrology(): void {
    $db=cms_db();
    $user=$GLOBALS['User']??null;
    if(!is_object($user)) return;
    $links=[];
    $modules=[];
    foreach(cms_module_discovery()['packages'] as $id=>$package) {
        if(isset($package['core_blocks']['astrology'],$package['capabilities']['presentation'])&&Module::enabled($id)) $modules[]=$id;
    }
    if(!$modules) return;
    $in=implode(',',array_fill(0,count($modules),'?'));
    $rows=cms_query($db,"SELECT DISTINCT p.slug,p.uid,b.module_id FROM core_page_blocks b
        JOIN core_pages p ON p.uid=b.page_uid WHERE b.enabled=1 AND p.published=1 AND b.module_id IN ($in)
        ORDER BY p.slug,b.module_id",$modules)->fetchAll();
    foreach($rows as $row) {
        $id=$row['module_id'];
        if(isset($links[$row['slug']])) continue;
        $page=Page::find($row['slug'],$GLOBALS['Config']);
        if(!$page||!$page->visibleTo($user)||!cms_module_placement_current($db,$row['uid'],$id)
            ||!cms_content_page_scope_allowed($db,$row['uid'],cms_content_access_actor($user),cms_site_section_host_key())) continue;
        $links[$row['slug']]=['module'=>$id,'url'=>cms_ui_path(sps_site_page_path($row['slug']))];
    }
    if(!$links) return;
    require_once DR.'/templates/admin/components/icons.php';
    $label=veda_workspace_text('astrology');
    echo '<details class="veda-workspace-links" data-astrology-methods><summary class="veda-navigation-icon" aria-label="'.$label.'" title="'.$label.'">'.cms_admin_icon('star').'</summary><nav class="veda-popup-panel">';
    foreach($links as $link) {
        $url=cms_h($link['url']);
        if($link['module']==='astro-calculations') {
            echo '<a href="'.$url.'">'.veda_workspace_text('open_charts').'</a>';
        } else {
            echo '<form method="post" action="'.$url.'" data-astro-method><input type="hidden" name="astro_observer" value="1">'.
                '<button type="submit">'.cms_h(cms_mt($link['module'],'title')).'</button></form>';
        }
    }
    echo '</nav></details>';
}
function veda_workspace_render(string $mode): void {
    if(veda_workspace_mode($mode)===null)return;
    $mode='astrology';
    echo '<section class="veda-workspace" data-veda-observer>';
    try {
        require __DIR__.'/workspace-sky.php';
        if(!isset($visualizerMethodMenu))veda_workspace_astrology();
    } catch(Throwable $e) {echo '<p role="status">'.veda_workspace_text('unavailable').'</p>';error_log('Veda workspace: '.get_class($e));}
    echo '</section>';
}

// Viewport changes may replace only a model derived from the exact same
// physical observation and currently admitted regional plan.
function veda_workspace_viewport_payload(array $reviewed,array $result): ?array {
    $model=$result['model']??null;$mesh=$reviewed['terrain']['mesh']??null;
    if(!is_array($model)||!is_array($mesh)||!$mesh['faces'])return null;
    $n=$reviewed['terrain_navigation'];$observation=$model['observation'];
    $surface=$observation['terrain_surface']??null;if(!is_array($surface))return null;
    unset($observation['terrain_surface']);
    $source=hash('sha256',cms_visualizer_dataset_bytes($mesh));
    if(!hash_equals($source,$surface['source_sha256'])||$surface['faces']!==count($mesh['faces']))return null;
    $physical=hash('sha256',cms_visualizer_dataset_bytes([$n['plan_sha256'],$observation,
        $reviewed['input'],$reviewed['solar'],$reviewed['section_solar'],$result['solar_analysis_mode']??'off',$result['section_solar_dynamic']??false]));
    return ['format'=>1,'plan'=>$n['plan_sha256'],'physical'=>$physical,'source'=>$source,
        'viewport'=>$n['viewport'],'faces'=>array_map(static fn($f)=>
            [$mesh['node_indices'][$f['a']],$mesh['node_indices'][$f['b']],$mesh['node_indices'][$f['c']]],$mesh['faces']),
        'detail'=>[$mesh['stride'],$mesh['visible_windows'],$mesh['selected_windows'],
            $mesh['represented_viewport_cells'],$mesh['viewport_cells']], 'model'=>$model];
}
function veda_workspace_viewport_response(string $mode): void {
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);echo '{}';return;}
    $viewportOnly=true;$level=ob_get_level();ob_start();$payload=null;
    try {
        require __DIR__.'/workspace-sky.php';
        if(!empty($actor['owner'])&&isset($reviewed,$result)&&($error??null)==='') {
            $candidate=veda_workspace_viewport_payload($reviewed,$result);
            if($candidate!==null&&$candidate['plan']===($_POST['sky_region_plan']??null)&&
                $candidate['physical']===($_POST['region_physical']??null))$payload=$candidate;
        }
        $raw=json_encode($payload??['error'=>'viewport_unavailable'],JSON_THROW_ON_ERROR);
        if(strlen($raw)>4194304){$payload=null;$raw='{"error":"viewport_unavailable"}';}
    } catch(Throwable $e){$payload=null;$raw='{"error":"viewport_unavailable"}';}
    finally {while(ob_get_level()>$level)ob_end_clean();}
    if($payload===null&&http_response_code()<400)http_response_code(409);
    echo $raw;
}
