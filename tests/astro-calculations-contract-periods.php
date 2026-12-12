<?php
// SPDX-License-Identifier: MIT
// Continuation of the exact native contract; run its entrypoint.
if(!function_exists('astro_contract_check')) exit(2);
// A fixed regression matrix of canonical longitudes around all nakshatra
// boundaries. Reference hashes were recorded from the pre-extraction module;
// do not maintain a second implementation just for this regression.
require_once $root.'/modules/astro-calculations/facts.php';
$vop='vimshottari';$yop='yogini';
$angles=[];$width=3600000000000;
for($i=0;$i<27;++$i) {
    $edge=intdiv($width*$i,27);
    foreach([$edge-1,$edge,$edge+1,intdiv($width*(2*$i+1),54)] as $u)
        if($u>=0&&$u<$width) $angles[$u]=sprintf('%d.%010d',intdiv($u,10000000000),$u%10000000000);
}
$angles[$width-1]='359.9999999999';
$births=['1600-01-01T00:00:00Z','1969-12-31T23:59:59Z','2000-01-01T12:00:00Z','2024-10-27T00:30:00Z','2400-12-31T23:59:59Z'];
$vhash=hash_init('sha256');$yhash=hash_init('sha256');$cases=0;
foreach($births as $utc) foreach($angles as $u=>$longitude) {
    $nak=intdiv($u*27,$width)+1;$epoch=(new DateTimeImmutable($utc))->getTimestamp();
    $chart=['profile'=>['id'=>'jyotish-natal','zodiac'=>'sidereal'],'positions'=>[[],['body'=>'moon','longitude'=>$longitude,'nakshatra'=>$nak]],'input'=>['utc'=>$utc]];
    $in=['birth_epoch'=>$epoch,'moon_longitude'=>$longitude];
    $v=astro_contract_traditional($vop,$in,null,1);$y=astro_contract_traditional($yop,$in+['moon_nakshatra'=>$nak],null,1);
    astro_contract_check(mod_astro_calculations__vimshottari($chart)===$v&&mod_astro_calculations__yogini($chart)===$y,'Application period adapter parity');
    hash_update($vhash,json_encode($v,JSON_THROW_ON_ERROR)."\n");
    hash_update($yhash,json_encode($y,JSON_THROW_ON_ERROR)."\n");
    foreach([$v,$y] as $r) {
        $periods=$r['periods'];astro_contract_check($periods&&$periods[0]['start_utc']===$utc,'Period starts at birth');
        foreach($periods as $i=>$period) {
            $sub=$period['subperiods'];
            astro_contract_check($sub[0]['start_utc']===$period['start_utc']&&end($sub)['end_utc']===$period['end_utc'],'Subperiod coverage');
            foreach($sub as $j=>$s) {
                astro_contract_check($s['end_utc']>$s['start_utc'],'Positive subperiod');
                if($j) astro_contract_check($sub[$j-1]['end_utc']===$s['start_utc'],'Subperiod continuity');
            }
            if($i) astro_contract_check($periods[$i-1]['end_utc']===$period['start_utc'],'Period continuity');
        }
    }
    $other=$nak%27+1;$chart['positions'][1]['nakshatra']=$other;
    $uncertain=astro_contract_traditional($yop,$in+['moon_nakshatra'=>$other],null,1);
    astro_contract_check($uncertain['state']==='boundary-uncertain'&&$uncertain['periods']===[]&&
        $uncertain['moon_nakshatra']===null&&$uncertain['first']===null&&$uncertain['birth_balance_years']===null,'No guessed Yogini periods');
    astro_contract_check(mod_astro_calculations__yogini($chart)===['state'=>'boundary-uncertain','algorithm'=>'yogini-julian-year-v1'],'Preserve uncertain application contract');
    ++$cases;
}
astro_contract_check($cases===540&&hash_final($vhash)==='a0e0f3b6d42bf11c270f60808d664a78fee9ab4dea1ebb1fb3685bed5229a57e'&&
    hash_final($yhash)==='aa5c796135e639aa1ac43380a579a252bcf9ad578c689320eb0768602dddd744','Exact numerical reference parity');
$in=['birth_epoch'=>0,'moon_longitude'=>'0.0000000000'];
foreach(['-0.0000000001','360.0000000000','NaN','0','0.00000000000','1e-10',' 0.0000000000','00.0000000000',1] as $lon) {
    $bad=array_replace($in,['moon_longitude'=>$lon]);
    $reject(fn()=>astro_contract_traditional($vop,$bad,null,1));$reject(fn()=>astro_contract_traditional($yop,$bad+['moon_nakshatra'=>1],null,1));
}
foreach([-11676096001,13601088000,PHP_INT_MIN,PHP_INT_MAX,'0',0.0] as $epoch) {
    $bad=array_replace($in,['birth_epoch'=>$epoch]);
    $reject(fn()=>astro_contract_traditional($vop,$bad,null,1));$reject(fn()=>astro_contract_traditional($yop,$bad+['moon_nakshatra'=>1],null,1));
}
foreach([0,28,-1,'1',null] as $nak) $reject(fn()=>astro_contract_traditional($yop,$in+['moon_nakshatra'=>$nak],null,1));
$reject(fn()=>astro_contract_traditional($vop,$in+['rounds'=>10],null,1));
$reject(fn()=>astro_contract_traditional($yop,$in,null,1));
$reject(fn()=>astro_contract_traditional($vop,$in,null,2));
astro_contract_check(mod_astro_calculations__vimshottari(['profile'=>['id'=>'western-natal','zodiac'=>'tropical']])===null&&
    mod_astro_calculations__yogini(['profile'=>['id'=>'prashna','zodiac'=>'sidereal']])===null,'Period profile isolation');
$rows=astro_contract_batch($vop,[$in,array_replace($in,['moon_longitude'=>'120.0000000000'])]);
astro_contract_check(count($rows)===2&&$rows[0]===astro_contract_traditional($vop,$in,null,1),'Typed period batch');
echo "ASTRO_DASHA_PARITY=PASS cases=$cases\n";


// Reference digest from the scalar pre-optimization implementation. Check
// every representable neighbour of every division boundary, unequal D30
// boundaries, and a deterministic sample of interior angles.
{
    $units=[];$width=300000000000;
    for($sign=0;$sign<12;++$sign) {
        foreach([1,2,3,4,7,9,10,12,16,20,24,27,30,40,45,60] as $division)
            for($i=0;$i<=$division;++$i) {
                $edge=$sign*$width+intdiv($i*$width,$division);
                foreach([-1,0,1] as $delta) if($edge+$delta>=0&&$edge+$delta<12*$width) $units[$edge+$delta]=true;
            }
        foreach([5,10,12,18,20,25] as $d) foreach([-1,0,1] as $delta) $units[$sign*$width+$d*10000000000+$delta]=true;
    }
    for($i=0;$i<2048;++$i) $units[($i*137507764051)%($width*12)]=true;
    ksort($units,SORT_NUMERIC);
    $longitudes=array_map(static fn(int $u):string=>sprintf('%d.%010d',intdiv($u,10000000000),$u%10000000000),array_keys($units));
    $hash=hash_init('sha256');$count=0;
    foreach(array_chunk($longitudes,128) as $chunk) {
        $table=astro_contract_traditional('varga_table',['longitudes'=>$chunk],null,1);
        astro_contract_check($table['divisions']===[1,2,3,4,7,9,10,12,16,20,24,27,30,40,45,60]&&
            array_column($table['rows'],'longitude')===$chunk,'Prepared varga table order and division contract');
        foreach($table['rows'] as $row) {
            foreach($row['signs'] as $r) astro_contract_check($r['sign']===cms_astrology_varga_sign($row['longitude'],$r['division']),'Prepared and scalar varga parity');
            hash_update($hash,json_encode($row,JSON_THROW_ON_ERROR)."\n");++$count;
        }
    }
    astro_contract_check($count===7447&&hash_final($hash)==='2320f2d2d9a5d9fc2d98b34c1a73f8e63cb17dec1646717e80372b69f1c96229','Pre-optimization varga digest');
    foreach(['360.0000000000','NaN','0','-0.0000000001','00.0000000000','0.00000000000','1e-10',' 0.0000000000'] as $lon)
        $reject(fn()=>astro_contract_traditional('varga_table',['longitudes'=>['0.0000000000',$lon]],null,1));
    echo 'ASTRO_VARGA_PREPARED=PASS longitudes='.$count.' divisions='.($count*16)."\n";
    // Compare the UTC formatter directly to the former object-based path,
    // including negative epochs, half-second ties and a non-UTC default zone.
    $zone=date_default_timezone_get();$stamps=0;
    try {
        foreach(['UTC','Asia/Kathmandu','America/New_York'] as $z) {
            date_default_timezone_set($z);
            foreach([-11676096000,-2208988800,-86400,-1,0,1,946728000,1709251200,13601087999,18000000000] as $epoch)
                foreach([-0.51,-0.5,-0.49,0.0,0.49,0.5,0.51] as $delta) {
                    $seconds=$epoch+$delta;
                    $old=(new DateTimeImmutable('@'.(int)round($seconds)))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
                    astro_contract_check(cms_astrology_dasha_stamp($seconds)===$old,'Exact UTC period stamp');++$stamps;
                }
        }
    } finally {date_default_timezone_set($zone);}
    echo 'ASTRO_DASHA_UTC_FORMAT=PASS stamps='.$stamps."\n";
}

echo "ASTRO_MODULE_CONTRACT=PASS\n";
