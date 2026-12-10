<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/model.php';
require_once dirname(__DIR__,2).'/system/core/access.php';

// The operation's existing evaluate grant remains mandatory. Subject
// permissions are additional live account grants from the core catalogue.
// No anonymous, payment, owner or AI authorization is implied.
function mod_astro_interpretation__permission_names(): array {
    $out=['evaluate'];
    foreach(mod_astro_interpretation__profiles() as $profile)$out[]='profile_'.$profile;
    foreach(mod_astro_interpretation__question_topics() as $topic)$out[]='topic_'.$topic;
    return $out;
}
function mod_astro_interpretation__permissions(PDO $db,int $actor): array {
    if(!$db->inTransaction())throw new LogicException('Interpretation access snapshot required.');
    $prefix='module.astro-interpretation.';$keys=mod_astro_interpretation__permission_names();
    $full=array_map(static fn(string $k):string=>$prefix.$k,$keys);
    $grants=cms_access_allowed_many($db,$actor,$full);$out=[];
    foreach($keys as $key)$out[$key]=$grants[$prefix.$key]??false;
    return $out;
}
function mod_astro_interpretation__allowed_topics(array $grants,string $profile): array {
    if(!in_array($profile,mod_astro_interpretation__profiles(),true))
        mod_astro_interpretation__fail('profile_mismatch');
    if(($grants['evaluate']??false)!==true||($grants['profile_'.$profile]??false)!==true)return [];
    return array_values(array_filter(mod_astro_interpretation__question_topics(),
        static fn(string $topic):bool=>($grants['topic_'.$topic]??false)===true));
}
function mod_astro_interpretation__require_topic(array $grants,string $profile,?string $topic): void {
    // Omitted focus preserves the legacy null interpretation semantics,
    // but is authorized as a general question, never a permission bypass.
    if(!in_array($topic??'general',mod_astro_interpretation__allowed_topics($grants,$profile),true))
        throw new AstroRulesUnavailable('ruleset_unavailable');
}
