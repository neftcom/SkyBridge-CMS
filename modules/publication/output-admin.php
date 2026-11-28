<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/output-settings.php';
function sps_publication_admin_showcase_input(array $post): array {
    $rows=$post['sections'] ?? null;$out=[];
    if (!is_array($rows) || array_keys($rows)!==array_keys(sps_publication_sections())) throw new InvalidArgumentException('Проверьте все разделы витрины.');
    foreach ($rows as $key=>$row) {
        if (!is_array($row)) throw new InvalidArgumentException('Проверьте настройки раздела.');
        $out[$key]=sps_publication_showcase_validate(['enabled'=>isset($row['enabled']),'mode'=>$row['mode'] ?? null,
            'count'=>$row['count'] ?? null,'order'=>$row['order'] ?? null,'pin'=>$row['pin'] ?? null,
            'show_image'=>isset($row['show_image']),'show_date'=>isset($row['show_date']),'show_summary'=>isset($row['show_summary'])]);
    }
    return $out;
}
function sps_publication_admin_feed_input(array $post,bool $custom): array {
    $data=['formats'=>$post['formats'] ?? [],'content'=>$post['content'] ?? null,'order'=>$post['order'] ?? null,
        'attachments'=>isset($post['attachments'])];
    if ($custom) $data+=['title'=>$post['title'] ?? null,'description'=>$post['description'] ?? '',
        'sections'=>$post['sections'] ?? [],'limit'=>$post['limit'] ?? null];
    return sps_publication_feed_validate($data,$custom);
}
function sps_publication_admin_save(string $act,array $post): array {
    $action=$post['action'] ?? '';
    return sps_publication_output_change($post['revision'] ?? null,static function(array &$state) use($act,$action,$post) {
        if ($act==='save_showcase' && $action==='showcase') {
            $rows=sps_publication_admin_showcase_input($post);
            foreach ($rows as $key=>&$row) if (!array_key_exists('pin',$post['sections'][$key])) $row['pin']=$state['showcase'][$key]['pin'];
            unset($row);$state['showcase']=$rows;return;
        }
        if ($act!=='save_feeds') throw new InvalidArgumentException('Неизвестное действие.');
        if ($action==='standard') {
            $key=$post['key'] ?? null;
            if (!is_string($key) || !isset($state['feeds'][$key])) throw new InvalidArgumentException('Неизвестная лента.');
            $state['feeds'][$key]=sps_publication_admin_feed_input($post,false);
        } elseif ($action==='create' || $action==='custom') {
            $slug=$post['slug'] ?? null;
            if (!sps_publication_slug($slug) || (($action==='create')===isset($state['custom'][$slug])))
                throw new InvalidArgumentException('Адрес ленты должен быть уникальным и начинаться с латинской буквы.');
            $state['custom'][$slug]=sps_publication_admin_feed_input($post,true);
        } elseif ($action==='footer') {
            $footer=$post['footer'] ?? null;
            if (!is_array($footer) || array_keys($footer)!==['rss','json']) throw new InvalidArgumentException('Проверьте ссылки подвала.');
            $state['footer']=$footer;
        } else throw new InvalidArgumentException('Неизвестное действие.');
    });
}
function sps_publication_admin_hidden(string $act,array $state): string {
    return sps_admin_csrf_input().'<input type="hidden" name="act" value="'.sps_panel_h($act).'"><input type="hidden" name="revision" value="'.sps_panel_h(sps_publication_output_revision($state)).'">';
}
function sps_publication_admin_select(string $name,array $options,string $selected): string {
    $h='sps_panel_h';$html='<select name="'.$h($name).'">';
    foreach ($options as $key=>$label) $html.='<option value="'.$h($key).'"'.((string)$key===$selected?' selected':'').'>'.$h($label).'</option>';
    return $html.'</select>';
}
function sps_publication_admin_checkbox(string $name,string $label,bool $on,string $value='1'): string {
    return '<label class="settings-checkbox"><span><input type="checkbox" name="'.sps_panel_h($name).'" value="'.sps_panel_h($value).'"'.($on?' checked':'').'> '.sps_panel_h($label).'</span></label>';
}
// An inaccessible page, index or legacy selection must not break the
// configuration form for other sections. Report failures without exposing
// physical paths, document content or raw exception messages.
function sps_publication_admin_section(string $key,bool $withRecords=false): array {
    $out=['page'=>null,'options'=>[''=>'Автоматически'],'profile'=>null,'error'=>false];
    try {
        $module=sps_feed_modules()[$key];
        $out['profile']=sps_module_feed_config($module);
        $out['page']=sps_feed_section($module);
        if ($withRecords && $out['page']) {
            foreach (array_reverse(iterator_to_array(sps_records($out['page']),false)) as $r)
                $out['options'][(string)$r['id']]=(string)$r['title'];
        }
    } catch (Throwable $e) {
        $out['error']=true;
        error_log('SPS: publication section '.$key.' unavailable: '.get_class($e));
    }
    return $out;
}
function sps_publication_admin_showcase(array $state): void {
    $h='sps_panel_h';$labels=sps_publication_sections();$modules=sps_feed_modules();
    $legacy=[];$legacyError=false;
    try {$legacy=sps_site_picks();} catch (Throwable $e) {$legacyError=true;error_log('SPS: showcase selections unavailable');}
    ?><h2>Состав и вид витрины</h2><p>Эти настройки управляют обзорными блоками публикаций и вкладками общей страницы «Публикации». Они не скрывают самостоятельные страницы архивов и не меняют состав лент.</p>
    <form class="settings-fields" method="post" action="<?=$h(sps_admin_module_url('publication','cfg'))?>">
    <?=sps_publication_admin_hidden('save_showcase',$state)?>
    <?php foreach ($labels as $key=>$label): $cfg=$state['showcase'][$key];$name='sections['.$key.']';
        $rawPin=$cfg['pin'] ?? (in_array($key,['jobs','scientific'],true)?($legacy[$key] ?? ''):'');
        $pin=is_string($rawPin)||is_int($rawPin)?(string)$rawPin:'';
        $data=sps_publication_admin_section($key,true);
        $options=$data['options'];$page=$data['page'];
        if (!isset($options[$pin])) $options[$pin]='Сохраненный материал недоступен — '.$pin;
    ?>
    <fieldset class="publication-output-fieldset"><legend><?=$h($label)?></legend>
    <?=sps_publication_admin_checkbox($name.'[enabled]','Показывать раздел на витрине',$cfg['enabled'])?>
    <?php if ($data['error']): ?><p role="alert">Не удалось прочитать каталог или настройки этого раздела. Остальные настройки доступны.</p>
    <?php elseif (!$page): ?><p class="comment">Нет открытой страницы раздела. Настройки сохраняются.</p><?php endif; ?>
    <?php if ($legacyError && $cfg['pin']===null && in_array($key,['jobs','scientific'],true)): ?><p role="alert">Не удалось прочитать прежнюю подборку. Если ее не менять, прежний выбор сохранится.</p><?php endif; ?>
    <div class="settings-grid">
    <label>Вид<?=sps_publication_admin_select($name.'[mode]',['feature'=>'Одна публикация с перелистыванием','cards'=>'Список карточек'],$cfg['mode'])?></label>
    <label>Карточек в списке<input type="number" min="1" step="1" name="<?=$h($name.'[count]')?>" value="<?=$h($cfg['count'])?>" required></label>
    <label>Порядок<?=sps_publication_admin_select($name.'[order]',['auto'=>'Автоматический (ближайший анонс / актуальная публикация)','latest'=>'Новые первыми','oldest'=>'Старые первыми','title'=>'По названию'],$cfg['order'])?></label>
    <label>Закрепить первым<?php if (($legacyError && $cfg['pin']===null) || $data['error']): ?>
    <span>Недоступно до восстановления каталога. Сохраненный выбор не изменяется.</span>
    <?php else: ?><?=sps_publication_admin_select($name.'[pin]',$options,$pin)?><?php endif; ?></label>
    </div><div class="publication-option-grid">
    <?php foreach (['show_image'=>'Обложка','show_date'=>'Дата','show_summary'=>'Аннотация'] as $field=>$caption)
        echo sps_publication_admin_checkbox($name.'['.$field.']',$caption,$cfg[$field]); ?>
    </div><p><a href="<?=$h(sps_admin_module_url($modules[$key],'cfg'))?>">Настройки самого раздела</a></p></fieldset>
    <?php endforeach; ?>
    <div class="page-editor-toolbar"><button name="action" value="showcase">Сохранить витрину</button></div></form>
    <p><a href="/publications" target="_blank" rel="noopener">Открыть страницу публикаций</a></p><?php
}
function sps_publication_admin_feed_fields(array $cfg): void {
    $h='sps_panel_h';
    ?><div class="publication-option-grid"><?php foreach (['rss'=>'RSS','json'=>'JSON'] as $key=>$label)
        echo sps_publication_admin_checkbox('formats[]',$label,in_array($key,$cfg['formats'],true),$key); ?>
    <?=sps_publication_admin_checkbox('attachments','Добавлять обложки в ленту',$cfg['attachments'])?></div>
    <div class="settings-grid">
    <label>Текст<?=sps_publication_admin_select('content',['legacy'=>'RSS — аннотация, JSON — полный текст','summary'=>'Краткая аннотация','full'=>'Полный текст'],$cfg['content'])?></label>
    <label>Порядок<?=sps_publication_admin_select('order',['index'=>'Порядок каталога (последние добавленные первыми)','latest'=>'Новые первыми','oldest'=>'Старые первыми','title'=>'По названию'],$cfg['order'])?></label>
    </div><?php
}
function sps_publication_admin_feed_urls(string $key,array $state): void {
    $h='sps_panel_h';
    $cfg=str_starts_with($key,'custom:')?($state['custom'][substr($key,7)] ?? null):($state['feeds'][$key] ?? null);
    if (!$cfg) return;
    $sections=$cfg['sections'] ?? [$key];$available=false;$failed=false;
    foreach ($sections as $section) {
        $data=sps_publication_admin_section($section);
        if ($data['error']) $failed=true;
        if ($data['page']) $available=true;
    }
    ?><div class="publication-feed-links"><?php foreach (['rss'=>'RSS','json'=>'JSON'] as $format=>$label):
        $on=in_array($format,$cfg['formats'],true);$link=$on && $available && !$failed;
        $url=sps_publication_feed_path($key,$format);
    ?><div><strong><?=$label?></strong> · <?=$on?($failed?'Требуется проверка раздела':($available?'Доступна':'Нет открытого раздела')):'Выключена'?>
    <?php if ($link): ?><a href="<?=$h($url)?>" target="_blank" rel="noopener">Открыть</a><?php endif; ?>
    <code><?=$h($url)?></code></div><?php endforeach; ?></div><?php
}
function sps_publication_admin_custom_form(array $state,?string $slug=null): void {
    $h='sps_panel_h';$cfg=$slug===null?['title'=>'','description'=>'','sections'=>[],'limit'=>20,'formats'=>['rss','json'],
        'content'=>'summary','order'=>'latest','attachments'=>true]:$state['custom'][$slug];
    ?><form class="settings-fields" method="post" action="<?=$h(sps_admin_module_url('publication','feeds'))?>">
    <?=sps_publication_admin_hidden('save_feeds',$state)?>
    <div class="settings-grid"><label>Адрес ленты<input name="slug" value="<?=$h($slug ?? '')?>" pattern="[a-z][a-z0-9]*(?:-[a-z0-9]+)*" maxlength="64" required <?=$slug!==null?'readonly':'placeholder="engineering"'?>></label>
    <label>Название<input name="title" value="<?=$h($cfg['title'])?>" required></label>
    <label>Описание<input name="description" value="<?=$h($cfg['description'])?>"></label>
    <label>Число записей (0 — пустая лента)<input type="number" name="limit" value="<?=$h($cfg['limit'])?>" min="0" step="1" required></label></div>
    <fieldset><legend>Включить материалы разделов</legend><div class="publication-option-grid">
    <?php foreach (sps_publication_sections() as $key=>$label) {
        echo '<label class="settings-checkbox"><span><input type="checkbox" name="sections[]" value="'.$h($key).'"'.(in_array($key,$cfg['sections'],true)?' checked':'').'> '.$h($label).'</span></label>';
    } ?></div></fieldset>
    <?php sps_publication_admin_feed_fields($cfg); ?>
    <div class="page-editor-toolbar"><button name="action" value="<?=$slug===null?'create':'custom'?>"><?=$slug===null?'Создать ленту':'Сохранить ленту'?></button></div></form><?php
}
function sps_publication_admin_feeds(array $state): void {
    $h='sps_panel_h';$labels=sps_publication_sections();
    ?><h2>Ленты разделов</h2><p>У каждого раздела свои постоянные адреса. Настройте отдельно RSS и JSON. Выключение формата не удаляет настройки. Название, описание и количество записей стандартной ленты задаются в модуле самого раздела.</p>
    <?php foreach ($labels as $key=>$label): $cfg=$state['feeds'][$key];$data=sps_publication_admin_section($key);$profile=$data['profile']; ?>
    <details class="publication-feed-panel"><summary><?=$h($label)?> · <?=$h($cfg['formats']?implode(' / ',array_map('strtoupper',$cfg['formats'])):'Выключена')?></summary>
    <?php sps_publication_admin_feed_urls($key,$state); ?>
    <?php if ($profile!==null): ?><p><?=$h($profile['title'])?> · Записей: <?=$h($profile['limit'])?></p><?php else: ?><p role="alert">Не удалось прочитать общие параметры ленты раздела. Ее форматы и оформление можно настроить здесь.</p><?php endif; ?>
    <p><a href="<?=$h(sps_admin_module_url(sps_feed_modules()[$key],'cfg'))?>">Название, описание, количество</a></p>
    <form class="settings-fields" method="post" action="<?=$h(sps_admin_module_url('publication','feeds'))?>">
    <?=sps_publication_admin_hidden('save_feeds',$state)?><input type="hidden" name="key" value="<?=$h($key)?>">
    <?php sps_publication_admin_feed_fields($cfg); ?><button name="action" value="standard">Сохранить ленту раздела</button></form></details>
    <?php endforeach; ?>
    <h2>Собственные ленты</h2><p>Создайте отдельную ленту для одного раздела или общую ленту нескольких разделов. Записи сортируются вместе; повторяющийся идентификатор включается только один раз. Закрытые страницы не участвуют.</p>
    <?php foreach ($state['custom'] as $slug=>$cfg): ?><details class="publication-feed-panel"><summary><?=$h($cfg['title'])?> · <?=$h($cfg['formats']?implode(' / ',array_map('strtoupper',$cfg['formats'])):'Выключена')?></summary>
    <?php sps_publication_admin_feed_urls('custom:'.$slug,$state);sps_publication_admin_custom_form($state,$slug); ?></details><?php endforeach; ?>
    <details class="publication-feed-panel" <?=$state['custom']?'':'open'?>><summary>Создать ленту</summary><?php sps_publication_admin_custom_form($state); ?></details>
    <h2>Ссылки в подвале сайта</h2><p>Можно выбрать разные ленты для двух значков или скрыть один из них. Если выбранная лента выключена или недоступна, ссылка не выводится.</p>
    <form class="settings-fields" method="post" action="<?=$h(sps_admin_module_url('publication','feeds'))?>"><?=sps_publication_admin_hidden('save_feeds',$state)?>
    <div class="settings-grid"><?php foreach (['rss'=>'RSS','json'=>'JSON'] as $format=>$label):
        $options=[''=>'Не показывать'];
        foreach ($labels as $key=>$title) $options[$key]=$title.(in_array($format,$state['feeds'][$key]['formats'],true)?'':' — выключена');
        foreach ($state['custom'] as $slug=>$cfg) $options['custom:'.$slug]=$cfg['title'].(in_array($format,$cfg['formats'],true)?'':' — выключена');
    ?><label><?=$label?><?=sps_publication_admin_select('footer['.$format.']',$options,$state['footer'][$format])?></label><?php endforeach; ?></div>
    <button name="action" value="footer">Сохранить ссылки</button></form><?php
}
function sps_publication_admin_screen(string $act): void {
    $h='sps_panel_h';$view=sps_admin_view_for_action($act);$message='';
    try {
        $state=sps_publication_output();
        if (in_array($act,['save_showcase','save_feeds'],true)) {
            sps_admin_post();$state=sps_publication_admin_save($act,$_POST);$message='Настройки сохранены.';
        }
    } catch (Throwable $e) {
        http_response_code($e instanceof InvalidArgumentException?422:409);
        echo '<section class="content"><p role="alert">'.$h($e instanceof RuntimeException||$e instanceof InvalidArgumentException||$e instanceof DomainException?$e->getMessage():'Не удалось сохранить настройки.').'</p>';
        try {$state=sps_publication_output();} catch (Throwable $ignored) {echo '</section>';return;}
        echo '</section>';
    }
    // Render into a separate buffer: an unexpected rendering error must not
    // leave a blank or half-rendered administrative form.
    $level=ob_get_level();ob_start();
    try {
    ?><section class="content publication-output-settings">
    <?php if ($message!==''): ?><p role="status"><?=$h($message)?></p><?php endif; ?>
    <?php if ($view==='cfg') sps_publication_admin_showcase($state);
    elseif ($view==='feeds') sps_publication_admin_feeds($state);
    else { ?><h2>Витрина и ленты сайта</h2><p>Публикации остаются в своих разделах. Общий вывод, внешний вид карточек и создаваемые ленты управляются в настройках модуля.</p>
    <div class="page-editor-toolbar"><a href="<?=$h(sps_admin_module_url('publication','cfg'))?>">Настройки витрины</a><a href="<?=$h(sps_admin_module_url('publication','feeds'))?>">Настройки лент</a><a href="/publications" target="_blank" rel="noopener">Открыть витрину</a></div>
    <table class="tables"><thead><tr><th>Раздел</th><th>Витрина</th><th>Ленты</th></tr></thead><tbody>
    <?php foreach (sps_publication_sections() as $key=>$label): ?><tr><td><?=$h($label)?></td><td><?=$state['showcase'][$key]['enabled']?'Включен':'Выключен'?></td><td><?php sps_publication_admin_feed_urls($key,$state); ?></td></tr><?php endforeach; ?>
    </tbody></table><p>Собственных лент: <?=count($state['custom'])?></p><?php } ?></section><?php
        echo ob_get_clean();
    } catch (Throwable $e) {
        while (ob_get_level()>$level) ob_end_clean();
        http_response_code(503);
        error_log('SPS: publication settings rendering failed: '.get_class($e));
        echo '<section class="content"><p role="alert">Не удалось сформировать вкладку публикаций. Проверьте состояние модуля и журнал PHP. Данные не удалены.</p></section>';
    }
}
