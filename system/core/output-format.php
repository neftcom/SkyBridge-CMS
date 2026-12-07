<?php
require_once __DIR__.'/query-page.php';
// Format-neutral output helpers shared by core and independent packages.
function cms_xml_escape(string $value): string {
    return htmlspecialchars($value,ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE|ENT_DISALLOWED,'UTF-8');
}
// Each requested slice retains only its selected and current final page.
// A single traversal handles different page sizes and out-of-range numbers.
function cms_iterable_pages(iterable $rows,array $inputs,?int &$total=null): array {
    $out=[];$last=[];$count=0;
    foreach($inputs as $i=>$input) {
        if (!is_int($input['number']??null)||$input['number']<1||!is_int($input['size']??null)||$input['size']<1)
            throw new InvalidArgumentException('Invalid page slice.');
        $out[$i]=['items'=>[],'number'=>$input['number'],'pages'=>1];$last[$i]=[];
    }
    if (!$out) {$total=0;return [];}
    foreach($rows as $row) {
        foreach($inputs as $i=>$input) {
            $size=$input['size'];$group=intdiv($count,$size)+1;
            if ($count%$size===0) $last[$i]=[];
            $last[$i][]=$row;
            if ($group===$input['number']) $out[$i]['items'][]=$row;
        }
        ++$count;
    }
    $total=$count;
    foreach($inputs as $i=>$input) {
        $window=cms_page_window($count,$input['number'],$input['size']);$pages=$window['pages'];$out[$i]['pages']=$pages;
        if ($input['number']>$pages) {$out[$i]['number']=$pages;$out[$i]['items']=$last[$i];}
    }
    return $out;
}
