<?php
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/modules/astro-calculations/model.php';
require_once dirname(__DIR__).'/modules/astro-calculations/astrology/dispatch.php';
function astro_check($ok,$msg): void {if(!$ok) throw new LogicException($msg);}
function astro_reject(callable $fn,string $code): void {
    try {$fn();}catch(VedaAstroInput|VedaAstroUnavailable $e) {astro_check($e->getMessage()===$code,$code.' vs '.$e->getMessage());return;}
    throw new LogicException('Expected '.$code);
}
$input=['profile'=>'jyotish-natal','local_time'=>'2024-10-27T02:30:00','zone'=>'Europe/Amsterdam','offset'=>'+02:00','latitude'=>'52.370216','longitude'=>'4.895168','ayanamsa'=>'profile','houses'=>'profile','nodes'=>'profile'];
astro_check(mod_astro_calculations__instant($input)['utc']==='2024-10-27T00:30:00Z','Earlier repeated hour');
astro_check(mod_astro_calculations__instant(array_replace($input,['offset'=>'+01:00']))['utc']==='2024-10-27T01:30:00Z','Later repeated hour');
astro_reject(fn()=>mod_astro_calculations__instant(array_replace($input,['offset'=>''])),'ambiguous_local_time');
astro_reject(fn()=>mod_astro_calculations__instant(array_replace($input,['offset'=>'+03:00'])),'invalid_offset');
astro_reject(fn()=>mod_astro_calculations__instant(array_replace($input,['local_time'=>'2024-03-31T02:30:00','offset'=>''])),'nonexistent_local_time');
astro_reject(fn()=>mod_astro_calculations__instant(array_replace($input,['local_time'=>'2024-02-30T12:00:00'])),'invalid_time');
astro_reject(fn()=>mod_astro_calculations__instant(array_replace($input,['zone'=>'+02:00'])),'invalid_zone');
astro_reject(fn()=>mod_astro_calculations__instant(array_replace($input,['latitude'=>'91'])),'invalid_coordinates');
astro_reject(fn()=>mod_astro_calculations__instant(array_replace($input,['latitude'=>'90'])),'polar_unsupported');
astro_check(mod_astro_calculations__instant(array_replace($input,['local_time'=>'2024-01-01T10:00','zone'=>'Asia/Kolkata','offset'=>'']))['utc']==='2024-01-01T04:30:00Z','Half-hour offset');
astro_check(mod_astro_calculations__instant(array_replace($input,['local_time'=>'2024-01-01T10:00','zone'=>'UTC','offset'=>'']))['offset']==='+00:00','UTC');
astro_reject(fn()=>mod_astro_calculations__profile(array_replace($input,['profile'=>'western-horary','ayanamsa'=>'lahiri'])),'invalid_profile');
astro_reject(fn()=>mod_astro_calculations__profile(array_replace($input,['houses'=>'regiomontanus'])),'invalid_profile');
astro_check(mod_astro_calculations__mansions(0.0)===['nakshatra'=>1,'pada'=>1,'navamsa'=>1],'Origin');
astro_check(mod_astro_calculations__mansions(30.0)['navamsa']===10,'D9 Taurus starts Capricorn');
astro_check(mod_astro_calculations__mansions(359.99)['pada']===4,'Last pada');
astro_check(mod_astro_calculations__sign(360.0)===1,'Angle wrap');
$provider=new class implements VedaAstroEphemeris {
    public function sample(array $instant,array $profile): array {
        $b=[];foreach(mod_astro_calculations__bodies() as $i=>$id) $b[$id]=['longitude'=>10.0+20.0*$i,'latitude'=>0.0,'speed'=>1.0];
        $b['north-node']=['longitude'=>350.0,'latitude'=>0.0,'speed'=>-0.05];
        $b['south-node']=['longitude'=>170.0,'latitude'=>0.0,'speed'=>-0.05];
        $cusps=[];for($i=1;$i<=12;++$i) $cusps[$i]=mod_astro_calculations__angle(65.0+30.0*($i-1));
        return ['provider'=>'synthetic-domain-fixture-not-astronomy','version'=>'fixture','commit'=>str_repeat('a',40),
            'data_sha256'=>str_repeat('b',64),'frame'=>'apparent-geocentric-true-ecliptic-of-date','jd_tt'=>2460610.5,'jd_ut1'=>2460610.499,
            'ayanamsa'=>$profile['zodiac']==='sidereal'?24.0:0.0,'ayanamsa_rate'=>$profile['zodiac']==='sidereal'?0.00004:0.0,
            'ascendant'=>65.0,'midheaven'=>340.0,'cusps'=>$cusps,'positions'=>$b];
    }
};
$a=mod_astro_calculations__chart($input,$provider);
astro_check($a['ascendant']==='41.0000000000'&&$a['cusps'][0]['longitude']==='30.0000000000','Sidereal whole-sign uses sidereal ASC');
astro_check($a['positions'][0]['longitude']==='346.0000000000'&&$a['positions'][0]['house']===11,'Sidereal wrap and house');
astro_check($a['positions'][10]['retrograde']&&$a['lunar']['tithi']===2,'Node motion and lunar index');
astro_check($a['sha256']===mod_astro_calculations__chart($input,$provider)['sha256'],'Stable receipt');
$b=mod_astro_calculations__chart(array_replace($input,['profile'=>'western-horary']),$provider);
astro_check($b['profile']['zodiac']==='tropical'&&$b['profile']['houses']==='regiomontanus'&&$b['positions'][0]['navamsa']===null,'Independent tropical profile');
astro_check($b['sha256']!==$a['sha256']&&$b['lunar']['tithi']===null,'Distinct calculation conventions');
echo "ASTRO_MODEL_DOMAIN_FIXTURE=PASS\n";

// Typed aspect boundary for scalar regression examples, not a second solver.
function astro_test_aspect_pair(float $left,float $right,?float $speed,string $profile='major',?int $only=null): ?array {
    $r=mod_astro_calculations__astrology_dispatch('longitude_aspect_pairs',['profile'=>$profile,'pairs'=>[
        ['left'=>sprintf('%.17H',$left),'right'=>sprintf('%.17H',$right),
            'relative_speed'=>$speed===null?null:sprintf('%.17H',$speed)]]],1)['rows'][0]??null;
    if($r===null||($only!==null&&$r['aspect']!==$only)) return null;
    unset($r['index']);return $r;
}

// Exact unrounded-cusp chart/snapshot matrix verified against f1d556fe
// by CI 47765101155. No historical implementation is needed in runtime.
// tzdb version is environmental provenance, not a sector result. Preserve
// the historical exact snapshot test by normalizing only fixture copies to
// its original 0.system label, after validating the real chart receipts.
$sectorSnapshotActualHash=hash('sha256',json_encode([$a,$b],JSON_THROW_ON_ERROR));
$sectorSnapshot=[$a,$b];
foreach($sectorSnapshot as &$chart) {
    astro_check($chart['input']['tzdb']===timezone_version_get(),'Actual tzdb provenance');
    $receipt=$chart['sha256'];unset($chart['sha256']);
    astro_check(hash_equals($receipt,hash('sha256',json_encode($chart,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))),'Exact chart receipt');
    $chart['input']['tzdb']='0.system';
    $chart['sha256']=hash('sha256',json_encode($chart,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}
unset($chart);
$sectorSnapshotHash=hash('sha256',json_encode($sectorSnapshot,JSON_THROW_ON_ERROR));
echo "ASTRO_SECTOR_ACTUAL_HASH=".$sectorSnapshotActualHash." tzdb=".timezone_version_get()."\n";
astro_check($sectorSnapshotHash==='92296d5eab58d522be7afef17cd2fbe231bce32e2fed5c1af20b4aad78fcae32','Circular sector pre-extraction exact snapshot hash');
echo "ASTRO_SECTOR_SNAPSHOT_HASH=".$sectorSnapshotHash."\n";
