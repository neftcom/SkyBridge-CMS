<?php
require_once __DIR__.'/api-form.php';
require_once __DIR__.'/workspaces.php';
require_once dirname(__DIR__).'/storage/file-transport.php';

// Transport parsers accept only logical identities and expected revisions.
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
    $result=['mode'=>$mode,'workspace_id'=>cms_api_form_id($post['workspace_id']??null,$mode==='create'&&($post['parent_id']??null)===''),
        'revision'=>cms_api_form_positive($post['revision']??null),
        'parent_id'=>cms_api_form_id($post['parent_id']??null,true),'mime'=>$text==='1'?'text/plain':'application/octet-stream'];
    if ($mode==='create') {
        $name=$post['name']??'';
        if (!is_string($name)) throw new InvalidArgumentException('Invalid upload name.');
        $result['name']=$name===''?'':cms_workspace_name($name);
    } else {
        $result['node_id']=cms_api_form_id($post['node_id']??null);
        $result['node_revision']=cms_api_form_positive($post['node_revision']??null);
    }
    return $result;
}
function cms_workspace_http_delivery_input(array $query): array {
    if (array_diff_key($query,array_flip(['workspace','node','mode','lang']))) throw new InvalidArgumentException('Unexpected delivery field.');
    $mode=$query['mode']??null;
    if (!in_array($mode,['view','download'],true)) throw new InvalidArgumentException('Invalid delivery mode.');
    return ['workspace_id'=>cms_api_form_id($query['workspace']??null),
        'node_id'=>cms_api_form_id($query['node']??null),'mode'=>$mode,
        'permission'=>$mode==='view'?CMS_WS_READ:CMS_WS_DOWNLOAD];
}
function cms_workspace_http_upload(array $post,array $file,CmsCoreApiContext $context): array {
    $input=cms_workspace_http_upload_input($post);
    // Authenticate before expensive staging; the final transaction rechecks
    // session, policy, destination, quota and revision. No DB writer is held
    // while copying, hashing or validating the uploaded temporary file.
    $db=cms_core_api_browser_write_database($context);
    [$actor,$limit]=cms_transaction($db,static function(PDO $db) use($context): array {
        $actor=cms_core_api_browser_actor($db);
        cms_workspace_api_guard($context,$db,$actor,true);
        $policy=cms_file_policy(sps_storage_json_read(sps_data_path('config/file-policy.json'),[],$db));
        if (!$policy['uploads_enabled']||in_array(false,cms_access_allowed_many($db,$actor,['files.private','files.upload']),true))
            throw new DomainException('Workspace content write denied.');
        return [$actor,$policy['max_file_bytes']];
    });
    $source=cms_file_http_upload_source($file,$limit);
    try {$prepared=CmsFilePreparedSource::prepare($source,$limit,$input['mime']==='text/plain');}
    finally {fclose($source);}
    return cms_core_api_browser_write($context,static function(PDO $db,int $liveActor) use($input,$prepared,$file,$context,$actor): array {
        cms_workspace_api_guard($context,$db,$liveActor,true);
        if ($liveActor!==$actor) throw new DomainException('Upload actor changed.');
        if ($input['mode']==='create') {
            $name=$input['name']!==''?$input['name']:cms_workspace_name($file['name']);
            $result=cms_workspace_insert_node_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['parent_id'],$name,'file',$prepared,$input['mime']);
        } else {
            $result=cms_workspace_save_inside($db,$actor,$input['workspace_id'],$input['revision'],$input['node_id'],$input['node_revision'],$prepared,$input['mime'],$input['parent_id']);
        }
        return $result+['parent_id'=>$input['parent_id']];
    });
}
function cms_workspace_http_open(PDO $db,array $input): array {
    return cms_transaction($db,static function(PDO $db) use($input): array {
        require_once __DIR__.'/content-access.php';
        $actor=cms_account_session_actor($db);
        $file=cms_workspace_open_current($db,$actor,$input['workspace_id'],$input['node_id'],$input['permission']);
        try {
            if ($input['mode']==='view') {
                if ($file['mime']!=='text/plain') throw new DomainException('Only text preview is available.');
                cms_file_utf8_stream($file['stream']);
            }
            return $file;
        } catch(Throwable $e) {fclose($file['stream']);throw $e;}
    });
}
function cms_workspace_http_headers(array $file,string $mode): array {
    if (!in_array($mode,['view','download'],true)) throw new InvalidArgumentException('Invalid delivery mode.');
    return ['Content-Type'=>$mode==='view'?'text/plain; charset=UTF-8':'application/octet-stream',
        'Content-Disposition'=>cms_file_http_disposition($mode==='view'?'inline':'attachment',cms_workspace_name($file['name'])),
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
            cms_file_http_deliver($file['stream'],$file['bytes'],cms_workspace_http_headers($file,$input['mode']),$method);
        } finally {fclose($file['stream']);}
    } catch(Throwable $e) {
        header('Cache-Control: private, no-store');
        header('Content-Type: text/plain; charset=UTF-8');
        http_response_code($e instanceof DomainException||$e instanceof InvalidArgumentException?404:503);
    }
    exit;
}
