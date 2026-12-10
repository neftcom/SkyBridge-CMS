<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/pdf-raster.php';

// A compact page selection, independent of the number of selected pages.
// This limits the request syntax, not the document or total work length.
function cms_pdf_page_ranges(string $selection,int $pageCount): array {
    cms_pdf_raster_page($pageCount);
    if (strlen($selection)>65536) throw new InvalidArgumentException('Page selection syntax too large.');
    $selection=trim($selection);
    if ($selection==='all') return [[1,$pageCount]];
    if ($selection==='') throw new InvalidArgumentException('Page selection required.');
    $ranges=[];
    foreach(explode(',',$selection) as $part) {
        if (!preg_match('/^\s*([1-9][0-9]{0,9})(?:\s*-\s*([1-9][0-9]{0,9}))?\s*$/D',$part,$m))
            throw new InvalidArgumentException('Invalid page selection.');
        $first=cms_pdf_raster_page($m[1]);$last=cms_pdf_raster_page($m[2]??$m[1]);
        if ($first>$last||$last>$pageCount) throw new InvalidArgumentException('Page selection outside document.');
        $ranges[]=[$first,$last];
    }
    usort($ranges,static fn($a,$b)=>$a<=>$b);$out=[];
    foreach($ranges as [$first,$last]) {
        $i=count($out)-1;
        if ($i>=0&&$first<=$out[$i][1]+1) $out[$i][1]=max($out[$i][1],$last);
        else $out[]=[$first,$last];
    }
    return $out;
}
function cms_pdf_page_ranges_validate($ranges,int $pageCount): array {
    cms_pdf_raster_page($pageCount);
    if (!is_array($ranges)||!array_is_list($ranges)||!$ranges||count($ranges)>32768) throw new InvalidArgumentException('Invalid page ranges.');
    $last=0;
    foreach($ranges as $r) {
        if (!is_array($r)||!array_is_list($r)||count($r)!==2||!is_int($r[0])||!is_int($r[1])||
            $r[0]<1||$r[0]>$r[1]||$r[1]>$pageCount||($last>0&&$r[0]<=$last+1)) throw new InvalidArgumentException('Noncanonical page ranges.');
        $last=$r[1];
    }
    return $ranges;
}
function cms_pdf_page_ranges_total(array $ranges): int {
    $total=0;foreach($ranges as [$first,$last]) $total+=$last-$first+1;return $total;
}
function cms_pdf_page_ranges_at(array $ranges,int $position): ?int {
    if ($position<0) throw new InvalidArgumentException('Invalid page position.');
    foreach($ranges as [$first,$last]) {
        $n=$last-$first+1;if ($position<$n) return $first+$position;$position-=$n;
    }
    return null;
}
function cms_pdf_page_ranges_remaining(array $ranges,int $position): array {
    if ($position<0) throw new InvalidArgumentException('Invalid page position.');
    $out=[];foreach($ranges as [$first,$last]) {
        $n=$last-$first+1;
        if ($position>=$n) {$position-=$n;continue;}
        $out[]=[$first+$position,$last];$position=0;
    }
    return $out;
}
function cms_pdf_info_binary(): ?string {
    foreach(['/usr/bin/pdfinfo','/usr/local/bin/pdfinfo'] as $path)
        if (is_file($path)&&is_executable($path)) return $path;
    return null;
}
function cms_pdf_info_pages(string $path): ?int {
    $binary=cms_pdf_info_binary();
    if (!$binary||!is_file($path)||is_link($path)||realpath($path)!==$path) return null;
    // Output contains document metadata. Use only a single unambiguous Pages
    // field; never retain the remaining output, filenames or PDF metadata.
    $raw=cms_pdf_process_output([$binary,$path],65536,30.0,['LC_ALL'=>'C','PATH'=>'/usr/bin:/bin']);
    if ($raw===null||preg_match_all('/^Pages:[ \t]*([1-9][0-9]{0,9})[ \t]*\r?$/m',$raw,$m)!==1) return null;
    try {return cms_pdf_raster_page($m[1][0]);} catch(InvalidArgumentException) {return null;}
}
