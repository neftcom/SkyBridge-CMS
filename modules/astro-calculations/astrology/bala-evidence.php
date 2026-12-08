<?php
// SPDX-License-Identifier: MIT

// BPHS 27.15-18: the tropical-longitude khanda convention, not a
// measured-declination approximation. Keep solar Kala and Cheshta equal.
function cms_astrology_bala_ayana(string $body,float $tropical): float {
    cms_astrology_classical_body($body);
    $a=cms_astrology_geometry([$tropical])[0]['unsigned'];
    if($a>=360.0) $a=0.0;
    $bhuj=min(fmod($a,180.0),180.0-fmod($a,180.0));
    $k=$bhuj<=30.0?1.5*$bhuj:($bhuj<=60.0?45.0+1.1*($bhuj-30.0):78.0+0.4*($bhuj-60.0));
    $sign=($a<180.0?1.0:-1.0);
    if(in_array($body,['moon','saturn'],true)) $sign=-$sign;
    if($body==='mercury') $sign=1.0;
    return (90.0+$sign*$k)/3.0;
}
// Explicit lords from the caller's selected traditional calendar. This
// weights the evidence, not the identification of calendar boundaries.
function cms_astrology_bala_kala_lords(array $lords): array {
    $weights=['varsha'=>15,'masa'=>30,'dina'=>45,'hora'=>60];
    foreach($weights as $key=>$unused) if($lords[$key]!==null) cms_astrology_classical_body($lords[$key]);
    $rows=[];
    foreach(array_keys(cms_astrology_classical_definitions()['planets']) as $body) {
        $row=['body'=>$body];
        foreach($weights as $key=>$weight) $row[$key]=$lords[$key]===null?null:($lords[$key]===$body?$weight:0);
        $rows[]=$row;
    }
    return ['convention'=>'bphs-27-13-explicit-calendar-lords-v1','rows'=>$rows];
}
// Separate evidence-rich candidate; existing saved chart contracts remain
// unchanged. Missing motion and calendar facts stay unknown, never zero.
function cms_astrology_shadbala_evidence(array $in): array {
    $base=cms_astrology_shadbala_solar($in);
    $aya=[];$motion=[];
    foreach($in['tropical_positions'] as $r) {
        $body=$r['body'];cms_astrology_classical_body($body);
        if(isset($aya[$body])) throw new InvalidArgumentException('invalid_ephemeris');
        $aya[$body]=cms_astrology_bala_ayana($body,cms_astrology_number($r['longitude'],0.0,360.0));
    }
    foreach($in['motion_positions'] as $r) {
        $body=$r['body'];cms_astrology_classical_body($body);
        if(in_array($body,['sun','moon'],true)||isset($motion[$body])) throw new InvalidArgumentException('invalid_ephemeris');
        $motion[$body]=cms_astrology_cheshta_kendra(
            cms_astrology_number($r['mean'],0.0,360.0),cms_astrology_number($r['true_longitude'],0.0,360.0),
            cms_astrology_number($r['sighrochcha'],0.0,360.0));
    }
    $lords=cms_astrology_bala_kala_lords($in['calendar_lords']);$calendar=array_column($lords['rows'],null,'body');
    foreach($base['rows'] as &$row) {
        $body=$row['body'];$ayana=isset($aya[$body])?cms_astrology_decimal6($aya[$body]):null;
        $row['kala_parts']['ayana']=$ayana;
        foreach(['varsha','masa','dina','hora'] as $key) $row['kala_parts'][$key]=$calendar[$body][$key];
        if($body==='sun') $row['cheshta']=$ayana;
        elseif($body!=='moon') $row['cheshta']=isset($motion[$body])?cms_astrology_decimal6($motion[$body]):null;
    }
    unset($row);
    if(count($aya)===7) $base['missing_kala']=array_values(array_diff($base['missing_kala'],['ayana']));
    foreach(['varsha','masa','dina','hora'] as $key) if($in['calendar_lords'][$key]!==null)
        $base['missing_kala']=array_values(array_diff($base['missing_kala'],[$key]));
    if(isset($aya['sun'])&&count($motion)===5) $base['missing']=array_values(array_diff($base['missing'],['cheshta']));
    $base['version']=4;$base['convention']='partial-shadbala-explicit-evidence-v4';
    $base['ayana_convention']='bphs-27-15-18-tropical-khanda-45-33-12-v1';
    $base['calendar_convention']=$lords['convention'];
    $base['cheshta_convention']='bphs-27-18-24-25-explicit-angles-undoubled-paksha-v1';
    return $base;
}
