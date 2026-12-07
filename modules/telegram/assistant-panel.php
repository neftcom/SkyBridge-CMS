<?php
require_once __DIR__.'/assistant-connection.php';
function sps_assistant_panel(string $csrf,?array $result=null): void {
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $cfg=sps_bot_assistant_config();
    $url=$h(sps_admin_module_url('telegram','assistant'));
    require DR.'/templates/admin/modules/telegram/assistant.php';
}
