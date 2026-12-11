<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/account-birth-chart-data.php';
require_once __DIR__.'/interactive-placement.php';
require_once dirname(__DIR__).'/ai/client.php';
require_once dirname(__DIR__).'/ai/prompts.php';

function cms_birth_chart_rights(PDO $db,string $module): array {
    return cms_interactive_placement_grants($db,$module,['chart','interpret','explain'],['chart']);
}
function cms_birth_chart_allowed(array $rights,string $mode): bool {
    $a=$rights['allowed'];
    return $a['chart']&&match($mode) {'chart'=>true,'rules'=>$a['interpret'],'ai'=>$a['interpret']&&$a['explain'],default=>false};
}
function cms_birth_chart_workspace(array $block,object $page,array $method): array {
    $module=$method['id'];
    $db=cms_db();$rights=cms_birth_chart_rights($db,$module);
    $inputs=cms_birth_chart_empty_inputs();
    $m=['title'=>$block['config']['title']?:cms_mt($module,'title'),'inputs'=>$inputs,'figure'=>null,'reading'=>null,
        'private'=>false,'tab'=>'chart','personal'=>null,'history'=>null,'reference'=>null,'comparison'=>null,'saved'=>false,
        'path'=>sps_site_page_path($page->id),'explanation'=>null,'error'=>null,'csrf'=>null,'rules'=>false,'ai'=>false];
    if(!defined('HTTPS')||!HTTPS||!cms_birth_chart_allowed($rights,'chart')||
        !cms_module_output_allowed(cms_section_output_modes($db,$page->uid),$module,'figure')) return $m;
    header('Referrer-Policy: same-origin');
    header('Cache-Control: private, no-store');
    $m['csrf']=cms_form_csrf_issue($module.'/'.$block['id'].'/'.$block['revision']);
    $m['rules']=cms_birth_chart_allowed($rights,'rules');
    $m['ai']=cms_birth_chart_allowed($rights,'ai')&&cms_ai_allowed($module,$method['ai_task']);
    $actor=$rights['actor'];
    $m['private']=$actor!==null&&!$rights['owner'];
    if($m['private']) {
        $tab=$block['account_section']??$_GET['natal_tab']??'chart';
        $m['tab']=in_array($tab,['chart','data','history','analysis'],true)?$tab:'chart';
        if($m['tab']==='data') $m['personal']=cms_birth_chart_mine($db,$module,$actor);
        if(in_array($m['tab'],['history','analysis'],true)) {
            $number=filter_var($_GET['natal_page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($m['tab']==='history'&&isset($method['archive_link'])) {
                $href=$method['archive_link']($db);
                if($href!==null) $m['archive_href']=$href;
            }
            $m['history']=cms_birth_chart_history($db,$module,$actor,$number?:1);
            if(isset($_GET['natal_id'])) {
                $saved=cms_birth_chart_saved($db,$module,$actor,$_GET['natal_id']);
                if(!$saved) {$m['error']='request_rejected';return $m;}
                $m['reference']=$_GET['natal_id'];
                $m['inputs']=$saved['inputs'];$m['figure']=$saved['figure'];
                if($m['tab']==='analysis'&&isset($_GET['natal_other'])) {
                    $other=cms_birth_chart_saved($db,$module,$actor,$_GET['natal_other']);
                    if(!$other||$_GET['natal_other']===$m['reference']) {$m['error']='request_rejected';return $m;}
                    $m['comparison']=['id'=>$_GET['natal_other'],'utc'=>$other['figure']['utc'],'inputs'=>$other['inputs'],
                        'rows'=>$method['changes']($saved['figure'],$other['figure'])];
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
function cms_birth_chart_submitted(array $m,array $method): array {
    $module=$method['id'];
    $p=$m['submission']??null;
    if($p===null) return $m;
    $db=cms_db();
    if($db->inTransaction()) throw new LogicException('Natal calculation inside page read transaction.');
    $rights=cms_birth_chart_rights($db,$module);
    $mode=$_POST['natal_mode']??null;
    $extended=$mode==='extended';
    $compare=$mode==='compare';
    if($extended) $mode='ai';
    if($compare) $mode='rules';
    $savedForm=array_key_exists('natal_saved',$_POST);
    $current=static fn(): bool=>cms_interactive_placement_current($db,$module,'figure',$p);
    $personalMode=in_array($mode,['use','store','remember'],true);
    if(!is_string($mode)||($personalMode&&(!$m['private']||$rights['actor']===null||$rights['owner']))||!sps_same_origin()||!cms_form_csrf_valid($module.'/'.$p['id'].'/'.$p['revision'],$_POST['csrf']??null)||
        !$current()||!cms_birth_chart_allowed($rights,$personalMode?'chart':$mode)||($mode==='ai'&&!$m['ai'])) {
        $m['error']='request_rejected';return $m;
    }
    if($savedForm||$compare||$m['reference']!==null) {
        if(!$savedForm||!$m['private']||$rights['actor']===null||$rights['owner']||!in_array($mode,['rules','ai'],true)||
            !is_string($m['reference'])||$_POST['natal_saved']!==$m['reference']||
            ($compare&&(!isset($m['comparison']['id'])||($_POST['natal_other']??null)!==$m['comparison']['id']))) {
            $m['error']='request_rejected';return $m;
        }
    }
    $stillAllowed=static function(string $mode)use($db,$current,$rights,$module): bool {
        $now=cms_birth_chart_rights($db,$module);
        return $now['actor']===$rights['actor']&&$now['owner']===$rights['owner']&&$current()&&cms_birth_chart_allowed($now,$mode);
    };
    try {
        if($mode==='use') {
            $m['inputs']=cms_birth_chart_mine($db,$module,$rights['actor'])['inputs'];$m['tab']='chart';return $m;
        }
        if(!$savedForm) $m['inputs']=cms_birth_chart_fields($_POST);
        if($mode==='store') {
            $revision=filter_var($_POST['birth_revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            if($revision===false) throw new InvalidArgumentException('Invalid revision.');
            $m['saved']=cms_transaction($db,static function(PDO $db)use($rights,$revision,$m,$stillAllowed,$module): bool {
                if(!$stillAllowed('chart')) throw new DomainException('Grant changed.');
                return cms_birth_chart_save_inputs($db,$module,$rights['actor'],$revision,$m['inputs']);
            });
            $m['tab']='data';$m['personal']=cms_birth_chart_mine($db,$module,$rights['actor']);
            if(!$m['saved']) $m['error']='settings_conflict';
            return $m;
        }
        if(!cms_interactive_placement_rate($module.'-chart',$rights)) {$m['error']='block_limit';return $m;}
        if($savedForm) {
            $saved=cms_birth_chart_saved($db,$module,$rights['actor'],$m['reference']);
            if(!$saved) {$m['error']='request_rejected';$m['figure']=$m['comparison']=null;return $m;}
            $m['figure']=$saved['figure'];
        } else {
            $in=$m['inputs'];
            $m['figure']=$method['chart'](['local_time'=>$in['birth_date'].'T'.$in['birth_time'],'zone'=>$in['zone'],
                'offset'=>$in['offset'],'latitude'=>$in['latitude'],'longitude'=>$in['longitude']]);
        }
        if($mode==='remember') {
            cms_transaction($db,static function(PDO $db)use($m,$rights,$stillAllowed,$module): void {
                if(!$stillAllowed('chart')) throw new DomainException('Grant changed.');
                cms_birth_chart_remember($db,$module,$rights['actor'],$m['inputs'],$m['figure']);
            });
            $m['saved']=true;return $m;
        }
        if($mode==='chart') return $m;
        $m['reading']=$method['reading']($m['figure']);
        $m['sections']=$method['sections']($m['reading']);
        if($compare) {
            $other=cms_birth_chart_saved($db,$module,$rights['actor'],$m['comparison']['id']);
            if(!$other) throw new DomainException('Comparison unavailable.');
            $otherSections=$method['sections']($method['reading']($other['figure']));
            $m['comparison']['guides']=cms_birth_chart_compare_sections($m['sections'],$otherSections);
        }
        if($mode==='ai') {
            $guard=static function()use($stillAllowed): void {
                if(!$stillAllowed('ai')) throw new DomainException('Grant changed.');
            };
            $stamp=cms_ai_permission_stamp($module,$method['ai_task']);
            $messages=$extended?cms_reading_report_messages($m['sections'],cms_locale()):$method['messages']($m['reading'],cms_locale());
            $raw=$method['send']($messages,$stamp,$guard);
            $guard();
            if($extended) $m['report']=cms_reading_report_result($raw,$m['sections']);
            else $m['explanation']=sps_ai_result_text(sps_ai_result_object($raw,['explanation'])['explanation'],3600,false);
        }
    } catch(InvalidArgumentException $e) {
        $m['error']=$m['figure']===null?'form_invalid':'block_unavailable';
    } catch(Throwable $e) {
        $m['error']='block_unavailable';
    }
    if($m['reading']!==null&&!$stillAllowed('rules')) {
        $m['figure']=$m['reading']=$m['explanation']=$m['sections']=$m['report']=$m['comparison']=null;$m['error']='request_rejected';
    }
    return $m;
}

function cms_birth_chart_compare_sections(array $first,array $other): array {
    $next=[];
    foreach($other as $section) $next[$section['reference']['id']]=$section['facts'];
    $rows=[];
    foreach($first as $section) {
        $entry=$section['reference'];
        $after=$next[$entry['id']]??throw new LogicException('Missing comparison section.');
        $rows[]=['id'=>$entry['id'],'title'=>$entry['title'],'before'=>$section['facts'],'after'=>$after,
            'changed'=>$section['facts']!==$after];
    }
    return $rows;
}
