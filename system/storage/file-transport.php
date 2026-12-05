<?php
require_once __DIR__.'/file-stream.php';
require_once __DIR__.'/file-identity.php';

// Transport validation never grants a resource permission. The calling
// adapter must authorize the request and apply its own content/quota policy.
function cms_file_http_upload_open($path,?int $limit=null,?int $expected=null) {
    if (!is_string($path)||!is_uploaded_file($path)) throw new InvalidArgumentException('Invalid uploaded file.');
    $in=cms_file_open_regular($path);
    if ($in===null) throw new RuntimeException('Uploaded file unavailable.');
    try {
        $stat=fstat($in);
        if (!$stat||$stat['size']<0) throw new RuntimeException('Upload size unavailable.');
        if ($limit!==null&&$stat['size']>$limit) throw new LengthException('Upload exceeds transport policy.');
        if ($expected!==null&&$stat['size']!==$expected) throw new InvalidArgumentException('Incomplete upload.');
        return $in;
    } catch(Throwable $e) {fclose($in);throw $e;}
}
function cms_file_http_upload_source(array $file,?int $limit=null,?int $expected=null,bool $requireName=true) {
    $error=$file['error']??null;
    if (in_array($error,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)) throw new LengthException('Upload exceeds transport policy.');
    if ($error!==UPLOAD_ERR_OK||($requireName&&(!is_string($file['name']??null)||!cms_file_utf8_valid($file['name'],true))))
        throw new InvalidArgumentException('Invalid uploaded file.');
    return cms_file_http_upload_open($file['tmp_name']??null,$limit,$expected);
}
// Names are data, never a path or a raw header value.
function cms_file_http_disposition(string $mode,string $name): string {
    if (!in_array($mode,['attachment','inline'],true)||!cms_file_name_valid($name)) throw new InvalidArgumentException('Invalid delivery name.');
    return $mode."; filename*=UTF-8''".rawurlencode($name);
}
// Pure response plan shared by every file transport. A caller chooses range
// and cache semantics; it must resolve and authorize the live object first.
// Weak ETags are valid for GET/HEAD revalidation but not If-Range.
function cms_file_http_plan(int $size,string $method,array $request,bool $ranges=false,?string $etag=null): array {
    if ($size<0||!in_array($method,['GET','HEAD'],true)) throw new InvalidArgumentException('Invalid delivery request.');
    $headers=$ranges?['Accept-Ranges'=>'bytes']:[];
    if ($etag!==null&&is_string($request['HTTP_IF_NONE_MATCH']??null)) {
        $strip=static fn(string $tag)=>preg_replace('~^W/~','',trim($tag));
        $tags=array_map($strip,explode(',',$request['HTTP_IF_NONE_MATCH']));
        if (in_array('*',$tags,true)||in_array($strip($etag),$tags,true))
            return ['status'=>304,'start'=>0,'bytes'=>0,'send'=>false,'headers'=>$headers];
    }
    $start=0;$end=$size-1;$status=200;
    $range=$request['HTTP_RANGE']??'';
    if ($ranges&&$range!==''&&!isset($request['HTTP_IF_RANGE'])) {
        $invalid=static fn()=>['status'=>416,'start'=>0,'bytes'=>0,'send'=>false,'headers'=>$headers+['Content-Range'=>'bytes */'.$size,'Content-Length'=>'0']];
        if ($size===0||!is_string($range)||!preg_match('/^bytes=(\d*)-(\d*)$/D',$range,$m)||($m[1]===''&&$m[2]==='')) return $invalid();
        if ($m[1]==='') $start=max(0,$size-(int)$m[2]);
        else {$start=(int)$m[1];if ($m[2]!=='') $end=min($end,(int)$m[2]);}
        if ($start>$end||$start>=$size) return $invalid();
        $status=206;$headers['Content-Range']="bytes $start-$end/$size";
    }
    $bytes=max(0,$end-$start+1);$headers['Content-Length']=(string)$bytes;
    return ['status'=>$status,'start'=>$start,'bytes'=>$bytes,'send'=>$method==='GET'&&$bytes>0,'headers'=>$headers];
}
// The stream stays owned by the caller. Do not start a partial response if
// the selected range cannot be positioned. No policy or filename is inferred.
function cms_file_http_deliver($stream,int $size,array $headers,string $method,array $request=[],bool $ranges=false,?string $etag=null): bool {
    if (!is_resource($stream)||get_resource_type($stream)!=='stream') throw new InvalidArgumentException('Invalid delivery stream.');
    $plan=cms_file_http_plan($size,$method,$request,$ranges,$etag);
    if ($plan['send']&&fseek($stream,$plan['start'])!==0) throw new RuntimeException('File stream cannot seek.');
    // Length/range headers belong exclusively to the byte delivery plan.
    foreach(['Content-Length','Content-Range','Accept-Ranges'] as $name) unset($headers[$name]);
    http_response_code($plan['status']);
    foreach($headers+$plan['headers'] as $name=>$value) header($name.': '.$value);
    return !$plan['send']||cms_file_stream_send($stream,$plan['bytes']);
}

// Disk-backed downloads use the same pinned source and the same byte plan.
// Return false only for an unavailable source, before any response is sent.
function cms_file_http_serve_regular(string $path,array $headers,string $method): bool {
    $in=cms_file_open_regular($path);
    if ($in===null) return false;
    try {
        $stat=fstat($in);
        if (!$stat||($stat['mode']&0170000)!==0100000||$stat['size']<0) return false;
        cms_file_http_deliver($in,$stat['size'],$headers,$method);
        return true;
    } finally {fclose($in);}
}
