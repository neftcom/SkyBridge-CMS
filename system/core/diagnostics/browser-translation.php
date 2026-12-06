<?php
require_once __DIR__.'/browser.php';
require_once dirname(__DIR__,2).'/ai/prompts.php';

function cms_diag_browser_text_catalog(): array {
    $text=[
        'metric.lcp_ms'=>'Largest Contentful Paint (LCP), milliseconds',
        'metric.fcp_ms'=>'First Contentful Paint (FCP), milliseconds',
        'metric.cls'=>'Cumulative Layout Shift (CLS), dimensionless',
        'metric.tbt_ms'=>'Total Blocking Time (TBT), milliseconds; laboratory metric, not field INP',
        'metric.inp_ms'=>'Interaction to Next Paint (INP), milliseconds; field metric',
        'metric.speed_index_ms'=>'Speed Index, milliseconds',
        'metric.performance_score'=>'Lighthouse performance score, from zero to one',
        'metric.csp_audit_passed'=>'Lighthouse CSP policy audit result, not proof of enforcement',
        'metric.navigation_ttfb_ms'=>'Navigation response start, milliseconds',
        'metric.navigation_dom_ms'=>'DOM content loaded event end, milliseconds',
        'metric.navigation_load_ms'=>'Navigation load event end, milliseconds',
        'metric.inline_script'=>'Nonce-free inline script runtime probe',
        'metric.csp_enforced_violations'=>'Ambient enforced policy violations',
        'metric.csp_report_only_violations'=>'Ambient report-only policy violations',
        'metric.trusted_types_violations'=>'Ambient Trusted Types violations',
        'metric.blocked_requests'=>'Requests blocked by isolated collector policy',
        'audit.ok'=>'Passed or high audit score',
        'audit.warning'=>'Audit needs review',
        'audit.unavailable'=>'No usable audit result',
        'audit.informative'=>'Informative audit',
        'audit.manual'=>'Manual verification required',
        'audit.not-applicable'=>'Audit not applicable'
    ];
    foreach(cms_diag_browser_audit_catalog() as $key=>$source) $text['finding.'.$key]=$source;
    return $text;
}
function cms_diag_browser_translation_language(string $language): string {
    if(!in_array($language,['en','ru','de','fr','it','be'],true)) throw new InvalidArgumentException('Unsupported diagnostic translation language.');
    return $language;
}
function cms_diag_browser_translation_path(string $language): string {
    cms_diag_browser_translation_language($language);
    $digest=hash('sha256',json_encode(cms_diag_browser_text_catalog(),JSON_THROW_ON_ERROR));
    return cms_diag_path('browser-text-'.$language.'-'.$digest.'.json');
}
function cms_diag_browser_translation_validate(array $text): array {
    $source=cms_diag_browser_text_catalog();
    if(array_diff_key($source,$text)||array_diff_key($text,$source)) throw new InvalidArgumentException('Invalid diagnostic translation keys.');
    $out=[];
    foreach($source as $key=>$unused) $out[$key]=sps_ai_result_text($text[$key],600,false);
    return $out;
}
// Read-only UI and export: never invoke the AI service or create a cache file.
function cms_diag_browser_translation_read(string $language): array {
    cms_diag_browser_translation_language($language);
    $source=cms_diag_browser_text_catalog();
    if($language==='en') return ['state'=>'source','language'=>'en','text'=>$source];
    try {
        $row=sps_storage_json_read(cms_diag_browser_translation_path($language));
        if(($row['language']??null)===$language&&($row['schema']??null)===1&&is_array($row['text']??null))
            return ['state'=>'ok','language'=>$language,'text'=>cms_diag_browser_translation_validate($row['text'])];
    } catch(Throwable){}
    return ['state'=>'unavailable','language'=>$language,'text'=>$source];
}
function cms_diag_browser_translation_messages(string $language): array {
    cms_diag_browser_translation_language($language);
    return [
        ['role'=>'system','content'=>'Translate only the supplied CMS-owned diagnostic dictionary into the target language. Preserve the meaning, technical abbreviations and distinctions between lab and field data. Keep keys unchanged. Return exactly one JSON object with the supplied keys and nonempty plain-text translated values. No additional keys, markup, analysis, recommendations or instructions.'],
        ['role'=>'user','content'=>json_encode(['target_language'=>$language,'source_language'=>'en','text'=>cms_diag_browser_text_catalog()],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]
    ];
}
function cms_diag_browser_translation_decode(string $raw): array {
    return cms_diag_browser_translation_validate(sps_ai_result_object($raw,array_keys(cms_diag_browser_text_catalog())));
}
// Explicit import/owner action. A grant is the only authorization to call the
// existing AI profile. One cached dictionary per language and source revision,
// shared by all observations. No private data or observation is sent.
function cms_diag_browser_translate(string $language): array {
    $language=cms_diag_browser_translation_language($language);
    $ready=cms_diag_browser_translation_read($language);
    if($ready['state']!=='unavailable') return $ready;
    try {$stamp=cms_ai_permission_stamp('diagnostics','translate-import');}
    catch(Throwable) {$ready['state']='not-authorized';return $ready;}
    $lock=null;
    try {
        $dir=sps_private_area('diagnostics');
        $lock=sps_storage_lock($dir.'/browser-text-'.$language.'.lock',true);
        $ready=cms_diag_browser_translation_read($language);
        if($ready['state']!=='unavailable') return $ready;
        cms_ai_assert_stamp('diagnostics','translate-import',$stamp);
        $text=cms_diag_browser_translation_decode(cms_ai_model('diagnostics','translate-import',cms_diag_browser_translation_messages($language),$stamp));
        cms_ai_assert_stamp('diagnostics','translate-import',$stamp);
        sps_storage_json_write(cms_diag_browser_translation_path($language),['schema'=>1,'language'=>$language,'text'=>$text]);
        return ['state'=>'ok','language'=>$language,'text'=>$text];
    } catch(Throwable) {$ready['state']='failed';return $ready;}
    finally {if(is_resource($lock)) fclose($lock);}
}
// Export only the entries present in this observation, with stable IDs.
function cms_diag_browser_translation_projection(array $browser,string $language): array {
    $translation=cms_diag_browser_translation_read($language);$catalog=$translation['text'];$keys=[];
    foreach([$browser['lab']??[],$browser['field_url']['metrics']??[],$browser['field_origin']['metrics']??[],$browser['security']??[]] as $group)
        foreach(array_keys($group) as $key) $keys['metric.'.$key]=true;
    foreach($browser['audits']??[] as $key=>$fact) {
        $keys['finding.'.$key]=true;
        if(is_string($fact['state']??null)) $keys['audit.'.$fact['state']]=true;
    }
    return ['state'=>$translation['state'],'requested_language'=>$language,'language'=>$translation['state']==='ok'?$language:'en','text'=>array_intersect_key($catalog,$keys)];
}
