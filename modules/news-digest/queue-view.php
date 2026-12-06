<?php
require_once __DIR__.'/queue-state.php';
require_once __DIR__.'/drafts.php';
require_once dirname(__DIR__,2).'/system/core/query-page.php';
function sps_digest_queue_exclusion(array $item,string $id,array $head,array $blocked,string $profile): string {
    if (isset($blocked[$id])) return cms_mt('news-digest','duplicate_item');
    if (($reason=sps_digest_filter_reason($item,$head))!=='') return $reason;
    if (($item['kind']??'')==='event') return sps_digest_event_inactive($item,date('Y-m-d'))?cms_mt('news-digest','event_inactive'):'';
    if (!sps_digest_ai_allowed($item,$head)) return cms_mt('news-digest','manual_no_ai');
    if (!sps_digest_manual($item)&&($item['review']['profile']??'')===$profile&&!sps_digest_review_supported($item)) return cms_mt('news-digest','no_match');
    return '';
}
// Exact live classification, compact sorting keys, one page of full bodies.
// Settings, prompt revisions, duplicate ranking and rows use one snapshot.
function sps_digest_queue_page(PDO $db,string $filter,int $number,int $size=20): array {
    $read=static function(PDO $db)use($filter,$number,$size): array {
        $head=sps_digest_header($db);$context=sps_digest_queue_context($db,$head);$blocked=$context['blocked'];
        $profile=sps_digest_profile($head['topics'],sps_ai_prompt('digest'),$head);$draftRevision=sps_ai_prompt('digest-draft')['revision'];
        $ready=static fn($item)=>($item['kind']??'')==='event'?sps_digest_source_ready($item,$head):sps_digest_draft_current($item,$head,$profile,$draftRevision);
        $exclude=static fn($item,$id)=>sps_digest_queue_exclusion($item,$id,$head,$blocked,$profile);
        $counts=['pending'=>0,'ready'=>0,'transferred'=>0,'dismissed'=>0,'excluded'=>0];$keys=[];
        if(!isset($counts[$filter])||$size<1) throw new InvalidArgumentException('Invalid digest queue page.');
        foreach(sps_digest_items($db,$head) as $id=>$item) {
            [$stage,$reason]=sps_digest_queue_classify($id,$item,$context['receipts'],$ready,$exclude);++$counts[$stage];
            if($stage===$filter) $keys[$id]=sps_digest_queue_sort_key($item);
        }
        $keys=sps_digest_sort_queue($keys,$head['sort_order']);$window=cms_page_window(count($keys),$number,$size);
        $ids=array_slice(array_keys($keys),$window['offset'],$size);$loaded=iterator_to_array(sps_digest_items($db,$head,$ids),true);$items=[];
        foreach($ids as $id) {$item=$loaded[$id];if($filter==='excluded')$item['exclusion_reason']=$exclude($item,$id);$items[$id]=$item;}
        return ['head'=>$head,'items'=>$items,'counts'=>$counts,'receipts'=>sps_digest_receipts($db,$ids),'blocked'=>array_intersect_key($blocked,$items),
            'profile'=>$profile,'draft_revision'=>$draftRevision,'number'=>$window['number'],'pages'=>$window['pages']];
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
