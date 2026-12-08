<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/archive.php';
require_once __DIR__.'/comparison.php';
require_once __DIR__.'/interpretation-facts.php';
require_once __DIR__.'/provider.php';
require_once dirname(__DIR__,2).'/system/core/block-actor.php';
require_once dirname(__DIR__,2).'/system/core/plain-text.php';
require_once dirname(__DIR__,2).'/system/core/account-session.php';
require_once dirname(__DIR__,2).'/system/core/block-actions.php';

// An installed package, an allowed placement and an authenticated account
// are independent requirements. Candidate computation is a second opt-in.
function mod_astro_calculations__account_config($config): array {
    if (!is_array($config)) throw new InvalidArgumentException('Invalid chart workspace.');
    $mode=$config['candidate_mode']??'off';
    $profile=$config['profile_mode']??'all';
    if (!in_array($mode,['off','test'],true)||
        !in_array($profile,['all',...array_keys(mod_astro_calculations__profiles())],true))
        throw new InvalidArgumentException('Invalid chart workspace mode.');
    return ['title'=>cms_plain_text($config['title']??'',4096,true),
        'candidate_mode'=>$mode,'profile_mode'=>$profile,
        'size'=>cms_block_bounded_int($config['size']??null,1,50,20)];
}
function mod_astro_calculations__candidate_granted(PDO $db,int $actor,array $config): bool {
    return ($config['candidate_mode']??'off')==='test'&&
        cms_access_allowed($db,$actor,'module.astro-calculations.candidate_calculate');
}
function mod_astro_calculations__account_input(array $post,array $config): array {
    $out=[];
    foreach(['profile','local_time','zone','offset','latitude','longitude','ayanamsa','houses','nodes'] as $name) {
        $v=$post[$name]??null;
        if (!is_string($v)||strlen($v)>160) throw new VedaAstroInput('invalid_time');
        $out[$name]=$v;
    }
    $p=mod_astro_calculations__profile($out);
    if (($config['profile_mode']??'all')!=='all'&&$config['profile_mode']!==$p['id'])
        throw new VedaAstroInput('invalid_profile');
    mod_astro_calculations__instant($out);
    return $out;
}
function mod_astro_calculations__account_link(string $path,int $block,int $number=1,string $chart='',string $other='',string $mode=''): string {
    $href=cms_block_url($path,$block,$number);$query=[];
    if ($chart!=='') $query['ac_'.$block]=mod_astro_calculations__archive_id($chart);
    if ($other!=='') {
        if ($chart==='') throw new InvalidArgumentException('Comparison reference required.');
        $query['ax_'.$block]=mod_astro_calculations__archive_id($other);
        $query['am_'.$block]=mod_astro_calculations__comparison_mode($mode);
    }
    return $href.($query?(str_contains($href,'?')?'&':'?').http_build_query($query,'','&',PHP_QUERY_RFC3986):'');
}
function mod_astro_calculations__account_model(PDO $db,array $block,object $page,?int $actor,array &$shared): array {
    if (!$db->inTransaction()) throw new LogicException('Chart workspace read transaction required.');
    $id=(int)$block['id'];$config=mod_astro_calculations__account_config($block['config']);$path=sps_site_page_path($page->id);
    $form=cms_block_form($block,$actor);
    $model=['title'=>$config['title']!==''?$config['title']:cms_mt('astro-calculations','my_charts'),
        'form'=>$form,'login'=>null,'candidate_allowed'=>false,'candidate_present'=>false,'profiles'=>[],
        'archive'=>['items'=>[],'total'=>0,'number'=>1,'pages'=>1],'selected'=>null,'facts'=>null,'json'=>'',
        'missing'=>false,'page_links'=>[],'previous'=>null,'next'=>null,'number'=>1,'pages'=>1,
        'comparison'=>null,'comparison_error'=>'','compare_clear'=>'','interpretation_json'=>'','ai_evidence_json'=>'','ai_visual_evidence'=>[]];
    if (!$form['allowed']||$actor===null) {
        if ($actor===null&&cms_login_public_accounts()) $model['login']=cms_local_path('/account.php');
        return $model;
    }
    header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
    $model['candidate_allowed']=mod_astro_calculations__candidate_granted($db,$actor,$config);
    $model['candidate_present']=$model['candidate_allowed']&&is_dir(mod_astro_calculations__candidate_root());
    $model['profiles']=$config['profile_mode']==='all'?array_keys(mod_astro_calculations__profiles()):[$config['profile_mode']];
    if (!cms_module_installed($db,'astro-calculations')) return $model;
    $number=cms_block_number($id);$size=$config['size'];$key=$number.':'.$size;
    $slice=$shared['slices'][$key]??=mod_astro_calculations__archive_page($db,$actor,$number,$size);
    $anchor='#block-'.$id;
    $selectedId='';$otherId='';$mode='';
    $target=$_GET['ac_'.$id]??'';
    if ($target!=='') {
        try {$target=mod_astro_calculations__archive_id($target);}
        catch(VedaAstroInput $e) {$target=null;}
        if ($target===null) $model['missing']=true;
        else {
            if (!array_key_exists($target,$shared['charts']??[]))
                $shared['charts'][$target]=mod_astro_calculations__archive_read($db,$actor,$target);
            $selected=$shared['charts'][$target];
            if ($selected===null) $model['missing']=true;
            else {
                $selectedId=$target;$model['selected']=$selected;
                $model['facts']=$shared['facts'][$target]??=mod_astro_calculations__facts($selected['chart']);
                $model['json']=mod_astro_calculations__archive_json($selected['chart'],$model['facts']);
                $facts=mod_astro_calculations__interpretation_facts($selected['chart']);
                $model['interpretation_json']=json_encode($facts,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                require_once dirname(__DIR__,2).'/system/core/api.php';
                $receipt=['operation'=>'module.astro-calculations.chart_evidence','operation_version'=>1,
                    'input'=>['chart_id'=>$selectedId,'revision'=>$selected['revision']],
                    'result_sha256'=>cms_calculation_digest(['facts'=>$facts])];
                $model['ai_evidence_json']=json_encode($receipt,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
                foreach(['positions','aspects'] as $kind) {
                    $visual=mod_astro_calculations__visual_evidence($facts,$kind);
                    if(!$visual['dataset']['rows']) continue;
                    $r=['operation'=>'module.astro-calculations.chart_visual_evidence','operation_version'=>1,
                        'input'=>['chart_id'=>$selectedId,'revision'=>$selected['revision'],'kind'=>$kind],
                        'result_sha256'=>cms_calculation_digest($visual)];
                    $model['ai_visual_evidence'][$kind]=['dataset'=>$visual['dataset'],'conventions'=>array_diff_key($visual,['dataset'=>true,'dataset_sha256'=>true,'kind'=>true]),
                        'receipt'=>json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)];
                }
            }
        }
    }
    if ($selectedId!==''&&array_key_exists('ax_'.$id,$_GET)) {
        try {
            $other=mod_astro_calculations__archive_id($_GET['ax_'.$id]);$requestedMode=mod_astro_calculations__comparison_mode($_GET['am_'.$id]??null);
            $comparison=mod_astro_calculations__compare_owned($db,$actor,$selectedId,$other,$requestedMode);
            $model['comparison']=$comparison;$otherId=$other;$mode=$requestedMode;
        } catch(VedaAstroInput $e) {$model['comparison_error']=$e->getMessage();}
        catch(DomainException $e) {$model['comparison_error']='comparison_unavailable';}
    }
    $model['compare_clear']=$selectedId===''?'':mod_astro_calculations__account_link($path,$id,$slice['number'],$selectedId).$anchor;
    foreach($slice['items'] as &$row) {
        $row['href']=mod_astro_calculations__account_link($path,$id,$slice['number'],$row['id']).$anchor;
        $row['compare_links']=[];
        if ($selectedId!==''&&$row['id']!==$selectedId&&in_array($model['selected']['chart']['profile']['id'],['jyotish-natal','western-natal'],true))
            foreach(['synastry','transits'] as $m) $row['compare_links'][$m]=mod_astro_calculations__account_link($path,$id,$slice['number'],$selectedId,$row['id'],$m).$anchor;
    }
    unset($row);$model['archive']=$slice;
    // Pagination preserves authorized selection only; common pager adds anchor.
    $link=static fn(int $n)=>mod_astro_calculations__account_link($path,$id,$n,$selectedId,$otherId,$mode);
    $n=$slice['number'];$pages=$slice['pages'];
    $model['page_links']=cms_block_page_links($n,$pages,$link);
    $model['previous']=$n>1?$link($n-1):null;$model['next']=$n<$pages?$link($n+1):null;
    $model['number']=$n;$model['pages']=$pages;
    return $model;
}
function mod_astro_calculations__account_models(PDO $db,array $blocks,object $page,?int $actor): array {
    $out=[];$shared=[];
    foreach($blocks as $block) {
        try {$out[]=['model'=>mod_astro_calculations__account_model($db,$block,$page,$actor,$shared),'failed'=>0];}
        catch(Throwable $e) {
            error_log('CMS: private chart projection unavailable: '.get_class($e));
            $out[]=['model'=>null,'failed'=>1];
        }
    }
    return $out;
}
function mod_astro_calculations__account_current(PDO $db,array $block,object $user,bool $calculate=false): int {
    if (($block['module_id']??null)!=='astro-calculations'||!cms_block_actor_current($db,$block,$user))
        throw new DomainException('archive_unavailable');
    $actor=(int)$user->id;
    if ($calculate&&!mod_astro_calculations__candidate_granted($db,$actor,mod_astro_calculations__account_config($block['config'])))
        throw new DomainException('archive_unavailable');
    return $actor;
}
function mod_astro_calculations__account_action(array $block,object $user,string $action,array $post): array {
    if (!in_array($action,['astro_create','astro_rename','astro_delete'],true)) throw new InvalidArgumentException('Unknown chart action.');
    $db=cms_db();$creating=$action==='astro_create';
    $actor=mod_astro_calculations__account_current($db,$block,$user,$creating);
    if (!cms_rate_reserve($creating?'astro-candidate-calculate':'astro-archive-action',(string)$actor,$creating?6:60,60))
        return ['result'=>'limit'];
    $chart=null;$label='';$id='';$revision=0;
    if ($creating) {
        if (($post['confirm_save']??null)!=='1'||($post['confirm_candidate']??null)!=='1')
            throw new VedaAstroInput('save_consent_required');
        $label=mod_astro_calculations__archive_label($post['label']??'');
        $input=mod_astro_calculations__account_input($post,mod_astro_calculations__account_config($block['config']));
        try {
            // No external I/O or database write during the calculation.
            $chart=mod_astro_calculations__chart($input,new VedaAstroPhpCandidate(mod_astro_calculations__candidate_root()));
            mod_astro_calculations__snapshot_verify($chart);
        } catch(VedaAstroUnavailable $e) {return ['result'=>'unavailable'];}
    } else {
        $id=mod_astro_calculations__archive_id($post['chart']??null);
        $revision=mod_astro_calculations__archive_revision($post['revision']??null);
        if ($action==='astro_rename') $label=mod_astro_calculations__archive_label($post['label']??null);
        elseif (($post['confirm_delete']??null)!=='1') throw new VedaAstroInput('delete_consent_required');
    }
    require_once dirname(__DIR__,2).'/system/content-backup.php';
    $gate=sps_backup_lock(false);
    try {
        // Prepare only after a live grant; use the same common module schema path.
        mod_astro_calculations__account_current($db,$block,$user,$creating);
        $db=cms_module_db('astro-calculations');
        cms_transaction($db,static function(PDO $db)use($block,$user,$action,$creating,$chart,$label,$id,$revision,$actor): void {
            if (mod_astro_calculations__account_current($db,$block,$user,$creating)!==$actor)
                throw new DomainException('archive_unavailable');
            if ($creating) mod_astro_calculations__archive_save($db,$actor,$chart,$label,'1');
            elseif ($action==='astro_rename') mod_astro_calculations__archive_rename($db,$actor,$id,$revision,$label);
            else mod_astro_calculations__archive_delete($db,$actor,$id,$revision,'1');
        });
    } finally {fclose($gate);}
    // Core PRG transport: no date, coordinates, label or snapshot in URL.
    return ['result'=>'saved'];
}
