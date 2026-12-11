<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/method.php';
require_once dirname(__DIR__,2).'/system/core/interactive-placement.php';
require_once dirname(__DIR__,2).'/system/ai/client.php';
require_once dirname(__DIR__,2).'/system/ai/prompts.php';

require_once dirname(__DIR__,2).'/system/ai/reading-report.php';

function mod_astro_prashna__sections(array $reading): array {
    $lookup=static fn(string $entry,string $locale):array=>cms_core_api_call('block.astrology.interpretation_guide',compact('entry','locale'),null,1);
    return cms_reading_sections($reading,[
        'house-lord'=>['ruler','ruler_house'],
        'lunar-divisions'=>['moon_house','moon_sign','moon_navamsa','moon_vargottama'],
    ],$lookup,cms_locale());
}

function mod_astro_prashna__rights(PDO $db): array {
    return cms_interactive_placement_grants($db,'astro-prashna',['chart','interpret','explain'],['chart']);
}
function mod_astro_prashna__allowed(array $rights,string $mode): bool {
    $a=$rights['allowed'];
    return $a['chart']&&match($mode) {'chart'=>true,'rules'=>$a['interpret'],'ai'=>$a['interpret']&&$a['explain'],default=>false};
}
function mod_astro_prashna__workspace(array $block,object $page): array {
    $db=cms_db();
    $scope='astro-prashna/'.$block['id'].'/'.$block['revision'];
    $rights=mod_astro_prashna__rights($db);
    $m=['title'=>$block['config']['title']?:cms_mt('astro-prashna','title'),'inputs'=>['local_time'=>gmdate('Y-m-d\TH:i:s'),
        'zone'=>'UTC','offset'=>'','latitude'=>'','longitude'=>''],'csrf'=>null,'rules'=>false,'ai'=>false,'error'=>null,
        'figure'=>null,'timeline'=>null,'reading'=>null,'explanation'=>null];
    if(!defined('HTTPS')||!HTTPS||!mod_astro_prashna__allowed($rights,'chart')||
        !cms_module_output_allowed(cms_section_output_modes($db,$page->uid),'astro-prashna','figure')) return $m;
    header('Cache-Control: private, no-store');header('Referrer-Policy: same-origin');
    $m['csrf']=cms_form_csrf_issue($scope);
    $m['rules']=mod_astro_prashna__allowed($rights,'rules');
    $m['ai']=mod_astro_prashna__allowed($rights,'ai')&&cms_ai_allowed('astro-prashna','explain-prashna');
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST') return $m;
    if(($_POST['astro_observer']??null)==='1'&&sps_same_origin()) {
        foreach(['local_time','latitude','longitude'] as $key) {
            $value=$_POST[$key]??null;
            if(is_string($value)&&$value!==''&&strlen($value)<=32) $m['inputs'][$key]=$value;
        }
    } elseif(($_POST['prashna_block']??null)===(string)$block['id']) {
        $m['submission']=['page_uid'=>$page->uid,'id'=>(int)$block['id'],'revision'=>(int)$block['revision']];
    }
    return $m;
}

function mod_astro_prashna__submitted(array $m): array {
    $p=$m['submission']??null;
    if($p===null) return $m;
    $db=cms_db();
    if($db->inTransaction()) throw new LogicException('Submission inside a read transaction.');
    $rights=mod_astro_prashna__rights($db);$mode=$_POST['prashna_mode']??null;
    $extended=$mode==='extended';
    if($extended) $mode='ai';
    if(!is_string($mode)||!sps_same_origin()||!cms_form_csrf_valid('astro-prashna/'.$p['id'].'/'.$p['revision'],$_POST['csrf']??null)
        ||!mod_astro_prashna__allowed($rights,$mode)||($mode==='ai'&&!$m['ai'])
        ||!cms_interactive_placement_current($db,'astro-prashna','figure',$p)) {
        $m['error']='request_rejected';return $m;
    }
    foreach(array_keys($m['inputs']) as $key) {
        $value=$_POST[$key]??'';
        if(!is_string($value)||strlen($value)>100) {$m['error']='form_invalid';return $m;}
        $m['inputs'][$key]=$value;
    }
    if(!cms_interactive_placement_rate('astro-prashna-chart',$rights)) {$m['error']='block_limit';return $m;}
    $guard=static function()use($db,$p,$rights,$mode):void {
        $current=mod_astro_prashna__rights($db);
        if($current['actor']!==$rights['actor']||$current['owner']!==$rights['owner']||!mod_astro_prashna__allowed($current,$mode)
            ||!cms_interactive_placement_current($db,'astro-prashna','figure',$p)) throw new DomainException('Grant changed.');
    };
    try {
        $m['figure']=mod_astro_prashna__chart($m['inputs']);
        try {$m['timeline']=mod_astro_prashna__timeline($m['figure']['epoch']);}
        catch(Throwable $e) {$m['error']='block_unavailable';}
        if($mode!=='chart') $m['reading']=mod_astro_prashna__reading($m['figure']);
        if($mode!=='chart') $m['sections']=mod_astro_prashna__sections($m['reading']);
        if($mode==='ai') {
            $messages=$extended?cms_reading_report_messages($m['sections'],cms_locale()):[['role'=>'system','content'=>'Explain the supplied Lagna lord, Moon house and D1/D9 sign agreement in the requested language as traditional Prashna symbolism. Do not infer the question, an event or its outcome. Return JSON with one string field "explanation".'],
                ['role'=>'user','content'=>json_encode(['language'=>cms_locale(),'reading'=>$m['reading']],JSON_THROW_ON_ERROR)]];
            $stamp=cms_ai_permission_stamp('astro-prashna','explain-prashna');
            $answer=cms_ai_model('astro-prashna','explain-prashna',$messages,$stamp,$guard);
            if($extended) $m['report']=cms_reading_report_result($answer,$m['sections']);
            else $m['explanation']=sps_ai_result_text(sps_ai_result_object($answer,['explanation'])['explanation'],3600,false);
        }
    } catch(InvalidArgumentException $e) {$m['error']=$m['figure']===null?'form_invalid':'block_unavailable';}
    catch(Throwable $e) {$m['error']='block_unavailable';}
    try {$guard();}
    catch(DomainException $e) {
        $m['error']='request_rejected';$m['figure']=$m['timeline']=$m['reading']=$m['explanation']=$m['sections']=$m['report']=null;
    }
    return $m;
}
