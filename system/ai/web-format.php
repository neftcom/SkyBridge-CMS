<?php
// Only explicit public-source operations. The browser never supplies a service
// endpoint or a credential; provider adapters map the declared task to an API.
function cms_ai_web_endpoint(array $c,string $task): ?string {
    if (empty($c['ready'])||empty($c['verified'])||empty($c['deepseek'])||empty($c['key'])||
        !in_array($c['url']??null,['https://api.deepseek.com/chat/completions','https://api.deepseek.com/v1/chat/completions'],true)) return null;
    return match($task) {
        'web-search'=>'https://api.deepseek.com/v1/tools/search',
        'web-fetch'=>'https://api.deepseek.com/v1/tools/fetch',default=>null
    };
}
function cms_ai_web_access(?array $binding,string $task): ?array {
    if ($binding===null||cms_ai_web_endpoint($binding['connection'],$task)===null) return null;
    return ['stamp'=>$binding['stamp'],'destination'=>sps_ai_fingerprint($binding['connection'])];
}
// Deliberately never resolve or fetch the target from this PHP server.
// This accepts public-looking DNS names only; DeepSeek also enforces its own
// remote fetch policy. A DNS name alone does not prove a site is public.
function cms_ai_web_url($url): bool {
    if (!is_string($url)||!preg_match('/\A.{1,8192}\z/us',$url)||preg_match('~[\x00-\x20\x7f\\\\<>"\x27]~',$url)) return false;
    $p=parse_url($url);
    if (!is_array($p)||!in_array($p['scheme']??null,['http','https'],true)||isset($p['user'])||isset($p['pass'])) return false;
    $host=strtolower($p['host']??'');
    if (strlen($host)>253||!preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z][a-z0-9-]{0,61}[a-z0-9]|[a-z])\z/D',$host)
        ||preg_match('/(?:^|\.)(?:localhost|local|internal|test|invalid|example|lan|onion)$|(?:^|\.)home\.arpa$/D',$host)) return false;
    // Reject numeric IPv4 spellings accepted by some browsers (including hex).
    if (preg_match('/\A(?:0x[0-9a-f]+|[0-9]+)(?:\.(?:0x[0-9a-f]+|[0-9]+))*\z/D',$host)) return false;
    return !isset($p['port'])||$p['port']===($p['scheme']==='https'?443:80);
}
function cms_ai_web_input(string $task,array $input): array {
    if ($task==='web-search') {
        $query=$input['query']??null;$count=$input['count']??null;
        if (array_diff(array_keys($input),['query','count'])||!is_string($query)||!preg_match('/\A.{1,128}\z/us',$query)||
            !preg_match('/[^\p{Z}\s]/u',$query)||preg_match('/[\x00-\x1f\x7f]/',$query)||!is_int($count)||$count<1||$count>50)
            throw new InvalidArgumentException('Invalid public search query or count.');
        return ['query'=>$query,'count'=>$count,'need_content'=>false];
    }
    if ($task==='web-fetch'&&array_keys($input)===['url']&&cms_ai_web_url($input['url'])) return $input;
    throw new InvalidArgumentException('Invalid public web operation.');
}
function cms_ai_web_text($v): string {
    if (!is_string($v)||!preg_match('//u',$v)) throw new RuntimeException('Invalid web response text.');
    return $v;
}
function cms_ai_web_result(string $task,array $result,array $input): array {
    if ($task==='web-fetch') {
        $content=cms_ai_web_text($result['content']??null);
        if (trim($content)==='') throw new RuntimeException('Empty web page.');
        return ['url'=>$input['url'],'title'=>cms_ai_web_text($result['title']??null),'content'=>$content];
    }
    $rows=$result['results']??null;
    if (!is_array($rows)||!array_is_list($rows)||count($rows)>$input['count']) throw new RuntimeException('Invalid web results.');
    $out=[];$seen=[];$omitted=0;
    foreach($rows as $row) {
        if (!is_array($row)||!is_string($row['url']??null)) throw new RuntimeException('Invalid web result.');
        $url=$row['url'];
        if (!cms_ai_web_url($url)||isset($seen[$url])) {++$omitted;continue;}
        $seen[$url]=true;$score=$row['rerank_score']??null;$authority=$row['authority']??null;
        $out[]=['url'=>$url,'title'=>cms_ai_web_text($row['title']??null),'snippet'=>cms_ai_web_text($row['snippet']??''),
            'summary'=>cms_ai_web_text($row['summary']??''),'site'=>cms_ai_web_text($row['site_name']??''),
            'date'=>cms_ai_web_text($row['date']??''),
            'score'=>(is_int($score)||is_float($score))&&is_finite((float)$score)&&$score>=0&&$score<=3?$score:null,
            'authority'=>is_int($authority)&&$authority>=0&&$authority<=4?$authority:null];
    }
    return ['provider'=>'deepseek','results'=>$out,'omitted'=>$omitted];
}
function cms_ai_web_exchange(string $task,array $input,string $stamp,callable $resolve,callable $send): array {
    $payload=cms_ai_web_input($task,$input);
    if (!cms_ai_hex($stamp,64)) throw new DomainException('Invalid web authorization revision.');
    $result=cms_ai_authorized_call($resolve,static function($c) use($task,$payload,$send) {
        $endpoint=cms_ai_web_endpoint($c,$task);
        if ($endpoint===null) throw new DomainException('Web operation unavailable on this connection.');
        return $send($c,$endpoint,$payload);
    },$stamp);
    return cms_ai_web_result($task,$result,$payload);
}
// Selection is server-side, bound to the reviewed search results and the
// current grants. Old forms cannot forward arbitrary URLs or change provider.
function cms_ai_web_selection(array $state,array $post,?array $search,?array $fetch): string {
    $index=$post['source']??null;$revision=$post['revision']??null;
    if ($search===null||$fetch===null||($state['access']??null)!==$search||$search['destination']!==$fetch['destination']||
        !is_string($revision)||!hash_equals($state['revision']??'',$revision)||($post['stamp']??null)!==$fetch['stamp']||
        !is_string($index)||!preg_match('/\A(?:0|[1-9][0-9]*)\z/D',$index)) throw new DomainException('Search selection or authorization changed.');
    $url=$state['results'][$index]['url']??null;
    if (!cms_ai_web_url($url)) throw new InvalidArgumentException('Unknown public source.');
    return $url;
}
