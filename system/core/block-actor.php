<?php
require_once __DIR__.'/blocks.php';
require_once __DIR__.'/login-policy.php';
// Recheck at write boundaries and after a slow model call. No credential or
// permission information is supplied to the model.
function cms_block_actor_current(PDO $db,array $block,object $user,string $permission='comment',?string $entryId=null): bool {
    if (!cms_login_public_accounts((object)cms_site_config($db))) return false;
    if (!cms_block_available($block['module_id'])||!cms_module_placement_current($db,$block['page_uid'],$block['module_id'],$block['requested_action']??null)||($block['module_id']==='@content'&&in_array($block['config']['view']??'',['component','form'],true))) return false;
    $b=cms_query($db,'SELECT 1 FROM core_page_blocks WHERE id=? AND page_uid=? AND module_id=? AND enabled=1 AND revision=?',
        [(int)$block['id'],$block['page_uid'],$block['module_id'],(int)$block['revision']])->fetchColumn();
    $hash=sps_user_session_key($_COOKIE['__Host-cms_user']??null);
    if (!$hash) return false;
    $a=cms_query($db,'SELECT 1 FROM core_accounts a JOIN core_user_sessions s ON s.account_id=a.id WHERE a.id=? AND a.email_checked=1 AND a.banned_until<=? AND s.token_hash=? AND s.origin=? AND s.expires_at>?',[(int)$user->id,time(),$hash,cms_current_origin(),time()])->fetchColumn();
    require_once __DIR__.'/content-access.php';
    if (!$b||!$a||!cms_content_access_block($db,(int)$user->id,$block,$permission,$entryId)) return false;
    $slug=cms_page_by_uid($block['page_uid']);
    $p=$slug===null?null:Page::find($slug,$GLOBALS['Config']??false);
    return $p!==null&&$p->visibleTo($user);
}
