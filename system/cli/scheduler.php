<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/core/db.php';
require_once DR.'/system/core/scheduler.php';
require_once DR.'/system/classes/Module.dat';
require_once DR.'/system/site-maintenance.php';
require_once DR.'/system/content-backup.php';
try {
    $action=$argv[1]??'';$integer=static function($v,int $min): int {
        $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min]]);
        if ($n===false) throw new InvalidArgumentException('Invalid numeric argument.');
        return $n;
    };
    if (!match($action) {'run'=>$argc===2||$argc===3,'system-list'=>$argc===2,'system-set'=>$argc===5,'system-pause'=>$argc===4,'title-repair-queue'=>($argc===4||$argc===5)&&$argv[$argc-1]==='--approve','pending'=>$argc===2||$argc===3,'document-prepare'=>$argc===4||$argc===5,'document-list'=>$argc===2||$argc===3,'document-vision-preview'=>$argc===8,'ai-usage'=>$argc===3,
        'document-pause','document-resume','document-cancel'=>$argc===4,'document-retry'=>$argc===4||$argc===5,default=>false})
        throw new InvalidArgumentException('Usage: scheduler.php run [seconds] | system-list | system-set OP PERIOD REVISION | system-pause OP REVISION | title-repair-queue REVISION [AFTER] --approve | pending [age] | ai-usage SUBJECT | document-prepare MEDIA-ID.pdf PAGES [REQUEST-KEY] | document-list [offset] | document-vision-preview JOB REVISION CURRENCY ESTIMATE-PER-PAGE-MICROS MAX-ESTIMATE-MICROS MAX-REQUESTS | document-pause|document-resume|document-cancel JOB REVISION | document-retry JOB REVISION [REQUEST-KEY]');
    sps_maintenance_gate();sps_storage_assert_layout();
    if (!cms_db_exists()) throw new RuntimeException('Database not initialized.');
    $schema=sps_storage_lock(dirname(cms_db_path()).'/schema.lock',$action==='title-repair-queue',false,true);
    try {
        $backup=sps_backup_lock(false);
        try {
            $db=cms_db();$now=time();
            if ($action==='system-list') $result=cms_scheduler_system_list($db);
            elseif ($action==='pending') $result=cms_external_open_attempts($db,$now-$integer($argv[2]??180,0));
            elseif ($action==='ai-usage') {
                require_once DR.'/system/core/ai-usage-receipts.php';
                $observation=cms_ai_usage_observation_open($db,cms_owner_id($db)??0,$argv[2]);
                $result=['response_observed'=>$observation!==null,'billing_verified'=>false,'observation'=>$observation];
            }
            elseif (str_starts_with($action,'document-')) {
                require_once DR.'/system/core/document-prepare-job.php';$actor=cms_owner_id($db)??0;
                if ($action==='document-prepare') {
                    $plan=cms_document_prepare_plan($db,$actor,DR,$argv[2],$argv[3]);
                    $result=cms_document_prepare_enqueue($db,$actor,$argv[4]??bin2hex(random_bytes(16)),$plan,time());
                } elseif ($action==='document-vision-preview') {
                    require_once DR.'/system/core/site-editor/document-vision-batch-plan.php';
                    $budget=['currency'=>$argv[4],'estimate_per_page_micros'=>$integer($argv[5],1),
                        'max_estimated_micros'=>$integer($argv[6],1),'max_requests'=>$integer($argv[7],1)];
                    $plan=cms_document_vision_batch_preview($db,$actor,$argv[2],$integer($argv[3],1),cms_document_vision_current_access(),$budget);
                    $result=cms_document_vision_batch_summary($plan);
                } elseif ($action==='document-list') $result=cms_document_prepare_list($db,$actor,$integer($argv[2]??0,0));
                elseif ($action==='document-retry') $result=cms_document_prepare_retry($db,$actor,$argv[2],$integer($argv[3],1),$argv[4]??bin2hex(random_bytes(16)),time());
                else $result=cms_document_prepare_control($db,$actor,$argv[2],$integer($argv[3],1),$now,substr($action,9));
            }
            elseif ($action==='system-set') $result=cms_transaction($db,static fn(PDO $db)=>cms_scheduler_system_set_inside($db,$argv[2],$integer($argv[3],1),$integer($argv[4],0),$now));
            elseif ($action==='title-repair-queue') $result=cms_scheduler_title_repair_enqueue($db,$integer($argv[2],0),$argc===5?$argv[3]:null);
            elseif ($action==='system-pause') $result=cms_transaction($db,static fn(PDO $db)=>cms_scheduler_system_pause_inside($db,$argv[2],$integer($argv[3],1),$now));
            else {
                $deadline=hrtime(true)/1e9+$integer($argv[2]??30,1);
                cms_transaction($db,static fn(PDO $db)=>cms_scheduler_system_defaults_inside($db,$now));
                $result=['completed'=>0,'denied'=>0,'retry'=>0,'stale'=>0,'yielded'=>0];
                // Account commands and system pollers now use one durable
                // queue. Yield lets other due tasks run before the next item.
                while (hrtime(true)/1e9<$deadline) {
                    $claim=cms_transaction($db,static fn(PDO $db)=>cms_scheduler_claim($db,time(),60));
                    if ($claim===null) break;
                    ++$result[cms_scheduler_run_claim($db,$claim['job_id'],$claim['lease_token'])];
                }
                $failed=$result['retry']>0||$result['denied']>0;
            }
            echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE).PHP_EOL;
        } finally {fclose($backup);}
    } finally {fclose($schema);}
} catch(Throwable $e) {fwrite(STDERR,"Scheduler operation not completed. ".$e->getMessage().PHP_EOL);exit(1);}
exit(!empty($failed)?1:0);
