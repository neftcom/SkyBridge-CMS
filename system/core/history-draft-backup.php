<?php
// Internal companion of history-store.php: draft changes and backup row validation.
function cms_history_draft_reserve_inside(PDO $db): void {
    require_once dirname(__DIR__).'/database/adapter.php';
    cms_database_reserve_writer($db);
}
function cms_history_draft_change_inside(PDO $db,string $key,?string $before,?string $after): void {
    if (!$db->inTransaction()) throw new LogicException('Draft transaction required.');
    if (!preg_match('/^[a-f0-9]{64}\.json$/D',$key)) throw new InvalidArgumentException('Invalid draft key.');
    if ($after!==null) {
        $draft=json_decode($after,true,32,JSON_THROW_ON_ERROR);$c=$draft['context']??null;
        if (!is_array($draft)||($draft['schema']??null)!=='sps.editor.draft'||($draft['version']??null)!==1||!is_array($c)||
            !isset($c['kind'],$c['mode'],$c['id'])||cms_history_draft_identity($c).'.json'!==$key)
            throw new InvalidArgumentException('Invalid draft identity.');
    }
    if ($before===null) {
        if ($after===null) throw new LogicException('Empty draft mutation.');
        $q=cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('drafts',?,'json',?,?) ON CONFLICT(space,record_key) DO NOTHING",[$key,$after,time()]);
    } elseif ($after===null) {
        $q=cms_query($db,"DELETE FROM core_records WHERE space='drafts' AND record_key=? AND format='json' AND payload=?",[$key,$before]);
    } else {
        $q=cms_query($db,"UPDATE core_records SET payload=?,updated_at=?,revision=revision+1 WHERE space='drafts' AND record_key=? AND format='json' AND payload=?",[$after,time(),$key,$before]);
    }
    if ($q->rowCount()!==1) throw new DomainException('Draft changed.');
}

// Selected backup is not a second history writer. Both stream emission and
// verification use the same snapshot identity contract. Private template
// drafts and their history never enter a public-content selection.
function cms_history_backup_validate_row(string $table,array $row): void {
    if ($table==='core_history_snapshots') {
        if (!in_array($row['kind']??null,['material','page','translation'],true)||!is_string($row['subject']??null)||
            (!is_int($row['version']??null)&&!is_string($row['version']??null))||!is_string($row['snapshot']??null)||
            !is_int($row['created_at']??null)||$row['created_at']<0) throw new InvalidArgumentException('Invalid or private history row.');
        cms_history_decode($row['kind'],$row['subject'],$row['version'],$row['snapshot']);
    } elseif (in_array($table,['core_records','core_record_rows','core_content_history'],true))
        throw new InvalidArgumentException('Unexpected general record or obsolete history table.');
}
