<?php
// SPDX-License-Identifier: MIT
// Deployment-owned Veda composition; modules only see their own typed API.
function veda_astro_interpretation_job(string $chart,int $revision,string $key,int $version,?string $topic=null): array {
    $interpret=['operation'=>'module.astro-interpretation.'.($topic===null?'evaluate':'evaluate_context'),
        'input'=>['set_key'=>$key,'version'=>$version],
        'bindings'=>['facts'=>['request'=>'chart','field'=>'facts']]];
    if($topic!==null) $interpret['input']['question_topic']=$topic;
    return [
        'chart'=>['operation'=>'module.astro-calculations.interpretation_facts','input'=>['chart_id'=>$chart,'revision'=>$revision]],
        'interpret'=>$interpret
    ];
}
function veda_astro_calendar_job(string $kind,array $input): array {
    [$operation,$render,$fields,$renderFields]=match($kind) {
        'panchang'=>['panchang_window','render_panchang',['date','zone','latitude','longitude','ayanamsa','sunrise_convention'],[]],
        'lunar'=>['lunar_window','render_window',['start_utc','end_utc','ayanamsa'],['zone']],
        'month'=>['month_window','render_month',['anchor_utc','ayanamsa'],['zone']],
        default=>throw new InvalidArgumentException('Unknown calendar workflow.')
    };
    $select=static function(array $keys)use($input): array {
        $out=[];
        foreach($keys as $key) {
            $value=$input[$key]??null;
            if (!is_string($value)||$value===''||strlen($value)>160) throw new InvalidArgumentException('Invalid calendar input.');
            $out[$key]=$value;
        }
        return $out;
    };
    return [
        'calculate'=>['operation'=>'module.astro-calculations.'.$operation,'input'=>$select($fields)],
        'render'=>['operation'=>'module.astro-calendar.'.$render,'input'=>$select($renderFields),
            'bindings'=>['window'=>['request'=>'calculate','field'=>'window']]]
    ];
}
function veda_astro_job_result(array $job,string $output,CmsCoreApiContext $context): array {
    $result=cms_core_api_read_jobs(['veda'=>$job],$context);
    if (!empty($result['failed'])||!isset($result['results']['veda'][$output])) throw new DomainException('Workflow unavailable.');
    return $result['results']['veda'][$output];
}
// Links refer to the current authorized placement and an immutable rule-set
// version. A fresh API snapshot rechecks actor, revision and both module ACLs.
function veda_astro_chart_rules(array $block,array $query,CmsCoreApiContext $context): void {
    $model=$block['data']??[];
    $row=$model['selected']??null;
    if (empty($model['form']['allowed'])||!is_array($row)||!is_string($model['compare_clear']??null)) return;
    $t=static fn(string $k): string=>cms_h(cms_tt('veda',$k,null,$k));
    $h='cms_h';
    $id=(int)$block['id'];$profile=$row['chart']['profile']['id'];
    $base=explode('#',$model['compare_clear'],2)[0];$anchor='#veda-rules-'.$id;
    $pageKey='veda_rule_page_'.$id;$ruleKey='veda_rule_'.$id;$topicKey='veda_rule_topic_'.$id;
    $url=static function(array $params)use($base,$anchor): string {
        return $base.(str_contains($base,'?')?'&':'?').http_build_query($params,'','&',PHP_QUERY_RFC3986).$anchor;
    };
    echo '<section class="cms-block" id="veda-rules-'.$id.'"><h3>'.$t('veda_rule_title').'</h3>';
    if (!in_array($profile,['jyotish-natal','prashna','western-horary'],true)) {
        echo '<p>'.$t('veda_rule_profile_pending').'</p></section>';return;
    }
    try {
        $number=filter_var($query[$pageKey]??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
        if ($number===false) throw new InvalidArgumentException('Invalid page.');
        $catalog=cms_core_api_call('module.astro-interpretation.catalog',['profile'=>$profile,'page'=>$number],$context,1);
        $topics=$catalog['question_topics'];
        $topic=null;
        if(array_key_exists($topicKey,$query)) {
            $topic=$query[$topicKey];
            if(!is_string($topic)||!in_array($topic,$topics,true)||!array_key_exists($ruleKey,$query))
                throw new InvalidArgumentException('Invalid question focus.');
        }
        echo '<p>'.$t('veda_rule_help').'</p>';
        if (!$catalog['items']) echo '<p>'.$t('veda_rule_empty').'</p>';
        else {
            echo '<ul>';
            foreach($catalog['items'] as $item) {
                $value=$item['set_key'].':'.$item['version'].':'.$row['revision'];
                echo '<li><a href="'.$h($url([$pageKey=>$catalog['number'],$ruleKey=>$value])).'">'.$h($item['title']).' · v'.$h($item['version']).'</a></li>';
            }
            echo '</ul>';
        }
        if ($catalog['number']>1) echo '<a href="'.$h($url([$pageKey=>$catalog['number']-1])).'">← '.$h(cms_t('previous')).'</a> ';
        if ($catalog['number']<$catalog['pages']) echo '<a href="'.$h($url([$pageKey=>$catalog['number']+1])).'">'.$h(cms_t('next')).' →</a>';
        if (array_key_exists($ruleKey,$query)) {
            $token=$query[$ruleKey];
            if (!is_string($token)||strlen($token)>110||!preg_match('/^([a-z][a-z0-9]*(?:-[a-z0-9]+)*):([1-9][0-9]*):([1-9][0-9]*)$/D',$token,$m))
                throw new InvalidArgumentException('Invalid rule selection.');
            $version=filter_var($m[2],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($version===false||$m[3]!== (string)$row['revision']) throw new DomainException('Stale chart selection.');
            // Accept only a reviewed version actually present in this catalog page.
            $found=false;foreach($catalog['items'] as $item) if ($item['set_key']===$m[1]&&$item['version']===$version) $found=true;
            if (!$found) throw new DomainException('Rule unavailable.');
            // The approved module supplies the only allowed topic list.
            // Keep the focus independent of the immutable chart and never
            // accept free-text questions in this read-only URL workflow.
            $mt=static fn(string $k):string=>cms_h(cms_mt('astro-interpretation',$k,$k));
            echo '<fieldset><legend>'.$mt('question_topic').'</legend><p>'.$mt('question_topic_url_notice').'</p><ul>';
            foreach(in_array('general',$topics,true)?[null,...$topics]:$topics as $choice) {
                $label=$mt($choice===null?'question_topic_none':'topic_'.$choice);
                $params=[$pageKey=>$catalog['number'],$ruleKey=>$token];
                if($choice!==null) $params[$topicKey]=$choice;
                echo '<li>'.($choice===$topic?'<strong aria-current="true">'.$label.'</strong>':
                    '<a rel="noreferrer" href="'.$h($url($params)).'">'.$label.'</a>').'</li>';
            }
            echo '</ul></fieldset>';
            // A restricted general grant must not implicitly run the
            // legacy no-focus operation while showing allowed choices.
            if($topic===null&&!in_array('general',$topics,true)){echo '</section>';return;}
            $result=veda_astro_job_result(veda_astro_interpretation_job($row['id'],(int)$row['revision'],$m[1],$version,$topic),'interpret',$context);
            if($result['question_topic']!==$topic) throw new DomainException('Mismatched question context.');
            echo '<p>'.$mt('question_topic').': '.$mt($topic===null?'question_topic_none':'topic_'.$topic).'</p>';
            echo '<h4>'.$t('veda_rule_result').'</h4><p>v'.$h($result['version']).' · '.$h($result['set_key']).'</p><dl>';
            foreach($result['counts'] as $state=>$count) echo '<dt>'.$t('veda_rule_'.$state).'</dt><dd>'.$h($count).'</dd>';
            echo '</dl>';
            foreach($result['rules'] as $rule) {
                if ($rule['state']!=='matched') continue;
                echo '<article><h5>'.$h($rule['title']).'</h5><p><strong>'.$h(cms_mt('astro-interpretation',$rule['polarity'],$rule['polarity'])).'</strong></p><p class="cms-preserve">'.$h($rule['meaning']).'</p><small>'.$h(implode(', ',$rule['source_ids'])).'</small></article>';
            }
            $active=array_filter($result['conflicts'],static fn($c)=>$c['state']==='matched');
            if ($active) {
                echo '<h4>'.$h(cms_mt('astro-interpretation','conflict','conflict')).'</h4><ul>';
                foreach($active as $c) echo '<li>'.$h($c['a'].' ↔ '.$c['b']).'</li>';
                echo '</ul>';
            }
            if ($result['sources']) {
                echo '<h4>'.$t('veda_rule_sources').'</h4><ul>';
                foreach($result['sources'] as $source) echo '<li>'.$h($source['id'].' · '.$source['work'].' · '.$source['edition'].' · '.$source['locator']).'</li>';
                echo '</ul>';
            }
        }
    } catch(Throwable $e) {echo '<p role="status">'.$t('veda_workflow_unavailable').'</p>';}
    echo '</section>';
}

// One explicit read-only action for the selected immutable natal chart.
// Do not accept client-supplied chart facts, birth details or scores.
function veda_astro_solar_job(array $row,string $token): array {
    if(!preg_match('/^(geometric-centre|standard-upper-limb):([1-9][0-9]*)$/D',$token,$m)||
        $m[2]!== (string)$row['revision']||($row['chart']['profile']['id']??null)!=='jyotish-natal'||
        ($row['chart']['profile']['zodiac']??null)!=='sidereal')
        throw new InvalidArgumentException('Invalid solar strength selection.');
    return ['strength'=>['operation'=>'module.astro-calculations.solar_strength','input'=>[
        'chart_id'=>$row['id'],'revision'=>$row['revision'],'sunrise_convention'=>$m[1]]]];
}
function veda_astro_chart_solar_strength(array $block,array $query,CmsCoreApiContext $context): void {
    $model=$block['data']??[];$row=$model['selected']??null;
    if(empty($model['form']['allowed'])||!is_array($row)||
        ($row['chart']['profile']['id']??null)!=='jyotish-natal'||
        ($row['chart']['profile']['zodiac']??null)!=='sidereal'||
        empty($model['candidate_allowed'])||!is_string($model['compare_clear']??null)) return;
    $t=static fn(string $k):string=>cms_h(cms_tt('veda',$k,null,$k));
    $mt=static fn(string $k):string=>cms_h(cms_mt('astro-calculations',$k,$k));
    $id=(int)$block['id'];$key='veda_solar_strength_'.$id;$anchor='veda-solar-strength-'.$id;
    $base=explode('#',$model['compare_clear'],2)[0];
    echo '<section class="cms-block" id="'.cms_h($anchor).'"><h3>'.$mt('partial_shadbala').'</h3><p>'.$t('veda_solar_strength_help').'</p><p>'.$mt('bala_extended_help').'</p>';
    if(empty($model['candidate_present'])) {
        echo '<p role="status">'.$mt('engine_missing').'</p></section>';return;
    }
    echo '<ul>';
    foreach(['geometric-centre','standard-upper-limb'] as $convention) {
        $url=$base.(str_contains($base,'?')?'&':'?').http_build_query(
            [$key=>$convention.':'.$row['revision']],'','&',PHP_QUERY_RFC3986).'#'.$anchor;
        echo '<li><a href="'.cms_h($url).'">'.$mt('sunrise_'.$convention).'</a></li>';
    }
    echo '</ul>';
    if(array_key_exists($key,$query)) {
        try {
            $token=$query[$key];if(!is_string($token)||strlen($token)>64) throw new InvalidArgumentException('Invalid solar selection.');
            $job=veda_astro_solar_job($row,$token);
            $result=veda_astro_job_result($job,'strength',$context);
            if(!hash_equals($row['chart']['sha256'],$result['snapshot_sha256'])||
                $result['sunrise_convention']!==$job['strength']['input']['sunrise_convention'])
                throw new DomainException('Stale chart result.');
            $strength=$result['strength'];$period=$result['solar_period'];
            echo '<h4>'.$t('veda_solar_strength_result').'</h4><p>'.$mt('sunrise_'.$result['sunrise_convention']).'</p>';
            if($strength['tribhaga_state']!=='stable') echo '<p role="status">'.$t('veda_solar_strength_uncertain').'</p>';
            else {
                $evidence=$strength['tribhaga_evidence'][0];
                echo '<p>'.$t('veda_solar_strength_third').' '.cms_h($evidence['third']).' · '.$mt('body_'.$evidence['ruler']).'</p>';
            }
            if($period['intervals']) {
                $span=$period['intervals'][0];
                echo '<p>'.$t($span['period']==='day'?'veda_solar_strength_day':'veda_solar_strength_night').'</p><dl>';
                foreach(['start_bracket'=>'start_utc','end_bracket'=>'end_utc'] as $k=>$label) {
                    $b=$span[$k];echo '<dt>'.$mt($label).'</dt><dd>'.cms_h(gmdate('Y-m-d H:i:s',$b['from_epoch'])).' — '.cms_h(gmdate('Y-m-d H:i:s',$b['to_epoch'])).' UTC</dd>';
                }
                echo '</dl>';
            }
            echo '<p>'.cms_h($strength['convention']).' · '.$mt('virupas').'</p>';
            foreach([['nathonatha','paksha','tribhaga','ayana','cheshta'],
                ['varsha','masa','dina','hora','yuddha','kala_total']] as $columns) {
                echo '<table><thead><tr><th scope="col">'.$mt('body').'</th>';
                foreach($columns as $k) echo '<th scope="col">'.$mt('bala_'.$k).'</th>';
                echo '</tr></thead><tbody>';
                foreach($strength['rows'] as $r) {
                    echo '<tr><th scope="row">'.$mt('body_'.$r['body']).'</th>';
                    foreach($columns as $k) {
                        $v=match($k){'cheshta'=>$r['cheshta'],'kala_total'=>$r['kala_candidate_total'],
                            default=>$r['kala_parts'][$k]};
                        echo '<td>'.($v===null?$mt('bala_unavailable'):cms_h($v)).'</td>';
                    }
                    echo '</tr>';
                }
                echo '</tbody></table>';
            }
            echo '<p>'.$t('veda_solar_strength_partial').'</p>';
        } catch(Throwable $e) {echo '<p role="status">'.$t('veda_workflow_unavailable').'</p>';}
    }
    echo '</section>';
}
