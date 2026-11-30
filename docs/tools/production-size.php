<?php
// Read-only measurement, not a minifier or a new release format.
// Compare the native tokenizer output; preserve legal notices and doc comments.
if (PHP_SAPI!=='cli') exit;
$root=realpath($argv[1]??dirname(__DIR__,2));
if ($root===false) throw new InvalidArgumentException('Unknown source tree.');
$manifest=json_decode(file_get_contents($root.'/docs/release-manifest.json'),true,32,JSON_THROW_ON_ERROR);
function size_tokens(string $raw,bool $protected): array {
    $out=[];
    foreach(token_get_all($raw,TOKEN_PARSE) as $token) {
        if (!is_array($token)) {$out[]=$token;continue;}
        [$kind,$text]=$token;
        if (in_array($kind,[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)) {
            if (!$protected||($kind!==T_DOC_COMMENT&&!preg_match('/SPDX|copyright|licen[cs]e|©|\bMIT\b|\bGPL\b|\bApache\b/i',$text))) continue;
        }
        if ($kind===T_OPEN_TAG||$kind===T_OPEN_TAG_WITH_ECHO) $text=rtrim($text);
        $out[]=[$kind,$text];
    }
    return $out;
}
$total=0;$upper=0;$safe=0;$php=0;$files=0;$eligible=0;$skipped=[];$seen=[];
foreach($manifest['files'] as $record) {
    $name=$record['path'];
    if ($name==='.gitignore'||str_starts_with($name,'docs/')||str_starts_with($name,'tests/')) continue;
    if (isset($seen[$name])||str_contains($name,'\\')||str_contains($name,"\0")||str_starts_with($name,'/')||array_intersect(explode('/',$name),['','.','..'])) throw new RuntimeException('Invalid inventory path.');
    $seen[$name]=true;$path=$root.'/'.$name;
    if (realpath($path)!==$path||!is_file($path)) throw new RuntimeException('Missing or linked file: '.$name);
    $raw=file_get_contents($path);$bytes=strlen($raw);
    if ($bytes!==$record['bytes']||hash('sha1','blob '.$bytes."\0".$raw)!==$record['git_blob_sha1']) throw new RuntimeException('Inventory mismatch: '.$name);
    ++$files;$total+=$bytes;
    if (!preg_match('/\.(?:php|dat)$/D',$name)||!str_contains($raw,'<?')) continue;
    $php+=$bytes;$compact=php_strip_whitespace($path);$saved=$bytes-strlen($compact);
    if ($saved<=0) continue;
    // Exact token comparison deliberately keeps inline HTML and string values.
    if (size_tokens($raw,false)!==size_tokens($compact,false)) {$skipped[$name]='token mismatch';continue;}
    $upper+=$saved;
    foreach(token_get_all($raw,TOKEN_PARSE) as $token) if (is_array($token)&&in_array($token[0],[T_LINE,T_HALT_COMPILER],true)) {$skipped[$name]='line/offset dependent';continue 2;}
    if (size_tokens($raw,true)!==size_tokens($compact,true)) {$skipped[$name]='notice or doc comment';continue;}
    ++$eligible;$safe+=$saved;
}
echo json_encode(['schema'=>'sps.production-size.estimate','files'=>$files,'runtime_bytes'=>$total,'php_bytes'=>$php,
    'token_equivalent_upper_saving'=>$upper,'conservative_saving'=>$safe,'conservative_files'=>$eligible,
    'candidate_bytes'=>$total-$safe,'budget_bytes'=>2*1024**2,'skipped'=>$skipped,
    'status'=>'ESTIMATE_ONLY_NOT_A_RELEASE'],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
