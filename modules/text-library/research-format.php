<?php
// Pure protocol for one resumable research step. The server supplies the
// study identity; model arguments cannot grant a scope, account or placement.
function mod_text_library__research_reservation(?string $currentKey,?string $currentPhase,string $key,?string $priorPhase,int $storedRevision,int $wantedRevision,bool $finished): bool {
    if($currentKey===$key) {
        if($currentPhase===null||$currentPhase!==$priorPhase) throw new DomainException('Research receipt unavailable.');
        return false;
    }
    if($priorPhase!==null||$storedRevision!==$wantedRevision||$finished||in_array($currentPhase,['started','claimed'],true))
        throw new DomainException('Study changed, busy or request already used.');
    return true;
}
function mod_text_library__research_contracts(array $contracts): array {
    $out=[];
    foreach($contracts as $op=>$c) {
        if(($c['scope']??null)!=='account'||($c['fields']['study']??null)!=='positive'||!in_array('study',$c['required'],true)) throw new LogicException('Invalid scoped operation.');
        unset($c['fields']['study'],$c['scope']);
        $c['required']=array_values(array_diff($c['required'],['study']));
        $out[$op]=$c;
    }
    return $out;
}
function mod_text_library__research_next($raw,array $contracts,int $study): ?array {
    if($raw===null) return null;
    if(!is_array($raw)||count($raw)!==3||array_diff(array_keys($raw),['operation','version','input'])||
        !is_string($raw['operation']??null)||!is_int($raw['version']??null)||!is_array($raw['input']??null)||array_key_exists('study',$raw['input'])) throw new InvalidArgumentException('Invalid research plan.');
    $c=$contracts[$raw['operation']]??null;
    if(!$c||$raw['version']!==$c['version']||array_diff(array_keys($raw['input']),array_keys($c['fields']))||array_diff($c['required'],array_keys($raw['input']))) throw new DomainException('Undeclared research operation or argument.');
    foreach($raw['input'] as $k=>$v) {
        $ok=match($c['fields'][$k]) {
            'string'=>is_string($v)&&preg_match('//u',$v)===1&&strlen($v)<=480,
            'integer'=>is_int($v)&&$v>=0,
            'positive'=>is_int($v)&&$v>0,
            default=>false
        };
        if(!$ok) throw new InvalidArgumentException('Invalid research argument.');
    }
    return ['operation'=>$raw['operation'],'version'=>$raw['version'],'input'=>['study'=>$study]+$raw['input']];
}
function mod_text_library__research_findings($raw,?array $last): array {
    if(!is_array($raw)||!array_is_list($raw)||count($raw)>8) throw new InvalidArgumentException('Invalid findings.');
    if(!$raw) return [];
    if(($last['operation']??null)!=='module.text-library.research_read') throw new DomainException('Read text before recording findings.');
    $r=$last['result'];$out=[];$seen=[];
    foreach($raw as $v) {
        if(!is_array($v)||count($v)!==2||!is_string($v['evidence']??null)||!is_string($v['observation']??null)) throw new InvalidArgumentException('Invalid finding.');
        $q=$v['evidence'];$o=$v['observation'];$at=strpos($r['text'],$q);
        if($at===false||trim($q)===''||!preg_match('/^.{1,400}$/usD',$q)||trim($o)===''||strlen($o)>6000||!preg_match('//u',$o)||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$o)) throw new InvalidArgumentException('Finding lacks a valid verbatim quote.');
        $a=$r['start']+$at;$b=$a+strlen($q);$key=$a.':'.$b;
        if(isset($seen[$key])) throw new InvalidArgumentException('Duplicate finding.');
        $seen[$key]=true;$out[]=['section_id'=>$r['source']['section'],'source_token'=>$r['source']['source_token'],'text_page'=>$r['page'],'quote_start'=>$a,'quote_end'=>$b,'evidence'=>$q,'observation'=>$o];
    }
    return $out;
}
function mod_text_library__research_plan(array $value,array $contracts,int $study,?array $last): array {
    if(count($value)!==2||!array_key_exists('next',$value)||!array_key_exists('findings',$value)) throw new InvalidArgumentException('Invalid research response.');
    return ['next'=>mod_text_library__research_next($value['next'],$contracts,$study),'findings'=>mod_text_library__research_findings($value['findings'],$last)];
}
