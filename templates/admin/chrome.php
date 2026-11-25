<?php
if (!defined('DR')) {http_response_code(404);exit;}
function sps_panel_h($value) {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function sps_panel_links() {
    return [
        'index'=>['Обзор','index.php','home'],
        'newstape'=>['Новости','module.php?module=newstape','pages'],
        'pages'=>['Страницы','pages.php','pages'],
        'files'=>['Файлы','files.php','files'],
        'bloks'=>['Меню сайта','bloks.php','bloks'],
        'modules'=>['Модули','modules.php','extension'],
        'setting'=>['Настройки','setting.php','setting'],
    ];
}
function sps_panel_active($page,$module,$kind) {
    if ($page==='history') return $kind==='page'?'pages':($kind==='newstape'?'newstape':'modules');
    if ($page==='module') return $module==='newstape'?'newstape':'modules';
    return ['editor'=>'pages','notifications'=>'index','license'=>'index'][$page] ?? $page;
}
function sps_panel_login($notice='') { ?>
<main class="login-screen"><form class="login-card" action="in.php" method="post">
<img src="/templates/sps-expert/assets/images/favicon.svg" width="38" height="38" alt=""><p class="site-name">СПС-Экспертиза</p><h1>Вход в панель</h1>
<?php if ($notice): ?><p role="alert"><?=sps_panel_h($notice)?></p><?php endif;?>
<label>Пароль администратора<input type="password" name="password_form" autocomplete="current-password" autofocus required></label>
<?php if (str_starts_with(sps_factor_marker(),'on-')): ?><label>Код приложения или резервный код<input name="factor_code" autocomplete="one-time-code" required></label><?php endif;?>
<button type="submit">Войти</button><a href="/">На сайт</a></form></main>
<?php }
