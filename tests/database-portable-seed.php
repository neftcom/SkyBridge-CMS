<?php
// SPDX-License-Identifier: MIT
// Part of the native portable database qualification runner.
if(!defined('CMS_PORTABLE_TEST_RUN')) exit(2);
$seedFull=static function(PDO $db) use($binary,$hash,$scope,$payments,$chartModules): void {
    cms_transaction($db,static function(PDO $db) use($binary,$hash,$scope,$payments,$chartModules): void {
        $pg=CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter;
        if($pg) $db->exec('SET LOCAL search_path TO cms_site,pg_catalog,pg_temp');
        $workspace=str_repeat('1',32);$node=str_repeat('2',32);
        cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,created_at) VALUES(7,'full-fixture','full@example.test','fixture',1)");
        foreach ($chartModules as $module) {
            $prefix=cms_module_prefix($module);
            $payload=pt_json(['fixture'=>$module]);
            cms_query($db,"INSERT INTO {$prefix}inputs(account_id,data_json,revision) VALUES(7,?,2)",[$payload]);
            cms_query($db,"INSERT INTO {$prefix}history(id,account_id,digest,created_at,moment,snapshot_json)
                VALUES(?,7,?,10,'2000-01-01T12:00:00Z',?)",[str_repeat('a',32),hash('sha256',$payload),$payload]);
        }
        cms_query($db,"INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,7,'https://example.test',4102444800)",[str_repeat('f',64)]);
        cms_query($db,"INSERT INTO core_workspaces(workspace_id,owner_account_id,state,created_at) VALUES(?,7,'active',1)",[$workspace]);
        cms_query($db,"INSERT INTO core_workspace_nodes(workspace_id,node_id,parent_id,name,kind,head_version,created_at,updated_at) VALUES(?,?,NULL,'Fixture.bin','file',1,1,1)",[$workspace,$node]);
        cms_query($db,'INSERT INTO core_file_payloads VALUES(?,?)',[$hash,strlen($binary)]);
        $sql=$pg?"INSERT INTO core_file_payload_chunks VALUES(?,0,decode(?,'hex'))":"INSERT INTO core_file_payload_chunks VALUES(?,0,unhex(?))";
        cms_query($db,$sql,[$hash,bin2hex($binary)]);
        cms_query($db,"INSERT INTO core_workspace_versions(workspace_id,node_id,version,mime,bytes,sha256,actor_id,created_at) VALUES(?,?,1,'application/octet-stream',?,?,7,1)",[$workspace,$node,strlen($binary),$hash]);
        cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id,public_mask,registered_mask) VALUES(?,?,0,1)',[$workspace,$node]);
        cms_query($db,"INSERT INTO core_workspace_grants(grant_id,workspace_id,scope_id,principal,account_id,mask) VALUES(42,?,?,'account',7,1)",[$workspace,$node]);

        // Final state deliberately includes historical conditions that cannot
        // be replayed as current business operations.
        cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,created_at) VALUES(8,'site-owner','owner@example.test','fixture',1)");
        cms_query($db,"INSERT INTO core_site_owner(singleton,account_id) VALUES(1,8)");
        cms_query($db,"INSERT INTO core_account_individual(account_id) VALUES(7)");
        cms_query($db,"INSERT INTO core_account_individual_permissions(account_id,permission) VALUES(7,'files.private')");
        cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,created_at) VALUES(9,'old-actor','old@example.test','fixture',1)");
        cms_query($db,"INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at) VALUES('core.fixture',9,'archived-actor',1,1)");
        cms_query($db,'DELETE FROM core_accounts WHERE id=9');
        $project=str_repeat('a',32);
        cms_query($db,"INSERT INTO core_group_records(kind,group_id,title,owner_account_id,created_at) VALUES('project',?,'Fixture project',7,1)",[$project]);
        cms_query($db,"INSERT INTO core_group_memberships(kind,group_id,account_id,state,joined_at) VALUES('project',?,7,'active',1)",[$project]);
        cms_query($db,"INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at) VALUES('project.fixture',7,?,1,1)",[$project]);
        cms_query($db,"UPDATE core_group_records SET revision=2 WHERE kind='project' AND group_id=?",[$project]);
        // A tombstoned tree with retained payloads and an independent root
        // policy. Its deleted parent could not be inserted by ordinary writes.
        $folder=str_repeat('b',32);$child=str_repeat('c',32);
        cms_query($db,"INSERT INTO core_workspace_nodes(workspace_id,node_id,parent_id,name,kind,head_version,created_at,updated_at) VALUES(?,?,NULL,'Folder','folder',NULL,1,1)",[$workspace,$folder]);
        cms_query($db,"INSERT INTO core_workspace_policies(workspace_id,scope_id,public_mask,registered_mask) VALUES(?,?,0,1)",[$workspace,$folder]);
        cms_query($db,"INSERT INTO core_workspace_nodes(workspace_id,node_id,parent_id,name,kind,head_version,created_at,updated_at) VALUES(?,?,?,'Retained.bin','file',1,1,1)",[$workspace,$child,$folder]);
        cms_query($db,"INSERT INTO core_workspace_versions(workspace_id,node_id,version,mime,bytes,sha256,actor_id,created_at) VALUES(?,?,1,'application/octet-stream',?,?,7,1)",[$workspace,$child,strlen($binary),$hash]);
        cms_query($db,"UPDATE core_workspace_nodes SET deleted_at=2,updated_at=2 WHERE workspace_id=? AND node_id IN (?,?)",[$workspace,$folder,$child]);
        cms_query($db,"INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at) VALUES('file.fixture',7,?,1,1)",[$workspace]);
        cms_query($db,'UPDATE core_workspaces SET revision=2 WHERE workspace_id=?',[$workspace]);
        // Exercise the file service across several keyset pages.
        $large=str_repeat('fixture-bytes',intdiv(3*CMS_FILE_BLOCK_BYTES,13)+1);
        $largeHash=hash('sha256',$large);$size=strlen($large);
        cms_query($db,'INSERT INTO core_file_payloads VALUES(?,?)',[$largeHash,$size]);
        $chunkSql=$pg?"INSERT INTO core_file_payload_chunks VALUES(?,?,decode(?,'hex'))":"INSERT INTO core_file_payload_chunks VALUES(?,?,unhex(?))";
        for($offset=0,$ordinal=0;$offset<$size;$offset+=CMS_FILE_BLOCK_BYTES,++$ordinal)
            cms_query($db,$chunkSql,[$largeHash,$ordinal,bin2hex(substr($large,$offset,CMS_FILE_BLOCK_BYTES))]);
        cms_query($db,"INSERT INTO core_workspace_versions(workspace_id,node_id,version,mime,bytes,sha256,actor_id,created_at)
            VALUES(?,?,2,'application/octet-stream',?,?,7,2)",[$workspace,$node,$size,$largeHash]);
        cms_query($db,'UPDATE core_workspace_nodes SET head_version=2,revision=2,updated_at=2 WHERE workspace_id=? AND node_id=?',[$workspace,$node]);
        // Seeded roles, an automatically allocated field parameter, a
        // publication identity and retained reply high water.
        cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('portable-test','Fixture')");
        cms_query($db,"INSERT INTO core_content_fields(type_key,field_key,title,field_type) VALUES('portable-test','caption','Caption','text')");
        cms_query($db,"UPDATE core_content_access SET visibility='registered',revision=3 WHERE type_key='portable-test'");
        cms_query($db,"UPDATE core_scoped_roles SET permissions=32 WHERE scope_kind='type' AND scope_key='portable-test' AND role_key='member'");
        cms_query($db,"INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','portable-test','account','7','member')");
        $root='c-'.str_repeat('d',32);$reply='c-'.str_repeat('e',32);
        cms_query($db,"INSERT INTO core_content_entries(entry_id,type_key,title,locale,author_id,state,publish_at,created_at,updated_at)
            VALUES(?,'portable-test','Root','en',7,'published',1,1,1)",[$root]);
        cms_query($db,"INSERT INTO core_content_documents(subject,body) VALUES(?,'root text')",[$root]);
        cms_query($db,'INSERT INTO core_content_translations(subject,locale,title) VALUES(?,?,?)',[$root,'de',"Straße Cafe\u{301}"]);
        cms_query($db,"INSERT INTO core_content_entries(entry_id,type_key,title,locale,author_id,state,publish_at,created_at,updated_at,thread_id,reply_no)
            VALUES(?,'portable-test','','en',7,'archived',1,1,1,?,11)",[$reply,$root]);
        cms_query($db,"INSERT INTO core_content_documents(subject,body) VALUES(?,'reply text')",[$reply]);
        cms_query($db,'UPDATE core_content_reply_counter SET last_no=50 WHERE singleton=1');
        cms_query($db,"INSERT INTO core_content_sets(set_key,title,kind) VALUES('fixture-parent','Parent','catalog')");
        cms_query($db,"INSERT INTO core_content_sets(set_key,parent_key,title,kind) VALUES('fixture-child','fixture-parent','Child','category')");
        $page=str_repeat('e',32);
        cms_query($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,document_subject)
            VALUES(?,'portable-fixture','Fixture','Fixture',0,1,1,0,1,?)",[$page,$page]);
        cms_query($db,"INSERT INTO core_content_documents(subject,body) VALUES(?,'{}')",[$page]);
        cms_query($db,"INSERT INTO core_page_blocks(id,page_uid,module_id,position,config_json) VALUES(5,?,'@content',0,'{}')",[$page]);
        cms_query($db,"INSERT INTO core_placement_access(block_id) VALUES(5)");
        // Use the ordinary debit trigger once, then revoke. A restore must
        // not debit the retained balance again or deny the historical use.
        $ent=str_repeat('a',32);
        cms_query($db,"INSERT INTO core_paid_entitlements(entitlement_id,receipt_sha256,account_id,origin,service_id,tariff_revision,quote_sha256,
            resource_kind,resource_id,access_mode,starts_at,issued_at,units_total,units_left)
            VALUES(?,?,7,'https://example.test',?,1,?,'fixture','item','metered',1,1,3,3)",
            [$ent,str_repeat('1',64),str_repeat('b',32),str_repeat('2',64)]);
        cms_query($db,'INSERT INTO core_paid_uses(request_key,entitlement_id,used_at) VALUES(?,?,2)',[str_repeat('c',32),$ent]);
        cms_query($db,"UPDATE core_paid_entitlements SET revoked_at=3,revoke_reason='refund',revoke_receipt_sha256=? WHERE entitlement_id=?",[str_repeat('3',64),$ent]);
        if($payments) {
            $service=str_repeat('b',32);
            cms_query($db,"INSERT INTO mod_payments__services(service_id,origin,revision,title,currency,amount_minor,access_mode,duration_seconds,units,state,updated_at)
                VALUES(?,'https://example.test',1,'Fixture','EUR',100,'metered',0,3,'available',1)",[$service]);
            cms_query($db,"INSERT INTO mod_payments__orders(order_id,account_id,origin,service_id,revision,title,currency,amount_minor,access_mode,duration_seconds,units,
                request_key,quote_sha256,state,created_at)
                VALUES(?,7,'https://example.test',?,1,'Fixture','EUR',100,'metered',0,3,?,?,'unpaid',1)",
                [str_repeat('d',32),$service,str_repeat('e',32),str_repeat('2',64)]);
        }
        $snapshot=pt_json(['uid'=>str_repeat('3',32),'locale'=>'en','revision'=>3,'saved'=>1,'fields'=>null]);
        cms_query($db,"INSERT INTO core_history_snapshots(kind,subject,version,snapshot,created_at) VALUES('translation',?,?,?,1)",[str_repeat('4',64),$pg?'3':3,$snapshot]);
        cms_query($db,"INSERT INTO core_history_snapshots(kind,subject,version,snapshot,created_at) VALUES('template',?,?,?,1)",[str_repeat('5',64),str_repeat('6',64),'{"updated":1}']);
        cms_query($db,"INSERT INTO mod_avatars__records(space,record_key,format,payload,revision,updated_at) VALUES('module:avatars','full.json','json',?,1,1)",['{ "name": "α" }']);
        cms_query($db,"INSERT INTO mod_sitemap__connections(scope,origin,provider,property,revision,enabled,updated_at) VALUES(?,'https://example.test','bing','https://example.test/',1,1,1)",[$scope]);
    });
};
// Burn one real identity in each of the seven library sequences. Delete
// in dependency order; the durable allocation floor must survive even
// when the table becomes empty. No direct writes to sqlite_sequence here.
function pt_library_burn(PDO $db,bool $explicit): array {
    return cms_transaction($db,static function(PDO $db) use($explicit): array {
        $pg=CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter;
        $prefix=($pg?'cms_site.':'main.').'mod_text_library__';
        $ids=[];
        $insert=static function(string $suffix,string $columns,array $values) use($db,$prefix,$explicit,&$ids): int {
            if($explicit) {$columns='id,'.$columns;array_unshift($values,1000);}
            $id=cms_insert_id($db,'INSERT INTO '.$prefix.$suffix.'('.$columns.') VALUES('.implode(',',array_fill(0,count($values),'?')).')',$values);
            return $ids['mod_text_library__'.$suffix]=$id;
        };
        $work=$insert('works','entry_revision,kind,collection',[1,'book','portable-identity']);
        $edition=$insert('editions','work_id,title,language,kind,bibliography',[$work,'Fixture','en','original','Synthetic']);
        $section=$insert('sections','edition_id,position,reference,label',[$edition,1,'1','Fixture']);
        $insert('notes','account_id,section_id,section_revision,edition_revision,entry_revision,body,created_at,updated_at',[7,$section,1,1,0,'Fixture note',1,1]);
        $insert('ai_requests','account_id,block_id,section_id,request_key,context_sha256,selection_json,text_page,comparison_page,question,result_json,created_at',
            [7,5,$section,str_repeat('1',32),str_repeat('2',64),'[]',1,1,'Fixture','{}',1]);
        $study=$insert('studies','account_id,block_id,block_revision,collection,work_id,origin,locale,question,start_key,provider_stamp,prompt_revision,created_at,updated_at',
            [7,5,1,'portable-identity',$work,'https://example.test','en','Fixture',str_repeat('3',32),str_repeat('4',64),str_repeat('5',64),1,1]);
        $insert('findings','study_id,section_id,source_token,text_page,quote_start,quote_end,evidence,observation,created_at',
            [$study,$section,str_repeat('6',64),1,0,1,'x','Fixture',1]);
        foreach(array_reverse($ids,true) as $table=>$id)
            cms_query($db,'DELETE FROM '.($pg?'cms_site.':'main.').$table.' WHERE id=?',[$id]);
        return $ids;
    });
}
