<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/facts.php';
require_once dirname(__DIR__,2).'/system/core/db.php';
require_once dirname(__DIR__,2).'/system/core/query-page.php';

// The controller supplies an authenticated actor, never a request field.
// Every owned read/count/update/delete is scoped before accessing any payload.
function mod_astro_calculations__archive_actor(int $actor): void {
    if ($actor<1) throw new DomainException('archive_unavailable');
}
function mod_astro_calculations__archive_id($id): string {
    if (!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new VedaAstroInput('invalid_archive_id');
    return $id;
}
function mod_astro_calculations__archive_label($raw): string {
    if (!is_string($raw)||strlen($raw)>256||!preg_match('//u',$raw)||preg_match('/[\x00-\x1f\x7f]/',$raw))
        throw new VedaAstroInput('invalid_label');
    return trim($raw);
}
function mod_astro_calculations__archive_revision($raw): int {
    if ((!is_string($raw)&&!is_int($raw))||!preg_match('/^[1-9][0-9]*$/D',(string)$raw))
        throw new VedaAstroInput('invalid_revision');
    $n=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($n===false) throw new VedaAstroInput('invalid_revision');
    return $n;
}
function mod_astro_calculations__archive_tx(PDO $db,int $actor): void {
    mod_astro_calculations__archive_actor($actor);
    if (!$db->inTransaction()) throw new LogicException('Chart archive transaction required.');
}
function mod_astro_calculations__archive_decode(array $row): array {
    try {
        $snapshot=json_decode($row['snapshot_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($snapshot)) throw new VedaAstroUnavailable('invalid_snapshot');
        mod_astro_calculations__snapshot_verify($snapshot);
        if (!hash_equals($row['chart_sha256'],$snapshot['sha256'])||(int)$row['facts_version']!==1)
            throw new VedaAstroUnavailable('invalid_snapshot');
        $out=['id'=>$row['id'],'label'=>$row['label'],'revision'=>(int)$row['revision'],
            'created_at'=>(int)$row['created_at'],'chart'=>$snapshot];
        return $out;
    } catch (Throwable $e) {throw new VedaAstroUnavailable('invalid_snapshot',0,$e);}
}
function mod_astro_calculations__archive_read(PDO $db,int $actor,string $id): ?array {
    mod_astro_calculations__archive_tx($db,$actor);mod_astro_calculations__archive_id($id);
    $row=cms_query($db,'SELECT id,label,chart_sha256,snapshot_json,facts_version,created_at,revision
        FROM mod_astro_calculations__charts WHERE account_id=? AND id=?',[$actor,$id])->fetch();
    return $row?mod_astro_calculations__archive_decode($row):null;
}
function mod_astro_calculations__archive_count(PDO $db,int $actor): int {
    mod_astro_calculations__archive_tx($db,$actor);
    return (int)cms_query($db,'SELECT count(*) FROM mod_astro_calculations__charts WHERE account_id=?',[$actor])->fetchColumn();
}
function mod_astro_calculations__archive_page(PDO $db,int $actor,int $number=1,int $size=20): array {
    mod_astro_calculations__archive_tx($db,$actor);
    if ($number<1||$size<1||$size>50) throw new VedaAstroInput('invalid_archive_page');
    return cms_query_page($db,'SELECT count(*) FROM mod_astro_calculations__charts WHERE account_id=?',
        'SELECT id,label,created_at,revision,chart_sha256 FROM mod_astro_calculations__charts WHERE account_id=? ORDER BY created_at DESC,id LIMIT ? OFFSET ?',
        [$actor],$number,$size);
}
function mod_astro_calculations__archive_save(PDO $db,int $actor,array $chart,$label,$confirmed): array {
    mod_astro_calculations__archive_tx($db,$actor);
    if ($confirmed!=='1') throw new VedaAstroInput('save_consent_required');
    $label=mod_astro_calculations__archive_label($label);
    // The calling write action computes the snapshot on the server. It never
    // accepts a client-supplied snapshot/digest as proof of authenticity.
    mod_astro_calculations__snapshot_verify($chart);
    $raw=json_encode($chart,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $id=bin2hex(random_bytes(16));
    $result=cms_query($db,'INSERT INTO mod_astro_calculations__charts(id,account_id,label,chart_sha256,snapshot_json,facts_version,created_at)
        VALUES(?,?,?,?,?,1,?) ON CONFLICT(account_id,chart_sha256) DO NOTHING',[$id,$actor,$label,$chart['sha256'],$raw,time()]);
    $created=$result->rowCount()===1;
    $row=cms_query($db,'SELECT id,label,chart_sha256,snapshot_json,facts_version,created_at,revision
        FROM mod_astro_calculations__charts WHERE account_id=? AND chart_sha256=?',[$actor,$chart['sha256']])->fetch();
    if (!$row||$row['snapshot_json']!==$raw) throw new VedaAstroUnavailable('invalid_snapshot');
    return ['record'=>mod_astro_calculations__archive_decode($row),'created'=>$created];
}
function mod_astro_calculations__archive_rename(PDO $db,int $actor,string $id,int $revision,$label): void {
    mod_astro_calculations__archive_tx($db,$actor);mod_astro_calculations__archive_id($id);
    if ($revision<1) throw new VedaAstroInput('invalid_revision');
    $label=mod_astro_calculations__archive_label($label);
    if (cms_query($db,'UPDATE mod_astro_calculations__charts SET label=?,revision=revision+1
        WHERE account_id=? AND id=? AND revision=?',[$label,$actor,$id,$revision])->rowCount()!==1)
        throw new DomainException('archive_unavailable');
}
function mod_astro_calculations__archive_delete(PDO $db,int $actor,string $id,int $revision,$confirmed): void {
    mod_astro_calculations__archive_tx($db,$actor);mod_astro_calculations__archive_id($id);
    if ($revision<1||$confirmed!=='1') throw new VedaAstroInput('delete_consent_required');
    if (cms_query($db,'DELETE FROM mod_astro_calculations__charts WHERE account_id=? AND id=? AND revision=?',
        [$actor,$id,$revision])->rowCount()!==1) throw new DomainException('archive_unavailable');
}
function mod_astro_calculations__archive_json(array $chart,array $facts): string {
    if (($facts['snapshot_sha256']??null)!==$chart['sha256']) throw new VedaAstroUnavailable('invalid_snapshot');
    return json_encode(['format'=>1,'chart'=>$chart,'facts'=>$facts],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
}
function mod_astro_calculations__archive_export(array $record): array {
    // Do not export the account ID, private label or administrator credentials.
    $chart=$record['chart'];$facts=mod_astro_calculations__facts($chart);
    return ['filename'=>'chart-'.mod_astro_calculations__archive_id($record['id']).'.json','content_type'=>'application/json',
        'body'=>mod_astro_calculations__archive_json($chart,$facts)];
}
