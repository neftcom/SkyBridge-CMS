<?php
// SPDX-License-Identifier: MIT
// No database, ephemeris, network or real browser assets are needed for
// the unadmitted initial geographic view.
declare(strict_types=1);
$source=dirname(__DIR__);
$site=$argc===3&&$argv[1]==='--admitted'?realpath($argv[2]):null;
if($argc!==1&&($site===null||$site===false||!is_dir($site)))throw new InvalidArgumentException('Observer stage test arguments');
define('DR',$site??$source);
$version=file(DR.'/VERSION',FILE_IGNORE_NEW_LINES);
define('BUILD_ID',$version[1]);
require $source.'/modules/veda/renderer.php';
require $source.'/system/core/visualizer/spatial-model.php';
putenv('CMS_VISUALIZER_CANDIDATE=00000000000');
function observer_check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
$t=$h=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$actor=['owner'=>true];
observer_check(veda_renderer_status(DR)==='admission-mismatch','Admission status');
observer_check(!veda_renderer_ready(DR),'Unadmitted renderer must remain disabled');
ob_start();
require $source.'/templates/veda/site/workspace-location.php';
$html=ob_get_clean();
observer_check(str_contains($html,'data-observer-coordinate-grid'),'Visible initial coordinate grid');
observer_check(str_contains($html,'data-observer-coordinate-marker'),'Location marker available');
observer_check(str_contains($html,'<div class="veda-map-attribution" data-earth-info>')&&
    !str_contains($html,'<details class="veda-visualization-info"'),'Attribution without separate information disclosure');
observer_check(str_contains($html,'visibility="hidden"'),'No fictitious coordinate before location receipt');
observer_check(!str_contains($html,'data-observer-location-model'),'No unadmitted model');
observer_check(!str_contains($html,'data-earth-controls'),'No inactive camera controls');
observer_check(str_contains($html,'admission-mismatch'),'Owner receives precise availability code');
putenv('CMS_VISUALIZER_CANDIDATE='.BUILD_ID);
observer_check(veda_renderer_status(DR.'/tests/no-renderer-fixture')==='receipt-missing','Missing receipt diagnostic');
if($site!==null) {
    observer_check(veda_renderer_ready(DR),'Verified staged renderer is ready');
    ob_start();require $source.'/templates/veda/site/workspace-location.php';$html=ob_get_clean();
    observer_check(str_contains($html,'data-observer-location-globe'),'Visible geographic workspace has a real globe host');
    foreach(['overview','region','local'] as $preset)
        observer_check(preg_match('~<button\\b(?=[^>]*\\bdata-earth-view="'.$preset.'")(?=[^>]*\\sdisabled(?:\\s|>))[^>]*>~',$html)===1,
            'Camera control waits for the admitted renderer');

    observer_check(preg_match('~<template data-observer-location-model>(.*?)</template>~s',$html,$match)===1,'Neutral location model present');
    $model=json_decode(html_entity_decode($match[1],ENT_QUOTES|ENT_HTML5,'UTF-8'),true,32,JSON_THROW_ON_ERROR);
    observer_check(($model['relief_overview']['id']??null)==='gebco-2025-10m-land','Overview data available in initial scene');
    $model=$model['scene'];
    observer_check($model['frame']==='WGS84-ECEF-m'&&$model['points']===[]&&$model['paths']===[],'Neutral globe contains no fabricated observer objects');
}
echo "VEDA_OBSERVER_STAGE=PASS\n";
