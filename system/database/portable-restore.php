<?php
// SPDX-License-Identifier: MIT
// Reconstruct final logical state only in an empty, independently verified
// private fixture. Never replay business writes or turn off live enforcement.
// DDL changes and row import share the caller's single rollback boundary.
require_once __DIR__.'/portable-plan.php';
require_once __DIR__.'/postgresql/recovery.php';

final class CmsPortableRestoreStage {
    private static function relation(string $engine,string $table): string {
        return ($engine==='sqlite'?'main.':'cms_site.').cms_pg_identifier($table);
    }
    // A verified, freshly built reference supplies all initial seed rows.
    // The caller has compared the complete initial snapshot, including
    // counters, with this reference and refused any excluded private state.
    public static function loadInside(PDO $db,CmsPortableDataPlan $plan,?array $reference,array $seedTables,callable $load): void {
        if(PHP_SAPI!=='cli'||!$db->inTransaction()) throw new LogicException('Private restore transaction required.');
        $pg=CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter;
        $engine=$pg?'postgresql':'sqlite';
        $triggers=[];$foreign=[];$triggerTables=[];
        if($pg) {
            cms_pg_fixture_exclusive_inside($db);
            if($reference===null) throw new DomainException('Independent physical receipt required.');
            $plan->verifyPostgresqlInside($db,$reference);
            $db->exec('SET LOCAL search_path TO cms_site,pg_catalog,pg_temp');
            // No session_replication_role, no superuser, no disabling FK
            // triggers. Temporarily defer the reviewed foreign keys, including
            // originally immediate constraints, in the disposable schema.
            foreach($db->query("SELECT t.relname AS relation,c.conname,c.condeferrable,c.condeferred
                FROM pg_catalog.pg_constraint c JOIN pg_catalog.pg_class t ON t.oid=c.conrelid
                JOIN pg_catalog.pg_namespace n ON n.oid=t.relnamespace
                WHERE n.nspname='cms_site' AND c.contype='f'
                ORDER BY t.relname COLLATE \"C\",c.conname COLLATE \"C\"") as $c) {
                if(!isset($plan->tables[$c['relation']])||!is_bool($c['condeferrable'])||!is_bool($c['condeferred']))
                    throw new DomainException('Unexpected fixture foreign key.');
                if(!$c['condeferrable']) $foreign[]=[$c['relation'],$c['conname']];
            }
            foreach($db->query("SELECT c.relname AS relation,t.tgname,t.tgenabled
                FROM pg_catalog.pg_trigger t JOIN pg_catalog.pg_class c ON c.oid=t.tgrelid
                JOIN pg_catalog.pg_namespace n ON n.oid=c.relnamespace
                WHERE n.nspname='cms_site' AND NOT t.tgisinternal
                ORDER BY c.relname COLLATE \"C\",t.tgname COLLATE \"C\"") as $t) {
                if(!isset($plan->tables[$t['relation']])||$t['tgenabled']!=='O')
                    throw new DomainException('Unexpected fixture trigger state.');
                $triggerTables[$t['relation']]=true;
            }
            // The verified schema is local, empty and admission is closed.
            // User triggers implement write-time actions (debits, new
            // publication IDs, append-only events), not an archive replay.
            foreach(array_keys($triggerTables) as $table)
                $db->exec('ALTER TABLE '.self::relation($engine,$table).' DISABLE TRIGGER USER');
            foreach($foreign as [$table,$name])
                $db->exec('ALTER TABLE '.self::relation($engine,$table).' ALTER CONSTRAINT '.cms_pg_identifier($name).' DEFERRABLE INITIALLY DEFERRED');
            $db->exec('SET CONSTRAINTS ALL DEFERRED');
        } else {
            $plan->verifySqliteInside($db);
            foreach($db->query("SELECT name,tbl_name,sql FROM main.sqlite_schema WHERE type='trigger' ORDER BY name") as $t) {
                // SQL is the verified, installed reference definition, not
                // a string supplied by the snapshot or an external caller.
                if(!isset($plan->tables[$t['tbl_name']])||!is_string($t['sql'])||$t['sql']==='')
                    throw new DomainException('Unexpected fixture trigger.');
                $triggers[$t['name']]=$t['sql'];
            }
            foreach(array_keys($triggers) as $name)
                $db->exec('DROP TRIGGER main.'.cms_pg_identifier($name));
            $db->exec('PRAGMA defer_foreign_keys=ON');
            if((int)$db->query('PRAGMA foreign_keys')->fetchColumn()!==1||
                (int)$db->query('PRAGMA defer_foreign_keys')->fetchColumn()!==1)
                throw new RuntimeException('Deferred SQLite FK checks unavailable.');
        }
        foreach($seedTables as $name) {
            if(!is_string($name)||!isset($plan->exportedTables()[$name]))
                throw new LogicException('Unknown initial fixture seed relation.');
            $db->exec('DELETE FROM '.self::relation($engine,$name));
        }
        $load();
        if($pg) {
            // Validate every pending foreign key before returning its exact
            // original timing and trigger definitions. No NOT VALID escape.
            $db->exec('SET CONSTRAINTS ALL IMMEDIATE');
            foreach($foreign as [$table,$name])
                $db->exec('ALTER TABLE '.self::relation($engine,$table).' ALTER CONSTRAINT '.cms_pg_identifier($name).' NOT DEFERRABLE INITIALLY IMMEDIATE');
            foreach(array_keys($triggerTables) as $table)
                $db->exec('ALTER TABLE '.self::relation($engine,$table).' ENABLE TRIGGER USER');
            cms_pg_fixture_exclusive_inside($db);
            $plan->verifyPostgresqlInside($db,$reference);
        } else {
            foreach($triggers as $sql) $db->exec($sql);
            // Do not turn defer_foreign_keys off to discard pending errors.
            // Both the explicit full check and final COMMIT must succeed.
            $plan->verifySqliteInside($db);
        }
    }
}

// Validate current state, not the historical conditions under which every
// row was created. Historical actors may have been deleted, leases are
// handled by the export policy, and revoked entitlements keep their uses.
// These shared checks complement native FK/CHECK/UNIQUE constraints and
// the existing file-payload verifier. They are not a complete site audit.
function cms_portable_verify_logical_inside(PDO $db,CmsPortableDataPlan $plan): void {
    if(!$db->inTransaction()) throw new LogicException('Logical recovery snapshot required.');
    $checks=[
        'content-access'=>"SELECT 1 FROM core_content_types t LEFT JOIN core_content_access a USING(type_key) WHERE a.type_key IS NULL",
        'default-role-templates'=>"SELECT 1 WHERE (SELECT count(*) FROM core_content_role_templates WHERE role_key IN ('reader','member','blocked'))<>3",
        'scoped-roles'=>"SELECT 1 FROM (SELECT 'type' AS kind,type_key AS scope_key FROM core_content_access
            UNION ALL SELECT 'placement',CAST(block_id AS TEXT) FROM core_placement_access) s
            WHERE (SELECT count(*) FROM core_scoped_roles r WHERE r.scope_kind=s.kind AND r.scope_key=s.scope_key
                AND r.role_key IN ('reader','member','blocked'))<>3",
        'placement-target'=>"SELECT 1 FROM core_placement_access a JOIN core_page_blocks b ON b.id=a.block_id WHERE b.module_id<>'@content'",
        'owner-acl'=>"SELECT 1 FROM core_site_owner o JOIN core_account_individual i USING(account_id)
            UNION ALL SELECT 1 FROM core_site_owner o JOIN core_scoped_role_assignments r USING(account_id)",
        'private-chat'=>"SELECT 1 FROM core_group_records g JOIN core_group_memberships m ON m.kind=g.kind AND m.group_id=g.group_id
            WHERE g.kind='chat' AND g.chat_account_id IS NOT NULL AND
            (m.account_id<>g.chat_account_id OR m.state<>'active' OR m.role<>'owner')",
        'document-ownership'=>"SELECT 1 FROM core_content_documents d JOIN core_pages p ON d.subject=p.uid WHERE p.document_subject IS NULL
            UNION ALL SELECT 1 FROM core_content_documents d JOIN core_content_entries e ON e.entry_id=d.subject WHERE e.thread_id IS NOT NULL AND length(d.body)=0",
        'reply-relationship'=>"SELECT 1 FROM core_content_entries e LEFT JOIN core_content_entries t ON t.entry_id=e.thread_id
            LEFT JOIN core_content_entries p ON p.reply_no=e.parent_reply
            WHERE e.thread_id IS NOT NULL AND (t.entry_id IS NULL OR t.thread_id IS NOT NULL OR t.type_key<>e.type_key
                OR (e.parent_reply IS NOT NULL AND (p.thread_id IS NULL OR p.thread_id<>e.thread_id)))",
        'reply-counter'=>"SELECT 1 WHERE NOT EXISTS(SELECT 1 FROM core_content_reply_counter
            WHERE singleton=1 AND last_no>=(SELECT coalesce(max(reply_no),0) FROM core_content_entries))",
        'publications'=>"SELECT 1 FROM core_content_entries e LEFT JOIN core_content_publications p ON p.entry_id=e.entry_id
            WHERE (e.thread_id IS NULL AND e.state='published' AND p.entry_id IS NULL)
                OR (p.entry_id IS NOT NULL AND (e.thread_id IS NOT NULL OR e.state<>'published'))",
        'material-values'=>"SELECT 1 FROM core_content_values v JOIN core_content_fields f ON f.type_key=v.type_key AND f.field_key=v.field_key
            WHERE (f.field_type IN ('number','date'))<>(v.order_key IS NOT NULL)
                OR f.field_type IN ('reference','references','choice','choices')",
        'material-links'=>"SELECT 1 FROM core_content_links l JOIN core_content_fields f ON f.type_key=l.type_key AND f.field_key=l.field_key
            JOIN core_content_entries e ON e.entry_id=l.target_id
            WHERE f.field_type NOT IN ('reference','references') OR (f.field_type='reference' AND l.position<>0)
                OR (f.target_type IS NOT NULL AND f.target_type<>e.type_key) OR e.thread_id IS NOT NULL",
        'content-tree'=>"WITH RECURSIVE tree(set_key) AS (SELECT set_key FROM core_content_sets WHERE parent_key IS NULL
            UNION SELECT s.set_key FROM core_content_sets s JOIN tree t ON s.parent_key=t.set_key)
            SELECT 1 FROM core_content_sets s WHERE NOT EXISTS(SELECT 1 FROM tree t WHERE t.set_key=s.set_key)",
        'workspace-tree'=>"WITH RECURSIVE tree(workspace_id,node_id) AS (
            SELECT workspace_id,node_id FROM core_workspace_nodes WHERE parent_id IS NULL
            UNION SELECT n.workspace_id,n.node_id FROM core_workspace_nodes n JOIN tree t ON n.workspace_id=t.workspace_id AND n.parent_id=t.node_id)
            SELECT 1 FROM core_workspace_nodes n WHERE NOT EXISTS(SELECT 1 FROM tree t WHERE t.workspace_id=n.workspace_id AND t.node_id=n.node_id)",
        'workspace-parent-kind'=>"SELECT 1 FROM core_workspace_nodes n JOIN core_workspace_nodes p ON p.workspace_id=n.workspace_id AND p.node_id=n.parent_id WHERE p.kind<>'folder'",
        'workspace-policy'=>"SELECT 1 FROM core_workspace_policies p JOIN core_workspace_nodes n ON p.workspace_id=n.workspace_id AND p.scope_id=n.node_id
            WHERE n.parent_id IS NOT NULL OR p.workspace_id='00000000000000000000000000000000'",
        'workspace-version-kind'=>"SELECT 1 FROM core_workspace_versions v JOIN core_workspace_nodes n ON v.workspace_id=n.workspace_id AND v.node_id=n.node_id
            WHERE n.kind<>'file' OR (v.workspace_id<>'00000000000000000000000000000000' AND v.mime NOT IN ('text/plain','application/octet-stream'))
                OR (v.workspace_id='00000000000000000000000000000000' AND v.mime='application/octet-stream')",
        'paid-balance'=>"SELECT 1 FROM core_paid_entitlements e WHERE e.units_total>0 AND
            e.units_total-e.units_left<>(SELECT count(*) FROM core_paid_uses u WHERE u.entitlement_id=e.entitlement_id)",
        'paid-use-time'=>"SELECT 1 FROM core_paid_uses u JOIN core_paid_entitlements e USING(entitlement_id)
            WHERE u.used_at<e.issued_at OR (e.expires_at IS NOT NULL AND u.used_at>=e.expires_at)
                OR (e.revoked_at IS NOT NULL AND u.used_at>e.revoked_at)",
        'trial-entitlement-policy'=>"SELECT 1 FROM core_paid_entitlements e JOIN core_service_trials t ON t.grant_id=e.trial_grant_id
            WHERE e.grant_source='trial' AND (e.origin<>t.origin OR e.starts_at<>t.starts_at OR e.units_total<>t.units_total
                OR e.expires_at IS DISTINCT FROM t.expires_at OR (t.principal='account' AND e.trial_subject_id<>t.principal_account_id))",
        'trial-use-policy-time'=>"SELECT 1 FROM core_paid_uses u JOIN core_paid_entitlements e USING(entitlement_id)
            JOIN core_service_trials t ON t.grant_id=e.trial_grant_id
            WHERE u.used_at<t.issued_at OR (t.revoked_at IS NOT NULL AND u.used_at>t.revoked_at)",
        'operation-resource'=>"SELECT 1 FROM core_operation_events e WHERE
            (e.domain='project' AND NOT EXISTS(SELECT 1 FROM core_group_records g WHERE g.kind='project' AND g.group_id=e.subject))
            OR (e.domain='file' AND NOT EXISTS(SELECT 1 FROM core_workspaces w WHERE w.workspace_id=e.subject))"
    ];
    if(isset($plan->modules['text-library'])) {
        $checks['library-edition-tree']="WITH RECURSIVE tree(work_id,id) AS (
            SELECT work_id,id FROM mod_text_library__editions WHERE supersedes IS NULL
            UNION SELECT e.work_id,e.id FROM mod_text_library__editions e JOIN tree t ON t.work_id=e.work_id AND t.id=e.supersedes)
            SELECT 1 FROM mod_text_library__editions e WHERE NOT EXISTS(SELECT 1 FROM tree t WHERE t.work_id=e.work_id AND t.id=e.id)";
        $checks['library-section-tree']="WITH RECURSIVE tree(edition_id,id) AS (
            SELECT edition_id,id FROM mod_text_library__sections WHERE parent_id IS NULL
            UNION SELECT e.edition_id,e.id FROM mod_text_library__sections e JOIN tree t ON t.edition_id=e.edition_id AND t.id=e.parent_id)
            SELECT 1 FROM mod_text_library__sections e WHERE NOT EXISTS(SELECT 1 FROM tree t WHERE t.edition_id=e.edition_id AND t.id=e.id)";
    }
    require_once dirname(__DIR__).'/core/service-trial-store.php';
    $policies=[];
    foreach($db->query('SELECT * FROM core_service_trials') as $row){
        $policies[$row['grant_id']]=cms_trial_policy_terms($row);
    }
    foreach($db->query("SELECT e.grant_source,e.trial_grant_id,e.service_id AS paid_service,e.resource_kind AS paid_kind,
        e.resource_id AS paid_resource,u.service_id,u.resource_kind,u.resource_id FROM core_paid_uses u
        JOIN core_paid_entitlements e USING(entitlement_id)") as $row){
        if($row['grant_source']==='trial'){
            $policy=$policies[$row['trial_grant_id']]??null;
            if($policy===null||$row['service_id']===null||!cms_service_scope_contains($policy['scope'],$row['service_id'],
                ['kind'=>$row['resource_kind'],'id'=>$row['resource_id']]))
                throw new DomainException('Portable logical invariant failed: trial-use-scope');
        }elseif($row['service_id']!==null&&($row['service_id']!==$row['paid_service']||
            $row['resource_kind']!==$row['paid_kind']||$row['resource_id']!==$row['paid_resource']))
            throw new DomainException('Portable logical invariant failed: paid-use-scope');
    }
    foreach($checks as $name=>$sql) {
        $q=$db->query($sql.' LIMIT 1');
        try {if($q->fetchColumn()!==false) throw new DomainException('Portable logical invariant failed: '.$name);}
        finally {$q->closeCursor();}
    }
}
