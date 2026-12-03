<?php
require_once __DIR__.'/blocks.php';
require_once __DIR__.'/content-access.php';
require_once __DIR__.'/content.php';
require_once dirname(__DIR__).'/user-session.php';
// Verify the current placement, page, user session and revision, not just an ID.
function cms_block_action_context(array $post,object $user,object $config): array {
    cms_user_require_post();
    if (!$user->authorized || !is_int($user->id)) throw new DomainException('Request denied.');
    $id=cms_block_int($post['block_id']??null,1);$revision=cms_block_int($post['block_revision']??null,1);
    $row=cms_query(cms_db(),'SELECT * FROM core_page_blocks WHERE id=? AND enabled=1 AND revision=?',[$id,$revision])->fetch();
    $action=$post['act']??null;
    if (!is_string($action)||!$row||!cms_block_available($row['module_id'])||!cms_module_placement_current(cms_db(),$row['page_uid'],$row['module_id'],$action)) throw new DomainException('Block unavailable.');
    $row['requested_action']=$action;
    $row['config']=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
    $permission='comment';$entry=null;
    if ($row['module_id']==='@content') {
        if (in_array($row['config']['view']??'',['component','form'],true)) throw new DomainException('Use the declared placement action.');
        if (($post['act']??null)==='content_submit') $permission='submit';
        elseif (($post['act']??null)==='content_comment') $entry=cms_content_id($post['entry_id']??null);
        else throw new DomainException('Block action unavailable.');
    }
    if (!cms_content_access_block(cms_db(),$user->id,$row,$permission,$entry)) throw new DomainException('Block unavailable.');
    $slug=cms_page_by_uid($row['page_uid']);
    $page=$slug===null?null:Page::find($slug,$config);
    if (!$page || !$page->visibleTo($user)) throw new DomainException('Block unavailable.');
    $provider=cms_block_contract($row['module_id']);
    if (!is_callable($provider['action']??null)) throw new DomainException('Block action unavailable.');
    $home=$GLOBALS['cms_host']['home_uid']??'';
    $path=sps_site_page_path($slug,$home!==''?(cms_page_by_uid($home,true)??$config->indexPage):$config->indexPage);
    return ['block'=>$row,'provider'=>$provider,'path'=>$path];
}
function cms_block_form(array $block,string $permission='comment',?string $entryId=null): array {
    $user=$GLOBALS['User']??null;
    $ok=defined('HTTPS')&&HTTPS&&($user->authorized??false)&&is_int($user->id??null)&&cms_db_exists()&&cms_content_access_block(cms_db(),$user->id,$block,$permission,$entryId);
    if ($ok) header('Cache-Control: private, no-store');
    return ['allowed'=>$ok,'id'=>(int)$block['id'],'revision'=>(int)$block['revision'],
        'csrf'=>$ok?cms_user_csrf():'','lang'=>cms_locale()];
}
function cms_block_return(array $ctx,string $result,array $params=[]): string {
    $id=(int)$ctx['block']['id'];$query=['br_'.$id=>$result];
    foreach ($params as $key=>$v) if ($key==='ft_'.$id && is_int($v) && $v>0) $query[$key]=$v;
    if ($ctx['block']['module_id']==='@content'&&isset($params['pi_'.$id])) {
        require_once __DIR__.'/content.php';
        $query['pi_'.$id]=cms_content_id($params['pi_'.$id]);
    }
    if ($ctx['block']['module_id']==='@content'&&($params['own_'.$id]??null)==='1') $query['own_'.$id]='1';
    if ($ctx['block']['module_id']==='@content'&&isset($params['mc_'.$id])) $query['mc_'.$id]=cms_content_key($params['mc_'.$id]);
    if ($ctx['block']['module_id']==='ai-chat'&&isset($params['ch_'.$id])&&is_string($params['ch_'.$id])&&preg_match('/^[a-f0-9]{32}$/D',$params['ch_'.$id])) $query['ch_'.$id]=$params['ch_'.$id];
    $locale=isset($_POST['ui_language'])&&is_string($_POST['ui_language'])&&isset(cms_languages()[$_POST['ui_language']])?$_POST['ui_language']:cms_locale();
    $query['lang']=$locale;
    return $ctx['path'].'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986).'#block-'.$id;
}
