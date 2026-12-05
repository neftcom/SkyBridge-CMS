<?php
// The same localized report is used for live comparison and disposable
// recovery. Machine-readable issue codes and receipts remain available.
function cms_backup_report_view(array $report,bool $technical=true): void {
    $labels=['absent'=>'backup_absent','identical'=>'backup_identical','conflict'=>'backup_conflicts',
        'incompatible'=>'backup_incompatible','dependencies_present'=>'backup_dependencies_present',
        'dependencies_missing'=>'backup_dependency_missing','missing_attachments'=>'backup_missing_attachments',
        'attachment_conflicts'=>'backup_attachment_conflicts','inserted'=>'backup_staged_inserted'];
    if (isset($report['ready_for_merge_review'])) {
        $ready=(bool)$report['ready_for_merge_review'];
        echo '<p role="'.($ready?'status':'alert').'">'.cms_h(cms_mt('file_manager',$ready?'backup_plan_ready':'backup_plan_blocked')).'</p>';
    }
    echo '<dl>';
    foreach($labels as $key=>$label) if (array_key_exists($key,$report))
        echo '<dt>'.cms_h(cms_mt('file_manager',$label)).'</dt><dd>'.cms_h($report[$key]).'</dd>';
    echo '</dl>';
    foreach($report['issues']??[] as $issue) if (($issue['action']??null)==='review-account-or-group-identity') {
        echo '<p role="alert">'.cms_h(cms_mt('file_manager','backup_acl_dependency_conflict')).'</p>';break;
    }
    if ($technical&&!empty($report['issues'])) {
        echo '<details><summary>'.cms_h(cms_mt('file_manager','backup_issues')).'</summary><pre>'.
            cms_h(json_encode($report['issues'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)).'</pre></details>';
    }
}
