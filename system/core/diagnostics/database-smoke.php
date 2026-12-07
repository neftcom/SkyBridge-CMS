<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/db.php';
require_once __DIR__.'/database-smoke-policy.php';
require_once dirname(__DIR__).'/release-identity.php';

// Fixed primary-key windows and correlated single-row probes. A LIMIT on
// the outer source alone does not prevent PostgreSQL from building hash
// tables over entire joined relations. Scalar probes retain the bounded
// source and avoid materializing unrelated documents or payloads.
function cms_diag_smoke_queries(): array {
    return [
        'pages'=>"SELECT CASE WHEN (p.document_subject=p.uid
            AND (SELECT 1 FROM core_content_documents d WHERE d.subject=p.uid LIMIT 1)=1
            AND (SELECT 1 FROM core_content_pages cp WHERE cp.page_uid=p.uid LIMIT 1) IS NULL)
            OR (p.document_subject IS NULL
                AND (SELECT 1 FROM core_content_documents d WHERE d.subject=p.uid LIMIT 1) IS NULL
                AND (SELECT 1 FROM core_content_pages cp WHERE cp.page_uid=p.uid
                    AND (SELECT 1 FROM core_content_entries e WHERE e.entry_id=cp.entry_id AND e.thread_id IS NULL LIMIT 1)=1
                    AND (SELECT 1 FROM core_content_documents d WHERE d.subject=cp.entry_id LIMIT 1)=1 LIMIT 1)=1)
            THEN 1 ELSE 0 END AS valid
            FROM (SELECT uid,document_subject FROM core_pages ORDER BY uid LIMIT ?) p",
        'materials'=>"SELECT CASE WHEN (SELECT 1 FROM core_content_documents d WHERE d.subject=e.entry_id LIMIT 1)=1
            AND (e.thread_id IS NULL OR
                ((SELECT 1 FROM core_content_entries root WHERE root.entry_id=e.thread_id
                    AND root.thread_id IS NULL AND root.type_key=e.type_key LIMIT 1)=1
                 AND (e.parent_reply IS NULL OR (SELECT 1 FROM core_content_entries parent
                    WHERE parent.reply_no=e.parent_reply AND parent.thread_id=e.thread_id AND parent.reply_no<e.reply_no LIMIT 1)=1)))
            THEN 1 ELSE 0 END AS valid
            FROM (SELECT entry_id,type_key,thread_id,reply_no,parent_reply FROM core_content_entries ORDER BY entry_id LIMIT ?) e",
        'navigation'=>"SELECT CASE WHEN (SELECT 1 FROM core_navigation_groups g WHERE g.group_id=n.group_id LIMIT 1)=1
            AND ((n.page_uid IS NULL AND n.url IS NOT NULL)
            OR (n.url IS NULL AND (SELECT 1 FROM core_pages p WHERE p.uid=n.page_uid LIMIT 1)=1)) THEN 1 ELSE 0 END AS valid
            FROM (SELECT group_id,page_uid,url FROM core_navigation_links ORDER BY id LIMIT ?) n",
        'placements'=>"SELECT CASE WHEN (SELECT 1 FROM core_pages p WHERE p.uid=b.page_uid LIMIT 1)=1 THEN 1 ELSE 0 END AS valid,
            CASE WHEN octet_length(b.config_json)<=65536 THEN b.config_json END AS config_json
            FROM (SELECT page_uid,config_json FROM core_page_blocks ORDER BY id LIMIT ?) b",
        'files'=>"SELECT CASE WHEN (SELECT 1 FROM core_workspaces w WHERE w.workspace_id=n.workspace_id LIMIT 1)=1
            AND (n.parent_id IS NULL OR (SELECT 1 FROM core_workspace_nodes parent
                WHERE parent.workspace_id=n.workspace_id AND parent.node_id=n.parent_id
                AND parent.kind='folder' AND parent.node_id<>n.node_id LIMIT 1)=1)
            AND ((n.kind='folder' AND n.head_version IS NULL) OR
                (n.kind='file' AND (SELECT 1 FROM core_workspace_versions v
                    WHERE v.workspace_id=n.workspace_id AND v.node_id=n.node_id AND v.version=n.head_version
                    AND (SELECT 1 FROM core_file_payloads payload WHERE payload.sha256=v.sha256 AND payload.bytes=v.bytes LIMIT 1)=1
                    LIMIT 1)=1))
            THEN 1 ELSE 0 END AS valid
            FROM (SELECT workspace_id,node_id,parent_id,kind,head_version FROM core_workspace_nodes ORDER BY workspace_id,node_id LIMIT ?) n",
        'scheduler'=>"SELECT CASE WHEN available_at>=execute_at AND ((state='leased' AND lease_token IS NOT NULL AND lease_until>0)
            OR (state<>'leased' AND lease_token IS NULL AND lease_until IS NULL)) AND (paused=0 OR state='queued')
            THEN 1 ELSE 0 END AS valid FROM (SELECT state,available_at,execute_at,lease_token,lease_until,paused
            FROM core_scheduled_operations ORDER BY job_id LIMIT ?) job"
    ];
}
function cms_diag_smoke_sample(PDO $db,string $key): array {
    if(!$db->inTransaction()) throw new LogicException('Diagnostic snapshot required.');
    $sql=cms_diag_smoke_queries()[$key]??throw new InvalidArgumentException('Unknown diagnostic sample.');
    $start=hrtime(true);$sampled=$failed=$skipped=0;
    $q=cms_query($db,$sql,[CMS_DIAG_SMOKE_LIMIT]);
    try {
        while(($row=$q->fetch())!==false) {
            if(++$sampled>CMS_DIAG_SMOKE_LIMIT) throw new LogicException('Diagnostic sample overflow.');
            $v=$row['valid']??null;
            if($v!==1&&$v!=='1') {++$failed;continue;}
            if($key==='placements') {
                $config=$row['config_json']??null;
                if($config===null) {++$skipped;continue;}
                if(!is_string($config)||strlen($config)>CMS_DIAG_SMOKE_CONFIG_BYTES) throw new LogicException('Diagnostic payload budget exceeded.');
                try {if(!is_array(json_decode($config,true,32,JSON_THROW_ON_ERROR))) ++$failed;}
                catch(JsonException) {++$failed;}
            }
        }
    } finally {$q->closeCursor();}
    return ['state'=>$failed?'error':($skipped?'unavailable':'ok'),'sampled'=>$sampled,'failed'=>$failed,
        'skipped'=>$skipped,'elapsed_us'=>max(0,(int)((hrtime(true)-$start)/1000))];
}
function cms_diag_db_smoke(PDO $db,int $schema,string $version): array {
    if(!$db->inTransaction()||$schema!==CMS_DB_SCHEMA) throw new LogicException('Current schema snapshot required.');
    $checks=[];
    // Stop on a query failure: an aborted transaction may not be reusable.
    $stopped=false;
    foreach(cms_diag_smoke_keys() as $key) {
        if(!$stopped) {
            try {$checks[$key]=cms_diag_smoke_sample($db,$key);continue;}
            catch(Throwable) {$stopped=true;}
        }
        $checks[$key]=['state'=>'unavailable','sampled'=>0,'failed'=>0,'skipped'=>0,'elapsed_us'=>0];
    }
    return cms_diag_smoke_public(['suite'=>CMS_DIAG_SMOKE_VERSION,'schema'=>$schema,'build'=>cms_release_identity()['build'],
        'engine_version'=>$version,'sample_limit'=>CMS_DIAG_SMOKE_LIMIT,'checks'=>$checks])??throw new LogicException('Invalid diagnostic sample.');
}
