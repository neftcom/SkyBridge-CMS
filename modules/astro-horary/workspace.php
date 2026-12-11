<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/lunar.php';
require_once dirname(__DIR__,2).'/system/core/account-session.php';
require_once dirname(__DIR__,2).'/system/core/form-values.php';
require_once dirname(__DIR__,2).'/system/admin-session.php';
require_once dirname(__DIR__,2).'/system/ai/client.php';
require_once dirname(__DIR__,2).'/system/ai/prompts.php';

function mod_astro_horary__rights(PDO $db): array {
    $actor=cms_account_session_actor($db);
    $keys=['chart','interpret','explain'];
    foreach(mod_astro_horary__topics() as $topic=>$house) $keys[]='topic_'.$topic;
    $permissions=array_map(static fn(string $k): string=>'module.astro-horary.'.$k,$keys);
    $grants=cms_access_features($db,$actor,$permissions);
    $owner=cms_module_owner_session($db);
    $allowed=[];
    foreach($keys as $i=>$key) {
        $allowed[$key]=$owner||($grants[$permissions[$i]]&&($actor!==null||$key==='chart'));
    }
    return ['actor'=>$actor,'owner'=>$owner,'allowed'=>$allowed];
}

function mod_astro_horary__allowed(array $rights,string $mode,string $topic): bool {
    $allows=$rights['allowed'];
    if(!$allows['chart']) return false;
    if($mode==='chart') return true;
    return in_array($mode,['rules','ai'],true)&&$allows['interpret']&&($allows['topic_'.$topic]??false)
        &&($mode!=='ai'||$allows['explain']);
}

function mod_astro_horary__messages(array $judgment,string $language): array {
    return [
        ['role'=>'system','content'=>'Explain the given traditional horary reading in the requested language. Describe only the supplied house, significators, aspect phase and mutual domicile. A phase describes instantaneous motion. Do not infer future perfection, outcomes or dates. Return one JSON object with the single string field "explanation".'],
        ['role'=>'user','content'=>json_encode(['language'=>$language,'judgment'=>$judgment],JSON_THROW_ON_ERROR)]
    ];
}

function mod_astro_horary__ai_text(string $raw): string {
    $data=sps_ai_result_object($raw,['explanation']);
    return sps_ai_result_text($data['explanation'],3600,false);
}

function mod_astro_horary__workspace(array $block,object $page): array {
    $db=cms_db();
    $rights=mod_astro_horary__rights($db);
    $inputs=['local_time'=>gmdate('Y-m-d\TH:i:s'),'zone'=>'UTC','offset'=>'','latitude'=>'','longitude'=>''];
    $model=['title'=>$block['config']['title']?:cms_mt('astro-horary','title'),'inputs'=>$inputs,'topic'=>'',
        'days'=>7,'timing'=>null,'timing_error'=>false,'lunar'=>null,'lunar_error'=>false,'topics'=>[],'figure'=>null,'judgment'=>null,'explanation'=>null,'error'=>null,'csrf'=>null,'ai'=>false];
    if(!cms_module_output_allowed(cms_section_output_modes($db,$page->uid),'astro-horary','figure')) return $model;
    if(!$rights['allowed']['chart']||!defined('HTTPS')||!HTTPS) return $model;
    $scope='astro-horary/'.$block['id'].'/'.$block['revision'];
    header('Referrer-Policy: same-origin');
    $model['csrf']=cms_form_csrf_issue($scope);
    foreach(mod_astro_horary__topics() as $id=>$house) {
        if(mod_astro_horary__allowed($rights,'rules',$id)) $model['topics'][]=$id;
    }
    $model['ai']=$model['topics']&&$rights['allowed']['explain']&&cms_ai_allowed('astro-horary','explain-figure');
    $post=$_POST;
    if(($post['astro_observer']??null)==='1'&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&sps_same_origin()) {
        foreach(['local_time','latitude','longitude'] as $key) {
            $value=$post[$key]??null;
            if(is_string($value)&&$value!==''&&strlen($value)<=32) $model['inputs'][$key]=$value;
        }
        return $model;
    }
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'||($post['horary_block']??null)!==(string)$block['id']) return $model;
    $model['submission']=['page_uid'=>$page->uid,'id'=>(int)$block['id'],'revision'=>(int)$block['revision']];
    return $model;
}

function mod_astro_horary__placement_current(PDO $db,array $p): bool {
    return cms_module_output_allowed(cms_section_output_modes($db,$p['page_uid']),'astro-horary','figure')
        &&cms_content_page_scope_allowed($db,$p['page_uid'],cms_account_session_actor($db),cms_site_section_host_key())
        &&(bool)cms_query($db,'SELECT 1 FROM core_page_blocks WHERE id=? AND page_uid=? AND module_id=? AND revision=? AND enabled=1',
            [$p['id'],$p['page_uid'],'astro-horary',$p['revision']])->fetchColumn();
}

// The page model is built in a database read transaction. Only the displayed
// placement handles the submit, after that transaction has closed.
function mod_astro_horary__submitted(array $model): array {
    $placement=$model['submission']??null;
    if($placement===null) return $model;
    $db=cms_db();
    if($db->inTransaction()) throw new LogicException('Horary submission inside a read transaction.');
    $post=$_POST;
    $rights=mod_astro_horary__rights($db);
    $mode=$post['horary_mode']??null;
    $topic=$post['horary_topic']??'';
    $scope='astro-horary/'.$placement['id'].'/'.$placement['revision'];
    if(!sps_same_origin()||!cms_form_csrf_valid($scope,$post['csrf']??null)||!mod_astro_horary__placement_current($db,$placement)
        ||!is_string($mode)||!is_string($topic)
        ||!mod_astro_horary__allowed($rights,$mode,$topic)||($mode==='ai'&&!$model['ai'])) {
        $model['error']='request_rejected';
        return $model;
    }
    $model['topic']=in_array($topic,$model['topics'],true)?$topic:'';
    try {
        if($mode!=='chart') {
            $choice=$post['horary_days']??'7';
            if(!is_string($choice)) throw new InvalidArgumentException('Invalid horary search interval.');
            $model['days']=mod_astro_horary__days($choice);
        }
        foreach($model['inputs'] as $key=>$default) {
            $value=$post[$key]??'';
            if(!is_string($value)||strlen($value)>100) throw new InvalidArgumentException('Invalid chart field.');
            $model['inputs'][$key]=$value;
        }
        $principal=$rights['owner']?'owner':($rights['actor']!==null?'account-'.$rights['actor']:'guest-'.hash('sha256',(string)IP));
        if(!cms_rate_reserve('astro-horary-chart',$principal,12,60)) {
            $model['error']='block_limit';return $model;
        }
        $figure=mod_astro_horary__chart($model['inputs']);
        $model['figure']=$figure;
        if($mode==='chart') return $model;
        $judgment=mod_astro_horary__judgment($figure,$topic);
        $model['judgment']=$judgment;
        try {
            $model['timing']=mod_astro_horary__timing($figure,$judgment,$model['days']);
        } catch(Throwable $e) {
            $model['timing_error']=true;
        }
        try {
            $model['lunar']=mod_astro_horary__lunar($figure,$model['days']);
        } catch(Throwable $e) {
            $model['lunar_error']=true;
        }
        if($mode==='ai') {
            $guard=static function()use($db,$rights,$topic,$placement): void {
                $now=mod_astro_horary__rights($db);
                if($now['actor']!==$rights['actor']||$now['owner']!==$rights['owner']||!mod_astro_horary__allowed($now,'ai',$topic)
                    ||!mod_astro_horary__placement_current($db,$placement))
                    throw new DomainException('Grant changed.');
            };
            $stamp=cms_ai_permission_stamp('astro-horary','explain-figure');
            $raw=cms_ai_model('astro-horary','explain-figure',mod_astro_horary__messages($judgment,cms_locale()),$stamp,$guard);
            $guard();
            $model['explanation']=mod_astro_horary__ai_text($raw);
        }
    } catch(InvalidArgumentException $e) {
        $model['error']=$model['judgment']===null?'form_invalid':'block_unavailable';
    } catch(Throwable $e) {
        $model['error']='block_unavailable';
    }
    if($model['judgment']!==null) {
        $current=mod_astro_horary__rights($db);
        if($current['actor']!==$rights['actor']||$current['owner']!==$rights['owner']
            ||!mod_astro_horary__placement_current($db,$placement)||!mod_astro_horary__allowed($current,'rules',$topic)) {
            $model['figure']=$model['judgment']=$model['timing']=$model['lunar']=$model['explanation']=null;
            $model['error']='request_rejected';
        }
    }
    return $model;
}
