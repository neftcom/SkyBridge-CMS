<?php
require_once dirname(__DIR__,2).'/system/messaging/publication.php';
require_once __DIR__.'/forum.php';
return static function(): ?string {
    $forumFirst=intdiv(time(),60)%2===0;
    return $forumFirst?(sps_max_forum_next()??cms_messaging_auto_next('max')):(cms_messaging_auto_next('max')??sps_max_forum_next());
};
