<?php
require_once __DIR__.'/journal-source.php';
require_once __DIR__.'/government-source.php';
// Use the actual response URL when available, while retaining the configured
// source for attribution. String-only test transports remain supported.
function sps_digest_source_response($response,string $requested): array {
    if (is_string($response)) return ['body'=>$response,'url'=>$requested];
    if (!is_array($response) || !is_string($response['body'] ?? null) || !is_string($response['url'] ?? null))
        throw new RuntimeException('Неверный ответ источника.');
    return ['body'=>$response['body'],'url'=>sps_digest_source_url($response['url'])];
}
function sps_digest_read_source(string $source,string $type,?int $limit,callable $fetch,?array $state=null): array {
    $lists=[];$errors=[];$warnings=[];$fallback=null;
    if ($state!==null && !sps_digest_source_active($state,$source,$type)) return ['lists'=>[[]],'errors'=>[],'warnings'=>[],'fallback'=>null,'disabled'=>true];
    foreach (sps_digest_listing_pages($source,$state) as $page) {
        try {
            $response=sps_digest_source_response($fetch($page),$page);
            $lists[]=$type==='page'||$type==='event'
                ?sps_digest_page_parse($response['body'],$response['url'],$source,$type==='event')
                :sps_digest_read_feed($response['body'],$source,$type,$response['url']);
        } catch (Throwable $error) {$errors[]=['source'=>$page,'error'=>$error->getMessage()];}
    }
    if (!$lists && ($alternative=sps_digest_journal_fallback($source,$type,$limit))!==null) {
        try {
            $response=sps_digest_source_response($fetch($alternative),$alternative);
            $lists[]=sps_digest_crossref_parse($response['body'],$source);
            $fallback='Crossref';
            $warnings=$errors;$errors=[];
        } catch (Throwable $error) {$errors[]=['source'=>$alternative,'error'=>$error->getMessage()];}
    }
    if (!$lists && ($alternative=sps_digest_pravo_fallback($source,$type,$limit))!==null) {
        try {
            $response=sps_digest_source_response($fetch($alternative),$alternative);
            if (!sps_digest_pravo_response_url($response['url'],$source))
                throw new RuntimeException('RSS перенаправлен за пределы выбранного блока публикации.');
            $lists[]=sps_digest_pravo_records(sps_digest_parse($response['body'],$source),$source);
            $fallback='Официальный RSS';$warnings=$errors;$errors=[];
        } catch (Throwable $error) {$errors[]=['source'=>$alternative,'error'=>$error->getMessage()];}
    }
    if (!$lists) throw new RuntimeException(implode(' · ',array_map(static fn($e)=>$e['source'].': '.$e['error'],$errors)));
    return ['lists'=>$lists,'errors'=>$errors,'warnings'=>$warnings,'fallback'=>$fallback];
}
