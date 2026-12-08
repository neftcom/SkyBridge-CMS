<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/model.php';
require_once dirname(__DIR__,2).'/system/core/db.php';
require_once dirname(__DIR__,2).'/system/core/query-page.php';
function mod_astro_interpretation__tx(PDO $db): void {
    if (!$db->inTransaction()) throw new LogicException('Ruleset transaction required.');
}
function mod_astro_interpretation__read(PDO $db,string $key,int $version,bool $approved=false): ?array {
    mod_astro_interpretation__tx($db);mod_astro_interpretation__key($key);mod_astro_interpretation__int($version,1);
    $row=cms_query($db,'SELECT * FROM mod_astro_interpretation__rule_sets WHERE set_key=? AND version=?'.($approved?" AND state='approved'":''),[$key,$version])->fetch();
    if (!$row) return null;
    $raw=$row['payload_json'];
    if (!hash_equals($row['payload_sha256'],hash('sha256',$raw))) throw new AstroRulesUnavailable('damaged_ruleset');
    $set=mod_astro_interpretation__ruleset(mod_astro_interpretation__json($raw,524288));
    if (mod_astro_interpretation__encode($set)!==$raw||$row['profile']!==$set['profile']||$row['title']!==$set['title'])
        throw new AstroRulesUnavailable('damaged_ruleset');
    unset($row['payload_json']);$row['set']=$set;
    return $row;
}
function mod_astro_interpretation__create(PDO $db,string $key,int $expected,array $payload): int {
    mod_astro_interpretation__tx($db);mod_astro_interpretation__key($key);mod_astro_interpretation__int($expected,0,PHP_INT_MAX-1);
    $set=mod_astro_interpretation__ruleset($payload);$raw=mod_astro_interpretation__encode($set);$digest=hash('sha256',$raw);
    // Acquire the write boundary in the same statement as the CAS; neither
    // old versions nor their approved content can be overwritten.
    $q=cms_query($db,'INSERT INTO mod_astro_interpretation__rule_sets(set_key,version,profile,title,payload_json,payload_sha256,created_at)
        SELECT ?,?,?,?,?,?,? WHERE ?=coalesce((SELECT max(version) FROM mod_astro_interpretation__rule_sets WHERE set_key=?),0)
        ON CONFLICT(set_key,version) DO NOTHING',[$key,$expected+1,$set['profile'],$set['title'],$raw,$digest,time(),$expected,$key]);
    if ($q->rowCount()!==1) throw new AstroRulesUnavailable('ruleset_changed');
    return $expected+1;
}
function mod_astro_interpretation__review(PDO $db,string $key,int $version,int $revision,string $action,$confirmed): void {
    mod_astro_interpretation__tx($db);mod_astro_interpretation__key($key);
    mod_astro_interpretation__int($version,1);mod_astro_interpretation__int($revision,1);
    if ($confirmed!=='1'||!in_array($action,['approve','withdraw'],true)) mod_astro_interpretation__fail('review_required');
    $row=mod_astro_interpretation__read($db,$key,$version);
    $before=$action==='approve'?'draft':'approved';$after=$action==='approve'?'approved':'withdrawn';
    if (!$row||$row['state']!==$before||(int)$row['review_revision']!==$revision)
        throw new AstroRulesUnavailable('ruleset_changed');
    // The human confirms edition, citation, rule accuracy and permitted
    // use, including per-source AI flags. This is not automated rights proof.
    if (cms_query($db,'UPDATE mod_astro_interpretation__rule_sets SET state=?,review_revision=review_revision+1,reviewed_at=?
        WHERE set_key=? AND version=? AND review_revision=? AND state=?',
        [$after,max(time(),(int)$row['created_at']),$key,$version,$revision,$before])->rowCount()!==1)
        throw new AstroRulesUnavailable('ruleset_changed');
}
function mod_astro_interpretation__page(PDO $db,int $page,bool $approved=false): array {
    mod_astro_interpretation__tx($db);
    $where=$approved?" WHERE state='approved'":'';
    return cms_query_page($db,'SELECT count(*) FROM mod_astro_interpretation__rule_sets'.$where,
        'SELECT set_key,version,profile,title,state,review_revision FROM mod_astro_interpretation__rule_sets'.$where.' ORDER BY set_key,version DESC LIMIT ? OFFSET ?',[],max(1,$page),30);
}
function mod_astro_interpretation__evaluate_approved(PDO $db,string $key,int $version,array $facts,?string $questionTopic=null): array {
    $row=mod_astro_interpretation__read($db,$key,$version,true);
    if ($row===null) throw new AstroRulesUnavailable('ruleset_unavailable');
    return ['set_key'=>$key,'version'=>$version,'review_revision'=>(int)$row['review_revision']]+mod_astro_interpretation__evaluate($facts,$row['set'],$questionTopic);
}

function mod_astro_interpretation__catalog(PDO $db,string $profile,int $page): array {
    mod_astro_interpretation__tx($db);mod_astro_interpretation__int($page,1);
    if (!in_array($profile,mod_astro_interpretation__profiles(),true)) mod_astro_interpretation__fail('profile_mismatch');
    $r=cms_query_page($db,"SELECT count(*) FROM mod_astro_interpretation__rule_sets WHERE state='approved' AND profile=?",
        "SELECT set_key,version,profile,title,review_revision FROM mod_astro_interpretation__rule_sets
        WHERE state='approved' AND profile=? ORDER BY set_key,version DESC LIMIT ? OFFSET ?",[$profile],$page,30);
    foreach($r['items'] as &$row) {$row['version']=(int)$row['version'];$row['review_revision']=(int)$row['review_revision'];}
    unset($row);return $r+['question_topics'=>mod_astro_interpretation__question_topics()];
}
