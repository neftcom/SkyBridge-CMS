<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/ai/illustrations.php';
function catalog_check($ok,$msg) {if (!$ok) throw new LogicException($msg);}
$root=dirname(__DIR__);
$seen=[];
$news=sps_ai_illustrations('newstape');$jobs=sps_ai_illustrations('jobs');
$science=sps_ai_illustrations('scientific');$events=sps_ai_illustrations('events');
catalog_check(count($news)===16 && count($science)===count(sps_science_cover_catalog()) && count($science)===7 && count($jobs)===7 && count($events)===7,'catalog coverage');
catalog_check(sps_ai_illustrations('page')===[] && sps_ai_illustrations('digest')===[],'no static pages or topic classification');
foreach (array_merge($news,$science,$jobs) as $id=>$entry) {
    catalog_check($id===$entry['id'] && $entry['description']!=='' && $entry['use_when']!=='' && $entry['avoid']!=='' && $entry['illustrative']===true,'complete AI description');
    catalog_check(!preg_match('~/(?:bg1|bg11|expertise|sps-logo)\\.webp$~',$entry['path']),'no static assets');
    $file=$root.$entry['path'];
    $hash=hash_file('sha256',$file);
    catalog_check(is_string($hash)&&!isset($seen[$hash]),'unique illustration bytes '.$id);
    $seen[$hash]=true;
    if (str_ends_with($file,'.webp')) {
        $info=getimagesize($file);
        catalog_check($info&&$info['mime']==='image/webp','readable WebP header '.$id);
        if (str_starts_with($id,'scientific.')) catalog_check($info[0]===1440&&$info[1]===810,'scientific dimensions '.$id);
    }
}
catalog_check(sps_ai_illustration_pick('newstape',$news,'news.order-minstroy','Приказ Ростехнадзора № 41')['id']==='news.order-rtn','do not invent issuer');
catalog_check(sps_ai_illustration_pick('newstape',$news,'news.order-rtn','Проект приказа Ростехнадзора')['id']==='news.project','project priority');
catalog_check(sps_ai_illustration_pick('scientific',$science,'scientific.tunnel','Исследование соляных пород')['id']==='scientific.tunnel','valid scientific selection');
catalog_check(sps_ai_illustration_pick('scientific',$science,'','Расчет крепи сопряжения ствола')['id']==='scientific.tunnel','automatic scientific selection');
catalog_check(sps_ai_illustration_pick('jobs',$jobs,'jobs.tailings','Инженерные изыскания')['key']==='tailings','valid job topic');
foreach ([null,[],42,'news.order-rtn','/data/config/config.dat'] as $bad) {
    try {sps_ai_illustration_pick('scientific',$science,$bad,'Материал');throw new LogicException('invalid model selection accepted');}
    catch (RuntimeException $expected) {}
}
echo "PASS: available publication illustrations, complete metadata, section scope, selection and issuer protection.\n";
