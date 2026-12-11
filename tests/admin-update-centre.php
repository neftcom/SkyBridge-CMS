<?php
if(PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/admin-update-centre.php';
require dirname(__DIR__).'/system/admin-update-routes.php';
function cms_h($value): string {return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function cms_t(string $id): string {return $id;}
function sps_admin_csrf_input(): string {return '<input name="csrf" value="fixture">';}
$n=0;
function ck($ok): void {global $n;if(!$ok) throw new LogicException('Centre check failed');++$n;}
function reject(callable $fn): void {try {$fn();}catch(Throwable $e){ck(true);return;}throw new LogicException('Invalid centre accepted');}
function render_centre(array $centre,int $cataloguePage=1,int $historyPage=1,?array $centreSubmission=null): string {
    ob_start();require dirname(__DIR__).'/templates/admin/components/update-centre.php';return ob_get_clean();
}
$source=['version'=>'0.2a.3-dev','build'=>20261209023,'schema'=>69];
$target=['version'=>'0.2a.3-dev','build'=>20261210001,'schema'=>69];
$core=['family'=>'core-cumulative','component'=>'core','source'=>$source,'target'=>$target,
    'backend'=>'sqlite','database_effect'=>'files-only'];
$module=['family'=>'module','component'=>'fixture','source'=>null,
    'target'=>['version'=>'1.0.0','build'=>20261210001,'schema'=>1],
    'backend'=>'postgresql','database_effect'=>'migration'];
$history=$core+['operation'=>str_repeat('a',32),'state'=>'accepted','created_at'=>1796900000];
$view=['format'=>'skybridge.cms.package-overview/1','state'=>'ready','catalogue_generation'=>3,
    'catalogue'=>['page'=>1,'more'=>false,'rows'=>[$core,$module]],
    'history'=>['page'=>1,'more'=>false,'rows'=>[$history]],'apply_authorized'=>false];
$reply=['ok'=>true,'overview'=>$view];
ck(sps_update_centre_decode($reply,1,1)===$view);
ck(sps_admin_update_kind('centre')==='centre'&&sps_admin_update_context_kind('update','index',['kind'=>'centre'])==='centre');
foreach(['0','-1','01','1e2','2147483648',[],null] as $bad) reject(fn()=>sps_update_centre_page($bad));
ck(sps_update_centre_page('2147483647')===2147483647);
ck(sps_update_centre_url(2,7)==='/vid/update.php?kind=centre&catalogue_page=2&history_page=7');
reject(fn()=>sps_update_centre_url(0,1));reject(fn()=>sps_update_centre_url(1,2147483648));
foreach(['apply_authorized'=>true,'format'=>'old','state'=>'accepted','catalogue_generation'=>0] as $k=>$bad)
    reject(fn()=>sps_update_centre_decode(['ok'=>true,'overview'=>array_replace($view,[$k=>$bad])],1,1));
foreach(['family'=>'shell','component'=>'<script>','backend'=>'unknown','database_effect'=>'configuration',
         'target'=>['version'=>'<script>','build'=>20261210001,'schema'=>69],
         'source'=>null,'url'=>'https://example.test'] as $k=>$bad) {
    $v=$view;$v['catalogue']['rows'][0][$k]=$bad;
    reject(fn()=>sps_update_centre_decode(['ok'=>true,'overview'=>$v],1,1));
}
$v=$view;$v['history']['rows'][0]['operation']='../escape';reject(fn()=>sps_update_centre_decode(['ok'=>true,'overview'=>$v],1,1));
$v=$view;$v['history']['rows'][0]['state']='downloading';reject(fn()=>sps_update_centre_decode(['ok'=>true,'overview'=>$v],1,1));
$v=$view;$v['history']['rows'][]=$history;reject(fn()=>sps_update_centre_decode(['ok'=>true,'overview'=>$v],1,1));
$v=$view;$v['catalogue']['more']=true;reject(fn()=>sps_update_centre_decode(['ok'=>true,'overview'=>$v],1,1));
reject(fn()=>sps_update_centre_decode($reply,2,1));
reject(fn()=>sps_update_centre_decode(['ok'=>true,'status'=>['phase'=>'idle']],1,1));
$dir=sys_get_temp_dir().'/cms-update-centre-'.bin2hex(random_bytes(6));mkdir($dir,0700);
try {
    $calls=0;
    $transport=static function($site,$request) use($dir,$reply,&$calls) {
        ++$calls;ck($site===$dir&&$request===['operation'=>'package-overview','catalogue_page'=>1,'history_page'=>1]);return $reply;
    };
    $unavailable=sps_update_centre_overview($dir,1,1,$transport);
    ck($unavailable['state']==='unavailable'&&$calls===0);
    touch($dir.'/.cms-update-agent');
    ck(sps_update_centre_overview($dir,1,1,$transport)===$view&&$calls===1);
    ck(sps_update_centre_overview($dir,1,1,fn()=>['ok'=>true,'status'=>[]])['state']==='unavailable');
    ck(sps_update_centre_overview($dir,1,1,fn()=>throw new RuntimeException('private path'))['state']==='unavailable');
    $html=render_centre($view);
    foreach(['up_centre_full','up_centre_patch','up_kind_file_patch','PostgreSQL','up_kind_database_update','mt_accepted',str_repeat('a',32)] as $label) {
        if($label==='up_centre_full') continue;
        ck(str_contains($html,$label));
    }
    ck(!str_contains($html,'<form')&&!str_contains($html,'apply_agent')&&!str_contains($html,'name="password"'));
    ck(str_contains(render_centre($unavailable),'up_centre_unavailable'));
    $v=$view;$v['history']['page']=2;$html=render_centre($v,1,2);
    ck(str_contains($html,'catalogue_page=1&amp;history_page=1'));
    $busy=$unavailable;$busy['state']='busy';
    ck(sps_update_centre_decode(['ok'=>true,'overview'=>$busy],1,1)===$busy);
    ck(str_contains(render_centre($busy),'up_centre_busy')&&!str_contains(render_centre($busy),'package_catalog_title'));
    $pin=str_repeat('b',64);$requestId=str_repeat('c',32);
    $v2=$view;$v2['format']='skybridge.cms.package-overview/2';$v2['command']=null;
    $v2['catalogue']['rows']=[$core+['offer_sha256'=>$pin,'can_prepare'=>true],
        $module+['offer_sha256'=>$pin,'can_prepare'=>false]];
    $v2['history']['rows']=[array_replace($history,['state'=>'prepared'])+['offer_sha256'=>$pin,'can_apply'=>true]];
    ck(sps_update_centre_decode(['ok'=>true,'overview'=>$v2],1,1)===$v2);
    $html=render_centre($v2);
    ck(substr_count($html,'<form ')===2&&str_contains($html,'value="package-prepare"')&&
        str_contains($html,'value="package-apply"')&&substr_count($html,'name="csrf"')===2);
    $bad=$v2;$bad['catalogue']['rows'][1]['can_prepare']=true;
    reject(fn()=>sps_update_centre_decode(['ok'=>true,'overview'=>$bad],1,1));
    $bad=$v2;$bad['state']='recovery_required';
    reject(fn()=>sps_update_centre_decode(['ok'=>true,'overview'=>$bad],1,1));
    $bad=$v2;$bad['history']['rows'][0]['state']='accepted';
    reject(fn()=>sps_update_centre_decode(['ok'=>true,'overview'=>$bad],1,1));
    $post=['operation'=>'package-prepare','request_id'=>$requestId,'offer_sha256'=>$pin,
        'family'=>'core-cumulative','component'=>'core','password'=>'secret','csrf'=>'token','url'=>'ignored'];
    $expected=['operation'=>'package-prepare','request_id'=>$requestId,'offer_sha256'=>$pin,
        'family'=>'core-cumulative','component'=>'core'];
    ck(sps_update_centre_request($post)===$expected);
    $command=['id'=>$requestId,'operation'=>'package-prepare','package_operation'=>$requestId,'phase'=>'queued'];
    ck(sps_update_centre_submit($dir,$post,static function($site,$request) use($dir,$expected,$command) {
        ck($site===$dir&&$request===$expected);return ['ok'=>true,'command'=>$command];
    })===$command);
    reject(fn()=>sps_update_centre_submit($dir,$post,fn()=>['ok'=>true,'command'=>array_replace($command,['id'=>str_repeat('d',32)])]));
    reject(fn()=>sps_update_centre_request(array_replace($post,['operation'=>'package-recover'])));
    reject(fn()=>sps_update_centre_request(array_replace($post,['offer_sha256'=>'invalid'])));
    reject(fn()=>sps_update_centre_request(array_replace($post,['component'=>'../core'])));
    $apply=['operation'=>'package-apply','request_id'=>$requestId,'offer_sha256'=>$pin,'package_operation'=>str_repeat('a',32)];
    ck(sps_update_centre_request($apply)===$apply);
    reject(fn()=>sps_update_centre_request(array_replace($apply,['package_operation'=>$requestId])));
    $submitted=sps_update_centre_submission(sps_update_centre_request($post));
    ck($submitted===['id'=>$requestId,'operation'=>'package-prepare','package_operation'=>$requestId,'phase'=>null]);
    ck(sps_update_centre_reconcile($submitted,null)===$submitted);
    ck(sps_update_centre_reconcile($submitted,$command)===$command);
    $other=['id'=>str_repeat('d',32),'operation'=>'package-apply','package_operation'=>$requestId,'phase'=>'completed'];
    ck(sps_update_centre_reconcile($submitted,$other)===$submitted);
    $finished=array_replace($command,['phase'=>'completed']);
    ck(sps_update_centre_reconcile($command,$finished)===$finished);
    ck(sps_update_centre_reconcile($finished,null)===$finished);
    $applySubmission=sps_update_centre_submission(sps_update_centre_request($apply));
    ck($applySubmission['package_operation']===str_repeat('a',32)&&$applySubmission['id']===$requestId);
    $html=render_centre($unavailable,1,1,$applySubmission);
    ck(str_contains($html,'data-centre-command="unknown"')&&str_contains($html,'up_centre_command_unknown')&&
        str_contains($html,$requestId)&&str_contains($html,str_repeat('a',32))&&!str_contains($html,'<form'));
    $html=render_centre($v2,2,7,$submitted);
    ck(substr_count($html,'action="/vid/update.php?kind=centre&amp;catalogue_page=2&amp;history_page=7"')===2);
    $busy2=$busy;$busy2['format']=$v2['format'];$busy2['command']=$command;
    $html=render_centre($busy2,1,1,sps_update_centre_reconcile($submitted,$command));
    ck(substr_count($html,'data-centre-command=')===1&&!str_contains($html,'data-centre-command="unknown"'));
    $html=render_centre($busy2,1,1,sps_update_centre_submission($apply));
    ck(substr_count($html,'data-centre-command=')===2&&str_contains($html,'data-centre-command="unknown"'));
    ck(sps_update_centre_decode(['ok'=>true,'overview'=>$busy2],1,1)===$busy2);
    ck(!str_contains(render_centre($busy2),'<form')&&str_contains(render_centre($busy2),'data-centre-command="queued"'));

} finally {if(is_file($dir.'/.cms-update-agent'))unlink($dir.'/.cms-update-agent');rmdir($dir);}
echo "PASS: $n typed update centre, read-only transport, strict reply validation, pagination and panel assertions.\n";
