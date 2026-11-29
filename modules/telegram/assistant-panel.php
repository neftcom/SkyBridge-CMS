<?php
require_once __DIR__.'/assistant-connection.php';
function sps_assistant_panel(string $csrf,?array $result=null): void {
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $cfg=sps_bot_assistant_config();
    $url=$h(sps_admin_module_url('telegram','assistant'));
    echo '<div class="content"><h2>'.$h(cms_mt('telegram','assistant_heading')).'</h2>';
    if ($result!==null) echo '<p role="status">'.$h(!empty($result['local_only'])?cms_mt('telegram','assistant_local_off'):($result['other_webhook']?cms_mt('telegram','assistant_other_webhook'):($result['connected']?cms_mt('telegram','assistant_verified'):cms_mt('telegram','assistant_not_connected')))).' '.$h($result['bot']).' · '.$h(cms_mt('telegram','pending_messages')).' '.$h($result['pending']).'</p>';
    echo '<p>'.$h(cms_mt('telegram','assistant_help')).'</p>';
    if ($cfg['token']==='') echo '<p role="alert">'.$h(cms_mt('telegram','save_tg_token')).' <a href="'.$h(sps_admin_module_url('telegram','cfg')).'">'.$h(cms_mt('telegram','tg_token_link')).'</a></p>';
    echo '<form class="settings-fields" method="post" action="'.$url.'">'.$csrf.'<input type="hidden" name="act" value="saveassistant">'.
        '<p>'.$h(cms_mt('telegram','local_state')).' '.$h($cfg['accept']?cms_mt('telegram','accept_enabled'):cms_mt('telegram','accept_disabled')).'</p><div class="settings-grid">'.
        '<label>'.$h(cms_mt('telegram','assistant_origin')).'<input type="url" name="assistant_origin" value="'.$h($cfg['origin']).'" required></label>'.
        '<label>'.$h(cms_mt('telegram','daily_all')).'<input type="number" min="1" max="10000" name="assistant_daily" value="'.$h($cfg['daily']).'" required></label>'.
        '<label>'.$h(cms_mt('telegram','daily_per_chat')).'<input type="number" min="1" max="10000" name="assistant_per_chat" value="'.$h($cfg['per_chat']).'" required></label>'.
        '<label class="settings-checkbox"><span><input type="checkbox" name="assistant_ai" value="1"'.($cfg['ai']?' checked':'').'> '.$h(cms_mt('telegram','allow_ai')).'</span></label></div>'.
        '<p>'.$h(cms_mt('telegram','assistant_permissions')).' <a href="core.php?view=ai_connections#ai-permissions">'.$h(cms_t('ai_connections')).'</a></p>'.
        '<div class="page-editor-toolbar"><button name="assistant_action" value="connect">'.$h(cms_mt('telegram','assistant_connect')).'</button> '.
        '<button name="assistant_action" value="status" formnovalidate>'.$h(cms_t('settings_check_needed')).'</button> '.
        '<button name="assistant_action" value="disconnect" formnovalidate>'.$h(cms_t('structure_disable')).'</button> '.
        '<button name="assistant_action" value="disable-local" formnovalidate>'.$h(cms_mt('telegram','assistant_disable_local')).'</button></div></form>'.
        '<p>'.$h(cms_mt('telegram','commands')).' <a href="'.$h(sps_admin_module_url('contact-inbox','cfg')).'">'.$h(cms_mt('telegram','specialist_link')).'</a></p></div>';
}
