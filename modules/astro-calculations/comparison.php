<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/facts.php';
require_once __DIR__.'/archive.php';
require_once __DIR__.'/compatibility.php';
function mod_astro_calculations__comparison_mode($value): string {
    if (!is_string($value)||!in_array($value,['synastry','transits'],true))
        throw new VedaAstroInput('comparison_unavailable');
    return $value;
}
function mod_astro_calculations__compare(array $reference,array $other,string $mode): array {
    mod_astro_calculations__comparison_mode($mode);
    mod_astro_calculations__snapshot_verify($reference);mod_astro_calculations__snapshot_verify($other);
    if ($reference['sha256']===$other['sha256']||!in_array($reference['profile']['id'],['jyotish-natal','western-natal'],true)||
        ($mode==='synastry'&&$other['profile']['id']!==$reference['profile']['id'])||
        ($mode==='transits'&&strcmp($other['input']['utc'],$reference['input']['utc'])<=0))
        throw new VedaAstroInput('comparison_incompatible');
    // Do not mix zodiac conventions, lunar node models, time/engine frames
    // or ephemeris data revisions. The reference house system alone defines
    // overlay sectors. These are geometric comparisons, not compatibility scores.
    foreach(['zodiac','ayanamsa','nodes','version'] as $k)
        if ($reference['profile'][$k]!==$other['profile'][$k]) throw new VedaAstroInput('comparison_incompatible');
    foreach(['provider','version','commit','data_sha256','frame'] as $k)
        if ($reference['engine'][$k]!==$other['engine'][$k]) throw new VedaAstroInput('comparison_incompatible');
    $left=mod_astro_calculations__aspect_bodies($reference['positions']);
    $right=mod_astro_calculations__aspect_bodies($other['positions']);
    // Synastry has no shared motion phase; transit uses frozen reference.
    $aspects=mod_astro_calculations__aspect_edges(mod_astro_calculations__aspect_candidates($left,$right,$mode));
    $cusps=[];foreach($reference['cusps'] as $row) $cusps[$row['house']]=(float)$row['longitude'];
    $overlay=[];$sectors=mod_astro_calculations__house_sectors($cusps,array_column($other['positions'],'longitude'));
    foreach($other['positions'] as $i=>$r) $overlay[]=['body'=>$r['body'],'sign'=>$r['sign'],
        'longitude'=>$r['longitude'],'house'=>$sectors[$i]];
    return ['schema'=>1,'mode'=>$mode,'reference_sha256'=>$reference['sha256'],'other_sha256'=>$other['sha256'],
        'reference_utc'=>$reference['input']['utc'],'other_utc'=>$other['input']['utc'],
        'aspect_convention'=>'longitude-major-orbs-v1','reference_houses'=>$reference['profile']['houses'],
        'aspects'=>$aspects,'overlay'=>$overlay,
        'ashtakuta'=>$mode==='synastry'&&$reference['profile']['id']==='jyotish-natal'?mod_astro_calculations__ashtakuta($reference,$other):null];
}
function mod_astro_calculations__compare_owned(PDO $db,int $actor,string $reference,string $other,string $mode): array {
    mod_astro_calculations__archive_tx($db,$actor);mod_astro_calculations__comparison_mode($mode);
    mod_astro_calculations__archive_id($reference);mod_astro_calculations__archive_id($other);
    if ($reference===$other) throw new VedaAstroInput('comparison_incompatible');
    // Resolve both records in a single actor-scoped read. Foreign and
    // nonexistent IDs are indistinguishable, before any snapshot decoding.
    $rows=cms_query($db,'SELECT id,label,chart_sha256,snapshot_json,facts_version,created_at,revision
        FROM mod_astro_calculations__charts WHERE account_id=? AND id IN (?,?)',[$actor,$reference,$other])->fetchAll();
    if (count($rows)!==2) throw new DomainException('comparison_unavailable');
    $byId=array_column($rows,null,'id');
    $a=mod_astro_calculations__archive_decode($byId[$reference]);
    $b=mod_astro_calculations__archive_decode($byId[$other]);
    return mod_astro_calculations__compare($a['chart'],$b['chart'],$mode);
}
