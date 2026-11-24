<?php
function sps_news_atomic($path,$body) {
    $tmp=tempnam(dirname($path),'.news-');
    if (!$tmp) throw new RuntimeException('Не удалось создать временный файл.');
    try {
        if (file_put_contents($tmp,$body)!==strlen($body) || !rename($tmp,$path))
            throw new RuntimeException('Не удалось сохранить новость.');
    } finally { if (file_exists($tmp)) unlink($tmp); }
}
function sps_news_save($old,$id,$row,$content) {
    if (!System::validPath($id) || ($old!==null && !System::validPath($old))) throw new RuntimeException('Некорректный идентификатор.');
    $dir=DR.'/data/storage/module.newstape';
    $lines=file($dir.'/list.dat',FILE_IGNORE_NEW_LINES);
    $ids=array_map(static fn($s)=>explode('^',$s,2)[0],$lines);
    if ($old!==$id && in_array($id,$ids,true)) throw new RuntimeException('Идентификатор уже занят.');
    if ($old===null) $lines[]=$row;
    else {
        $pos=array_search($old,$ids,true);
        if ($pos===false) throw new RuntimeException('Исходная новость уже удалена.');
        $lines[$pos]=$row;
    }
    sps_news_atomic($dir.'/txt-'.$id.'.dat',$content);
    sps_news_atomic($dir.'/list.dat',implode("\n",$lines)."\n");
    if ($old!==null && $old!==$id && is_file($dir.'/txt-'.$old.'.dat')) unlink($dir.'/txt-'.$old.'.dat');
}
