<?php
// SPDX-License-Identifier: MIT
// Veda presentation only. The common page router, module placement and
// visualizer own authorization, data, calculations and browser rendering.
if (!defined('DR')) {http_response_code(404);exit;}
function veda_workspace_mode($raw): ?string {
    return is_string($raw)&&in_array($raw,['visualizer','astronomy','astrology'],true)?$raw:null;
}
function veda_workspace_url(string $mode): string {
    if(veda_workspace_mode($mode)!==$mode) throw new InvalidArgumentException('Unknown Veda workspace.');
    return cms_primary_origin().cms_ui_path('/?veda_tool='.$mode);
}
function veda_workspace_text(string $key): string {
    return cms_h(cms_tt('veda','veda_workspace_'.$key));
}
function veda_workspace_nav(): void {
    // Primary site tools are normal site links. Never expose an admin
    // controller as a guest-facing calculation or dataset endpoint.
    $active=veda_workspace_mode($_GET['veda_tool']??null);
    echo '<nav class="veda-workspace-nav" aria-label="'.veda_workspace_text('title').'">';
    foreach(['visualizer','astronomy','astrology'] as $mode) {
        echo '<a href="'.cms_h(veda_workspace_url($mode)).'"'.($active===$mode?' aria-current="page"':'').'>'.veda_workspace_text($mode).'</a>';
    }
    echo '</nav>';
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
// The existing chart placement is the delegation boundary for the
// account observer. Owner testing is independent of the public actor.
function veda_workspace_sky_actor(PDO $db,object $user): ?array {
    if(!defined('HTTPS')||!HTTPS||empty($GLOBALS['cms_host']['primary'])) return null;
    require_once DR.'/system/core/module-api.php';
    if(cms_module_owner_session($db)) return ['owner'=>true,'id'=>'owner','block'=>null];
    require_once DR.'/system/core/block-actor.php';
    $row=veda_workspace_placement($db);
    if($row===null||($row['config']['candidate_mode']??null)!=='test'||
        !cms_block_actor_current($db,$row,$user)||!cms_access_allowed($db,(int)$user->id,'module.astro-calculations.candidate_calculate'))
        return null;
    return ['owner'=>false,'id'=>(string)$user->id,'block'=>[(int)$row['id'],(int)$row['revision']]];
}
function veda_workspace_owner_links(): void {
    if(($GLOBALS['status']??'')!=='admin') return;
    require_once DR.'/system/core/module-api.php';
    if(!cms_module_owner_session(cms_db())) return;
    echo '<p class="veda-workspace-links">';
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
    echo '</p>';
}
function veda_workspace_astrology(): void {
    $row=veda_workspace_placement(cms_db());
    $user=$GLOBALS['User']??null;
    $page=$row===null?null:Page::find('astrology',$GLOBALS['Config']);
    if($page!==null&&is_object($user)&&$page->visibleTo($user))
        echo '<p><a class="veda-workspace-primary" href="'.cms_h(cms_ui_path('/astrology')).'">'.veda_workspace_text('open_charts').'</a></p>';
    elseif($row===null) echo '<p role="status">'.veda_workspace_text('placement_missing').'</p>';
    else echo '<p><a href="'.cms_h(cms_ui_path('/account.php')).'">'.cms_h(cms_t('login')).'</a></p>';
    echo '<p>'.veda_workspace_text('candidate').'</p>';
}
function veda_workspace_render(string $mode): void {
    echo '<section class="veda-workspace"'.(in_array($mode,['visualizer','astronomy'],true)?' data-veda-observer data-region-terrain':'').'><h2>'.veda_workspace_text($mode).'</h2>';
    try {
        if($mode==='astrology') {veda_workspace_astrology();veda_workspace_owner_links();}
        else require __DIR__.'/workspace-sky.php';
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
        $reviewed['input'],$reviewed['solar'],$reviewed['section_solar']]));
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
