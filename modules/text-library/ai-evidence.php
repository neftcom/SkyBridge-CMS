<?php
// Pure projection and validation. No database, credentials, file bytes or
// network. The caller supplies only readings from the live public reader.
const MOD_TEXT_LIBRARY_AI_WINDOW=8000;
function mod_text_library__ai_window(string $text,int $page): array {
    $len=strlen($text);$pages=max(1,(int)ceil($len/MOD_TEXT_LIBRARY_AI_WINDOW));
    if($page<1||$page>$pages||!preg_match('//u',$text)) throw new InvalidArgumentException('Invalid source window.');
    $a=($page-1)*MOD_TEXT_LIBRARY_AI_WINDOW;$b=min($len,$page*MOD_TEXT_LIBRARY_AI_WINDOW);
    while($a>0&&$a<$len&&(ord($text[$a])&0xc0)===0x80) --$a;
    while($b>0&&$b<$len&&(ord($text[$b])&0xc0)===0x80) --$b;
    return ['start'=>$a,'end'=>$b,'pages'=>$pages,'text'=>substr($text,$a,$b-$a)];
}
function mod_text_library__ai_hash(array $value): string {
    return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}
function mod_text_library__ai_options(array $readings,array $grants): array {
    $out=[];
    foreach($readings as $r) {
        $e=$r['edition'];$s=$r['section'];$g=$grants[$e['id']]??null;
        if(!$g||$g['revision']!==$e['revision']||$r['text']==='') continue;
        $out[$s['id']]=['id'=>$s['id'],'edition'=>$e['id'],'edition_revision'=>$e['revision'],
            'section_revision'=>$s['revision'],'entry_revision'=>$r['entry_revision'],'citation'=>$r['citation'],
            'language'=>$e['language'],'kind'=>$e['kind'],'relation'=>$r['relation'],'title'=>$e['title'].' · '.$s['label'],
            'sha256'=>hash('sha256',$r['text']),'generation'=>$g['generation'],
            'pages'=>max(1,(int)ceil(strlen($r['text'])/MOD_TEXT_LIBRARY_AI_WINDOW))];
    }
    ksort($out,SORT_NUMERIC);return $out;
}
function mod_text_library__ai_selection($raw,array $options): array {
    if(!is_array($raw)||!array_is_list($raw)||!$raw||count($raw)>7) throw new InvalidArgumentException('Select visible approved sources.');
    $ids=[];
    foreach($raw as $id) {
        if((!is_int($id)&&!is_string($id))||!preg_match('/^[1-9][0-9]*$/D',(string)$id)||(string)(int)$id!==(string)$id||!isset($options[(int)$id])||isset($ids[(int)$id])) throw new DomainException('Invalid source selection.');
        $ids[(int)$id]=true;
    }
    $ids=array_keys($ids);sort($ids,SORT_NUMERIC);return $ids;
}
function mod_text_library__ai_context(array $target,int $comparison,array $options,array $ids,int $page,array $readings): array {
    $ids=mod_text_library__ai_selection($ids,$options);$by=[];
    foreach($readings as $r) $by[$r['section']['id']]=$r;
    $selected=[];$materials=[];$refs=[];
    foreach($ids as $id) {
        $o=$options[$id];$r=$by[$id]??throw new DomainException('Source unavailable.');
        if(!hash_equals($o['sha256'],hash('sha256',$r['text']))) throw new DomainException('Source changed.');
        $window=mod_text_library__ai_window($r['text'],$page);
        if($window['text']==='') throw new DomainException('Text window unavailable.');
        $selected[]=$o;
        $ref=['id'=>$id,'work'=>$target['work'],'edition'=>$o['edition'],'section'=>$id,
            'edition_revision'=>$o['edition_revision'],'section_revision'=>$o['section_revision'],'entry_revision'=>$o['entry_revision'],
            'citation'=>$o['citation'],'page'=>$page,'pages'=>$window['pages'],'start'=>$window['start'],'end'=>$window['end']];
        $refs[$id]=$ref;
        $materials[]=['id'=>$id,'title'=>$o['title'],'citation'=>$o['citation'],'language'=>$o['language'],'kind'=>$o['kind'],'relation'=>$o['relation'],
            'text_page'=>$page,'text_pages'=>$window['pages'],'start_byte'=>$window['start'],'end_byte'=>$window['end'],'text'=>$window['text']];
    }
    return ['hash'=>mod_text_library__ai_hash([$target,$comparison,$page,$selected]),'ids'=>$ids,'materials'=>$materials,'refs'=>$refs];
}
function mod_text_library__ai_validate(array $value,array $context): array {
    if(count($value)!==3||array_diff(array_keys($value),['supported','answer','sources'])||!is_bool($value['supported']??null)||
        !is_string($value['answer']??null)||!is_array($value['sources']??null)||!array_is_list($value['sources'])) throw new InvalidArgumentException('Invalid AI answer.');
    if(!$value['supported']) {
        if($value['answer']!==''||$value['sources']!==[]) throw new InvalidArgumentException('Invalid unsupported answer.');
        return $value;
    }
    $answer=$value['answer'];
    if(trim($answer)===''||strlen($answer)>12000||!preg_match('//u',$answer)||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$answer)||!$value['sources'])
        throw new InvalidArgumentException('Invalid answer text.');
    $materials=array_column($context['materials'],null,'id');$sources=[];$seen=[];
    foreach($value['sources'] as $s) {
        if(!is_array($s)||count($s)!==2||!is_int($s['id']??null)||!is_string($s['evidence']??null)||!isset($materials[$s['id']])||isset($seen[$s['id']])) throw new InvalidArgumentException('Unknown or duplicate citation.');
        $q=$s['evidence'];$text=$materials[$s['id']]['text'];$at=strpos($text,$q);
        if(trim($q)===''||!preg_match('/^.{1,400}$/usD',$q)||$at===false) throw new InvalidArgumentException('Citation is not an exact source quote.');
        // Byte coordinates refer to the unchanged plain-text projection, not
        // a guessed manuscript folio or an inferred OCR/transcription.
        $ref=$context['refs'][$s['id']];$ref['quote_start']=$ref['start']+$at;$ref['quote_end']=$ref['quote_start']+strlen($q);
        $sources[]=$ref+['evidence'=>$q];$seen[$s['id']]=true;
    }
    return ['supported'=>true,'answer'=>$answer,'sources'=>$sources];
}
