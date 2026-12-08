<?php
// SPDX-License-Identifier: MIT
// Universal typed, non-executable rule engine. No other module is loaded.
require_once dirname(__DIR__,2).'/system/core/api.php';
require_once dirname(__DIR__,2).'/system/core/plain-text.php';
final class AstroRulesInput extends InvalidArgumentException {}
final class AstroRulesUnavailable extends DomainException {}
function mod_astro_interpretation__fail(string $code): never {throw new AstroRulesInput($code);}
function mod_astro_interpretation__profiles(): array {return ['jyotish-natal','prashna','western-horary'];}
// An explicit non-free-text focus, separate from immutable chart facts.
function mod_astro_interpretation__question_topics(): array {
    return ['general','work','study','relationships','travel','property','personal-development'];
}
function mod_astro_interpretation__bodies(): array {
    return ['sun','moon','mercury','venus','mars','jupiter','saturn','uranus','neptune','pluto','north-node','south-node'];
}
function mod_astro_interpretation__keys($value,array $keys): array {
    if (!is_array($value)||array_diff_key($value,array_fill_keys($keys,true))||array_diff($keys,array_keys($value)))
        mod_astro_interpretation__fail('invalid_rule_shape');
    return $value;
}
function mod_astro_interpretation__key($value): string {
    if (!is_string($value)||strlen($value)>64||!preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D',$value))
        mod_astro_interpretation__fail('invalid_rule_key');
    return $value;
}
function mod_astro_interpretation__int($v,int $min,int $max=PHP_INT_MAX): int {
    if (!is_int($v)||$v<$min||$v>$max) mod_astro_interpretation__fail('invalid_rule_value');
    return $v;
}
function mod_astro_interpretation__post_int($v,int $min): int {
    if ((!is_string($v)&&!is_int($v))||!preg_match('/^(?:0|[1-9][0-9]*)$/D',(string)$v))
        mod_astro_interpretation__fail('invalid_rule_value');
    $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min]]);
    if ($n===false) mod_astro_interpretation__fail('invalid_rule_value');
    return $n;
}
function mod_astro_interpretation__text($v,int $max,bool $empty=false): string {
    try {return cms_plain_text($v,$max,$empty);}catch(InvalidArgumentException $e){mod_astro_interpretation__fail('invalid_rule_text');}
}
function mod_astro_interpretation__json($raw,int $max): array {
    if (!is_string($raw)||strlen($raw)>$max) mod_astro_interpretation__fail('invalid_json');
    try {$v=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(JsonException $e){mod_astro_interpretation__fail('invalid_json');}
    if (!is_array($v)||array_is_list($v)) mod_astro_interpretation__fail('invalid_json');
    return $v;
}
function mod_astro_interpretation__encode(array $v): string {
    return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}
function mod_astro_interpretation__facts_spec(): array {
    static $spec=null;
    return $spec??=json_decode(file_get_contents(__DIR__.'/module.json'),true,64,JSON_THROW_ON_ERROR)['provides_operations']['evaluate']['fields']['facts'];
}
function mod_astro_interpretation__orb_micros($v): int {
    if (!is_string($v)||!preg_match('/^(?:0|[1-9][0-9]?)\.[0-9]{6}$/D',$v)) mod_astro_interpretation__fail('invalid_facts');
    [$whole,$decimal]=explode('.',$v);
    return (int)$whole*1000000+(int)$decimal;
}
function mod_astro_interpretation__facts(array $facts): array {
    if (!cms_core_api_type($facts,mod_astro_interpretation__facts_spec())||$facts['schema']!==1||
        $facts['quality']!=='development-candidate'||!in_array($facts['profile'],mod_astro_interpretation__profiles(),true)||
        $facts['asc_sign']<1||$facts['asc_sign']>12||!in_array($facts['nodes'],['mean','true'],true))
        mod_astro_interpretation__fail('invalid_facts');
    $sidereal=$facts['profile']!=='western-horary';
    if ($facts['zodiac']!==($sidereal?'sidereal':'tropical')||
        ($sidereal&&(!in_array($facts['ayanamsa'],['lahiri','raman','krishnamurti'],true)||!in_array($facts['houses'],['whole-sign','equal'],true)))||
        (!$sidereal&&($facts['ayanamsa']!=='none'||!in_array($facts['houses'],['regiomontanus','placidus','whole-sign','equal'],true))))
        mod_astro_interpretation__fail('invalid_facts');
    if (array_column($facts['positions'],'body')!==mod_astro_interpretation__bodies()||count($facts['aspects'])>45)
        mod_astro_interpretation__fail('invalid_facts');
    $positions=[];
    foreach($facts['positions'] as $r) {
        if ($r['sign']<1||$r['sign']>12||$r['house']<1||$r['house']>12) mod_astro_interpretation__fail('invalid_facts');
        foreach(['nakshatra'=>27,'pada'=>4,'navamsa'=>12] as $k=>$max)
            if ($sidereal?(!is_int($r[$k])||$r[$k]<1||$r[$k]>$max):$r[$k]!==null) mod_astro_interpretation__fail('invalid_facts');
        $positions[$r['body']]=$r;
    }
    $pairs=[];$rank=array_flip(array_slice(mod_astro_interpretation__bodies(),0,10));$limits=[0=>8,60=>4,90=>6,120=>6,180=>8];
    foreach($facts['aspects'] as $r) {
        if (!isset($rank[$r['a']],$rank[$r['b']],$limits[$r['aspect']])||$rank[$r['a']]>=$rank[$r['b']]||
            !in_array($r['phase'],['exact','stationary','applying','separating'],true)||
            mod_astro_interpretation__orb_micros($r['orb'])>$limits[$r['aspect']]*1000000)
            mod_astro_interpretation__fail('invalid_facts');
        $key=$r['a'].'|'.$r['b'];
        if (isset($pairs[$key])) mod_astro_interpretation__fail('invalid_facts');
        $pairs[$key]=$r;
    }
    return ['facts'=>$facts,'positions'=>$positions,'pairs'=>$pairs,'rank'=>$rank];
}
function mod_astro_interpretation__condition($node,int $depth,int &$nodes): array {
    if (!is_array($node)||!is_string($node['op']??null)||$depth>8||++$nodes>128) mod_astro_interpretation__fail('invalid_condition');
    $op=$node['op'];
    if (in_array($op,['all','any'],true)) {
        mod_astro_interpretation__keys($node,['op','children']);
        if (!is_array($node['children'])||!array_is_list($node['children'])||!$node['children']||count($node['children'])>24)
            mod_astro_interpretation__fail('invalid_condition');
        $children=[];foreach($node['children'] as $child) $children[]=mod_astro_interpretation__condition($child,$depth+1,$nodes);
        return ['op'=>$op,'children'=>$children];
    }
    if ($op==='not') {
        mod_astro_interpretation__keys($node,['op','child']);
        return ['op'=>'not','child'=>mod_astro_interpretation__condition($node['child'],$depth+1,$nodes)];
    }
    if ($op==='rule') {
        mod_astro_interpretation__keys($node,['op','id']);
        return ['op'=>'rule','id'=>mod_astro_interpretation__key($node['id'])];
    }
    if ($op==='context') {
        mod_astro_interpretation__keys($node,['op','field','equals']);
        $allowed=['profile'=>mod_astro_interpretation__profiles(),'zodiac'=>['sidereal','tropical'],
            'ayanamsa'=>['none','lahiri','raman','krishnamurti'],
            'houses'=>['whole-sign','equal','regiomontanus','placidus'],'nodes'=>['mean','true'],
            'question_topic'=>mod_astro_interpretation__question_topics()];
        $field=$node['field'];
        if (!is_string($field)||!isset($allowed[$field])||!in_array($node['equals'],$allowed[$field],true))
            mod_astro_interpretation__fail('invalid_condition');
        return ['op'=>$op,'field'=>$field,'equals'=>$node['equals']];
    }
    if ($op==='conflict') {
        mod_astro_interpretation__keys($node,['op','a','b']);
        if ($depth!==0) mod_astro_interpretation__fail('invalid_condition');
        $a=mod_astro_interpretation__key($node['a']);$b=mod_astro_interpretation__key($node['b']);
        if ($a===$b) mod_astro_interpretation__fail('invalid_condition');
        return ['op'=>$op,'a'=>$a,'b'=>$b];
    }
    if ($op==='asc_sign') {
        mod_astro_interpretation__keys($node,['op','equals']);return ['op'=>$op,'equals'=>mod_astro_interpretation__int($node['equals'],1,12)];
    }
    if ($op==='position') {
        mod_astro_interpretation__keys($node,['op','body','field','equals']);
        $field=$node['field'];$limits=['sign'=>12,'house'=>12,'nakshatra'=>27,'pada'=>4,'navamsa'=>12];
        if (!in_array($node['body'],mod_astro_interpretation__bodies(),true)||!is_string($field)||
            (!isset($limits[$field])&&$field!=='retrograde')) mod_astro_interpretation__fail('invalid_condition');
        $value=$node['equals'];
        if ($field==='retrograde') {if (!is_bool($value)) mod_astro_interpretation__fail('invalid_condition');}
        else $value=mod_astro_interpretation__int($value,1,$limits[$field]);
        return ['op'=>$op,'body'=>$node['body'],'field'=>$field,'equals'=>$value];
    }
    if ($op==='aspect') {
        mod_astro_interpretation__keys($node,['op','a','b','angle','max_orb_micros','phase']);
        $rank=array_flip(array_slice(mod_astro_interpretation__bodies(),0,10));$limits=[0=>8,60=>4,90=>6,120=>6,180=>8];
        if (!is_string($node['a'])||!is_string($node['b'])||!isset($rank[$node['a']],$rank[$node['b']])||
            $node['a']===$node['b']||!is_int($node['angle'])||!isset($limits[$node['angle']])||
            !in_array($node['phase'],['any','exact','stationary','applying','separating'],true))
            mod_astro_interpretation__fail('invalid_condition');
        $max=mod_astro_interpretation__int($node['max_orb_micros'],0,$limits[$node['angle']]*1000000);
        return ['op'=>$op,'a'=>$node['a'],'b'=>$node['b'],'angle'=>$node['angle'],'max_orb_micros'=>$max,'phase'=>$node['phase']];
    }
    mod_astro_interpretation__fail('invalid_condition');
}
// Three-valued logic: null means unknown. A missing tropical nakshatra
// is never silently treated as a false condition, including under NOT.
function mod_astro_interpretation__truth(array $node,array $context): ?bool {
    switch($node['op']) {
        case 'all':case 'any':
            $all=$node['op']==='all';$unknown=false;
            foreach($node['children'] as $child) {
                $v=mod_astro_interpretation__truth($child,$context);
                if ($v===!$all) return !$all;
                if ($v===null) $unknown=true;
            }
            return $unknown?null:$all;
        case 'not':
            $v=mod_astro_interpretation__truth($node['child'],$context);return $v===null?null:!$v;
        case 'rule':
            if (!array_key_exists($node['id'],$context['rules']??[])) throw new LogicException('Unresolved rule dependency.');
            return $context['rules'][$node['id']];
        case 'context':
            if ($node['field']==='question_topic') {
                $v=$context['question_topic'];return $v===null?null:$v===$node['equals'];
            }
            return $context['facts'][$node['field']]===$node['equals'];
        case 'conflict':
            foreach(['a','b'] as $key) if (!array_key_exists($node[$key],$context['rules']??[]))
                throw new LogicException('Unresolved conflict dependency.');
            $a=$context['rules'][$node['a']];$b=$context['rules'][$node['b']];
            return $a===false||$b===false?false:($a===null||$b===null?null:true);
        case 'asc_sign':return $context['facts']['asc_sign']===$node['equals'];
        case 'position':
            $v=$context['positions'][$node['body']][$node['field']]??null;return $v===null?null:$v===$node['equals'];
        case 'aspect':
            $a=$node['a'];$b=$node['b'];
            if ($context['rank'][$a]>$context['rank'][$b]) [$a,$b]=[$b,$a];
            $row=$context['pairs'][$a.'|'.$b]??null;
            return $row!==null&&$row['aspect']===$node['angle']&&mod_astro_interpretation__orb_micros($row['orb'])<=$node['max_orb_micros']&&
                ($node['phase']==='any'||$row['phase']===$node['phase']);
    }
    throw new LogicException('Unknown validated condition.');
}
// References stay within one immutable ruleset version. Inspect all branches.
function mod_astro_interpretation__references(array $node,array &$ids): void {
    switch($node['op']) {
        case 'rule':$ids[$node['id']]=true;break;
        case 'conflict':$ids[$node['a']]=true;$ids[$node['b']]=true;break;
        case 'not':mod_astro_interpretation__references($node['child'],$ids);break;
        case 'all':case 'any':
            foreach($node['children'] as $child) mod_astro_interpretation__references($child,$ids);
            break;
    }
}
// Compile a bounded dependency DAG (at most 256 validated rules).
function mod_astro_interpretation__graph(array $rules): array {
    $byId=array_column($rules,null,'id');$dependencies=[];$order=[];$marks=[];
    foreach($rules as $r) {
        $ids=[];mod_astro_interpretation__references($r['when'],$ids);
        foreach($ids as $id=>$unused)
            if (!isset($byId[$id])) mod_astro_interpretation__fail('invalid_condition');
        $dependencies[$r['id']]=array_keys($ids);
    }
    $visit=static function(string $id)use(&$visit,&$marks,&$order,$dependencies): void {
        if (($marks[$id]??0)===1) mod_astro_interpretation__fail('invalid_condition');
        if (($marks[$id]??0)===2) return;
        $marks[$id]=1;
        foreach($dependencies[$id] as $dep) $visit($dep);
        $marks[$id]=2;$order[]=$id;
    };
    foreach($rules as $r) $visit($r['id']);
    return ['order'=>$order,'dependencies'=>$dependencies];
}
function mod_astro_interpretation__ruleset(array $input): array {
    mod_astro_interpretation__keys($input,['format','profile','title','sources','rules']);
    if ($input['format']!==1||!in_array($input['profile'],mod_astro_interpretation__profiles(),true)||
        !is_array($input['sources'])||!array_is_list($input['sources'])||!$input['sources']||count($input['sources'])>128||
        !is_array($input['rules'])||!array_is_list($input['rules'])||!$input['rules']||count($input['rules'])>256)
        mod_astro_interpretation__fail('invalid_ruleset');
    $sources=[];$rules=[];$seen=[];$title=mod_astro_interpretation__text($input['title'],256);
    foreach($input['sources'] as $s) {
        mod_astro_interpretation__keys($s,['id','work','edition','locator','reference_url','rights_basis','ai_allowed']);
        $id=mod_astro_interpretation__key($s['id']);
        if (isset($sources[$id])||!is_bool($s['ai_allowed'])) mod_astro_interpretation__fail('invalid_source');
        $url=mod_astro_interpretation__text($s['reference_url'],2048,true);
        if ($url!==''&&(!str_starts_with($url,'https://')||filter_var($url,FILTER_VALIDATE_URL)===false||
            parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null)) mod_astro_interpretation__fail('invalid_source');
        $sources[$id]=['id'=>$id,'work'=>mod_astro_interpretation__text($s['work'],512),
            'edition'=>mod_astro_interpretation__text($s['edition'],1024),'locator'=>mod_astro_interpretation__text($s['locator'],512),
            'reference_url'=>$url,'rights_basis'=>mod_astro_interpretation__text($s['rights_basis'],1024),'ai_allowed'=>$s['ai_allowed']];
    }
    foreach($input['rules'] as $r) {
        mod_astro_interpretation__keys($r,['id','title','when','meaning','source_ids','polarity']);
        $id=mod_astro_interpretation__key($r['id']);
        if (isset($seen[$id])||!is_array($r['source_ids'])||!array_is_list($r['source_ids'])||!$r['source_ids']||
            count($r['source_ids'])>16||!in_array($r['polarity'],['support','counter','context','conflict'],true)) mod_astro_interpretation__fail('invalid_rule');
        $ids=[];foreach($r['source_ids'] as $sid) {
            if (!is_string($sid)||!isset($sources[$sid])||isset($ids[$sid])) mod_astro_interpretation__fail('invalid_source');
            $ids[$sid]=true;
        }
        $nodes=0;$seen[$id]=true;
        $rules[]=['id'=>$id,'title'=>mod_astro_interpretation__text($r['title'],256),
            'when'=>mod_astro_interpretation__condition($r['when'],0,$nodes),
            'meaning'=>mod_astro_interpretation__text($r['meaning'],4000),'source_ids'=>array_keys($ids),'polarity'=>$r['polarity']];
    }
    $byId=array_column($rules,null,'id');
    foreach($rules as $r) {
        $when=$r['when'];
        if (($r['polarity']==='conflict')!==($when['op']==='conflict'))
            mod_astro_interpretation__fail('invalid_condition');
        if ($r['polarity']==='conflict') {
            $a=$byId[$when['a']]??null;$b=$byId[$when['b']]??null;
            if ($a===null||$b===null||$a['polarity']==='conflict'||$b['polarity']==='conflict')
                mod_astro_interpretation__fail('invalid_condition');
        }
    }
    mod_astro_interpretation__graph($rules);
    $result=['format'=>1,'profile'=>$input['profile'],'title'=>$title,'sources'=>array_values($sources),'rules'=>$rules];
    if (strlen(mod_astro_interpretation__encode($result))>524288) mod_astro_interpretation__fail('invalid_ruleset');
    return $result;
}
function mod_astro_interpretation__evaluate(array $facts,array $set,?string $questionTopic=null): array {
    $context=mod_astro_interpretation__facts($facts);$set=mod_astro_interpretation__ruleset($set);
    if ($facts['profile']!==$set['profile']) mod_astro_interpretation__fail('profile_mismatch');
    if ($questionTopic!==null&&!in_array($questionTopic,mod_astro_interpretation__question_topics(),true))
        mod_astro_interpretation__fail('invalid_rule_value');
    $context['question_topic']=$questionTopic;
    $graph=mod_astro_interpretation__graph($set['rules']);$byId=array_column($set['rules'],null,'id');
    $context['rules']=[];$provenance=[];
    foreach($graph['order'] as $id) {
        $r=$byId[$id];$context['rules'][$id]=mod_astro_interpretation__truth($r['when'],$context);
        // Include all transitive sources, even false/unknown prerequisites
        // and short-circuited branches, so NOT cannot bypass AI source rights.
        $sources=array_fill_keys($r['source_ids'],true);
        foreach($graph['dependencies'][$id] as $dep) $sources+=$provenance[$dep];
        $provenance[$id]=$sources;
    }
    $out=[];$counts=['matched'=>0,'not_matched'=>0,'unknown'=>0];$used=[];$conflicts=[];
    foreach($set['rules'] as $r) {
        $id=$r['id'];$truth=$context['rules'][$id];
        $state=$truth===null?'unknown':($truth?'matched':'not_matched');++$counts[$state];
        if ($truth===true) $used+=$provenance[$id];
        if ($r['polarity']==='conflict') $conflicts[]=['rule_id'=>$id,'a'=>$r['when']['a'],
            'b'=>$r['when']['b'],'state'=>$state];
        $out[]=['id'=>$id,'title'=>$r['title'],'state'=>$state,'polarity'=>$r['polarity'],
            'meaning'=>$truth===true?$r['meaning']:'','source_ids'=>$truth===true?array_keys($provenance[$id]):[]];
    }
    $sources=array_values(array_filter($set['sources'],static fn($s)=>isset($used[$s['id']])));
    $factsHash=hash('sha256',mod_astro_interpretation__encode($facts));
    return ['profile'=>$set['profile'],'facts_sha256'=>$factsHash,
        'rules_sha256'=>hash('sha256',mod_astro_interpretation__encode($set)),
        'question_topic'=>$questionTopic,'context_sha256'=>hash('sha256',
            mod_astro_interpretation__encode(['facts_sha256'=>$factsHash,'question_topic'=>$questionTopic])),
        'counts'=>$counts,'rules'=>$out,'conflicts'=>$conflicts,'sources'=>$sources];
}
