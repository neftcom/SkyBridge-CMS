<?php
require_once __DIR__.'/queue-state.php';
require_once __DIR__.'/drafts.php';
require_once dirname(__DIR__,2).'/system/core/query-page.php';
// A queue scan uses issue identities; only a selected page needs text.
function sps_digest_queue_issue(array $item,string $id,array $head,array $blocked,string $profile,?array $filterIssue): ?array {
    if(isset($blocked[$id])) return ['duplicate_item'];
    if($filterIssue!==null) return $filterIssue;
    if(($item['kind']??'')==='event') return sps_digest_event_inactive($item,date('Y-m-d'))?['event_inactive']:null;
    if(!sps_digest_ai_allowed($item,$head)) return ['manual_no_ai'];
    if(!sps_digest_manual($item)&&($item['review']['profile']??'')===$profile&&!sps_digest_review_supported($item)) return ['no_match'];
    return null;
}
function sps_digest_queue_exclusion(array $item,string $id,array $head,array $blocked,string $profile): string {
    $issue=sps_digest_queue_issue($item,$id,$head,$blocked,$profile,isset($blocked[$id])?null:sps_digest_filter_issue($item,$head));
    return $issue===null?'':sps_digest_filter_issue_text($issue);
}
// Exact live classification, compact sorting keys, one page of full bodies.
// Settings, prompt revisions, duplicate ranking and rows use one snapshot.
function sps_digest_queue_page(PDO $db,string $filter,int $number,int $size=20): array {
    $read=static function(PDO $db)use($filter,$number,$size): array {
        $counts=['pending'=>0,'ready'=>0,'transferred'=>0,'dismissed'=>0,'excluded'=>0];$keys=[];$active=[];
        if(!isset($counts[$filter])||$size<1) throw new InvalidArgumentException('Invalid digest queue page.');
        $head=sps_digest_header($db);
        $profile=sps_digest_profile($head['topics'],sps_ai_prompt('digest'),$head);$draftRevision=sps_ai_prompt('digest-draft')['revision'];
        $ready=static fn($item)=>($item['kind']??'')==='event'?sps_digest_source_ready($item,$head):
            (!empty($item['draft'])&&sps_digest_draft_current($item,$head,$profile,$draftRevision));
        // Classify during the duplicate/receipt scan. Keep only status and
        // sort keys; no second full read and no retained source bodies.
        $observe=static function(string $id,array $item,bool $done,?array $issue) use(&$counts,&$keys,&$active,$filter,$head,$profile,$ready): void {
            $exclude=static fn($candidate,$candidateId)=>(sps_digest_queue_issue($candidate,$candidateId,$head,[],$profile,$issue)[0]??'');
            [$stage]=sps_digest_queue_classify($id,$item,$done?[$id=>true]:[],$ready,$exclude);
            ++$counts[$stage];
            $candidate=in_array($stage,['ready','pending'],true);
            if($candidate) $active[$id]=$stage;
            if($stage===$filter||($filter==='excluded'&&$candidate)) $keys[$id]=sps_digest_queue_sort_key($item);
        };
        $context=sps_digest_queue_context($db,$head,$observe);$blocked=$context['blocked'];
        // Duplicate exclusion takes precedence over readiness, but never
        // over a receipt or dismissal. Preserve insertion order of ties.
        foreach($active as $id=>$stage) {
            if(isset($blocked[$id])) {
                --$counts[$stage];++$counts['excluded'];
                if($filter!=='excluded') unset($keys[$id]);
            } elseif($filter==='excluded') unset($keys[$id]);
        }
        unset($active);
        $exclude=static fn($item,$id)=>sps_digest_queue_exclusion($item,$id,$head,$blocked,$profile);
        $keys=sps_digest_sort_queue_keys($keys,$head['sort_order']);$window=cms_page_window(count($keys),$number,$size);
        $ids=array_slice(array_keys($keys),$window['offset'],$size);$loaded=iterator_to_array(sps_digest_items($db,$head,$ids),true);$items=[];
        foreach($ids as $id) {$item=$loaded[$id];if($filter==='excluded')$item['exclusion_reason']=$exclude($item,$id);$items[$id]=$item;}
        return ['head'=>$head,'items'=>$items,'counts'=>$counts,'receipts'=>sps_digest_receipts($db,$ids),'blocked'=>array_intersect_key($blocked,$items),
            'profile'=>$profile,'draft_revision'=>$draftRevision,'number'=>$window['number'],'pages'=>$window['pages']];
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
