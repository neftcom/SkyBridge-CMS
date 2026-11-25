<?php
// Public Crossref metadata, scoped to the two explicitly configured journals.
function sps_digest_journal_issn(string $source): ?string {
    return match(rtrim($source,'/')) {
        'https://www.mdpi.com/rss/journal/geotechnics'=>'2673-7094',
        'https://www.mdpi.com/rss/journal/buildings'=>'2075-5309',
        default=>null
    };
}
function sps_digest_journal_fallback(string $source,string $type,?int $limit): ?string {
    $issn=sps_digest_journal_issn($source);
    if ($issn===null || !in_array($type,['auto','rss'],true)) return null;
    $rows=$limit===null?100:max(1,min(100,$limit));
    return 'https://api.crossref.org/journals/'.$issn.'/works?'.http_build_query([
        'filter'=>'type:journal-article','rows'=>$rows,'sort'=>'published','order'=>'desc',
        'select'=>'DOI,ISSN,type,title,abstract,published,published-online,published-print,resource'
    ],'','&',PHP_QUERY_RFC3986);
}
function sps_digest_mdpi_article_key(string $url): string {
    $p=parse_url(trim(html_entity_decode($url,ENT_QUOTES|ENT_HTML5,'UTF-8')));
    if (!is_array($p) || isset($p['user']) || isset($p['pass']) || !in_array(strtolower($p['scheme'] ?? ''),['https','http'],true)
        || !in_array(strtolower($p['host'] ?? ''),['www.mdpi.com','mdpi.com'],true)) return '';
    if (!preg_match('~^/((?:2673-7094|2075-5309)/[0-9]+/[0-9]+/[0-9]+)(?:/htm)?/?$~D',$p['path'] ?? '',$m)) return '';
    return 'mdpi:'.$m[1];
}
function sps_digest_doi_key($value): string {
    if (!is_string($value)) return '';
    $value=trim($value);
    $value=preg_replace('~^(?:https?://(?:dx\.)?doi\.org/|doi:\s*)~i','',$value);
    return preg_match('~^10\.3390/(?:geotechnics|buildings)[a-z0-9._-]+$~iD',$value)?'doi:'.strtolower($value):'';
}
function sps_digest_journal_date(array $item): string {
    foreach (['published-online','published','published-print'] as $field) {
        $parts=$item[$field]['date-parts'][0] ?? null;
        if (!is_array($parts) || count($parts)!==3 || !is_int($parts[0] ?? null) || !is_int($parts[1] ?? null) || !is_int($parts[2] ?? null)) continue;
        if (checkdate($parts[1],$parts[2],$parts[0])) return sprintf('%04d-%02d-%02d',$parts[0],$parts[1],$parts[2]);
    }
    return '';
}
function sps_digest_crossref_parse(string $body,string $source): array {
    $issn=sps_digest_journal_issn($source);
    if ($issn===null || strlen($body)>2097152) throw new RuntimeException('Неизвестный журнал или слишком большой ответ Crossref.');
    $response=json_decode($body,true,64,JSON_THROW_ON_ERROR);
    $items=$response['message']['items'] ?? null;
    if (($response['status'] ?? '')!=='ok' || ($response['message-type'] ?? '')!=='work-list' || !is_array($items) || !array_is_list($items))
        throw new RuntimeException('Crossref не вернул список публикаций журнала.');
    $prefix=$issn==='2673-7094'?'geotechnics':'buildings';
    $out=[];
    foreach ($items as $item) {
        if (!is_array($item) || ($item['type'] ?? '')!=='journal-article' || !is_array($item['ISSN'] ?? null) || !in_array($issn,$item['ISSN'],true)) continue;
        $doi=sps_digest_doi_key($item['DOI'] ?? null);
        if ($doi==='' || !str_starts_with($doi,'doi:10.3390/'.$prefix)) continue;
        $title=sps_digest_text($item['title'][0] ?? '',500);
        if ($title==='') continue;
        $primary=$item['resource']['primary']['URL'] ?? '';
        $key=is_string($primary)?sps_digest_mdpi_article_key($primary):'';
        $url=str_starts_with($key,'mdpi:'.$issn.'/')?'https://www.mdpi.com/'.substr($key,5):'https://doi.org/'.substr($doi,4);
        $abstract=sps_digest_text($item['abstract'] ?? '',12000);
        $out[$doi]=['url'=>$url,'title'=>$title,'source'=>$source,'date'=>sps_digest_journal_date($item),
            'kind'=>'crossref','excerpt'=>sps_digest_text($abstract,2400),'source_text'=>$abstract,
            'doi'=>substr($doi,4),'publisher_url'=>str_starts_with($key,'mdpi:'.$issn.'/')?$url:'','retrieval'=>'crossref','source_context'=>$abstract===''?'Crossref: доступны только библиографические метаданные; аннотация отсутствует.':'Crossref: доступна аннотация из метаданных, не полный текст статьи.'];
    }
    if ($items && !$out) throw new RuntimeException('Crossref вернул записи без подтвержденной принадлежности журналу.');
    return array_values($out);
}
// The old record ID is retained even if the publisher changes the link form.
// No heuristic title matching or DOI synthesis.
function sps_digest_journal_keys(array $item): array {
    $url=$item['url'] ?? '';
    if (!is_string($url)) return [];
    $keys=array_filter([sps_digest_mdpi_article_key($url),sps_digest_doi_key($url)]);
    $doi=sps_digest_doi_key($item['doi'] ?? null);
    if ($doi!=='') $keys[]=$doi;
    $publisher=$item['publisher_url'] ?? '';
    if (is_string($publisher) && ($publisherKey=sps_digest_mdpi_article_key($publisher))!=='') $keys[]=$publisherKey;
    return array_values(array_unique($keys));
}
