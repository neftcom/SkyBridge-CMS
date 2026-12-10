<?php
if (!defined('DR') || !isset($vm)) {http_response_code(404);exit;}
$vedaHome=veda_workspace_primary_home($page,$Config);
$workspaceMode=$vedaHome?veda_workspace_mode($_GET['veda_tool']??null):null;
// The same authorized site route supplies a JSON-only viewport response.
if($workspaceMode!==null&&($_SERVER['HTTP_X_VEDA_VIEWPORT']??null)==='1') {
    veda_workspace_viewport_response($workspaceMode);return;
}
// Location capability is restricted to the same-origin observer page.
// Other pages retain the restrictive deployment policy.
if($workspaceMode!==null&&defined('HTTPS')&&HTTPS) {
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(self)');
    header('Cache-Control: private, no-store');
}
base_minimal_head($Config,$workspaceMode===null?$vm['title']:cms_tt('veda','veda_workspace_'.$workspaceMode),
    $vm['description'],$vm['url'],$vm['private']||$workspaceMode!==null);
$currentLabel=null;
$navigation=$vm['navigation']??cms_nav_projection($page,$Config);
$shell=$vm['shell_surfaces']??[];
base_minimal_header($Config,$page,$currentLabel,$navigation,$shell);
base_minimal_surface_layout_start($shell);
$labels=[$vm['heading'],$vm['activeTitle']??null];
$selectedHeading=$vm['heading']===$currentLabel||(!empty($vm['tabNav'])&&$vm['heading']===($vm['activeTitle']??null));
?>
<main id="main" class="base-frame base-main<?=$workspaceMode!==null?' veda-full-workspace':''?>" tabindex="-1">
<?=cms_nav_block($page,$Config,'gorizont','breadcrumbs',$currentLabel,$navigation['model'])?>
<header class="<?=$workspaceMode!==null?'veda-workspace-heading':($selectedHeading?'base-sr-only':'base-title')?>"><h1><?=$workspaceMode!==null?veda_workspace_text('astrology'):cms_h($vm['heading'])?></h1></header>
<?php if($vedaHome&&$workspaceMode===null)veda_workspace_nav(); ?>
<?php if($workspaceMode!==null): ?>
<?php veda_workspace_render($workspaceMode); ?>
<?php elseif(isset($vm['typed'])): $typed=$vm['typed']; ?>
<article class="cms-typed-page <?=$typed['presentation']==='card'?'cms-typed-card':''?>">
<?php if($typed['summary']!==''): ?><p class="cms-preserve"><?=cms_h($typed['summary'])?></p><?php endif; ?>
<div class="base-prose" lang="<?=cms_h($typed['locale'])?>"><?=$vm['bodyHtml']?></div>
<?php $item=['attributes'=>$typed['attributes']];require dirname(__DIR__).'/blocks/common/content-attributes.php'; ?>
<?php if(!empty($typed['inline'])): $m=['inline'=>$typed['inline']];$subject=$typed['subject'];require dirname(__DIR__).'/blocks/common/moderation.php';endif; ?>
<?php base_minimal_object_surfaces($vm['material_surfaces']??[],'typed-material'); ?>
</article>
<?php elseif ($vm['tabNav']!==''): ?>
<?=$vm['tabNav']?>
<section aria-label="<?=cms_h($vm['activeTitle'])?>"><?=$vm['tabBody']?><?=$vm['tabContent']?></section>
<?php elseif (!$vm['clear']): ?>
<div class="base-prose"><?php if ($vm['translatedBody']!==null): ?><p class="cms-preserve"><?=cms_h($vm['translatedBody'])?></p><?php else: ?><?=$vm['bodyHtml']?><?php endif; ?></div><?=$vm['moduleContent']?>
<?php else: ?><?=$vm['moduleContent']?><?php endif; ?>
<?php if($workspaceMode===null): require_once DR.'/system/core/theme-contract.php';foreach ($vm['blocks'] as $block) {
    $block['heading_visible']=!in_array($block['data']['title']??'', $labels,true);
    cms_theme_render_block(dirname(__DIR__),$block);
    if (defined('HTTPS')&&HTTPS&&cms_presentation_module_id($block['view']??'')==='astro-calculations'&&
        !empty($block['data']['form']['allowed'])&&is_array($block['data']['selected']??null)) {
        require_once DR.'/system/core/api.php';require_once __DIR__.'/astro-workflows.php';
        $astroContext=CmsCoreApiContext::session(cms_db(),cms_current_origin());
        veda_astro_chart_solar_strength($block,$_GET,$astroContext);
        veda_astro_chart_rules($block,$_GET,$astroContext);
    }
} ?>
<?php if(!empty($vm['sections'])) echo cms_site_widget_render(dirname(__DIR__),'section-directory',$vm['directory_form']??'cards',['items'=>$vm['sections']]); ?>
<?php base_minimal_object_surfaces($vm['page_surfaces']??[],'page'); endif; ?>
</main>
<?php base_minimal_surface_layout_end($shell);base_minimal_footer($Config,$shell); ?>
