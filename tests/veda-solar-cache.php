<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/calculation-fixture.php';
$root=calculation_fixture_source();
require_once $root.'/system/core/block-datasets.php';
require_once $root.'/modules/veda/solar-cache.php';
$n=0;
function sc_check(bool $ok,string $label): void {global $n;++$n;if(!$ok)throw new LogicException($label);}
$scope=['identity'=>str_repeat('a',64),'now'=>1000,'valid_until'=>50000];
$query=['operation'=>'fixture','version'=>1,'viewport'=>['column_start'=>0,'column_end'=>1,'row_start'=>0,'row_end'=>1],'utc'=>1000,'distances_m'=>['25','50']];
$key=veda_solar_cache_key($scope,$query);
sc_check(veda_solar_cache_read($scope,$key)===null&&!is_dir(sps_data_path('cache/veda-solar')),'No cache directory created by read');
$value=['receipt'=>str_repeat('b',64),'rows'=>[['factor'=>'0.5']]];
$stats=veda_solar_cache_stats();$calls=0;
$produce=static function()use(&$calls,$value):array {++$calls;return $value;};
$validate=static function(array $v)use($value):array {
    if($v!==$value)throw new LogicException('Fixture validation failed');
    return $v;
};
sc_check(veda_solar_cache_resolve($scope,$query,$produce,$validate,$stats)===$value&&$stats===['hits'=>0,'computed'=>1,'stored'=>1],'Cold validated storage');
sc_check(veda_solar_cache_resolve($scope,$query,$produce,$validate,$stats)===$value&&$stats===['hits'=>1,'computed'=>1,'stored'=>1]&&$calls===1,'Warm hit avoids producer');
$dir=veda_solar_cache_dir(false);
$path=veda_solar_cache_slots($dir,$key)[0];
sc_check((fileperms($dir)&0077)===0&&(fileperms($path)&0077)===0,'Private directory and record');
foreach(['utc'=>1001,'version'=>2,'distances_m'=>['25','75'],'viewport'=>['column_start'=>1,'column_end'=>2,'row_start'=>0,'row_end'=>1]] as $k=>$v){
    $other=veda_solar_cache_key($scope,array_replace($query,[$k=>$v]));
    sc_check($other!==$key&&veda_solar_cache_read($scope,$other)===null,'Changed numerical input misses');
}
$otherScope=array_replace($scope,['identity'=>str_repeat('c',64)]);
sc_check(veda_solar_cache_key($otherScope,$query)!==$key&&veda_solar_cache_read($otherScope,veda_solar_cache_key($otherScope,$query))===null,'Different source/runtime/provider scope misses');
sc_check(veda_solar_cache_read(array_replace($scope,['now'=>999]),$key)===null,'Future entry refused');
sc_check(veda_solar_cache_read(array_replace($scope,['now'=>1000+VEDA_SOLAR_CACHE_TTL]),$key)===null,'Exact TTL expiry');
sc_check(veda_solar_cache_read(array_replace($scope,['valid_until'=>1001]),$key)===null,'Record cannot outlive current source');
try{veda_solar_cache_read(array_replace($scope,['now'=>50000]),$key);throw new LogicException('Expired source accepted');}
catch(DomainException $e){sc_check(true,'Source expiry before lookup');}
$record=veda_solar_cache_entry($path);$record['value']['rows'][0]['factor']='1';
file_put_contents($path,json_encode($record,JSON_THROW_ON_ERROR));
sc_check(veda_solar_cache_read($scope,$key)===null,'Corrupted digest rejected');
sc_check(veda_solar_cache_resolve($scope,$query,$produce,$validate,$stats)===$value&&$calls===2,'Corrupt entry recomputed');
$wrong=['receipt'=>str_repeat('d',64),'rows'=>[['factor'=>'1']]];
sc_check(veda_solar_cache_write($scope,$key,$wrong),'Synthetic structurally valid but foreign record');
sc_check(veda_solar_cache_resolve($scope,$query,$produce,$validate,$stats)===$value&&$calls===3,'Caller validation forces recomputation');
try{
    veda_solar_cache_resolve(null,$query,static fn()=>$wrong,$validate,$stats);
    throw new RuntimeException('Invalid fresh result accepted.');
}catch(LogicException $e){sc_check(true,'Invalid fresh numerical result is a failure');}
$lock=sps_storage_lock($dir.'/write.lock',true,false,true,true);
sc_check(is_resource($lock),'Existing writer lock');
try{sc_check(!veda_solar_cache_write($scope,$key,$value),'Busy writer is nonblocking bypass');}
finally{fclose($lock);}
sc_check(!veda_solar_cache_write($scope,$key,['large'=>str_repeat('x',VEDA_SOLAR_CACHE_BYTES)]),'Entry size bound');
unlink($path);symlink('/dev/null',$path);
sc_check(veda_solar_cache_read($scope,$key)===null,'Symlink never read');
sc_check(veda_solar_cache_write($scope,$key,$value)&&is_link($path)&&veda_solar_cache_read($scope,$key)===$value,'Alternate safe slot; never replace link');
unlink($path);
$keys=[];
for($i=0;$i<5;$i++){
    $k='00'.str_pad(dechex($i+10),62,'0',STR_PAD_LEFT);$keys[]=$k;
    sc_check(veda_solar_cache_write(array_replace($scope,['now'=>1100+$i]),$k,$value),'Bucket write');
}
sc_check(count(glob($dir.'/00-*.json'))===4,'Four fixed slots per bucket');
sc_check(veda_solar_cache_read(array_replace($scope,['now'=>1110]),$keys[0])===null,'Oldest bucket record evicted');
foreach(array_slice($keys,1) as $k)sc_check(veda_solar_cache_read(array_replace($scope,['now'=>1110]),$k)===$value,'Other bucket records preserved');
rename($dir,$dir.'-old');symlink($dir.'-old',$dir);
sc_check(veda_solar_cache_read($scope,$key)===null&&!veda_solar_cache_write($scope,$key,$value),'Symlinked cache root safely bypassed');
unlink($dir);rename($dir.'-old',$dir);
echo "VEDA_SOLAR_CACHE_STORAGE=PASS checks=$n private storage, atomic locks, digest, expiry, collisions, validation and fallback\n";
