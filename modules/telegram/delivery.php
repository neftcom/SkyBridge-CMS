<?php
require_once dirname(__DIR__,2).'/system/messaging/publication.php';
return static fn(): ?string=>cms_messaging_auto_next('telegram');
