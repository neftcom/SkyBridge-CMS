<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/module-render-plan.php';
// These tests deliberately exercise rejected providers. Verify the exact
// sanitized diagnostics without weakening the gate's strict stderr policy.
require_once __DIR__.'/diagnostic-log-fixture.php';
$assertDiagnostics=fixture_diagnostic_log(['CMS: module render unavailable: bad LogicException','CMS: module render unavailable: chat RuntimeException']);
$n=0;
function module_plan_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$row=static fn(int $id,string $module,int $revision=1,int $enabled=1): array=>['id'=>$id,'module_id'=>$module,'revision'=>$revision,'enabled'=>$enabled];
$rows=[1=>$row(1,'chat'),2=>$row(2,'notes'),3=>$row(3,'chat',2),4=>$row(4,'chat',1,0),5=>$row(5,'@content'),6=>$row(6,'denied'),7=>$row(7,'bad')];
$inputs=array_map(static fn(array $pair)=>['block_id'=>$pair[0],'revision'=>$pair[1]],[[1,1],[2,1],[3,2],[3,1],[4,1],[5,1],[6,1],[7,1],[99,1]]);
$calls=[];
$out=cms_module_render_plan($inputs,$rows,static function(string $module) use(&$calls): ?callable {
    if ($module==='denied') return null;
    return static function(array $rows) use($module,&$calls): array {
        $calls[$module]=array_column($rows,'id');
        if ($module==='bad') return [['model'=>['private'=>'not a valid result'],'failed'=>1]];
        return array_map(static fn($r)=>['model'=>['owner'=>$module,'placement'=>$r['id']],'failed'=>0],$rows);
    };
});
module_plan_check($calls===['chat'=>[1,3],'notes'=>[2],'bad'=>[7]],'one batch per declared owner');
module_plan_check($out[0]['model']===['owner'=>'chat','placement'=>1]&&$out[2]['model']===['owner'=>'chat','placement'=>3]&&$out[1]['model']===['owner'=>'notes','placement'=>2],'route by placement and preserve input order');
foreach([3,4,5,6,8] as $i) module_plan_check($out[$i]===['model'=>null,'failed'=>0],'stale, disabled, internal, denied or missing placement');
module_plan_check($out[7]===['model'=>null,'failed'=>1],'invalid private result fails closed');
$out=cms_module_render_plan(array_slice($inputs,0,3),$rows,static fn($module)=>static function(array $rows) use($module): array {
    if ($module==='chat') throw new RuntimeException('fixture');
    return [['model'=>['owner'=>'notes'],'failed'=>0]];
});
module_plan_check($out[0]['failed']===1&&$out[2]['failed']===1&&$out[1]['model']===['owner'=>'notes'],'one provider failure does not suppress other providers');
$assertDiagnostics();
echo "PASS: $n private module render plan checks.\n";
