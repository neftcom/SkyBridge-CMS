<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli'||!function_exists('visual_check')) exit(2);
require_once dirname(__DIR__).'/system/core/db.php';
require_once dirname(__DIR__).'/system/core/visualizer/saved-views.php';
$dbSaved=cms_db_connect(':memory:');
cms_transaction($dbSaved,static fn(PDO $db)=>cms_core_install_inside($db));
$s=cms_visualizer_scene(['format'=>1,'title'=>'Settings fixture','description'=>'','width'=>100,'height'=>100,
    'layers'=>[['id'=>'a','visible'=>true,'objects'=>[['id'=>'dot','type'=>'circle',
        'style'=>['fill'=>'#ffffff','stroke'=>'none','stroke_width'=>'0','opacity'=>'1'],'cx'=>'10','cy'=>'10','r'=>'3']]]]]);
$hash=hash('sha256',cms_visualizer_scene_bytes($s));$view=cms_visualizer_default_view($s);
$view['width']='50';$view['height']='50';$view['selected']='dot';$view['selection_scene_sha256']=$hash;
$entry=['scene_sha256'=>$hash,'view'=>$view];
$snapshot=static fn()=>cms_transaction($dbSaved,'cms_visualizer_saved_snapshot');
$write=static fn($rev,$value,$slot='fixture')=>cms_transaction($dbSaved,
    static fn(PDO $db)=>cms_visualizer_saved_write_inside($db,$slot,$rev,$s,$value));
visual_check($snapshot()===['revision'=>0,'slots'=>[]],'No implicit saved settings');
$saved=$write(0,$entry);visual_check($saved['revision']===1&&$saved['slots']['fixture']===$entry,'Existing record revision writer');
visual_check($write(1,$entry)===$saved,'No-op write retains revision');
visual_check(cms_visualizer_saved_restore($s,$entry)===['state'=>'restored','view'=>$view],'Restore exact scene');
$model=cms_visualizer_browser_model($s,['a'],$view);
visual_check(str_contains($model['svg'],'viewBox="0 0 50 50"')&&str_contains($model['svg'],'data-selected="true"'),'Restored browser viewport');
$changed=$s;$changed['title']='New data';
visual_check(cms_visualizer_saved_restore($changed,$entry)['state']==='stale','Changed data never restores old selection');
try {$write(0,null);throw new LogicException('Stale save accepted');}catch(DomainException $e){}
$bad=$entry;$bad['view']['visible_layers']=['secret'];visual_reject(fn()=>$write(1,$bad));
visual_reject(fn()=>$write(1,$entry,'../escape'));
visual_check($snapshot()===$saved,'Failed writes change nothing');
$cleared=$write(1,null);visual_check($cleared===['revision'=>2,'slots'=>[]],'Clear through common record writer');
echo "CORE_VISUALIZER_SAVED_VIEWS=PASS\n";
