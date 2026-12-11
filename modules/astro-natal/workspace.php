<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/method.php';
require_once __DIR__.'/private.php';
require_once dirname(__DIR__,2).'/system/core/interactive-placement.php';
require_once dirname(__DIR__,2).'/system/ai/client.php';
require_once dirname(__DIR__,2).'/system/ai/prompts.php';

function mod_astro_natal__rights(PDO $db): array {
    return cms_interactive_placement_grants($db,'astro-natal',['chart','interpret','explain'],['chart']);
}
function mod_astro_natal__allowed(array $rights,string $mode): bool {
    $a=$rights['allowed'];
    return $a['chart']&&match($mode) {'chart'=>true,'rules'=>$a['interpret'],'ai'=>$a['interpret']&&$a['explain'],default=>false};
}
function mod_astro_natal__workspace(array $block,object $page): array {
    $db=cms_db();$rights=mod_astro_natal__rights($db);
    $inputs=mod_astro_natal__empty_inputs();
    $m=['title'=>$block['config']['title']?:cms_mt('astro-natal','title'),'inputs'=>$inputs,'figure'=>null,'reading'=>null,
        'private'=>false,'tab'=>'chart','personal'=>null,'history'=>null,'reference'=>null,'comparison'=>null,'saved'=>false,
        'path'=>sps_site_page_path($page->id),'explanation'=>null,'error'=>null,'csrf'=>null,'rules'=>false,'ai'=>false];
    if(!defined('HTTPS')||!HTTPS||!mod_astro_natal__allowed($rights,'chart')||
        !cms_module_output_allowed(cms_section_output_modes($db,$page->uid),'astro-natal','figure')) return $m;
    header('Referrer-Policy: same-origin');
    header('Cache-Control: private, no-store');
    $m['csrf']=cms_form_csrf_issue('astro-natal/'.$block['id'].'/'.$block['revision']);
    $m['rules']=mod_astro_natal__allowed($rights,'rules');
    $m['ai']=mod_astro_natal__allowed($rights,'ai')&&cms_ai_allowed('astro-natal','explain-natal');
    $actor=$rights['actor'];
    $m['private']=$actor!==null&&!$rights['owner'];
    if($m['private']) {
        $tab=$_GET['natal_tab']??((($_GET['tab']??null)==='module')?'data':'chart');
        $m['tab']=in_array($tab,['chart','data','history','analysis'],true)?$tab:'chart';
        if($m['tab']==='data') $m['personal']=mod_astro_natal__mine($db,$actor);
        if(in_array($m['tab'],['history','analysis'],true)) {
            $number=filter_var($_GET['natal_page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($m['tab']==='history') {
                $archive=cms_account_module_placement($db,$GLOBALS['User'],$GLOBALS['Config'],'astro-calculations','workspace','interact');
                if($archive) $m['archive_href']=cms_ui_path(sps_site_page_path($archive['page']->id)).'#block-'.$archive['id'];
            }
            $m['history']=mod_astro_natal__history($db,$actor,$number?:1);
            if(isset($_GET['natal_id'])) {
                $saved=mod_astro_natal__saved($db,$actor,$_GET['natal_id']);
                if(!$saved) {$m['error']='request_rejected';return $m;}
                $m['reference']=$_GET['natal_id'];
                $m['inputs']=$saved['inputs'];$m['figure']=$saved['figure'];
                if($m['tab']==='analysis'&&isset($_GET['natal_other'])) {
                    $other=mod_astro_natal__saved($db,$actor,$_GET['natal_other']);
                    if(!$other||$_GET['natal_other']===$m['reference']) {$m['error']='request_rejected';return $m;}
                    $m['comparison']=['utc'=>$other['figure']['utc'],'rows'=>mod_astro_natal__changes($saved['figure'],$other['figure'])];
                }
            }
        }
    }
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST') return $m;
    if(($_POST['astro_observer']??null)==='1'&&sps_same_origin()) {
        // Observer location is a starting point; birth time must be entered independently.
        foreach(['latitude','longitude'] as $k) if(is_string($_POST[$k]??null)&&strlen($_POST[$k])<=32) $m['inputs'][$k]=$_POST[$k];
    } elseif(($_POST['natal_block']??null)===(string)$block['id']) {
        $m['submission']=['page_uid'=>$page->uid,'id'=>(int)$block['id'],'revision'=>(int)$block['revision']];
    }
    return $m;
}
function mod_astro_natal__submitted(array $m): array {
    $p=$m['submission']??null;
    if($p===null) return $m;
    $db=cms_db();
    if($db->inTransaction()) throw new LogicException('Natal calculation inside page read transaction.');
    $rights=mod_astro_natal__rights($db);
    $mode=$_POST['natal_mode']??null;
    $current=static fn(): bool=>cms_interactive_placement_current($db,'astro-natal','figure',$p);
    $personalMode=in_array($mode,['use','store','remember'],true);
    if(!is_string($mode)||($personalMode&&(!$m['private']||$rights['actor']===null||$rights['owner']))||!sps_same_origin()||!cms_form_csrf_valid('astro-natal/'.$p['id'].'/'.$p['revision'],$_POST['csrf']??null)||
        !$current()||!mod_astro_natal__allowed($rights,$personalMode?'chart':$mode)||($mode==='ai'&&!$m['ai'])) {
        $m['error']='request_rejected';return $m;
    }
    $stillAllowed=static function(string $mode)use($db,$current,$rights): bool {
        $now=mod_astro_natal__rights($db);
        return $now['actor']===$rights['actor']&&$now['owner']===$rights['owner']&&$current()&&mod_astro_natal__allowed($now,$mode);
    };
    try {
        if($mode==='use') {
            $m['inputs']=mod_astro_natal__mine($db,$rights['actor'])['inputs'];$m['tab']='chart';return $m;
        }
        $m['inputs']=mod_astro_natal__fields($_POST);
        if($mode==='store') {
            $revision=filter_var($_POST['birth_revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            if($revision===false) throw new InvalidArgumentException('Invalid revision.');
            $m['saved']=cms_transaction($db,static function(PDO $db)use($rights,$revision,$m,$stillAllowed): bool {
                if(!$stillAllowed('chart')) throw new DomainException('Grant changed.');
                return mod_astro_natal__save_inputs($db,$rights['actor'],$revision,$m['inputs']);
            });
            $m['tab']='data';$m['personal']=mod_astro_natal__mine($db,$rights['actor']);
            if(!$m['saved']) $m['error']='settings_conflict';
            return $m;
        }
        if(!cms_interactive_placement_rate('astro-natal-chart',$rights)) {$m['error']='block_limit';return $m;}
        $in=$m['inputs'];
        $m['figure']=mod_astro_natal__chart(['local_time'=>$in['birth_date'].'T'.$in['birth_time'],'zone'=>$in['zone'],
            'offset'=>$in['offset'],'latitude'=>$in['latitude'],'longitude'=>$in['longitude']]);
        if($mode==='remember') {
            cms_transaction($db,static function(PDO $db)use($m,$rights,$stillAllowed): void {
                if(!$stillAllowed('chart')) throw new DomainException('Grant changed.');
                mod_astro_natal__remember($db,$rights['actor'],$m['inputs'],$m['figure']);
            });
            $m['saved']=true;return $m;
        }
        if($mode==='chart') return $m;
        $m['reading']=mod_astro_natal__reading($m['figure']);
        if($mode==='ai') {
            $guard=static function()use($stillAllowed): void {
                if(!$stillAllowed('ai')) throw new DomainException('Grant changed.');
            };
            $stamp=cms_ai_permission_stamp('astro-natal','explain-natal');
            $raw=cms_ai_model('astro-natal','explain-natal',mod_astro_natal__messages($m['reading'],cms_locale()),$stamp,$guard);
            $guard();
            $m['explanation']=sps_ai_result_text(sps_ai_result_object($raw,['explanation'])['explanation'],3600,false);
        }
    } catch(InvalidArgumentException $e) {
        $m['error']=$m['figure']===null?'form_invalid':'block_unavailable';
    } catch(Throwable $e) {
        $m['error']='block_unavailable';
    }
    if($m['reading']!==null&&!$stillAllowed('rules')) {
        $m['figure']=$m['reading']=$m['explanation']=null;$m['error']='request_rejected';
    }
    return $m;
}
