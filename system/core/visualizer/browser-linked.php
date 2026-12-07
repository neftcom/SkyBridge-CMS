<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/browser-panel.php';
require_once __DIR__.'/link.php';
// Only the already authorized scene subsets and their exact link binding
// may enter a browser. Do not serialize links to excluded objects.
function cms_visualizer_browser_link_models(array $source,array $sourceLayers,array $target,array $targetLayers,array $binding): array {
    $a=cms_visualizer_browser_scene($source,$sourceLayers);
    $b=cms_visualizer_browser_scene($target,$targetLayers);
    cms_visualizer_link_views(['source_scene'=>$a,'target_scene'=>$b,'source_view'=>cms_visualizer_default_view($a),
        'target_view'=>cms_visualizer_default_view($b),'binding'=>$binding]);
    return ['source'=>cms_visualizer_browser_model($a,array_column($a['layers'],'id')),
        'target'=>cms_visualizer_browser_model($b,array_column($b['layers'],'id')),'binding'=>$binding];
}
