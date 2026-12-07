<?php
// SPDX-License-Identifier: MIT
// Run with the production schema and API, never a deployment's live database.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/block-datasets.php';
$db=cms_db_connect(':memory:');
cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$n=0;function ds_check(bool $v,string $why): void {global $n;if(!$v) throw new LogicException($why);++$n;}
function ds_reject(callable $fn,string $why): void {
    try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException|JsonException $e){ds_check(true,$why);return;}
    throw new LogicException('Expected refusal: '.$why);
}
$operation='block.geometry.affine_transform';
$r=['format'=>1,'operation'=>$operation,'version'=>1,'provenance'=>['source'=>'synthetic calibration fixture','sha256'=>str_repeat('a',64)],
    'data'=>['matrix'=>[['2','0'],['0','3']],'offset'=>['4','5']],
    'probe'=>['points'=>[['1','2']],'mode'=>'forward']];
$encode=static fn(array $r):string=>json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
$bytes=$encode($r);$digest=hash('sha256',$bytes);
$review=cms_block_dataset_review($bytes,$digest);
ds_check($review['receipt']['state']==='reviewed-not-installed'&&!function_exists('cms_geometry_angle'),'Review is data-only');
ds_reject(fn()=>cms_block_dataset_review($bytes,str_repeat('0',64)),'Wrong digest');
ds_reject(fn()=>cms_block_dataset_run($db,$operation,$digest,$r['probe']),'Missing dataset');
$installed=cms_block_dataset_install($db,$bytes,$digest);
ds_check($installed['state']==='installed'&&$installed['probe_result']['points']===[['6','11']],'Production typed probe and storage');
ds_check(cms_block_dataset_install($db,$bytes,$digest)['state']==='already-installed','Idempotent install');
$a=cms_block_dataset_address($operation,$digest);
ds_check($a['space']==='private'&&cms_store_read($a,$db)===$bytes,'Existing private record store');
ds_check(cms_block_dataset_inspect($db,$operation,$digest)['available'],'Available descriptor');
$out=cms_block_dataset_run($db,$operation,$digest,['points'=>[['10','11']],'mode'=>'inverse']);
ds_check(abs((float)$out['result']['points'][0][0]-3)<1e-12&&abs((float)$out['result']['points'][0][1]-2)<1e-12,'Pinned data binding');
ds_reject(fn()=>cms_block_dataset_run($db,$operation,$digest,$r['probe']+['offset'=>['0','0']]),'No override');
foreach([['version'=>2],['operation'=>'block.geometry.normalize'],['data'=>['matrix'=>$r['data']['matrix']]],
    ['probe'=>$r['probe']+['offset'=>['0','0']]]] as $bad) {
    $b=$encode(array_replace($r,$bad));
    ds_reject(fn()=>cms_block_dataset_review($b,hash('sha256',$b)),'Incompatible envelope');
}
$bad=$r;$bad['data']['matrix']=[['1','0'],['0','0']];$bad['probe']['mode']='inverse';$b=$encode($bad);$h=hash('sha256',$b);
ds_reject(fn()=>cms_block_dataset_install($db,$b,$h),'Failed semantic probe');
ds_check(cms_store_read(cms_block_dataset_address($operation,$h),$db)===null,'Failed probe creates no record');
$profile=cms_store_address(sps_data_path('config/site-profile.json'));
cms_transaction($db,static fn(PDO $db)=>cms_store_write_inside($db,$profile,'{"core_blocks":[]}'));
ds_check(!cms_block_dataset_inspect($db,$operation,$digest)['available'],'Disabled block leaves data intact');
ds_reject(fn()=>cms_block_dataset_run($db,$operation,$digest,$r['probe']),'Disabled block refusal');
cms_transaction($db,static fn(PDO $db)=>cms_store_write_inside($db,$profile,json_encode(['core_blocks'=>cms_core_service_block_selection()],JSON_THROW_ON_ERROR)));
cms_transaction($db,static fn(PDO $db)=>cms_store_write_inside($db,$a,$bytes.' '));
ds_reject(fn()=>cms_block_dataset_inspect($db,$operation,$digest),'Corrupted record digest refused');
ds_reject(fn()=>cms_block_dataset_install($db,$bytes,$digest),'No silent repair or overwrite');
echo "CORE_BLOCK_DATASETS=PASS checks=$n\n";
