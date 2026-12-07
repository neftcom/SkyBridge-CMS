<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/report.php';
return static function(PDO $db,array $query): array {
    $id=$query['snapshot']??null;$origin=$query['origin']??null;$format=$query['download']??null;
    if (($query['selection']??null)==='feedback') {
        if (!is_string($id)||!is_string($origin)||$format!=='json') throw new InvalidArgumentException('Invalid feedback selection.');
        $body=mod_site_diagnostics_feedback_body($id,$origin,cms_diag_snapshot($id),$query['findings']??null);
        return mod_site_diagnostics_feedback_download($id,$body,$query['feedback_digest']??null);
    }
    $defaultLanguage=cms_ui_locale();if(!in_array($defaultLanguage,['en','ru','de','fr','it','be'],true)) $defaultLanguage=cms_diag_language();
    $language=$query['report_language']??$defaultLanguage;
    if(!is_string($language)) throw new InvalidArgumentException('Invalid report language.');
    $language=cms_diag_browser_translation_language($language);
    $number=filter_var($query['source_page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!is_string($id)||!is_string($origin)||!is_string($format)||$number===false||!in_array($format,['json','csv'],true)) throw new InvalidArgumentException('Invalid diagnostic report selection.');
    // The origin of a historical crawl may have since been deregistered.
    // It is still owner-readable; current provider observations then remain unavailable.
    require_once DR.'/system/core/diagnostics/http.php';cms_diag_origin_url($origin);
    $report=mod_site_diagnostics_report($db,$id,$origin,$number,25,$language);
    if(($query['selection']??null)==='page') {
        $state=$query['result']??'all';$kind=$query['kind']??'all';$page=filter_var($query['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!is_string($state)||!is_string($kind)||$page===false) throw new InvalidArgumentException('Invalid result selection.');
        $report=mod_site_diagnostics_selection($report,$state,$kind,$page);
    }
    return mod_site_diagnostics_download($report,$format);
};
