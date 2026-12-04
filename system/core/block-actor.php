<?php
require_once __DIR__.'/blocks.php';
require_once __DIR__.'/content-access.php';
// Recheck at write boundaries and after a slow model call. No credential or
// permission information is supplied to the model.
function cms_block_actor_current(PDO $db,array $block,object $user,string $permission='comment',?string $entryId=null): bool {
    $actor=cms_content_access_session_actor($db);
    if ($actor===null||$actor!==($user->id??null)) return false;
    if (!cms_block_available($block['module_id'])||!cms_module_placement_current($db,$block['page_uid'],$block['module_id'],$block['requested_action']??null)||($block['module_id']==='@content'&&in_array($block['config']['view']??'',['component','form'],true))) return false;
    // The content mask already verifies the full placement identity and live
    // page scope. Other modules still need their own placement identity check.
    if ($block['module_id']!=='@content'&&!cms_query($db,'SELECT 1 FROM core_page_blocks WHERE id=? AND page_uid=? AND module_id=? AND enabled=1 AND revision=?',
        [(int)$block['id'],$block['page_uid'],$block['module_id'],(int)$block['revision']])->fetchColumn()) return false;
    if (!cms_content_access_block($db,$actor,$block,$permission,$entryId)) return false;
    $slug=cms_page_by_uid($block['page_uid']);
    $p=$slug===null?null:Page::find($slug,$GLOBALS['Config']??false);
    return $p!==null&&$p->visibleTo($user);
}
