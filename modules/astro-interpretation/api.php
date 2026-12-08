<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/store.php';
$evaluate=static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor===null||!$db->inTransaction()||!cms_module_installed($db,'astro-interpretation'))
        throw new AstroRulesUnavailable('ruleset_unavailable');
    $out=[];foreach($inputs as $input)
        $out[]=mod_astro_interpretation__evaluate_approved($db,$input['set_key'],$input['version'],$input['facts'],$input['question_topic']??null);
    return $out;
};
return ['evaluate'=>$evaluate,'evaluate_context'=>$evaluate,'catalog'=>static function(PDO $db,array $inputs,?int $actor): array {
    if ($actor===null||!$db->inTransaction()) throw new AstroRulesUnavailable('ruleset_unavailable');
    $out=[];foreach($inputs as $input)
        $out[]=cms_module_installed($db,'astro-interpretation')
            ?mod_astro_interpretation__catalog($db,$input['profile'],$input['page'])
            :['items'=>[],'total'=>0,'number'=>1,'pages'=>1,'question_topics'=>[]];
    return $out;
}];
