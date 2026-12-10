<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/document-prepare-job.php';

// A durable request to inspect a selected PDF. The web controller can
// reserve this local operation, but cannot supply a page count or run it.
const CMS_DOCUMENT_INSPECT_OPERATION='document.pdf.inspect';
function cms_document_inspect_selection($selection): string {
    if (!is_string($selection)||strlen($selection)>65536) throw new InvalidArgumentException('Invalid page selection.');
    if (trim($selection)==='all') return 'all';
    $ranges=cms_pdf_page_ranges($selection,2147483647);
    return implode(',',array_map(static fn(array $r): string =>$r[0]===$r[1]?(string)$r[0]:$r[0].'-'.$r[1],$ranges));
}
function cms_document_inspect_address($url): string {
    $address=cms_file_url_relative($url,'/files/','media-public');
    if (!preg_match('/^[a-f0-9]{32}\.pdf$/D',$address)||cms_media_url($address)!==$url)
        throw new InvalidArgumentException('Choose a managed PDF.');
    return $address;
}
function cms_document_inspect_input($input): array {
    if (!is_array($input)||count($input)!==3||array_diff(array_keys($input),['schema','source','selection'])||($input['schema']??null)!==1)
        throw new InvalidArgumentException('Invalid document inspection request.');
    $selection=cms_document_inspect_selection($input['selection']??null);
    if ($selection!==$input['selection']) throw new InvalidArgumentException('Noncanonical document selection.');
    return ['schema'=>1,'source'=>cms_document_prepare_source($input['source']??null),'selection'=>$selection];
}
function cms_document_inspect_row_input(array $row): array {
    if (($row['operation']??null)!==CMS_DOCUMENT_INSPECT_OPERATION||$row['actor_id']===null||(int)$row['repeat_seconds']!==0)
        throw new DomainException('Invalid document inspection job.');
    return cms_document_inspect_input(json_decode($row['input_json'],true,16,JSON_THROW_ON_ERROR));
}
// Caller is the authenticated owner controller after POST/CSRF. This
// reservation is DB-only; there is no projection or PDF subprocess here.
function cms_document_inspect_submit(PDO $db,int $actor,string $key,string $address,string $selection,int $now): array {
    if ($now<1||$now>=PHP_INT_MAX) throw new InvalidArgumentException('Invalid scheduling time.');
    cms_scheduler_key($key);$key=substr(hash('sha256','cms.document.inspect.request.v1/'.$key),0,32);
    $selection=cms_document_inspect_selection($selection);
    return cms_transaction($db,static function(PDO $db)use($actor,$key,$address,$selection,$now): array {
        cms_database_reserve_writer($db,'scheduler');
        $live=cms_document_prepare_live_inside($db,$actor,$address);
        $input=cms_document_inspect_input(['schema'=>1,'source'=>$live['source'],'selection'=>$selection]);
        $json=json_encode($input,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        $old=cms_query($db,'SELECT execute_at FROM core_scheduled_operations WHERE actor_id=? AND request_key=?',[$actor,$key])->fetchColumn();
        $r=cms_scheduler_reserve_inside($db,$actor,$key,CMS_DOCUMENT_INSPECT_OPERATION,$json,$old===false?$now+1:(int)$old,$now,0,
            static fn()=>cms_document_prepare_authorize_inside($db,$actor,$input));
        return cms_scheduler_model($r['row'])+['created'=>$r['created']];
    });
}
function cms_document_inspect_result(?string $issue,?string $child=null,?int $pages=null): array {
    if ($issue!==null) {
        if (!in_array($issue,['changed','invalid-selection','unavailable','failed','error'],true)||$child!==null||$pages!==null)
            throw new InvalidArgumentException('Invalid inspection failure.');
    } else {
        if ($child===null||$pages===null) throw new InvalidArgumentException('Missing inspection result.');
        cms_scheduler_key($child);cms_pdf_raster_page($pages);
    }
    return ['schema'=>1,'issue'=>$issue,'child_job_id'=>$child,'page_count'=>$pages];
}
function cms_document_inspect_model(array $row): array {
    $input=cms_document_inspect_row_input($row);$result=null;
    if ($row['last_result_json']!==null) {
        $v=json_decode($row['last_result_json'],true,16,JSON_THROW_ON_ERROR);
        if (!is_array($v)||$v!==cms_document_inspect_result($v['issue']??null,$v['child_job_id']??null,$v['page_count']??null))
            throw new DomainException('Inspection result changed.');
        $result=$v;
    }
    return cms_scheduler_model($row)+['stage'=>'inspect','plan'=>$input,'progress'=>['issue'=>$result['issue']??null,'next_page'=>null],
        'child_job_id'=>$result['child_job_id']??null,'page_count'=>$result['page_count']??null];
}
