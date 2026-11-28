<?php
require_once dirname(__DIR__,2).'/system/core/plain-text.php';
function cms_chat_id($value): string {
    if (!is_string($value)||!preg_match('/^[a-f0-9]{32}$/D',$value)) throw new InvalidArgumentException('Invalid conversation.');
    return $value;
}
function cms_chat_kind($value): string {
    if (!is_string($value)||!in_array($value,['ai','direct','group','mixed'],true)) throw new InvalidArgumentException('Invalid chat kind.');
    return $value;
}
function cms_chat_mode_allowed(string $mode,string $kind): bool {
    return in_array($kind,match($mode) {'all'=>['ai','direct','group','mixed'],'users'=>['direct','group'],'ai'=>['ai'],default=>[]},true);
}
function cms_chat_pair(int $a,int $b): string {
    if ($a<1||$b<1||$a===$b) throw new InvalidArgumentException('Invalid conversation participants.');
    return min($a,$b).':'.max($a,$b);
}
// AI receives only selected private AI messages, or the current explicitly
// shared author message in a mixed conversation. Never pass a mixed history.
function cms_chat_ai_input(string $kind,iterable $history,string $question,array $prompt,int $budget): array {
    if (!in_array($kind,['ai','mixed'],true)||$budget<1||strlen($question)>$budget)
        throw new InvalidArgumentException('AI request exceeds context budget.');
    $selected=[];$bytes=strlen($question);
    if ($kind==='ai') foreach($history as $row) {
        if (!in_array($row['kind']??null,['user','assistant'],true)||!is_string($row['body']??null))
            throw new InvalidArgumentException('Invalid AI history.');
        $size=strlen($row['body']);
        if ($size>$budget-$bytes) break;
        $selected[]=['role'=>$row['kind']==='assistant'?'assistant':'user','content'=>$row['body']];$bytes+=$size;
    }
    return [['role'=>'system','content'=>$prompt['text']],['role'=>'user','content'=>json_encode(
        ['history'=>array_reverse($selected),'question'=>$question],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]];
}
