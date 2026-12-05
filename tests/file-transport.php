<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/storage/file-transport.php';
$n=0;
function ft_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function ft_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|LengthException|RuntimeException|LogicException $e){ft_check(true,'rejected');return;}throw new LogicException('Invalid transfer accepted.');}
function ft_stream(string $bytes) {$s=cms_file_stream_temp();cms_file_stream_write($s,$bytes);rewind($s);return $s;}
foreach(['GET','HEAD'] as $method) {
    $plan=cms_file_http_plan(10,$method,[],true);
    ft_check($plan['status']===200&&$plan['bytes']===10&&$plan['start']===0&&$plan['send']===($method==='GET'),'full response');
    foreach(['bytes=2-4'=>[2,3],'bytes=5-'=>[5,5],'bytes=-3'=>[7,3],'bytes=-20'=>[0,10],'bytes=0-9999999999999999999999'=>[0,10]] as $range=>[$start,$size]) {
        $p=cms_file_http_plan(10,$method,['HTTP_RANGE'=>$range],true);
        ft_check($p['status']===206&&$p['start']===$start&&$p['bytes']===$size&&$p['headers']['Content-Length']===(string)$size&&$p['send']===($method==='GET'),'single range '.$range);
    }
    foreach(['bytes=','bytes=-','bytes=-0','bytes=10-','bytes=5-4','bytes=0-2,5-8','items=1-2','bytes=9999999999999999999999-'] as $range) {
        $p=cms_file_http_plan(10,$method,['HTTP_RANGE'=>$range],true);
        ft_check($p['status']===416&&!$p['send']&&$p['headers']['Content-Range']==='bytes */10','reject invalid range');
    }
    foreach(['*','"tag"','W/"tag"','"other", "tag"'] as $tag) {
        $p=cms_file_http_plan(10,$method,['HTTP_IF_NONE_MATCH'=>$tag,'HTTP_RANGE'=>'bytes=1-2'],true,'W/"tag"');
        ft_check($p['status']===304&&!$p['send']&&!isset($p['headers']['Content-Length']),'conditional precedence');
    }
    $p=cms_file_http_plan(10,$method,['HTTP_IF_RANGE'=>'"tag"','HTTP_RANGE'=>'bytes=1-2'],true,'W/"tag"');
    ft_check($p['status']===200&&$p['bytes']===10,'weak If-Range cannot select partial response');
    $p=cms_file_http_plan(10,$method,['HTTP_IF_NONE_MATCH'=>'*','HTTP_RANGE'=>'bytes=1-2']);
    ft_check($p['status']===200&&$p['bytes']===10&&!isset($p['headers']['Accept-Ranges']),'private transport opts out of cache/ranges');
    $p=cms_file_http_plan(0,$method,[],true);ft_check($p['status']===200&&!$p['send']&&$p['headers']['Content-Length']==='0','empty file');
    ft_check(cms_file_http_plan(0,$method,['HTTP_RANGE'=>'bytes=0-'],true)['status']===416,'empty range denied');
}
ft_reject(fn()=>cms_file_http_plan(-1,'GET',[]));ft_reject(fn()=>cms_file_http_plan(1,'POST',[]));
ft_check(cms_file_http_disposition('attachment','Файл.txt')==="attachment; filename*=UTF-8''%D0%A4%D0%B0%D0%B9%D0%BB.txt",'encoded filename');
foreach(['../x',"a\r\nX: y",'',"nul\0"] as $name) ft_reject(fn()=>cms_file_http_disposition('attachment',$name));
ft_reject(fn()=>cms_file_http_disposition('form-data','x'));
foreach([[],['error'=>UPLOAD_ERR_INI_SIZE],['error'=>UPLOAD_ERR_OK,'name'=>'x','tmp_name'=>__FILE__]] as $bad) ft_reject(fn()=>cms_file_http_upload_source($bad));
$src=ft_stream('original');$prepared=CmsFilePreparedSource::prepare($src,8,true);
rewind($src);cms_file_stream_write($src,'replaced');fclose($src);
ft_check($prepared->bytes===8&&$prepared->sha256===hash('sha256','original')&&$prepared->textValidated,'prepared receipt');
ft_check(implode('',iterator_to_array($prepared->blocks()))==='original','prepared source independent');
ft_check(implode('',iterator_to_array($prepared->blocks()))==='original','repeat read rewinds privately');
ft_reject(fn()=>$prepared->requireBudget(7));ft_reject(fn()=>serialize($prepared));
$src=ft_stream("bad\xff");try {ft_reject(fn()=>CmsFilePreparedSource::prepare($src,100,true));}finally{fclose($src);}
$out=ft_stream('prefix');$in=ft_stream('chunk');
try {
    ft_check(cms_file_stream_append_exact($out,$in,6,5)===11,'exact append');
    rewind($out);ft_check(stream_get_contents($out)==='prefixchunk','prefix preserved');
    foreach(['x','longer'] as $bytes) {
        $bad=ft_stream($bytes);try {ft_reject(fn()=>cms_file_stream_append_exact($out,$bad,11,3));}finally{fclose($bad);}
        rewind($out);ft_check(stream_get_contents($out)==='prefixchunk','failed append rolled back');
    }
    rewind($in);ft_reject(fn()=>cms_file_stream_append_exact($out,$in,1,5));
    rewind($out);ft_check(stream_get_contents($out)==='prefixchunk','stale offset does not alter prefix');
} finally {fclose($out);fclose($in);}
echo "PASS: $n shared transfer, range, staged source and append rollback checks.\n";
