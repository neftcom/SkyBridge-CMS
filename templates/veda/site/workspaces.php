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
function veda_workspace_visualizer(): void {
    require_once DR.'/system/core/visualizer/admin-preview.php';
    require_once DR.'/system/core/visualizer/browser-panel.php';
    $demo=$_GET['demo']??'chart';
    $choices=['chart'=>'visualizer_demo_chart','map'=>'visualizer_demo_map','camera'=>'visualizer_demo_camera','linked'=>'visualizer_demo_linked'];
    if(!is_string($demo)||!isset($choices[$demo])) $demo='chart';
    if(cms_core_service_block_state('geometry',cms_db())!=='ready') {unset($choices['camera']);if($demo==='camera') $demo='chart';}
    echo '<p>'.veda_workspace_text('synthetic').'</p><nav class="veda-workspace-links">';
    foreach($choices as $kind=>$label) echo '<a href="'.cms_h(veda_workspace_url('visualizer').'&demo='.$kind).'"'.($kind===$demo?' aria-current="page"':'').'>'.cms_h(cms_t($label)).'</a> ';
    echo '</nav>';
    try {
        $description=cms_tt('veda','veda_workspace_synthetic');
        if($demo==='linked') {
            $visualizerPair=cms_visualizer_admin_linked_preview(cms_t('visualizer_demo_chart'),cms_t('visualizer_demo_map'),$description);
            require DR.'/templates/admin/components/visualizer-linked.php';return;
        }
        // Fixed synthetic sources only; no request-provided scenes, data
        // digests, files, source IDs or owner save controls.
        $r=cms_visualizer_admin_preview($demo,cms_t($choices[$demo]),$description);
        $visualizerModel=cms_visualizer_browser_model($r['scene'],array_column($r['scene']['layers'],'id'));
        unset($visualizerSave);require DR.'/templates/admin/components/visualizer-panel.php';
    } catch(Throwable $e) {echo '<p role="status">'.veda_workspace_text('unavailable').'</p>';}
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
    echo '<section class="veda-workspace"><h2>'.veda_workspace_text($mode).'</h2>';
    try {
        if($mode==='visualizer') veda_workspace_visualizer();
        elseif($mode==='astrology') veda_workspace_astrology();
        elseif($mode==='astronomy') require __DIR__.'/workspace-sky.php';
        veda_workspace_owner_links();
    } catch(Throwable $e) {echo '<p role="status">'.veda_workspace_text('unavailable').'</p>';error_log('Veda workspace: '.get_class($e));}
    echo '</section>';
}
