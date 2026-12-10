<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/document-inspect-job.php';
// HTTP controller must first authenticate the owner, enforce canonical HTTPS
// and apply sps_admin_post(). This adapter accepts only job identity, current
// revision and a closed action; it never accepts a source or plan from POST.
function cms_document_prepare_admin_input(array $post): array {
    if (array_diff(array_keys($post),['csrf','action','job','revision']))
        throw new InvalidArgumentException('Unknown document preparation field.');
    $action=$post['action']??null;$job=$post['job']??null;$raw=$post['revision']??null;
    if (!in_array($action,['pause','resume','cancel','retry'],true)||!is_string($job)||!is_string($raw)||!preg_match('/^[1-9][0-9]*$/D',$raw))
        throw new InvalidArgumentException('Invalid document preparation action.');
    cms_scheduler_key($job);
    $revision=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>PHP_INT_MAX-1]]);
    if ($revision===false) throw new InvalidArgumentException('Invalid document job revision.');
    return compact('action','job','revision');
}
function cms_document_prepare_admin_retry_key(string $job,int $revision): string {
    cms_scheduler_key($job);
    return substr(hash('sha256','cms.document.prepare.retry.v1/'.$job.'/'.$revision),0,32);
}
function cms_document_prepare_admin_action(PDO $db,int $actor,array $post,int $now): array {
    if (($post['action']??null)==='submit') {
        if (array_diff(array_keys($post),['csrf','action','source','selection','request_key'])||!is_string($post['request_key']??null)||!is_string($post['selection']??null))
            throw new InvalidArgumentException('Invalid document submission.');
        return cms_document_inspect_submit($db,$actor,$post['request_key'],cms_document_inspect_address($post['source']??null),$post['selection'],$now);
    }
    $input=cms_document_prepare_admin_input($post);
    ['action'=>$action,'job'=>$job,'revision'=>$revision]=$input;
    if ($action==='retry') return cms_document_prepare_retry_authorized($db,$actor,$job,$revision,cms_document_prepare_admin_retry_key($job,$revision),$now);
    return cms_document_prepare_control_authorized($db,$actor,$job,$revision,$now,$action);
}
