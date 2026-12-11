<?php
// SPDX-License-Identifier: MIT
// The consuming module uses the CMS registry; it cannot grant admission.
require_once dirname(__DIR__,2).'/system/core/vendor-inventory.php';
function veda_renderer_admitted($build,$admitted): bool {
    return (is_string($build)||is_int($build))&&cms_vendor_build_admitted((string)$build,$admitted);
}
function veda_renderer_status(string $root): string {
    if(!defined('BUILD_ID')) return 'build-unknown';
    try {
        $set=cms_vendor_browser_set('spatial-renderers');
        if(!veda_renderer_admitted(BUILD_ID,getenv($set['admission_env'])))return 'admission-mismatch';
        return cms_vendor_browser_report($root,'spatial-renderers',(string)BUILD_ID)['status'];
    } catch(Throwable $e) {return 'receipt-invalid';}
}
function veda_renderer_ready(string $root): bool {return veda_renderer_status($root)==='ready';}

function veda_relief_overview(?CmsCoreApiContext $context=null): ?array {
    require_once dirname(__DIR__,2).'/system/core/api.php';
    try {return cms_core_api_call('block.position.relief_overview',[],$context,1);}
    catch(DomainException|InvalidArgumentException $e){return null;}
}

// Geocentric directions for the opening sky need an epoch, but no observer.
function veda_opening_sky(int $utc,array $labels): array {
    require_once dirname(__DIR__,2).'/system/core/api.php';
    $fixed=cms_core_api_call('block.astronomy.sky_overview',['utc'=>$utc,'bodies'=>array_keys($labels)],null,1);
    $bodies=[];
    foreach($fixed['directions'] as $row)$bodies[]=['id'=>$row['id'],'label'=>$labels[$row['id']],
        'vector'=>array_map('floatval',$row['vector'])];
    return $bodies;
}
