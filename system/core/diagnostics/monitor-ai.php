<?php
// Internal monitor companion: existing optional AI analysis and locale.
function cms_diag_analyze(array &$r,array $cfg,?array $last,bool $manual): void {
    if (!$cfg['enabled']||!$cfg['ai']) return;
    $r['ai_status']='not-authorized';$stamp=null;
    try {$stamp=cms_ai_permission_stamp('diagnostics','health-analysis');}catch(Throwable){}
    if ($stamp===null) return;
    $language=cms_diag_language();$r['ai_stamp']=$stamp;$r['ai_language']=$language;
    $r['ai_status']='unchanged';$facts=$r['facts'];$scope=$r['scope'];
    if (!cms_diag_should_analyze($manual,$last,$scope,cms_diag_issue_signature($facts),$stamp,$language)) return;
    $r['ai_status']='failed';
    try {
        $summary=cms_diag_ai_summary(cms_ai_model('diagnostics','health-analysis',cms_diag_ai_messages($facts,$scope,$language),$stamp));
        cms_ai_assert_stamp('diagnostics','health-analysis',$stamp);
        $r['ai_summary']=$summary;$r['ai_status']='ok';
    } catch(Throwable){}
}

function cms_diag_language(): string {
    try {
        $raw=sps_storage_json_read(sps_data_path('config/languages.json'));
        $locale=$raw['default']??'ru';
        return is_string($locale)&&in_array($locale,['ru','en','de','fr','it','be'],true)?$locale:'ru';
    } catch(Throwable $e) {return 'ru';}
}
