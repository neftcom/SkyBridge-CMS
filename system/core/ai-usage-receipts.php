<?php
// SPDX-License-Identifier: MIT
require_once dirname(__DIR__).'/ai/usage.php';
require_once __DIR__.'/external-receipts.php';
require_once __DIR__.'/module-store.php';
require_once __DIR__.'/access.php';

// Private, numeric-only evidence tied to the already claimed external
// operation. It is intentionally independent of result retention and is
// not an additional provider request or an authorization to dispatch.
function cms_ai_usage_observation_address(string $subject): array {
    if (!cms_core_event_detail_id($subject,64)) throw new InvalidArgumentException('Invalid usage subject.');
    $site=defined('DR')?DR:dirname(__DIR__,2);
    $key='service-data/ai-usage/'.$subject.'.json';
    $a=cms_store_address($site.'/data/private/'.$key);
    if (!$a||$a['space']!=='private'||$a['key']!==$key||$a['site']!==$site)
        throw new LogicException('AI usage namespace unavailable.');
    cms_store_assert_clean($a);
    return $a;
}
function cms_ai_usage_observation_encode(string $subject,array $report,int $now): string {
    if (!cms_core_event_detail_id($subject,64)||$now<1) throw new InvalidArgumentException('Invalid usage observation identity.');
    return json_encode(['schema'=>'cms.ai-usage-observation.v1','subject'=>$subject,'observed_at'=>$now,
        'usage'=>cms_ai_usage_report_validate($report)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
}
// Called by the trusted transport observer as soon as the decoded provider
// response is available, before the document result or live grant is checked.
// A revoked grant must not erase already reported consumption. Only the
// exact claimed attempt and its actor can receive a new observation.
function cms_ai_usage_observe(PDO $db,string $adapter,string $scope,int|string $item,?int $actor,array $report,int $now): void {
    $subject=cms_external_receipt_subject($adapter,$scope,$item);
    $raw=cms_ai_usage_observation_encode($subject,$report,$now);
    cms_transaction($db,static function(PDO $db)use($subject,$actor,$raw,$now): void {
        cms_store_reserve_inside($db);
        $claim=cms_query($db,"SELECT kind,actor_id FROM core_operation_events WHERE subject=? AND kind GLOB 'external.*' ORDER BY event_id DESC LIMIT 1",[$subject])->fetch();
        if (!$claim||$claim['kind']!=='external.claimed'||($claim['actor_id']===null?null:(int)$claim['actor_id'])!==$actor)
            throw new DomainException('No matching claimed AI operation.');
        $a=cms_ai_usage_observation_address($subject);
        $inserted=cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('private',?,'json',?,?)
            ON CONFLICT(space,record_key) DO NOTHING",[$a['key'],$raw,$now])->rowCount()===1;
        if (!$inserted) throw new DomainException('Usage observation already recorded; do not dispatch again.');
    });
}
function cms_ai_usage_observation_read_inside(PDO $db,string $subject): ?array {
    if (!$db->inTransaction()) throw new LogicException('Usage snapshot required.');
    $a=cms_ai_usage_observation_address($subject);
    $row=cms_query($db,"SELECT format,revision,updated_at,payload FROM core_records WHERE space='private' AND record_key=?",[$a['key']])->fetch();
    if (!$row) return null;
    if ($row['format']!=='json'||(int)$row['revision']!==1||!is_string($row['payload'])||strlen($row['payload'])>4096)
        throw new DomainException('Usage observation unavailable or changed.');
    $v=json_decode($row['payload'],true,16,JSON_THROW_ON_ERROR);
    if (!is_array($v)||count($v)!==4||($v['schema']??null)!=='cms.ai-usage-observation.v1'||
        ($v['subject']??null)!==$subject||!is_int($v['observed_at']??null)||$v['observed_at']!==(int)$row['updated_at']||
        !is_array($v['usage']??null)||cms_ai_usage_observation_encode($subject,$v['usage'],$v['observed_at'])!==$row['payload'])
        throw new DomainException('Usage observation unavailable or changed.');
    return $v;
}
function cms_ai_usage_observation_open(PDO $db,int $actor,string $subject): ?array {
    return cms_transaction($db,static function(PDO $db)use($actor,$subject): ?array {
        if ($actor<1||!cms_access_owner($db,$actor)||!cms_access_current($db,$actor))
            throw new DomainException('Private usage observation denied.');
        return cms_ai_usage_observation_read_inside($db,$subject);
    });
}
