<?php
require_once dirname(__DIR__,2).'/system/messaging/publication.php';
require_once __DIR__.'/forum.php';
return static fn(): ?string => cms_messaging_delivery_choose(static fn()=>cms_messaging_auto_next('max'),'sps_max_forum_next',time());
