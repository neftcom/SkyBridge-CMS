<?php
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/composition-profiles.php';
function composition_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
$neutral=cms_core_composition_review('base-minimal');
$fixture=cms_core_composition_review('fixture-theme');
composition_check($neutral['state']==='source-candidate'&&$neutral['deselect']===['geometry','position','astronomy','astrology']&&$neutral['modules']===[],'Neutral candidate excludes optional technical block');
composition_check($fixture['state']==='source-candidate'&&$fixture['errors']===[]&&count($fixture['modules'])===5,'Neutral synthetic composition');
composition_check($fixture['blocks']['geometry']['pin']['api']===1&&$fixture['blocks']['geometry']['code']==='ready','Pinned block');
composition_check($fixture['modules']['geometry-consumer-fixture']['blocks']===['geometry'],'Actual declared requirement');
$blocked=cms_core_composition_review('base-minimal',['geometry-consumer-fixture'=>true]);
composition_check($blocked['state']==='blocked'&&$blocked['blocking_consumers']['geometry-consumer-fixture']===['state'=>'requested','blocks'=>['geometry']],'No silent disable of a live consumer');
$unknown=cms_core_composition_review('base-minimal',[]);
composition_check($unknown['state']==='blocked'&&$unknown['blocking_consumers']['geometry-consumer-fixture']['state']==='unknown','Unknown state blocks removal');
$ready=cms_core_composition_review('base-minimal',['geometry-consumer-fixture'=>false]);
composition_check($ready['state']==='reviewed-plan'&&$ready['candidate_service_catalogue']['selected']===[],'Candidate selection after confirmed disable');
composition_check(cms_core_service_block_selection()===['geometry','position','astronomy','astrology']&&!$ready['writes_performed'],'No write or activation');
composition_check(!function_exists('cms_geometry_angle'),'Review never executes optional code');
foreach(['unknown','../fixture-theme'] as $id) {
    try {cms_core_composition_review($id);throw new LogicException('Unknown profile accepted');}
    catch(InvalidArgumentException $e) {}
}
echo "CORE_COMPOSITION_PROFILES=PASS\n";
