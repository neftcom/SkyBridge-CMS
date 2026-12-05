<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/public-search.php';
require dirname(__DIR__).'/system/storage/pdf-search.php';
require_once __DIR__.'/media-record-fixture.php';
$count=0;
function search_check($ok,$message) {global $count;if(!$ok)throw new LogicException($message);$count++;}
function search_reject(callable $fn) {try{$fn();}catch(InvalidArgumentException $e){search_check(true,'rejected');return;}throw new LogicException('Invalid query accepted');}
search_check(sps_search_terms('ГЕОМЕХАНИКА, расчЁты геомеханика')===['геомеханика','расчеты'],'Cyrillic case and yo');
search_check(sps_search_terms('PDF 2026')===['pdf','2026'],'Latin and numbers');
foreach ([[],str_repeat('я',121),"test\ntext",'a b c d e f g h i'] as $q)search_reject(fn()=>sps_search_terms($q));
search_check(sps_search_terms('***')===[],'Empty tokens');
search_check(sps_search_plain('<p>Первый</p><p>Второй</p><!-- secret --><script>private</script>')==='Первый Второй','Visible plain text');
$items=[
    ['kind'=>'page','url'=>'/services','title'=>'Методы расчета','text'=>'Геомеханика и расчеты'],
    ['kind'=>'jobs','url'=>'/jobs?id-jobs=a','title'=>'Геомеханика','summary'=>'Расчеты','text'=>'Работа'],
    ['kind'=>'document','url'=>'/files/a.pdf','title'=>'Документ','text'=>'Геомеханика в расчетах','pdf_text'=>true],
    ['kind'=>'page','url'=>'/other','title'=>'Геомеханика','text'=>'Нет второй части'],
    ['kind'=>'page','url'=>'/services','title'=>'Other','text'=>'геомеханика расчеты']
];
$terms=sps_search_terms('геомеханика расчет');
$result=sps_search_results($items,$terms);
search_check(count($result)===3&&$result[0]['kind']==='jobs','All terms and title ranking; unique URLs');
search_check(count(sps_search_results($items,$terms,'document'))===1,'Type filter');
search_check(sps_search_results($items,[])===[],'Empty query does not scan');
search_reject(fn()=>sps_search_results($items,$terms,'unknown'));
search_check(count(sps_search_results($items,$terms,'all','any'))===4,'any terms, same authorization input');
search_check(count(sps_search_results($items,$terms,'all','phrase','relevance','геомеханика и расчеты'))===1,'ordered exact phrase');
search_check(sps_search_results($items,$terms,'all','phrase','relevance','расчеты геомеханика')===[],'phrase does not reverse or cross fields');
$dated=[['kind'=>'page','url'=>'/a','title'=>'Zulu','text'=>'common','modified'=>100],['kind'=>'page','url'=>'/b','title'=>'Alpha','text'=>'common','modified'=>200],['kind'=>'page','url'=>'/c','title'=>'Beta','text'=>'common']];
search_check(array_column(sps_search_results($dated,['common'],'all','all','newest'),'url')===['/b','/a','/c'],'newest unknown last');
search_check(array_column(sps_search_results($dated,['common'],'all','all','oldest'),'url')===['/a','/b','/c'],'oldest unknown last');
search_check(array_column(sps_search_results($dated,['common'],'all','all','title'),'url')===['/b','/c','/a'],'alphabetic');
search_reject(fn()=>sps_search_results($items,$terms,'all','invalid'));
search_reject(fn()=>sps_search_results($items,$terms,'all','all','invalid'));
$pdf=['url'=>'/files/a.pdf','title'=>'Документ расчет','kind'=>'document','summary'=>'Расчет','text'=>'Геомеханика грунта расчет','pdf_text'=>true];
$match=sps_search_match($pdf,['геомеханика','расчет']);
search_check($match['excerpt']===$pdf['text']&&!empty($match['pdf_text']),'Prefer body when it covers more terms');
$match=sps_search_match($pdf,['расчет']);
search_check($match['excerpt']===$pdf['summary']&&!isset($match['pdf_text']),'Summary wins tie without PDF label');
$match=sps_search_match($pdf,['документ']);
search_check(!isset($match['pdf_text']),'Title-only result is not a PDF text match');
$snippet=sps_search_excerpt(str_repeat('А',1000).' Геомеханика '.str_repeat('Б',200),['геомеханика']);
search_check(str_contains($snippet,'Геомеханика')&&preg_match('//u',$snippet),'UTF-8 excerpt near match');
// Keep the scoring, context selection and first UTF-8 match independent of
// the order of the terms. Exercise the long cached-PDF path as well.
$long=['kind'=>'document','url'=>'/files/long.pdf','title'=>'Расчет','summary'=>'Контроль',
    'text'=>str_repeat('Инженерные данные. ',5000).' Геомеханика расчет '.str_repeat('Данные ',200),'pdf_text'=>true];
$match=sps_search_match($long,['расчет','геомеханика']);
search_check($match['score']===10 && !empty($match['pdf_text']),'long PDF ranking');
search_check($match['excerpt']===sps_search_excerpt($long['text'],['расчет','геомеханика']),'reuse earliest offset');
search_check(sps_search_match($long,['геомеханика','расчет'])===$match,'term order does not change context here');
search_check(sps_search_match($long,['расчет','absent'])===null,'missing term after match');
// Distinct questions, modes, sorts and kinds: only one authorized stream
// per kind. Keep independent projections, URL tie rules and input order.
$requests=[
    ['terms'=>$terms,'kind'=>'all','mode'=>'all','sort'=>'relevance','phrase'=>''],
    ['terms'=>$terms,'kind'=>'document','mode'=>'all','sort'=>'relevance','phrase'=>''],
    ['terms'=>$terms,'kind'=>'all','mode'=>'any','sort'=>'title','phrase'=>''],
    ['terms'=>$terms,'kind'=>'all','mode'=>'phrase','sort'=>'newest','phrase'=>'геомеханика и расчеты'],
    ['terms'=>$terms,'kind'=>'all','mode'=>'all','sort'=>'oldest','phrase'=>''],
    ['terms'=>['other'],'kind'=>'all','mode'=>'any','sort'=>'relevance','phrase'=>''],
    ['terms'=>[],'kind'=>'page','mode'=>'all','sort'=>'relevance','phrase'=>''],
    ['terms'=>$terms,'kind'=>'all','mode'=>'all','sort'=>'relevance','phrase'=>'ignored outside phrase mode'],
];
$opens=[];$visits=[];
$source=static function(string $kind) use(&$opens,&$visits,$items): iterable {
    $opens[$kind]=($opens[$kind]??0)+1;
    foreach($items as $item) {
        $visits[$kind]=($visits[$kind]??0)+1;
        yield $item;
    }
};
$batch=sps_search_results_many($source,$requests);
search_check($opens===['all'=>1,'document'=>1]&&$visits===['all'=>count($items),'document'=>count($items)],'one stream per nonempty kind');
foreach($requests as $i=>$q) search_check($batch[$i]===sps_search_results($items,$q['terms'],$q['kind'],$q['mode'],$q['sort'],$q['phrase']),'scalar/batch projection and ordering');
search_check($batch[0]===$result&&$batch[0]===$batch[7]&&count($batch[3])===1&&$batch[6]===[],'batch preserves known match, phase and empty result');
$opens=[];$visits=[];
$paged=[];foreach($requests as $i=>$q) $paged[]=$q+['size'=>1+$i%3,'p'=>$i+1];
$windows=sps_search_pages_many($source,$paged);
foreach($windows as $i=>$window) search_check($window===cms_array_page($batch[$i],$paged[$i]['p'],$paged[$i]['size']),'exact SQL pagination including past-end and empty');
search_check($opens===['all'=>1,'document'=>1]&&$visits===['all'=>count($items),'document'=>count($items)],'page plan reads each authorized stream once');
$opens=[];$visits=[];
search_reject(fn()=>sps_search_results_many($source,[$requests[0],array_replace($requests[1],['sort'=>'invalid'])]));
search_check(!$opens&&!$visits,'invalid later query rejected before source enumeration');
search_check(sps_search_results_many($source,[$requests[6]])===[[]]&&!$opens,'empty plan does not open source');
$root=sys_get_temp_dir().'/sps-search-'.bin2hex(random_bytes(8));mkdir($root.'/codec',0700,true);
function clean_search($dir) {foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f) {if($f->isDir()&&!$f->isLink())clean_search($f->getPathname());else unlink($f->getPathname());}rmdir($dir);}
try {
    $db=fixture_media_database($root);$file=$root.'/codec/fixture.pdf';
    // Real text PDF generated without a third-party PHP dependency.
    $stream='BT /F1 12 Tf 20 60 Td (Public search fixture) Tj ET';
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 100] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>','<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream"];
    $pdf="%PDF-1.4\n";$offsets=[];
    foreach($objects as $i=>$object) {$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n".$object."\nendobj\n";}
    $xref=strlen($pdf);$pdf.="xref\n0 6\n0000000000 65535 f \n";
    foreach($offsets as $offset)$pdf.=sprintf("%010d 00000 n \n",$offset);
    $pdf.="trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";file_put_contents($file,$pdf);
    $asset=fixture_media($db,'documents/fixture.pdf',$pdf);$relative=$asset['address'];
    search_check(sps_pdf_search_read($root,$relative)==='','Missing cache');
    $source=sps_derived_cache_source($root,$relative,'pdf');
    search_check($source!==null&&!isset($source['path']),'PDF identity without payload projection');
    search_check(!is_dir($root.'/data/temp/media-projection'),'Cache hit/miss reads metadata only');
    $binary=sps_pdf_search_binary();
    if ($binary && function_exists('proc_open')) {
        search_check(sps_pdf_search_prepare($root,$relative,$binary)==='created','Real PDF extraction');
        search_check(str_contains(sps_pdf_search_read($root,$relative),'Public search fixture'),'Extracted text');
        search_check(sps_pdf_search_prepare($root,$relative,$binary)==='ready','Cache reuse');
    } else {
        $cache=sps_derived_cache_dir($root,'pdf',true).'/'.$source['key'].'.txt';file_put_contents($cache,'Public search fixture');
        echo "SKIP: real extraction requires pdftotext.\n";
    }
    if (function_exists('proc_open')) {
        $fake=$root.'/closed-stdout';
        // Child closes the output stream, but hangs before exiting.
        file_put_contents($fake,'#!'.PHP_BINARY."\n<?php fclose(STDOUT);usleep(2000000);");
        chmod($fake,0700);$start=hrtime(true);
        search_check(sps_pdf_search_extract($file,$fake,0.2)===null,'Timeout after stdout closes');
        search_check((hrtime(true)-$start)/1e9<1.5,'Child was terminated before full sleep');
        file_put_contents($fake,'#!'.PHP_BINARY."\n<?php echo 'wrong result';exit(7);");
        search_check(sps_pdf_search_extract($file,$fake,1.0)===null,'Reject nonzero child exit');
    }
    fixture_media_replace($db,$relative,$pdf.'updated');
    search_check(sps_pdf_search_read($root,$relative)==='','Changed PDF invalidates cache');
    search_check(fixture_media_read($db,$relative)===$pdf.'updated','Original database bytes unchanged');
} finally {clean_search($root);}
echo "PASS: $count search ranking, input, excerpt and PDF cache checks.\n";
