<?php
// Read-only tokenizer measurement and byte plan for an offline candidate.
// Compare the native tokenizer output; preserve legal notices and doc comments.
if (PHP_SAPI!=='cli') exit;
$root=realpath($argv[1]??dirname(__DIR__,2));
$emit=($argv[2]??'')==='--emit';
if (count($argv)>3||(isset($argv[2])&&!$emit)) throw new InvalidArgumentException('Usage: production-size.php [root [--emit]]');
if ($root===false) throw new InvalidArgumentException('Unknown source tree.');
$manifest=json_decode(file_get_contents($root.'/docs/release-manifest.json'),true,32,JSON_THROW_ON_ERROR);
function size_keep_comment(int $kind,string $text): bool {
    return $kind===T_DOC_COMMENT||($kind===T_COMMENT&&preg_match('/SPDX|copyright|copyleft|licen[cs]e|©|\bMIT\b|\bGPL\b|\bApache\b|\bBSD\b|all rights reserved|attribution|permission is hereby granted|@author|авторские права|лицензи/i',$text));
}
function size_tokens(string $raw,bool $protected): array {
    $out=[];
    foreach(token_get_all($raw,TOKEN_PARSE) as $token) {
        if (!is_array($token)) {$out[]=$token;continue;}
        [$kind,$text]=$token;
        if (in_array($kind,[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)&&(!$protected||!size_keep_comment($kind,$text))) continue;
        if ($kind===T_OPEN_TAG||$kind===T_OPEN_TAG_WITH_ECHO) $text=rtrim($text);
        $out[]=[$kind,$text];
    }
    return $out;
}
// Token-based whitespace candidates. Keep comment and literal bytes, avoid
// joining operators; the entire resulting token sequence must match exactly.
function size_compact_tokens(array $tokens,bool $operators): string {
    $out='';$previous=null;$gap=false;$line=false;
    $delimiter=static fn($t)=>is_string($t)&&strlen($t)===1&&str_contains('(){}[];,',$t);
    $operator=static fn($t)=>is_string($t)&&strlen($t)===1&&str_contains('=+-*?!%&|^~<>/',$t);
    $word=static fn($t)=>is_array($t)&&in_array($t[0],[T_STRING,T_VARIABLE,T_LNUMBER,T_DNUMBER,T_CONSTANT_ENCAPSED_STRING],true);
    foreach($tokens as $token) {
        if (is_array($token)&&($token[0]===T_WHITESPACE||($token[0]===T_COMMENT&&!size_keep_comment($token[0],$token[1])))) {$gap=true;continue;}
        if ($gap&&$out!=='') {
            if ($line) $out.="\n";
            elseif (!$delimiter($previous)&&!$delimiter($token)&&!($operators&&(($operator($previous)&&$word($token))||($word($previous)&&$operator($token))))) $out.=' ';
        }
        $out.=is_array($token)?$token[1]:$token;
        $line=is_array($token)&&$token[0]===T_COMMENT&&(str_starts_with($token[1],'//')||str_starts_with($token[1],'#'));
        $previous=$token;$gap=false;
    }
    return $out;
}
// More compact candidate: keep lexical boundaries between words/operators,
// including namespace separators, and verify the complete token stream below.
function size_dense_tokens(array $tokens): string {
    $out='';$last='';$gap=false;$line=false;
    foreach($tokens as $token) {
        if (is_array($token)&&($token[0]===T_WHITESPACE||($token[0]===T_COMMENT&&!size_keep_comment($token[0],$token[1])))) {$gap=true;continue;}
        $text=is_array($token)?$token[1]:$token;
        if ($gap&&$last!==''&&$text!=='') {
            $a=substr($last,-1);$b=$text[0];
            $word=static fn($c)=>ctype_alnum($c)||$c==='_'||$c===chr(92)||ord($c)>=128;
            $ops='=+-*/%!~&|^<>?:.#';
            if ($line) $out.="\n";
            elseif (($word($a)&&$word($b))||(str_contains($ops,$a)&&str_contains($ops,$b))||($a==='.'&&ctype_digit($b))||($b==='.'&&ctype_digit($a))) $out.=' ';
        }
        $out.=$text;$last=$text;$gap=false;
        $line=is_array($token)&&$token[0]===T_COMMENT&&(str_starts_with($text,'//')||str_starts_with($text,'#'));
    }
    return $out;
}
$total=0;$upper=0;$safe=0;$php=0;$files=0;$eligible=0;$skipped=[];$seen=[];$changes=[];
foreach($manifest['files'] as $record) {
    $name=$record['path'];
    if ($name==='.gitignore'||str_starts_with($name,'docs/')||str_starts_with($name,'downloads/')||str_starts_with($name,'tests/')) continue;
    if (isset($seen[$name])||str_contains($name,'\\')||str_contains($name,"\0")||str_starts_with($name,'/')||array_intersect(explode('/',$name),['','.','..'])) throw new RuntimeException('Invalid inventory path.');
    $seen[$name]=true;$path=$root.'/'.$name;
    if (realpath($path)!==$path||!is_file($path)) throw new RuntimeException('Missing or linked file: '.$name);
    $raw=file_get_contents($path);$bytes=strlen($raw);
    if ($bytes!==$record['bytes']||hash('sha1','blob '.$bytes."\0".$raw)!==$record['git_blob_sha1']) throw new RuntimeException('Inventory mismatch: '.$name);
    ++$files;$total+=$bytes;
    if (!preg_match('/\.(?:php|dat)$/D',$name)||!str_contains($raw,'<?')) continue;
    $php+=$bytes;
    // Keep administrator-editable deployed templates and all data files readable.
    if (str_starts_with($name,'templates/base-minimal/')||str_starts_with($name,'data/')) {$skipped[$name]='editable source or data';continue;}
    $tokens=token_get_all($raw,TOKEN_PARSE);
    foreach($tokens as $token) if (is_array($token)&&in_array($token[0],[T_LINE,T_HALT_COMPILER],true)) {$skipped[$name]='line/offset dependent';continue 2;}
    $before=size_tokens($raw,true);$compact=$raw;
    foreach([php_strip_whitespace($path),size_compact_tokens($tokens,false),size_compact_tokens($tokens,true),size_dense_tokens($tokens)] as $candidate) {
        if (strlen($candidate)>=strlen($compact)) continue;
        try {if ($before===size_tokens($candidate,true)) $compact=$candidate;} catch(ParseError $error) {continue;}
    }
    $saved=$bytes-strlen($compact);
    if ($saved<=0) {$skipped[$name]='no verified smaller form';continue;}
    $upper+=$saved;
    ++$eligible;$safe+=$saved;
    if ($emit) $changes[$name]=base64_encode($compact);
}
echo json_encode(['schema'=>'sps.production-size.estimate','files'=>$files,'runtime_bytes'=>$total,'php_bytes'=>$php,
    'token_equivalent_saving'=>$upper,'conservative_saving'=>$safe,'conservative_files'=>$eligible,
    'candidate_bytes'=>$total-$safe,'budget_bytes'=>2*1024**2,'skipped'=>$skipped,
    'status'=>'ESTIMATE_ONLY_NOT_A_RELEASE']+($emit?['changes'=>$changes]:[]),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
