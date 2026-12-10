<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/scheduler.php';
require_once __DIR__.'/access.php';
require_once dirname(__DIR__).'/storage/pdf-selection.php';

// Owner-only internal, local and recomputable operation. Never a public
// account background action, AI task, external delivery or recurring job.
const CMS_DOCUMENT_PREPARE_OPERATION='document.pdf.prepare';
function cms_document_prepare_owner(PDO $db,int $actor): void {
    cms_scheduler_transaction($db);
    if ($actor<1||!cms_access_owner($db,$actor)||!cms_access_current($db,$actor)) throw new DomainException('Document preparation denied.');
}
function cms_document_prepare_source($s): array {
    if (!is_array($s)||count($s)!==5||array_diff(array_keys($s),['address','version','revision','sha256','bytes'])||
        !is_string($s['address']??null)||!preg_match('/^[a-f0-9]{32}\.pdf$/D',$s['address'])||
        !is_string($s['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$s['sha256'])) throw new InvalidArgumentException('Invalid PDF source.');
    foreach(['version','revision','bytes'] as $k) if (!is_int($s[$k]??null)||$s[$k]<1) throw new InvalidArgumentException('Invalid PDF revision.');
    if ($s['bytes']>sps_derived_cache_policy('pdf-raster')['max_bytes']) throw new DomainException('PDF exceeds local raster processor budget.');
    return ['address'=>$s['address'],'version'=>$s['version'],'revision'=>$s['revision'],'sha256'=>$s['sha256'],'bytes'=>$s['bytes']];
}
function cms_document_prepare_live_inside(PDO $db,int $actor,string $address): array {
    cms_document_prepare_owner($db,$actor);
    $row=cms_media_record_by_address($db,$address);
    if (!$row||$row['mime']!=='application/pdf') throw new DomainException('PDF source unavailable.');
    $source=cms_document_prepare_source(['address'=>$address,'version'=>(int)$row['head_version'],'revision'=>(int)$row['revision'],
        'sha256'=>$row['sha256'],'bytes'=>(int)$row['bytes']]);
    $descriptor=sps_derived_cache_descriptor($row,$address,'pdf-raster');
    if ($descriptor===null) throw new DomainException('PDF source unavailable.');
    return compact('row','source','descriptor');
}
function cms_document_prepare_plan_validate($plan): array {
    if (!is_array($plan)||count($plan)!==4||array_diff(array_keys($plan),['schema','source','page_count','ranges'])||
        ($plan['schema']??null)!==1||!is_int($plan['page_count']??null)) throw new InvalidArgumentException('Invalid document preparation plan.');
    return ['schema'=>1,'source'=>cms_document_prepare_source($plan['source']??null),'page_count'=>$plan['page_count'],
        'ranges'=>cms_pdf_page_ranges_validate($plan['ranges']??null,$plan['page_count'])];
}
// CLI-only planning. Actual page count comes from the verified original,
// not a user assertion or the optional flattened search derivative.
function cms_document_prepare_plan(PDO $db,int $actor,string $site,string $address,string $selection): array {
    if (PHP_SAPI!=='cli') throw new DomainException('CLI document preparation only.');
    $live=cms_transaction($db,static function(PDO $db)use($actor,$site,$address): array {
        $live=cms_document_prepare_live_inside($db,$actor,$address);
        return ['source'=>$live['source'],'path'=>cms_media_materialize($db,$live['row'],$site)];
    });
    try {
        if ((new finfo(FILEINFO_MIME_TYPE))->file($live['path'])!=='application/pdf') throw new DomainException('Invalid PDF bytes.');
        $count=cms_pdf_info_pages($live['path']);
        if ($count===null) throw new DomainException('PDF page count unavailable.');
        return cms_document_prepare_plan_validate(['schema'=>1,'source'=>$live['source'],'page_count'=>$count,'ranges'=>cms_pdf_page_ranges($selection,$count)]);
    } finally {CmsMediaProjections::release($live['path']);}
}
function cms_document_prepare_authorize_inside(PDO $db,int $actor,array $plan): array {
    $live=cms_document_prepare_live_inside($db,$actor,$plan['source']['address']);
    if ($live['source']!==$plan['source']) throw new DomainException('PDF source changed.');
    return $live;
}
function cms_document_prepare_row_plan(array $row): array {
    if (($row['operation']??null)!==CMS_DOCUMENT_PREPARE_OPERATION||$row['actor_id']===null||(int)$row['repeat_seconds']!==0)
        throw new DomainException('Invalid document preparation job.');
    return cms_document_prepare_plan_validate(json_decode($row['input_json'],true,16,JSON_THROW_ON_ERROR));
}
function cms_document_prepare_progress(array $plan,int $ready,?string $issue=null): array {
    $total=cms_pdf_page_ranges_total($plan['ranges']);
    if ($ready<0||$ready>$total||!in_array($issue,[null,'busy','unavailable','failed','unsupported','changed','error'],true)||($ready===$total&&$issue!==null))
        throw new DomainException('Invalid document preparation progress.');
    return ['schema'=>1,'total'=>$total,'ready'=>$ready,'remaining'=>$total-$ready,
        'last_page'=>$ready===0?null:cms_pdf_page_ranges_at($plan['ranges'],$ready-1),
        'next_page'=>cms_pdf_page_ranges_at($plan['ranges'],$ready),'issue'=>$issue];
}
function cms_document_prepare_row_progress(array $row,array $plan): array {
    if ($row['last_result_json']===null) return cms_document_prepare_progress($plan,0);
    $v=json_decode($row['last_result_json'],true,16,JSON_THROW_ON_ERROR);
    if (!is_array($v)||!is_int($v['ready']??null)) throw new DomainException('Invalid document preparation progress.');
    $p=cms_document_prepare_progress($plan,$v['ready'],$v['issue']??null);
    if ($v!==$p) throw new DomainException('Document preparation progress changed.');
    return $p;
}
function cms_document_prepare_enqueue(PDO $db,int $actor,string $key,array $plan,int $now): array {
    if (PHP_SAPI!=='cli') throw new DomainException('CLI document preparation only.');
    return cms_document_prepare_enqueue_authorized($db,$actor,$key,$plan,$now);
}
// Internal writer for CLI plans and validated retries only. Never accept a
// browser-supplied plan or page count. Recheck owner and source in the write.
function cms_document_prepare_enqueue_authorized(PDO $db,int $actor,string $key,array $plan,int $now): array {
    return cms_transaction($db,static fn(PDO $db)=>cms_document_prepare_enqueue_inside($db,$actor,$key,$plan,$now));
}
// Caller owns the transaction, including inspection-to-preparation handoff.
function cms_document_prepare_enqueue_inside(PDO $db,int $actor,string $key,array $plan,int $now): array {
    cms_scheduler_transaction($db);
    if ($now<1||$now>=PHP_INT_MAX) throw new InvalidArgumentException('Invalid scheduling time.');
    $plan=cms_document_prepare_plan_validate($plan);
    cms_scheduler_key($key);cms_database_reserve_writer($db,'scheduler');
    cms_document_prepare_authorize_inside($db,$actor,$plan);
    $json=json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    $old=cms_query($db,'SELECT execute_at FROM core_scheduled_operations WHERE actor_id=? AND request_key=?',[$actor,$key])->fetchColumn();
    $at=$old===false?$now+1:(int)$old;
    $r=cms_scheduler_reserve_inside($db,$actor,$key,CMS_DOCUMENT_PREPARE_OPERATION,$json,$at,$now,0,
        static fn()=>cms_document_prepare_authorize_inside($db,$actor,$plan));
    return cms_scheduler_model($r['row'])+['created'=>$r['created'],'plan'=>$plan,'progress'=>cms_document_prepare_row_progress($r['row'],$plan)];
}
function cms_document_prepare_list(PDO $db,int $actor,int $offset=0): array {
    if ($offset<0||$offset>PHP_INT_MAX-25) throw new InvalidArgumentException('Invalid job list offset.');
    return cms_transaction($db,static function(PDO $db)use($actor,$offset): array {
        cms_document_prepare_owner($db,$actor);
        $rows=cms_query($db,'SELECT * FROM core_scheduled_operations WHERE actor_id=? AND operation IN (?,?) ORDER BY created_at DESC,job_id DESC LIMIT 26 OFFSET ?',
            [$actor,CMS_DOCUMENT_PREPARE_OPERATION,'document.pdf.inspect',$offset])->fetchAll();
        $more=count($rows)>25;if ($more) array_pop($rows);$items=[];
        foreach($rows as $row) {
            if ($row['operation']==='document.pdf.inspect') {require_once __DIR__.'/document-inspect-job.php';$items[]=cms_document_inspect_model($row);continue;}
            $plan=cms_document_prepare_row_plan($row);
            $items[]=cms_scheduler_model($row)+['plan'=>$plan,'progress'=>cms_document_prepare_row_progress($row,$plan)];
        }
        return compact('items','more');
    });
}
// A failed local step is resumed as a new explicit submission of the
// unfinished suffix. The original terminal job and its receipt remain intact.
function cms_document_prepare_retry(PDO $db,int $actor,string $job,int $revision,string $key,int $now): array {
    if (PHP_SAPI!=='cli') throw new DomainException('CLI document preparation only.');
    return cms_document_prepare_retry_authorized($db,$actor,$job,$revision,$key,$now);
}
function cms_document_prepare_retry_authorized(PDO $db,int $actor,string $job,int $revision,string $key,int $now): array {
    $plan=cms_transaction($db,static function(PDO $db)use($actor,$job,$revision): array {
        cms_document_prepare_owner($db,$actor);cms_scheduler_key($job);
        $row=cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=? AND actor_id=? AND operation=?',[$job,$actor,CMS_DOCUMENT_PREPARE_OPERATION])->fetch();
        if (!$row||$row['state']!=='denied'||(int)$row['revision']!==$revision) throw new DomainException('Failed document job unavailable or changed.');
        $plan=cms_document_prepare_row_plan($row);$p=cms_document_prepare_row_progress($row,$plan);
        if ($p['next_page']===null||$p['issue']===null||$p['issue']==='changed') throw new DomainException('A new source selection is required.');
        cms_document_prepare_authorize_inside($db,$actor,$plan);
        $plan['ranges']=cms_pdf_page_ranges_remaining($plan['ranges'],$p['ready']);return $plan;
    });
    return cms_document_prepare_enqueue_authorized($db,$actor,$key,$plan,$now);
}
function cms_document_prepare_control(PDO $db,int $actor,string $job,int $revision,int $now,string $action): array {
    if (PHP_SAPI!=='cli') throw new DomainException('CLI document preparation only.');
    return cms_document_prepare_control_authorized($db,$actor,$job,$revision,$now,$action);
}
// Called by the CLI or the authenticated owner controller after POST/CSRF.
function cms_document_prepare_control_authorized(PDO $db,int $actor,string $job,int $revision,int $now,string $action): array {
    return cms_transaction($db,static function(PDO $db)use($actor,$job,$revision,$now,$action): array {
        cms_document_prepare_owner($db,$actor);cms_scheduler_key($job);
        if (cms_query($db,'SELECT 1 FROM core_scheduled_operations WHERE job_id=? AND actor_id=? AND operation IN (?,?)',[$job,$actor,CMS_DOCUMENT_PREPARE_OPERATION,'document.pdf.inspect'])->fetchColumn()===false)
            throw new DomainException('Document preparation job unavailable.');
        return cms_scheduler_control($db,$actor,$job,$revision,$now,$action,true);
    });
}
