<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('visual_check')) exit(2);
require_once dirname(__DIR__).'/system/core/visualizer/browser-linked.php';
$pair=cms_visualizer_admin_linked_preview('Chart','Map','Synthetic');
visual_check(count($pair['binding']['links'])===2&&$pair['binding']['source_sha256']===$pair['source']['scene_sha256']&&
    $pair['binding']['target_sha256']===$pair['target']['scene_sha256'],'Two exact authorized browser scenes');
$a=cms_visualizer_admin_preview('chart','Chart','Synthetic')['scene'];
$b=cms_visualizer_admin_preview('map','Map','Synthetic')['scene'];
$allA=array_column($a['layers'],'id');$allB=array_column($b['layers'],'id');
visual_reject(fn()=>cms_visualizer_browser_link_models($a,$allA,$b,['base'],$pair['binding']));
$bad=$pair['binding'];$bad['links'][0]['target_id']='secret';
visual_reject(fn()=>cms_visualizer_browser_link_models($a,$allA,$b,$allB,$bad));
$bad=$pair['binding'];$bad['source_sha256']=str_repeat('0',64);
visual_reject(fn()=>cms_visualizer_browser_link_models($a,$allA,$b,$allB,$bad));
echo "CORE_VISUALIZER_BROWSER_LINKED=PASS\n";
