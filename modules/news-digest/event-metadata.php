<?php
// Read published schema.org metadata as data, without running source scripts.
function sps_digest_event_url_allowed(string $url,string $page): bool {
    $host=strtolower(parse_url($page,PHP_URL_HOST) ?? '');
    if (in_array($host,['nelin.ru','www.nelin.ru'],true))
        return preg_match('~^/webinars/[a-zA-Z0-9_&-]+/?$~D',rawurldecode(parse_url($url,PHP_URL_PATH) ?? ''))===1;
    return true;
}
function sps_digest_event_metadata(string $json,string $page,string $source): array {
    if (strlen($json)>2097152) return [];
    try {$data=json_decode($json,true,48,JSON_THROW_ON_ERROR);}
    catch (JsonException $e) {return [];}
    $out=[];
    $visit=static function($node,int $depth=0) use (&$visit,&$out,$page,$source) {
        if (!is_array($node) || $depth>16) return;
        if (array_is_list($node)) {foreach ($node as $child) $visit($child,$depth+1);return;}
        $types=$node['@type'] ?? [];
        if (is_string($types)) $types=[$types];
        if (is_array($types) && array_intersect($types,['Event','BusinessEvent','EducationEvent','https://schema.org/Event','https://schema.org/BusinessEvent','https://schema.org/EducationEvent'])) {
            $raw=$node['url'] ?? ($node['@id'] ?? '');
            $url=is_string($raw)?sps_digest_page_url($raw,$page):'';
            $title=sps_digest_text($node['name'] ?? '',500);
            $status=$node['eventStatus'] ?? '';
            $status=is_string($status)?preg_replace('~^https?://schema\.org/~','',$status):'';
            $state=match($status) {'EventCancelled'=>'cancelled','EventPostponed'=>'postponed','EventScheduled','EventRescheduled'=>'scheduled',default=>''};
            $date=is_string($node['startDate'] ?? null)?sps_digest_page_date($node['startDate']):'';
            if ($url!=='' && sps_digest_event_url_allowed($url,$page) && $title!=='' && ($date!=='' || in_array($state,['cancelled','postponed'],true))) {
                $text=sps_digest_text($node['description'] ?? '',12000);
                $out[$url]=['url'=>$url,'title'=>$title,'source'=>$source,'date'=>'','event_date'=>$date,
                    'kind'=>'event','excerpt'=>sps_digest_text($text,2400),'source_text'=>$text,'retrieval'=>'json-ld'];
                if ($state!=='') $out[$url]['event_status']=$state;
            }
        }
        foreach (['@graph','itemListElement','item','mainEntity'] as $key)
            if (isset($node[$key])) $visit($node[$key],$depth+1);
    };
    $visit($data);
    return $out;
}
