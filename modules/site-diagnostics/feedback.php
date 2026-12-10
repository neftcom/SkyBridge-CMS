<?php
// Local developer attachment. No network, AI call, source scan, log, URL or
// unselected evidence enters this projection. The owner reviews exact bytes.
function mod_site_diagnostics_feedback_refs($refs): array {
    if (!is_array($refs)||!array_is_list($refs)||!$refs||count($refs)>25)
        throw new InvalidArgumentException('Select between one and 25 findings.');
    $seen=[];
    foreach($refs as $ref) {
        if (!is_string($ref)||!preg_match('/^[pl]-(?:0|[1-9][0-9]*)$/D',$ref)||
            filter_var(substr($ref,2),FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])===false||isset($seen[$ref]))
            throw new InvalidArgumentException('Invalid diagnostic finding reference.');
        $seen[$ref]=true;
    }
    return $refs;
}
function mod_site_diagnostics_feedback_values(array $input,array $counts,array $flags): array {
    $out=[];
    foreach($counts as $key) if (is_int($input[$key]??null)&&$input[$key]>=0) $out[$key]=$input[$key];
    foreach($flags as $key) if (is_bool($input[$key]??null)) $out[$key]=$input[$key];
    return $out;
}
function mod_site_diagnostics_feedback_finding(array $row,string $ref,string $group): array {
    $kind=$row['kind']??null;$state=$row['status']??null;$checked=$row['checked_at']??null;
    $kinds=$group==='pages'?['page','robots','sitemap']:['image','asset','link'];
    if (!in_array($kind,$kinds,true)||!in_array($state,['warning','error','unavailable'],true)||!is_int($checked)||$checked<0)
        throw new DomainException('Finding unavailable or not an issue.');
    $reason=$row['reason']??null;
    if (!in_array($reason,['response','transport','timeout','tls','response-budget','redirect-loop','redirect-unverified','redirect-budget',
        'head-unsupported','access-or-rate','image-type-mismatch','image-type-unavailable','html-parser-unavailable','xml-parser-unavailable','not-html'],true)) $reason=null;
    $http=$row['http']??null;if (!is_int($http)||$http<100||$http>599) $http=null;
    $measurement=['http'=>$http,'reason'=>$reason]+mod_site_diagnostics_feedback_values($row,['elapsed_ms','bytes','declared_bytes'],['tls']);
    $h=is_array($row['html']??null)?$row['html']:[];
    $html=mod_site_diagnostics_feedback_values($h,['title_count','description_count','h1_count','canonical_count','hreflang_count',
        'hreflang_invalid','jsonld_count','jsonld_invalid','images','missing_alt','links_count','skipped_links','responsive_source_candidates',
        'responsive_sources_unverified','images_without_dimensions'],['canonical_matches','canonical_invalid','noindex','base_unverified']);
    foreach(['title','description','body'] as $field) if (is_array($h[$field]??null)&&is_int($h[$field]['length']??null)&&$h[$field]['length']>=0)
        $html[$field.'_length']=$h[$field]['length'];
    $headers=mod_site_diagnostics_feedback_values(is_array($row['headers']??null)?$row['headers']:[],[],
        ['csp_present','csp_report_only','trusted_types_declared','trusted_types_report_only','hsts_present','nosniff','robots_noindex']);
    $d=is_array($row['document']??null)?$row['document']:[];
    $document=match($kind) {
        'robots'=>mod_site_diagnostics_feedback_values($d,['sitemap_directives'],['blanket_disallow_candidate']),
        'sitemap'=>mod_site_diagnostics_feedback_values($d,['entries','invalid_locations'],['xml']),
        'image'=>mod_site_diagnostics_feedback_values($d,['declared_size_bytes'],['image_mime']),
        default=>[]
    };
    if ($kind==='sitemap'&&in_array($d['root']??null,['urlset','sitemapindex'],true)) $document['root']=$d['root'];
    // Fixed next-check codes are suggestions, not AI output or repair claims.
    $checks=[];
    if ($http!==null&&($http<200||$http>=300)) $checks[]='verify-http-response';
    if ($reason==='tls'||($measurement['tls']??null)===false) $checks[]='verify-tls-chain';
    if (in_array($reason,['redirect-loop','redirect-unverified','redirect-budget'],true)) $checks[]='review-redirects';
    if ($state==='unavailable') $checks[]='repeat-or-complete-measurement';
    if ($reason==='access-or-rate') $checks[]='review-access-and-rate-policy';
    if ($kind==='page'&&$html) {
        foreach(['title_count','description_count','h1_count','canonical_count'] as $key)
            if (isset($html[$key])&&$html[$key]!==1) {$checks[]='review-page-metadata';break;}
        if (($html['title_length']??null)===0||($html['description_length']??null)===0||($html['body_length']??null)===0) $checks[]='review-page-metadata';
        if (($html['canonical_matches']??null)===false||!empty($html['canonical_invalid'])||!empty($html['noindex'])||!empty($headers['robots_noindex'])) $checks[]='verify-indexing-directives';
        if (!empty($html['jsonld_invalid'])||!empty($html['hreflang_invalid'])) $checks[]='review-structured-data-and-language-links';
        if (!empty($html['missing_alt'])||!empty($html['images_without_dimensions'])) $checks[]='review-image-markup';
        if (!empty($html['base_unverified'])) $checks[]='verify-base-address';
    }
    if ($kind==='robots') $checks[]='review-robots-policy';
    if ($kind==='sitemap') $checks[]='validate-sitemap-document';
    if ($kind==='image') $checks[]='verify-image-response';
    if (!$checks) $checks[]='review-measurement';
    return ['reference'=>$ref,'kind'=>$kind,'state'=>$state,'checked_at'=>$checked,'measurement'=>$measurement,
        'html'=>$html,'headers'=>$headers,'document'=>$document,'next_checks'=>array_values(array_unique($checks))];
}
function mod_site_diagnostics_feedback_body(string $id,string $origin,array $snapshot,$refs): string {
    $refs=mod_site_diagnostics_feedback_refs($refs);
    if (!preg_match('/^[0-9]{14}-[a-f0-9]{16}$/D',$id)) throw new InvalidArgumentException('Invalid diagnostic snapshot.');
    $crawl=$snapshot['facts']['site_crawl']['value']??null;$at=$snapshot['checked_at']??null;
    if (!is_array($crawl)||$origin===''||($crawl['origin']??null)!==$origin||!is_int($at)||$at<0)
        throw new DomainException('Crawl snapshot origin mismatch.');
    $outcome=$crawl['outcome']??null;
    if (!in_array($outcome,['complete','cancelled','catalog-changed','origin-unavailable'],true)) $outcome=null;
    $complete=$crawl['coverage']['complete']??null;$items=[];
    foreach($refs as $ref) {
        $group=$ref[0]==='p'?'pages':'links';$index=(int)substr($ref,2);
        $row=$crawl[$group][$index]??null;
        if (!is_array($row)) throw new DomainException('Selected finding unavailable.');
        $items[]=mod_site_diagnostics_feedback_finding($row,$ref,$group);
    }
    return json_encode(['schema'=>'cms.site-diagnostics.feedback','version'=>1,'snapshot'=>$id,'observed_at'=>$at,
        'coverage'=>'selected-findings','crawl_outcome'=>$outcome,'crawl_complete'=>is_bool($complete)?$complete:null,
        'redaction'=>'no-addresses-or-source-text','findings'=>$items],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT)."\n";
}
function mod_site_diagnostics_feedback_download(string $id,string $body,$digest): array {
    if (!preg_match('/^[0-9]{14}-[a-f0-9]{16}$/D',$id)||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest)||
        !hash_equals(hash('sha256',$body),$digest)) throw new DomainException('Feedback preview changed.');
    return ['filename'=>'site-diagnostics-feedback-'.$id.'.json','content_type'=>'application/json','body'=>$body];
}
