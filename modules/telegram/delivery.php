<?php
require_once dirname(__DIR__,2).'/system/messaging/publication.php';
require_once __DIR__.'/forum.php';
return static function(): ?string {
    // The existing provider worker handles both publication and discussion.
    // Alternate their priority so a continuous publication stream cannot
    // permanently starve forum replies (and vice versa).
    $forumFirst=(intdiv(time(),60)%2)===0;
    return $forumFirst?(sps_tg_forum_next()??cms_messaging_auto_next('telegram')):(cms_messaging_auto_next('telegram')??sps_tg_forum_next());
};
