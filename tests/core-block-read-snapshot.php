<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli')exit(2);
require_once dirname(__DIR__).'/system/core/api.php';
require_once dirname(__DIR__).'/system/core/db.php';
trait BlockSnapshotCount {
    public int $profileReads=0;
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {
        if($query==="SELECT payload FROM core_records WHERE space='core' AND record_key='site-profile.json'") {
            if(!$this->inTransaction())throw new LogicException('Profile read outside transaction.');
            ++$this->profileReads;
        }
        return parent::query($query,$fetchMode,...$args);
    }
}
$bridge=($argv[1]??'')==='--bridge';
if($bridge){
    require __DIR__.'/sqlite-bridge.php';
    class BlockSnapshotPDO extends CmsFixturePDO {use BlockSnapshotCount;}
    $db=new BlockSnapshotPDO();
}else{
    class BlockSnapshotPDO extends PDO {use BlockSnapshotCount;}
    $db=new BlockSnapshotPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
}
$db->exec(explode(';',file_get_contents(dirname(__DIR__).'/system/core/module-store.sql'))[0]);
$n=0;
function block_snapshot_check(bool $ok,string $label): void {
    global $n;if(!$ok)throw new LogicException($label);++$n;
}
function block_snapshot_reject(callable $fn): void {
    try{$fn();}catch(DomainException|InvalidArgumentException|JsonException|LogicException $e){++$GLOBALS['n'];return;}
    throw new LogicException('Unexpected admission.');
}
$profile=static function(string $value)use($db):void {
    $s=$db->prepare("INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('core','site-profile.json','json',?,1) ON CONFLICT(space,record_key) DO UPDATE SET payload=excluded.payload");
    $s->execute([$value]);
};
$full='{"core_blocks":["geometry","position","astronomy","astrology"]}';
$disabled='{"core_blocks":["position"]}';
$profile($full);
$ctx=CmsCoreApiContext::session($db);
$points=['ellipsoid'=>'WGS84','latitude_origin'=>'51.5','longitude_origin'=>'0','height_origin_m'=>'20',
    'direction'=>'enu_to_ecef','points_m'=>[['1','2','3'],['4','5','6']]];
$call=static fn(?array $in=null)=>cms_core_api_call('block.position.local_frame_points',$in??$points,$ctx,1);
$expected=cms_core_api_call('block.position.local_frame_points',$points,null,1);
$db->profileReads=0;
block_snapshot_check($call()===$expected&&$db->profileReads===1&&!$db->inTransaction()&&cms_core_block_read_scope()===null,
    'One profile read across nested Geometry calls; outer snapshot closed.');
$db->beginTransaction();
$db->profileReads=0;
block_snapshot_check($call()===$expected&&$db->profileReads===1&&$db->inTransaction(),'Caller owns transaction.');
$profile($disabled);$db->profileReads=0;
block_snapshot_reject($call);
block_snapshot_check($db->profileReads===1&&$db->inTransaction()&&cms_core_block_read_scope()===null,'Changed dependency selection denies next dispatch.');
$profile('{broken');$db->profileReads=0;
block_snapshot_reject($call);
block_snapshot_check($db->profileReads===1&&cms_core_block_read_scope()===null,'Malformed selection leaves no cached admission.');
$profile($full);$db->profileReads=0;
$bad=$points;$bad['points_m']=[['0','NaN','0']];
block_snapshot_reject(fn()=>$call($bad));
block_snapshot_check($db->profileReads===1&&cms_core_block_read_scope()===null,'Nested numerical failure clears scope.');
$db->profileReads=0;
block_snapshot_check($call()===$expected&&$db->profileReads===1,'Successful retry performs fresh admission.');
$profile($disabled);$db->profileReads=0;
block_snapshot_check(cms_core_service_block_state('position',$db)==='dependency_unavailable'&&$db->profileReads===1,'Direct health reads stay live.');
$db->rollBack();
$db->profileReads=0;
block_snapshot_check($call()===$expected&&$db->profileReads===1&&!$db->inTransaction(),'Rollback and next transaction see current selection.');
$profile($disabled);$db->profileReads=0;
block_snapshot_reject($call);
block_snapshot_check($db->profileReads===1&&!$db->inTransaction(),'Owned transaction closes on refusal.');
// A complete, bounded synthetic horizon exercises the actual terrain and
// spherical Geometry paths; the SQL budget is independent of sample count.
$profile($full);
$tile=['model_id'=>'snapshot-fixture','revision'=>'r1','source_sha256'=>str_repeat('a',64),'source_kind'=>'dtm',
    'horizontal_frame'=>'WGS84','vertical_reference'=>'ellipsoidal','vertical_datum'=>'WGS84-ellipsoid','grid_registration'=>'point',
    'vertical_accuracy_m'=>null,'grid'=>['latitude_south'=>'-0.25','longitude_west'=>'-0.25','latitude_step'=>'0.01',
        'longitude_step'=>'0.01','periodic_longitude'=>false,'values_m'=>array_fill(0,51,array_fill(0,51,'100'))]];
$in=['terrain'=>$tile,'observer'=>['latitude'=>'0','longitude'=>'0','height_m'=>'102'],
    'azimuths_degrees'=>array_map('strval',range(0,355,5)),'distances_m'=>array_map('strval',range(1000,16000,1000))];
$db->profileReads=0;
$r=cms_core_api_call('block.position.terrain_horizon',$in,$ctx,1);
block_snapshot_check($r['requested_samples']===1152&&$r['available_samples']===1152&&$db->profileReads===1&&cms_core_block_read_scope()===null,
    '1152 terrain samples, one site-profile SELECT.');
block_snapshot_check($r===cms_core_api_call('block.position.terrain_horizon',$in,null,1),'Snapshot does not change the terrain output.');
$report=['checks'=>$n,'samples'=>$r['available_samples'],'profile_reads'=>$db->profileReads,'sha256'=>hash('sha256',json_encode($r,JSON_THROW_ON_ERROR))];
if($bridge)echo json_encode(['passed'=>$report],JSON_THROW_ON_ERROR)."\n";
else echo 'CORE_BLOCK_READ_SNAPSHOT=PASS '.json_encode($report,JSON_THROW_ON_ERROR)."\n";
