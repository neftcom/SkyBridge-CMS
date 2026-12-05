<?php
// The catalogue has already validated each scope. Stage all choices once,
// then expand overlap and descendant sets relationally in the same snapshot.
function cms_backup_seed_choices(PDO $db,array $pages,array $choices): void {
    if (!$db->inTransaction()) throw new LogicException('Backup selection requires a snapshot.');
    $db->exec('CREATE TEMP TABLE backup_page_choices(uid TEXT PRIMARY KEY,mask INTEGER NOT NULL) WITHOUT ROWID;
        CREATE TEMP TABLE backup_content_choices(type_key TEXT NOT NULL,set_key TEXT NOT NULL,mask INTEGER NOT NULL,PRIMARY KEY(type_key,set_key)) WITHOUT ROWID;
        CREATE TEMP TABLE backup_group_sets(root_key TEXT NOT NULL,set_key TEXT NOT NULL,PRIMARY KEY(root_key,set_key)) WITHOUT ROWID');
    $rows=[];foreach($pages as $uid=>$mask) $rows[]=[$uid,$mask];
    cms_insert_batches($db,'INSERT INTO backup_page_choices(uid,mask) VALUES',$rows);
    $rows=[];foreach($choices as $type=>$sets) foreach($sets as $set=>$mask) $rows[]=[$type,$set,$mask];
    cms_insert_batches($db,'INSERT INTO backup_content_choices(type_key,set_key,mask) VALUES',$rows);
    $db->exec(<<<'SQL'
INSERT OR IGNORE INTO backup_pages SELECT uid FROM backup_page_choices;
INSERT OR IGNORE INTO backup_page_media SELECT uid FROM backup_page_choices WHERE mask&2;
INSERT OR IGNORE INTO backup_page_history SELECT uid FROM backup_page_choices WHERE mask&4;
INSERT OR IGNORE INTO backup_blocks SELECT b.id FROM backup_page_choices c JOIN core_page_blocks b ON b.page_uid=c.uid WHERE c.mask&1;
INSERT INTO backup_types
SELECT type_key,max(mask&1)|max(mask&2)|max(mask&4)|max(mask&8)|max(mask&16)|max(mask&32)|max(mask&64)
FROM backup_content_choices WHERE type_key<>'*' GROUP BY type_key
ON CONFLICT(type_key) DO UPDATE SET mask=mask|excluded.mask;
INSERT INTO backup_group_sets
WITH RECURSIVE tree(root_key,set_key) AS (
    SELECT DISTINCT set_key,set_key FROM backup_content_choices WHERE set_key<>'*'
    UNION SELECT t.root_key,s.set_key FROM tree t JOIN core_content_sets s ON s.parent_key=t.set_key
) SELECT root_key,set_key FROM tree;
INSERT OR IGNORE INTO backup_sets SELECT DISTINCT set_key FROM backup_group_sets;
WITH matches(entry_id,mask) AS (
    SELECT e.entry_id,c.mask FROM backup_content_choices c JOIN core_content_entries e ON e.type_key=c.type_key
        WHERE c.set_key='*' AND c.mask&1 AND e.thread_id IS NULL
    UNION ALL
    SELECT e.entry_id,c.mask FROM backup_content_choices c JOIN backup_group_sets g ON g.root_key=c.set_key
        JOIN core_content_members m ON m.set_key=g.set_key JOIN core_content_entries e ON e.entry_id=m.entry_id
        WHERE c.type_key=e.type_key AND c.mask&1 AND e.thread_id IS NULL
    UNION ALL
    SELECT e.entry_id,c.mask FROM backup_content_choices c JOIN backup_group_sets g ON g.root_key=c.set_key
        JOIN core_content_members m ON m.set_key=g.set_key JOIN core_content_entries e ON e.entry_id=m.entry_id
        WHERE c.type_key='*' AND c.mask&1 AND e.thread_id IS NULL
)
INSERT INTO backup_entries SELECT entry_id,max(mask&1)|max(mask&2)|max(mask&4)|max(mask&8)|max(mask&16)|max(mask&32)|max(mask&64)
FROM matches GROUP BY entry_id ON CONFLICT(entry_id) DO UPDATE SET mask=mask|excluded.mask;
INSERT OR IGNORE INTO backup_blocks
SELECT b.id FROM core_page_blocks b WHERE b.module_id='@content' AND EXISTS(
    SELECT 1 FROM backup_content_choices c WHERE c.mask&16 AND (c.type_key='*' OR c.type_key=json_extract(b.config_json,'$.type'))
        AND (c.set_key='*' OR EXISTS(SELECT 1 FROM backup_group_sets g WHERE g.root_key=c.set_key AND g.set_key=json_extract(b.config_json,'$.set')))
);
SQL);
    $db->exec('DROP TABLE backup_page_choices; DROP TABLE backup_content_choices; DROP TABLE backup_group_sets');
}
// Populate a temporary dependency relation in bounded batches. Preserve the
// existing PHP feed-list validator; never parse untrusted lists as SQL.
function cms_backup_block_reference_batch(PDO $db,array $rows): void {
    cms_insert_batches($db,'INSERT OR IGNORE INTO backup_block_refs(block_id,field,target) VALUES',$rows);
}
function cms_backup_emit_block_references(PDO $db,$out): int {
    $count=0;
    $sql="SELECT block_id,field,target FROM backup_block_refs r WHERE
        (field IN ('entry','pin') AND NOT EXISTS(SELECT 1 FROM backup_entries e WHERE e.entry_id=r.target))
        OR (field='feed' AND NOT EXISTS(SELECT 1 FROM backup_blocks b WHERE b.id=CAST(r.target AS INTEGER)))
        ORDER BY block_id,field,target";
    foreach($db->query($sql) as $row) {
        $feed=$row['field']==='feed';
        $key=$feed?['id'=>(int)$row['target'],'block_id'=>(int)$row['block_id']]:
            ['entry_id'=>$row['target'],'block_id'=>(int)$row['block_id'],'field'=>$row['field']];
        cms_backup_stream_write($out,['kind'=>'external','source'=>'core_page_blocks',
            'target'=>$feed?'core_page_blocks':'core_content_entries','key'=>$key]);++$count;
    }
    return $count;
}
