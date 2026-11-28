<?php
// Stable news reference (column 14) is independent of the mutable public address.
function sps_news_upload_owner($value): bool {
    return is_string($value) && preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{64})$/D',$value)===1;
}
function sps_news_upload_name(string $id,string $owner,int $sequence,string $ext): string {
    if (!sps_news_upload_owner($owner) || !preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)
        || $sequence<1 || !in_array($ext,['pdf','jpg','jpeg','png','webp','gif','zip','txt'],true))
        throw new InvalidArgumentException('Некорректные параметры имени вложения.');
    $slug=rtrim(substr(str_replace('.','-',$id),0,100),'_-');
    return 'news_'.$slug.'__'.$owner.($sequence===1?'':'_'.$sequence).'.'.$ext;
}
// Caller holds the media lock. Scan all of this owner's existing names, even after holes
// or a public ID rename. Never deduplicate across owners or trust the display prefix.
function sps_news_upload_plan(string $dir,string $id,string $owner,string $ext,string $digest): array {
    if (!sps_news_upload_owner($owner) || !preg_match('/^[a-f0-9]{64}$/D',$digest))
        throw new InvalidArgumentException('Некорректный владелец или контрольная сумма.');
    $max=0;$prefix=$id;
    $pattern='~^news_([a-zA-Z0-9_-]+)__'.preg_quote($owner,'~').'(?:_([1-9][0-9]*))?\.(pdf|jpg|jpeg|png|webp|gif|zip|txt)$~D';
    foreach (new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $file) {
        if (!preg_match($pattern,$file->getFilename(),$m)) continue;
        $n=($m[2] ?? '')===''?1:(int)$m[2];
        if ($n>=$max) {$max=$n;$prefix=$m[1];}
        if (!$file->isLink() && $file->isFile() && $m[3]===$ext &&
            hash_equals($digest,(string)hash_file('sha256',$file->getPathname())))
            return ['name'=>$file->getFilename(),'exists'=>true];
    }
    if ($max>=PHP_INT_MAX-1) throw new RuntimeException('Последовательность имен исчерпана.');
    // A normalized legacy prefix may end with a separator after truncation.
    $prefix=trim(substr($prefix,0,100),'_-');
    if ($prefix==='' || !preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$prefix)) $prefix=$id;
    do {
        $name=sps_news_upload_name($prefix,$owner,++$max,$ext);
    } while (file_exists($dir.'/'.$name) || is_link($dir.'/'.$name));
    return ['name'=>$name,'exists'=>false];
}
