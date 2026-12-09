<?php
// SPDX-License-Identifier: MIT
// No database, ephemeris, network or real browser assets are needed for
// the unadmitted initial geographic view.
declare(strict_types=1);
define('DR',dirname(__DIR__));
$version=file(DR.'/VERSION',FILE_IGNORE_NEW_LINES);
define('BUILD_ID',$version[1]);
require DR.'/modules/veda/renderer.php';
putenv('CMS_VISUALIZER_CANDIDATE=00000000000');
function observer_check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
$t=$h=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$actor=['owner'=>true];
observer_check(veda_renderer_status(DR)==='admission-mismatch','Admission status');
observer_check(!veda_renderer_ready(DR),'Unadmitted renderer must remain disabled');
ob_start();
require DR.'/templates/veda/site/workspace-location.php';
$html=ob_get_clean();
observer_check(str_contains($html,'data-observer-coordinate-grid'),'Visible initial coordinate grid');
observer_check(str_contains($html,'data-observer-coordinate-marker'),'Location marker available');
observer_check(str_contains($html,'visibility="hidden"'),'No fictitious coordinate before location receipt');
observer_check(!str_contains($html,'data-observer-location-model'),'No unadmitted model');
observer_check(str_contains($html,'admission-mismatch'),'Owner receives precise availability code');
putenv('CMS_VISUALIZER_CANDIDATE='.BUILD_ID);
observer_check(veda_renderer_status(DR.'/tests/no-renderer-fixture')==='receipt-missing','Missing receipt diagnostic');
echo "VEDA_OBSERVER_STAGE=PASS\n";
