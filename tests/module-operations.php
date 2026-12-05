<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/module-health.php';
require_once dirname(__DIR__).'/system/backup-retention.php';
require_once dirname(__DIR__).'/system/media-list-view.php';
$n=0;function check_ops($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$registry=require dirname(__DIR__).'/system/module-registry.php';
check_ops(sps_module_registry_errors($registry)===[],'deployed registry contract');
$graph=['a'=>['requires'=>['b']],'b'=>['requires'=>['c']],'c'=>[],'d'=>['requires'=>['gone']]];
$health=array_fill_keys(array_keys($graph),['state'=>'ready','installed'=>true,'requested'=>true]);
$health['c']['state']='off';$health['c']['requested']=false;
$impact=sps_module_dependency_health($graph,$health);
check_ops($impact['a']['state']==='incomplete'&&$impact['a']['dependency_error']&&$impact['b']['dependency_error']&&$impact['c']['state']==='off','foreign declarations invalid without cascading to independent peer');
check_ops($impact['d']['dependency_error']&&isset($impact['d']['needs']['gone']),'missing dependency visible');
$bad=$registry;$bad['file_manager']['relations']['missing']='bad';
check_ops(count(sps_module_registry_errors($bad))===1,'unknown relationship rejected');
$bad=$registry;$bad['site-editor']['technical_routes']['ai']=$registry['file_manager']['technical_routes']['storage'];
check_ops(count(sps_module_registry_errors($bad))===1,'duplicate settings route');
$bad=$registry;$bad['news-digest']['health_files'][]='system/../private';
check_ops(count(sps_module_registry_errors($bad))===1,'invalid health file path');
$bad=$registry;$bad['telegram']['relations']['contact-inbox']='peer';
check_ops(count(sps_module_registry_errors($bad))===1,'cross-module registry relation rejected');
$bad=$registry;$bad['telegram']['health_files'][]='modules/contact-inbox/delivery.php';
check_ops(count(sps_module_registry_errors($bad))===1,'foreign module file requirement rejected');
$def=['title'=>'Fixture','group'=>'Test','optional'=>true,'relations'=>[],'health_files'=>['system/a.php'],'extensions'=>['curl']];
$yes=static fn()=>true;$no=static fn()=>false;$empty=static fn()=>[];
$row=static fn($installed,$requested,$handlers,$file,$ext)=>sps_module_health_one('fixture',$def,$installed,$requested,$handlers,$file,$ext);
check_ops($row($yes,$yes,$empty,$yes,$yes)['state']==='ready','local readiness');
check_ops($row($no,$yes,$empty,$yes,$yes)['state']==='missing','missing module distinct');
check_ops($row($yes,$no,$empty,$yes,$yes)['state']==='off','disabled module distinct');
check_ops($row($yes,$yes,static fn()=>['modules/fixture/admin.php'],$yes,$yes)['state']==='incomplete','missing hook');
check_ops($row($yes,$yes,$empty,$no,$yes)['missing']===['system/a.php'],'support file');
check_ops($row($yes,$yes,$empty,$yes,$no)['state']==='degraded','missing PHP extension');
check_ops($row($yes,static function(){throw new RuntimeException('fixture');},$empty,$yes,$yes)['state']==='state-error','state read failure');
$ids=['2026-11-28','2026-11-27','2026-11-26','2026-11-28-s2','2026-11-27-s2','2026-11-26-s2','2026-11-25-s1'];
check_ops(sps_backup_retention_candidates($ids,'2026-11-28-s2',1)===['2026-11-27-s2','2026-11-26-s2'],'partial scope does not prune full backups');
check_ops(sps_backup_retention_candidates($ids,'2026-11-28',2)===['2026-11-26'],'full scope retention');
check_ops(sps_backup_retention_candidates($ids,'2026-11-28',0)===[],'unlimited retention');
try {sps_backup_retention('-1');throw new LogicException('invalid retention');} catch(InvalidArgumentException $expected) {check_ops(true,'invalid retention rejected');}
$rows=[['name'=>'docs','directory'=>true,'size'=>0,'modified'=>9],['name'=>'a.pdf','directory'=>false,'size'=>50,'modified'=>1],
    ['name'=>'b.PDF','directory'=>false,'size'=>100,'modified'=>3],['name'=>'cover.webp','directory'=>false,'size'=>200,'modified'=>2],
    ['name'=>'backup.zip','directory'=>false,'size'=>400,'modified'=>4]];
$opts=sps_media_view_options(['type'=>'documents','order'=>'size-desc','ext'=>'PDF','size'=>'25']);
check_ops($opts===['type'=>'documents','order'=>'size-desc','ext'=>'pdf','size'=>25],'normalized view options');
$list=sps_media_view_apply($rows,$opts);
check_ops(array_column($list,'name')===['docs','b.PDF','a.pdf'],'folders stay navigable and size sort');
check_ops(sps_media_view_summary($list)===['files'=>2,'folders'=>1,'bytes'=>150,'extensions'=>['pdf'=>2]],'filtered size totals');
check_ops(array_column(sps_media_view_apply($rows,sps_media_view_options(['type'=>'archives'])),'name')===['docs','backup.zip'],'archive filter');
check_ops(array_column(sps_media_view_apply($rows,sps_media_view_options(['type'=>'folders'])),'name')===['docs'],'folder filter');
check_ops(sps_media_view_options(['type'=>[],'order'=>'bad','ext'=>'../pdf','size'=>0])===['type'=>'all','order'=>'name','ext'=>'','size'=>8],'invalid view controls normalized');
check_ops(sps_media_view_return(['return_q'=>'a & b','return_type'=>'images','return_order'=>'size-desc','return_ext'=>'PNG','return_page'=>'3','return_size'=>'25','return_url'=>'https://example.test'])===['q'=>'a & b','page'=>3,'type'=>'images','order'=>'size-desc','ext'=>'png','size'=>25],'row action preserves allowed view state');
check_ops(sps_media_view_return(['return_q'=>[],'return_page'=>'-1','return_size'=>'999','return_type'=>'invalid'])===['q'=>'','page'=>1,'type'=>'all','order'=>'name','ext'=>'','size'=>8],'invalid row view state rejected');
check_ops(count($rows)===5,'view does not mutate rows');
echo "PASS: $n registry, module health, backup retention and file view checks.\n";
