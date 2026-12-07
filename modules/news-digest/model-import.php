<?php
// Internal import operations of the shared digest model.
function sps_digest_import_result(array $entries,?array $sourceSnapshot=null,?PDO $db=null): array {
    return sps_digest_change(static fn(array &$data,PDO $db)=>sps_digest_import_inside($data,$entries,$sourceSnapshot,$db),$db,sps_digest_import_selection($entries));
}
// Caller owns the existing catalogue writer transaction. The scan result and
// its operational checkpoint can be committed together with imported rows.
function sps_digest_import_inside(array &$data,array $entries,?array $sourceSnapshot=null,?PDO $db=null): array {
        if ($sourceSnapshot!==null) sps_digest_require_source($data,$sourceSnapshot[0],$sourceSnapshot[1],$sourceSnapshot[2]??null);
        $new=0;$updated=0;$inactive=0;$ids=[];$aliases=[];$skipped=0;$newIds=[];$filtered=0;$duplicates=0;
        $today=date('Y-m-d');
        $receiptIds=array_keys($data['items']);foreach($entries as $entry) $receiptIds[]=hash('sha256',$entry['url']);
        $receipts=sps_digest_receipts($db,$receiptIds);$receiptAliases=sps_digest_receipt_aliases($db,sps_digest_alias_hashes($entries));
        foreach ($data['items'] as $key=>$item) foreach (sps_digest_import_keys($item) as $alias) {
            if (!array_key_exists($alias,$aliases)) $aliases[$alias]=$key;
            elseif ($aliases[$alias]!==$key) $aliases[$alias]=null;
        }
        foreach ($entries as $entry) {
            if (sps_digest_filter_issue($entry,$data)!==null) {++$filtered;continue;}
            $id=hash('sha256',$entry['url']);
            $keys=sps_digest_import_keys($entry);
            if (isset($receipts[$id]) || sps_digest_alias_receipt($entry,$receiptAliases)) {
                // Update the observation, never the transferred content or its receipt.
                if (isset($receipts[$id],$data['items'][$id])) {
                    $before=$data['items'][$id];$after=sps_digest_source_refresh($before,$entry,time());
                    if ($before!==$after) {++$updated;$data['items'][$id]=$after;}
                }
                ++$skipped;continue;
            }
            if (!isset($data['items'][$id])) {
                $matches=[];
                foreach ($keys as $alias) {
                    if (!array_key_exists($alias,$aliases)) continue;
                    if ($aliases[$alias]===null) {++$duplicates;continue 2;}
                    $matches[$aliases[$alias]]=true;
                }
                if (count($matches)>1) {++$duplicates;continue;}
                if ($matches) {
                    $id=array_key_first($matches);
                    if (sps_digest_filter_issue($data['items'][$id],$data)!==null && ($data['items'][$id]['source'] ?? '')!==($entry['source'] ?? '')
                        && empty($data['items'][$id]['dismissed']) && empty($data['items'][$id]['editor_confirmed']) && !isset($receipts[$id]))
                        $id=hash('sha256',$entry['url']);
                    else ++$duplicates;
                }
            }
            if (isset($receipts[$id])) {++$skipped;continue;}
            $inactiveEntry=sps_digest_event_inactive($entry,$today);
            if (!isset($data['items'][$id]) && $inactiveEntry) {++$inactive;continue;}
            if (!isset($data['items'][$id])) {
                $data['items'][$id]=$entry+['added'=>time(),'dismissed'=>false,'review'=>null,'edited'=>0];
                ++$new;$newIds[$id]=true;
            } else {
                $before=$data['items'][$id];
                // A shared URL may be handed to another enabled feed only via
                // the same evidence, editorial and fallback rules as a refresh.
                $rebind=empty($before['dismissed']) && empty($before['editor_confirmed'])
                    && ($before['source'] ?? '')!==($entry['source'] ?? '')
                    && sps_digest_filter_issue($before,$data)!==null;
                $after=sps_digest_source_refresh($before,$entry,time(),$rebind);
                if ($before!==$after) {++$updated;$data['items'][$id]=$after;}
            }
            // Additional identity information does not invalidate an unchanged review.
            if (empty($data['items'][$id]['doi']) && isset($entry['doi']) && sps_digest_doi_key($entry['doi'])!=='')
                $data['items'][$id]['doi']=$entry['doi'];
            if (empty($data['items'][$id]['publisher_url']) && ($publisher=sps_digest_mdpi_article_key($entry['url']))!=='')
                $data['items'][$id]['publisher_url']='https://www.mdpi.com/'.substr($publisher,5);
            foreach (sps_digest_import_keys($data['items'][$id]) as $alias) {
                if (!array_key_exists($alias,$aliases)) $aliases[$alias]=$id;
                elseif ($aliases[$alias]!==$id) $aliases[$alias]=null;
            }
            if ($inactiveEntry || sps_digest_event_inactive($data['items'][$id],$today)) {unset($ids[$id]);++$inactive;continue;}
            $ids[$id]=true;
        }
        return ['added'=>$new,'updated'=>$updated,'inactive'=>$inactive,'ids'=>array_keys($ids),'known'=>count(array_diff_key($ids,$newIds)),'transferred'=>$skipped,'filtered'=>$filtered,'duplicates'=>$duplicates];
}
// Permissions are scoped to a stable source channel ID and delivery context.
// These are the administrator's recorded confirmations, not evidence that Telegram granted an exception.
