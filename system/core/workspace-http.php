<?php
require_once __DIR__.'/api.php';
require_once __DIR__.'/workspaces.php';

// Transport parsers accept only logical identities and expected revisions.
function cms_workspace_http_id($value,bool $root=false): string {
    if (!is_string($value)||($value===''&&!$root)) throw new InvalidArgumentException('Invalid workspace identity.');
    return $value===''?'':cms_workspace_id($value);
}
function cms_workspace_http_revision($value): int {
    if (!is_string($value)||!preg_match('/^[1-9][0-9]*$/D',$value)||
        ($value=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]))===false)
        throw new InvalidArgumentException('Invalid workspace revision.');
    return $value;
}
function cms_workspace_http_upload_input(array $post): array {
    if (($post['scope']??null)!=='workspace'||($post['complete']??null)!=='1')
        throw new InvalidArgumentException('Incomplete upload.');
    $mode=$post['mode']??null;
    if (!in_array($mode,['create','replace'],true)) throw new InvalidArgumentException('Invalid upload mode.');
    $fields=['scope','complete','csrf','mode','workspace_id','revision','parent_id','text'];
    $fields=array_merge($fields,$mode==='create'?['name']:['node_id','node_revision']);
    if (array_diff_key($post,array_flip($fields))) throw new InvalidArgumentException('Unexpected upload field.');
    $text=$post['text']??'0';
    if (!in_array($text,['0','1'],true)) throw new InvalidArgumentException('Invalid upload content type.');
    $result=['mode'=>$mode,'workspace_id'=>cms_workspace_http_id($post['workspace_id']??null),
        'revision'=>cms_workspace_http_revision($post['revision']??null),
        'parent_id'=>cms_workspace_http_id($post['parent_id']??null,true),'mime'=>$text==='1'?'text/plain':'application/octet-stream'];
    if ($mode==='create') {
        $name=$post['name']??'';
        if (!is_string($name)) throw new InvalidArgumentException('Invalid upload name.');
        $result['name']=$name===''?'':cms_workspace_name($name);
    } else {
        $result['node_id']=cms_workspace_http_id($post['node_id']??null);
        $result['node_revision']=cms_workspace_http_revision($post['node_revision']??null);
    }
    return $result;
}
function cms_workspace_http_delivery_input(array $query): array {
    if (array_diff_key($query,array_flip(['workspace','node','mode','lang']))) throw new InvalidArgumentException('Unexpected delivery field.');
    $mode=$query['mode']??null;
    if (!in_array($mode,['view','download'],true)) throw new InvalidArgumentException('Invalid delivery mode.');
    return ['workspace_id'=>cms_workspace_http_id($query['workspace']??null),
        'node_id'=>cms_workspace_http_id($query['node']??null),'mode'=>$mode,
        'permission'=>$mode==='view'?CMS_WS_READ:CMS_WS_DOWNLOAD];
}
// Validate UTF-8 incrementally; preserve partial multi-byte sequences between
// reads. This is format validation, not a file-type or extension allowlist.
function cms_workspace_utf8_stream($stream): void {
    if (!is_resource($stream)||!rewind($stream)) throw new RuntimeException('Upload stream unavailable.');
    $tail='';
    while (!feof($stream)) {
        $part=fread($stream,CMS_WORKSPACE_CHUNK);
        if ($part===false||($part===''&&!feof($stream))) throw new RuntimeException('Upload stream unreadable.');
        $part=$tail.$part;$tail='';
        if ($part===''||preg_match('//u',$part)) continue;
        $valid=false;
        for($n=1;$n<=min(3,strlen($part));++$n) {
            $candidate=substr($part,-$n);
            if (!preg_match('/^(?:[\xC2-\xDF]|[\xE0-\xEF][\x80-\xBF]?|[\xF0-\xF4][\x80-\xBF]{0,2})$/D',$candidate)) continue;
            $lead=ord($candidate[0]);$width=$lead<0xe0?2:($lead<0xf0?3:4);
            if ($n<$width&&preg_match('//u',substr($part,0,-$n))) {$tail=$candidate;$valid=true;break;}
        }
        if (!$valid) throw new InvalidArgumentException('Upload is not UTF-8 text.');
    }
    if ($tail!==''||!rewind($stream)) throw new InvalidArgumentException('Upload is not complete UTF-8 text.');
}
function cms_workspace_http_upload(array $post,array $file,CmsCoreApiContext $context): array {
    $input=cms_workspace_http_upload_input($post);
    $error=$file['error']??null;
    if (in_array($error,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)) throw new LengthException('Upload exceeds transport policy.');
    if ($error!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||
        !is_string($file['name']??null)) throw new InvalidArgumentException('Invalid uploaded file.');
    $source=fopen($file['tmp_name'],'rb');
    if (!$source) throw new RuntimeException('Uploaded file unavailable.');
    try {
        return cms_core_api_browser_write($context,static function(PDO $db,int $actor) use($input,$source,$file,$context): array {
            cms_workspace_api_guard($context,$db,$actor,true);
            $ctx=cms_workspace_guard($db,$actor,$input['workspace_id'],$input['revision']);
            if ($input['mode']==='create') cms_workspace_parent_for_create($db,$ctx,$input['parent_id']);
            else {
                $row=cms_workspace_path($db,$ctx,$input['node_id']);
                if ($row['kind']!=='file'||(int)$row['revision']!==$input['node_revision']||($row['parent_id']??'')!==$input['parent_id'])
                    throw new DomainException('Workspace file unavailable or changed.');
                cms_workspace_require($row['mask'],CMS_WS_EDIT);
            }
            $stat=fstat($source);$budget=cms_workspace_storage_budget($db,$actor,(int)$ctx['owner_account_id']);
            if ($stat===false||$stat['size']<0) throw new RuntimeException('Upload size unavailable.');
            if ($stat['size']>$budget) throw new LengthException('Upload exceeds storage policy.');
            if ($input['mime']==='text/plain') cms_workspace_utf8_stream($source);
            if ($input['mode']==='create') {
                $name=$input['name']!==''?$input['name']:cms_workspace_name($file['name']);
                $result=cms_workspace_insert_node_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['parent_id'],$name,'file',$source,$input['mime']);
            } else {
                $result=cms_workspace_save_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['node_id'],$input['node_revision'],$source,$input['mime']);
            }
            return $result+['parent_id'=>$input['parent_id']];
        });
    } finally {fclose($source);}
}
function cms_workspace_http_open(PDO $db,array $input): array {
    return cms_transaction($db,static function(PDO $db) use($input): array {
        require_once __DIR__.'/content-access.php';
        $actor=cms_content_access_session_actor($db);
        $file=cms_workspace_open_current($db,$actor,$input['workspace_id'],$input['node_id'],$input['permission']);
        try {
            if ($input['mode']==='view') {
                if ($file['mime']!=='text/plain') throw new DomainException('Only text preview is available.');
                cms_workspace_utf8_stream($file['stream']);
            }
            return $file;
        } catch(Throwable $e) {fclose($file['stream']);throw $e;}
    });
}
function cms_workspace_http_headers(array $file,string $mode): array {
    if (!in_array($mode,['view','download'],true)) throw new InvalidArgumentException('Invalid delivery mode.');
    return ['Content-Type'=>$mode==='view'?'text/plain; charset=UTF-8':'application/octet-stream',
        'Content-Disposition'=>($mode==='view'?'inline':'attachment')."; filename*=UTF-8''".rawurlencode(cms_workspace_name($file['name'])),
        'Content-Length'=>(string)$file['bytes'],'Cache-Control'=>'private, no-store',
        'X-Content-Type-Options'=>'nosniff','Content-Security-Policy'=>"default-src 'none'; sandbox",
        'Referrer-Policy'=>'no-referrer'];
}
function cms_workspace_http_deliver(array $query): never {
    header('Cache-Control: private, no-store');
    $method=$_SERVER['REQUEST_METHOD']??'';
    if (!in_array($method,['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);exit;}
    if (!defined('HTTPS')||!HTTPS) {http_response_code(403);exit;}
    try {
        $input=cms_workspace_http_delivery_input($query);
        if (!cms_db_exists()) throw new DomainException('Workspace unavailable.');
        $file=cms_workspace_http_open(cms_db(),$input);
        try {
            while(ob_get_level()>0) ob_end_clean();
            foreach(cms_workspace_http_headers($file,$input['mode']) as $key=>$value) header($key.': '.$value);
            if ($method==='GET') fpassthru($file['stream']);
        } finally {fclose($file['stream']);}
    } catch(Throwable $e) {
        header('Cache-Control: private, no-store');
        header('Content-Type: text/plain; charset=UTF-8');
        http_response_code($e instanceof DomainException||$e instanceof InvalidArgumentException?404:503);
    }
    exit;
}
