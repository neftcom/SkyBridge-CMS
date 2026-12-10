<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/store.php';
require_once __DIR__.'/permissions.php';
$evaluate=static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor===null||!$db->inTransaction()||!cms_module_installed($db,'astro-interpretation'))
        throw new AstroRulesUnavailable('ruleset_unavailable');
    $grants=mod_astro_interpretation__permissions($db,$actor);
    $out=[];foreach($inputs as $input){
        $topic=$input['question_topic']??null;
        mod_astro_interpretation__require_topic($grants,$input['facts']['profile'],$topic);
        // Approved rule-set profile is checked against the exact facts by
        // the evaluator; the client cannot claim an allowed profile for
        // a different stored rule-set.
        $out[]=mod_astro_interpretation__evaluate_approved($db,$input['set_key'],$input['version'],$input['facts'],$topic);
    }
    return $out;
};
return ['evaluate'=>$evaluate,'evaluate_context'=>$evaluate,'catalog'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor===null||!$db->inTransaction()) throw new AstroRulesUnavailable('ruleset_unavailable');
    $grants=mod_astro_interpretation__permissions($db,$actor);
    $installed=cms_module_installed($db,'astro-interpretation');
    $out=[];foreach($inputs as $input){
        $topics=mod_astro_interpretation__allowed_topics($grants,$input['profile']);
        if(!$installed||!$topics){$out[]=['items'=>[],'total'=>0,'number'=>1,'pages'=>1,'question_topics'=>[]];continue;}
        $row=mod_astro_interpretation__catalog($db,$input['profile'],$input['page']);
        $row['question_topics']=$topics;$out[]=$row;
    }
    return $out;
}];
