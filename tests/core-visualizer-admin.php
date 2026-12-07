<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('visual_check')) exit(2);
require_once dirname(__DIR__).'/system/core/visualizer/admin-preview.php';
foreach(['chart','map'] as $kind) {
    $r=cms_visualizer_admin_preview($kind,'<Preview>','Synthetic');
    $m=cms_visualizer_browser_model($r['scene'],array_column($r['scene']['layers'],'id'));
    visual_check(str_contains($m['svg'],'&lt;Preview&gt;')&&count($m['objects'])>0,'Safe common synthetic preview '.$kind);
}
if(cms_core_service_block_state('geometry')==='ready') {
    $a=cms_visualizer_admin_preview('camera','Camera','Synthetic','45','40');
    $b=cms_visualizer_admin_preview('camera','Camera','Synthetic','135','40');
    visual_check($a['drawn']===4&&$a['scene_sha256']!==$b['scene_sha256'],'Optional shared camera preview');
}
visual_reject(fn()=>cms_visualizer_admin_preview('unknown','Unknown','Synthetic'));
echo "CORE_VISUALIZER_ADMIN_PREVIEW=PASS\n";
