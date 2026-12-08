<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/provider.php';
require_once __DIR__.'/archive.php';
require_once __DIR__.'/interpretation-facts.php';
require_once __DIR__.'/months.php';
return ['calculate'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor!==null||!$db->inTransaction()) throw new DomainException('Invalid calculation context.');
    $provider=new VedaAstroPhpCandidate(mod_astro_calculations__candidate_root());
    $out=[];
    foreach($inputs as $input) $out[]=mod_astro_calculations__chart($input,$provider);
    return $out;
},'profile_archive'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor===null||!$db->inTransaction()) throw new DomainException('Invalid profile context.');
    $count=cms_module_installed($db,'astro-calculations')?mod_astro_calculations__archive_count($db,$actor):0;
    // A profile contribution is metadata only. The actual workspace is a
    // normal page placement selected by the site owner, not a second cabinet.
    $item=['label'=>cms_mt('astro-calculations','archive_title'),'value'=>(string)$count,'href'=>''];
    return array_fill(0,count($inputs),['items'=>[$item]]);
},'interpretation_facts'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor===null||!cms_module_installed($db,'astro-calculations')) throw new DomainException('archive_unavailable');
    return mod_astro_calculations__interpretation_read($db,$actor,$inputs);
},'solar_strength'=>static function(PDO $db,array $inputs,?int $actor): array {
    // Additional candidate work requires both private-chart and calculation
    // rights. Never accept a caller's chart JSON, location, time or scores.
    if($actor===null||!$db->inTransaction()||!cms_module_installed($db,'astro-calculations')||
        !cms_access_allowed($db,$actor,'module.astro-calculations.interact'))
        throw new DomainException('archive_unavailable');
    if(count($inputs)!==1) throw new VedaAstroInput('event_budget');
    $in=$inputs[0];$id=mod_astro_calculations__archive_id($in['chart_id']);
    $revision=mod_astro_calculations__archive_revision($in['revision']);
    $row=mod_astro_calculations__archive_read($db,$actor,$id);
    if($row===null||$row['revision']!==$revision) throw new DomainException('archive_unavailable');
    return [mod_astro_calculations__solar_strength($row['chart'],$in['sunrise_convention'])];
},'transit_window'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor!==null||!$db->inTransaction()||!cms_module_installed($db,'astro-calculations'))
        throw new DomainException('archive_unavailable');
    require_once dirname(__DIR__,2).'/system/core/owner.php';
    $owner=cms_owner_row($db);
    if (!$owner) throw new DomainException('archive_unavailable');
    // Bound a single heavy read job, not the total interval a user can explore.
    if (count($inputs)!==1) throw new VedaAstroInput('event_budget');
    $input=$inputs[0];$r=mod_astro_calculations__archive_read($db,(int)$owner['id'],$input['chart_id']);
    if ($r===null||$r['revision']!==$input['revision']) throw new DomainException('archive_unavailable');
    return [mod_astro_calculations__transit_window($r['chart'],$input,new VedaAstroPhpCandidate(mod_astro_calculations__candidate_root()))];
},'lunar_window'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor!==null||!$db->inTransaction()) throw new DomainException('Invalid calculation context.');
    if (count($inputs)!==1) throw new VedaAstroInput('event_budget');
    return [['window'=>mod_astro_calculations__lunar_window($inputs[0],new VedaAstroPhpCandidate(mod_astro_calculations__candidate_root()))]];
},'panchang_window'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor!==null||!$db->inTransaction()) throw new DomainException('Invalid calculation context.');
    if (count($inputs)!==1) throw new VedaAstroInput('event_budget');
    return [['window'=>mod_astro_calculations__panchang_window($inputs[0],new VedaAstroPhpCandidate(mod_astro_calculations__candidate_root()))]];
},'month_window'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor!==null||!$db->inTransaction()) throw new DomainException('Invalid calculation context.');
    if (count($inputs)!==1) throw new VedaAstroInput('event_budget');
    return [['window'=>mod_astro_calculations__month_window($inputs[0],new VedaAstroPhpCandidate(mod_astro_calculations__candidate_root()))]];
},'chart_evidence'=>static function(PDO $db,array $inputs,?int $actor): array {
    if($actor===null||!cms_module_installed($db,'astro-calculations')) throw new DomainException('archive_unavailable');
    return array_map(static fn(array $r):array=>['facts'=>$r['facts']],mod_astro_calculations__interpretation_read($db,$actor,$inputs));
},'chart_visual_evidence'=>static function(PDO $db,array $inputs,?int $actor): array {
    if($actor===null||!cms_module_installed($db,'astro-calculations')) throw new DomainException('archive_unavailable');
    $refs=array_map(static fn(array $r):array=>['chart_id'=>$r['chart_id'],'revision'=>$r['revision']],$inputs);
    $rows=mod_astro_calculations__interpretation_read($db,$actor,$refs);
    $out=[];foreach($rows as $i=>$r) $out[]=mod_astro_calculations__visual_evidence($r['facts'],$inputs[$i]['kind']);
    return $out;
}];
