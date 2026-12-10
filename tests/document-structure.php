<?php
if (PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/system/storage/pdf-document.php';
$n=0;
function ds_check(bool $ok,string $why): void {global $n;if (!$ok) throw new LogicException($why);++$n;}
function ds_reject(callable $fn): void {try {$fn();} catch (InvalidArgumentException|DomainException) {ds_check(true,'rejected');return;}throw new LogicException('Invalid structure accepted.');}
$s=cms_document_structure_pdf_pages("  First line\n  second line\n\f\f  Third <script>\n\f");
ds_check($s['pages'][0]['blocks'][0]['text']==="First line\n  second line",'layout whitespace');
ds_check(cms_document_structure_summary($s)===['pages'=>3,'empty_pages'=>[2],'blocks'=>2,'uncertain_blocks'=>0],'empty page is preserved');
ds_check(cms_document_structure_pdf_paragraphs($s)===["First line\n  second line",'Third <script>'],'ordered import paragraphs');
ds_check(cms_document_structure_pdf_pages("\f")['pages']===[['number'=>1,'blocks'=>[]]],'blank document differs from missing data');
foreach(['','no form feed',"\xff\f","bad\0text\f",str_repeat("\f",513),str_repeat('x',524289)."\f",str_repeat(' ',2097152)."\f"] as $bad) ds_reject(fn()=>cms_document_structure_pdf_pages($bad));
foreach([array_replace($s,['schema'=>2]),array_replace($s,['source'=>'fake']),array_replace($s,['pages'=>[]]),array_replace($s,['pages'=>[$s['pages'][2]]]),array_replace($s,['pages'=>[$s['pages'][0],$s['pages'][0]]])] as $bad) ds_reject(fn()=>cms_document_structure($bad));
$reply=['blocks'=>[['type'=>'heading','text'=>'Title','uncertain'=>false],['type'=>'table','rows'=>[['A','B'],['1','']],'uncertain'=>true],['type'=>'figure-caption','text'=>'Figure 1','uncertain'=>false],['type'=>'paragraph','text'=>'<script>Untrusted</script>','uncertain'=>true]]];
$v=cms_document_structure_vision_page(12,$reply);
ds_check($v['pages'][0]['number']===12&&$v['method']==='vision-page'&&$v['pages'][0]['blocks']===$reply['blocks'],'Vision page number supplied by caller');
ds_check(cms_document_structure_summary($v)['uncertain_blocks']===2,'uncertainty retained');
ds_reject(fn()=>cms_document_structure_pdf_paragraphs($v));
ds_reject(fn()=>cms_document_structure_vision_page(0,$reply));
ds_reject(fn()=>cms_document_structure_vision_page(1,$reply+['number'=>2]));
foreach([
    ['type'=>'image','url'=>'https://example.test/','uncertain'=>false],
    ['type'=>'paragraph','text'=>'x','uncertain'=>'false'],
    ['type'=>'paragraph','text'=>'x','uncertain'=>false,'html'=>'<b>x</b>'],
    ['type'=>'paragraph','text'=>"\0",'uncertain'=>false],
    ['type'=>'heading','text'=>'','uncertain'=>false],
    ['type'=>'table','rows'=>[['a'],['b','c']],'uncertain'=>false],
    ['type'=>'table','rows'=>[[123]],'uncertain'=>false],
    ['type'=>'table','rows'=>[['x'=>1]],'uncertain'=>false],
    ['type'=>'table','rows'=>[array_fill(0,65,'x')],'uncertain'=>false],
    ['type'=>'table','rows'=>array_fill(0,257,['x']),'uncertain'=>false],
    ['type'=>'table','rows'=>[[str_repeat('x',8193)]],'uncertain'=>false]
] as $bad) ds_reject(fn()=>cms_document_structure_vision_page(1,['blocks'=>[$bad]]));
ds_reject(fn()=>cms_document_structure_vision_page(1,['blocks'=>array_fill(0,8193,$reply['blocks'][0])]));
ds_reject(fn()=>cms_document_structure_vision_page(1,['blocks'=>[['type'=>'paragraph','text'=>str_repeat('a',300000),'uncertain'=>true],['type'=>'paragraph','text'=>str_repeat('b',300000),'uncertain'=>true]]]));
$bad=$s;$bad['pages'][0]['blocks'][0]['uncertain']=true;ds_reject(fn()=>cms_document_structure($bad));
$bad=$s;$bad['pages'][0]['blocks'][0]['type']='heading';ds_reject(fn()=>cms_document_structure($bad));
$site=sys_get_temp_dir().'/cms-doc-structure-'.bin2hex(random_bytes(12));mkdir($site,0700);mkdir($site.'/data',0700);
register_shutdown_function(static function() use($site){
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($site,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e)
        $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());rmdir($site);
});
$address=str_repeat('a',32).'.pdf';$row=['bytes'=>100,'sha256'=>str_repeat('b',64),'head_version'=>1];
$source=sps_derived_cache_descriptor($row,$address,'pdf-document');$flat=sps_derived_cache_descriptor($row,$address,'pdf');
ds_check($source!==null&&$flat!==null&&$source['key']!==$flat['key'],'independent cache namespace');
ds_check(sps_derived_cache_descriptor(array_replace($row,['head_version'=>2]),$address,'pdf-document')['key']!==$source['key'],'file version changes identity');
ds_check(cms_pdf_document_cached($site,$source)===null&&!is_dir(sps_derived_cache_dir($site,'pdf-document')),'read does not create cache');
$dir=sps_derived_cache_dir($site,'pdf-document',true);$path=sps_derived_cache_file($site,'pdf-document',$source);
$encoded=cms_pdf_document_encode($source,$s);sps_storage_atomic($path,$encoded);
ds_check(cms_pdf_document_cached($site,$source)===$s,'canonical cache roundtrip');
ds_check(iterator_to_array(sps_derived_cache_entries($dir,'pdf-document'))===[$path=>$source['key']],'recognized file lifecycle');
foreach(['broken',json_encode(['key'=>str_repeat('c',64),'document'=>$s]),json_encode(['key'=>$source['key'],'document'=>$v]),json_encode(['key'=>$source['key'],'document'=>$s,'extra'=>1]),str_repeat('x',CMS_DOCUMENT_JSON_LIMIT+129)] as $bad) {
    sps_storage_atomic($path,$bad);ds_check(cms_pdf_document_cached($site,$source)===null,'corrupt cache rejected');
}
sps_storage_atomic($path,$encoded);$target=$dir.'/other.json';rename($path,$target);symlink($target,$path);
ds_check(cms_pdf_document_cached($site,$source)===null&&iterator_count(sps_derived_cache_entries($dir,'pdf-document'))===0,'symlink and foreign file rejected');
unlink($path);rename($target,$path);
ds_reject(fn()=>cms_pdf_document_encode($source,$v));
// The existing importer must keep the original logical receipt and bind the
// exact extraction (including blank pages), not just its flattened text.
require_once dirname(__DIR__).'/system/core/document-import.php';
$media=['workspace_id'=>CMS_MEDIA_WORKSPACE,'node_id'=>str_repeat('a',32),'kind'=>'file','name'=>'Fixture.pdf','head_version'=>1,'revision'=>1,'mime'=>'application/pdf','sha256'=>str_repeat('b',64),'bytes'=>100];
$type=['type_key'=>'fixture','revision'=>2,'enabled'=>1];
$project=static fn(array $doc)=>cms_document_import_projection($media,$type,'en',json_encode($doc,JSON_THROW_ON_ERROR),'pdf-layout-text');
$p=$project($s);$old=cms_document_import_projection($media,$type,'en','First line second line Third <script>','pdf-index-text');
ds_check($p['identity']===$old['identity']&&$p['evidence']!==$old['evidence'],'same import identity across extraction methods');
ds_check($p['document']===$s&&$p['input']['paragraphs']===cms_document_structure_pdf_paragraphs($s),'exact review projection');
ds_check(!str_contains(cms_content_import_body($p['input']['paragraphs']),'<script>'),'draft escapes text');
$q=$project(cms_document_structure_pdf_pages("  First line\n  second line\n\f  Third <script>\n\f"));
ds_check($q['input']===$p['input']&&$q['digest']!==$p['digest'],'blank page change invalidates confirmation even when draft text matches');
ds_reject(fn()=>$project(cms_document_structure_pdf_pages("\f")));ds_reject(fn()=>$project($v));
$ticket=cms_document_import_ticket($p,1,'https://example.test',100);
ds_check($ticket['digest']===$p['digest']&&!isset($ticket['document'])&&!str_contains(json_encode($ticket),'Third'),'session ticket carries no extracted text');
// Actual Poppler fixture: three pages, including one blank. No site data.
$binary=sps_pdf_search_binary();
if (!$binary||!function_exists('proc_open')) {echo "PASS: $n document structure/cache checks; BLOCKED: Poppler or proc_open unavailable.\n";exit(1);}
$stream=static fn(string $text)=>'<< /Length '.strlen($text)." >>\nstream\n".$text."\nendstream";
$objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R 4 0 R 5 0 R] /Count 3 >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 6 0 R >> >> /Contents 7 0 R >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << >> >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 6 0 R >> >> /Contents 8 0 R >>',
    '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',$stream('BT /F1 12 Tf 72 700 Td (First page) Tj ET'),$stream('BT /F1 12 Tf 72 700 Td (Third page) Tj ET')];
$pdf="%PDF-1.4\n";$offsets=[];foreach($objects as $i=>$object){$offsets[]=strlen($pdf);$num=$i+1;$pdf.="$num 0 obj\n$object\nendobj\n";}
$xref=strlen($pdf);$pdf.="xref\n0 9\n0000000000 65535 f \n";foreach($offsets as $o)$pdf.=sprintf("%010d 00000 n \n",$o);
$pdf.="trailer\n<< /Size 9 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
$fixture=$site.'/fixture.pdf';file_put_contents($fixture,$pdf);
$raw=sps_pdf_search_extract($fixture,$binary,10.0,true);
ds_check(is_string($raw),'actual Poppler layout extraction');
$doc=cms_document_structure_pdf_pages($raw);
ds_check(cms_document_structure_summary($doc)['empty_pages']===[2],'actual PDF retains blank page');
ds_check(cms_document_structure_pdf_paragraphs($doc)===['First page','Third page'],'actual PDF ordered text');
ds_check(sps_pdf_search_extract($fixture,$binary)==='First page Third page','legacy search output unchanged');
echo "PASS: $n document structure, cache, Vision validation and real Poppler checks.\n";
