<?php
require_once __DIR__.'/assistant-connection.php';
function sps_assistant_panel(string $csrf,?array $result=null): void {
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $cfg=sps_bot_assistant_config();
    $url=$h(sps_admin_module_url('telegram','assistant'));
    echo '<div class="content"><h2>Telegram-помощник посетителей</h2>';
    if ($result!==null) echo '<p role="status">'.(!empty($result['local_only'])?'Прием локально выключен; состояние удаленного webhook не проверялось.':($result['other_webhook']?'Настроен другой webhook.':($result['connected']?'Прием подтвержден Telegram.':'Прием не подключен.'))).' '.$h($result['bot']).' · ожидающих сообщений: '.$h($result['pending']).'</p>';
    echo '<p>Поиск по открытым материалам, документам и услугам сайта. ИИ отвечает только по найденным материалам после согласия посетителя. Публикация новостей и доставка обращений остаются независимыми.</p>';
    if ($cfg['token']==='') echo '<p role="alert">Сначала <a href="'.$h(sps_admin_module_url('telegram','cfg')).'">сохраните токен Telegram</a>.</p>';
    echo '<form class="settings-fields" method="post" action="'.$url.'">'.$csrf.'<input type="hidden" name="act" value="saveassistant">'.
        '<p>Локальное состояние: '.($cfg['accept']?'прием разрешен':'выключен').'</p><div class="settings-grid">'.
        '<label>Публичный адрес сайта<input type="url" name="assistant_origin" value="'.$h($cfg['origin']).'" required></label>'.
        '<label>Запросов ИИ в сутки на всех посетителей<input type="number" min="1" max="10000" name="assistant_daily" value="'.$h($cfg['daily']).'" required></label>'.
        '<label>Запросов ИИ на посетителя в сутки<input type="number" min="1" max="10000" name="assistant_per_chat" value="'.$h($cfg['per_chat']).'" required></label>'.
        '<label class="settings-checkbox"><span><input type="checkbox" name="assistant_ai" value="1"'.($cfg['ai']?' checked':'').'> Разрешить ответы ИИ</span></label></div>'.
        '<p>Для ответов требуется отдельное разрешение в <a href="core.php?view=ai_connections#ai-permissions">настройках ИИ</a>. Поиск и контактная форма работают без модели.</p>'.
        '<div class="page-editor-toolbar"><button name="assistant_action" value="connect">Подключить / сохранить</button> '.
        '<button name="assistant_action" value="status" formnovalidate>Проверить</button> '.
        '<button name="assistant_action" value="disconnect" formnovalidate>Отключить</button> '.
        '<button name="assistant_action" value="disable-local" formnovalidate>Выключить прием локально</button></div></form>'.
        '<p>Команды: /start, /search запрос, /ai (согласие на ИИ), /stop (отзыв согласия), /contact текст обращения. Для связи со специалистом используются <a href="'.$h(sps_admin_module_url('contact-inbox','cfg')).'">настроенные каналы доставки обращений</a>.</p></div>';
}
