<?php
if (!defined('DR')) {http_response_code(403);exit;}
require_once __DIR__.'/module-settings.php';
require_once DR.'/modules/publication/catalog.php';

// Seven modules use the same settings renderer, field names and atomic writer.
// Legacy fields that are no longer editable remain in the stored record.
function sps_admin_module_settings_schema(string $id): array {
    $counts=['newstape'=>'amt_news','jobs'=>'amt_jobs','scientific'=>'amt_development','events'=>'amt_events'];
    if (isset($counts[$id])) return [
        'idPage'=>['Страница раздела','page'],
        $counts[$id]=>['Количество материалов на странице архива','number'],
        'name_rss'=>['Название ленты','text'],
        'description_rss'=>['Описание ленты','textarea'],
        'amt_rss'=>['Количество материалов в RSS и JSON','number']
    ];
    $orders=['catalog'=>'Порядок каталога','reverse'=>'Последние добавленные первыми','title'=>'По названию'];
    if ($id==='documents') {
        $schema=[];
        foreach (['company'=>'Общий каталог','council'=>'Документы НТС','laboratory'=>'Лаборатория','expertise'=>'Негосэкспертиза'] as $group=>$label) {
            $schema['doc_'.$group.'_order']=[$label.' — порядок','select',$orders];
            $schema['doc_'.$group.'_description']=[$label.' — описание','select',['collapsed'=>'Сворачиваемое описание','expanded'=>'Открытое описание','title'=>'Только название и ссылка']];
        }
        return $schema;
    }
    return match($id) {
        'experts'=>['id_page'=>['Страница специалистов','page'],'position_prev'=>['Количество колонок','select',['2'=>'Две','3'=>'Три','4'=>'Четыре']],'amt_experts'=>['Количество специалистов в блоке','number'],
            'people_order'=>['Порядок карточек','select',$orders],'people_bio'=>['Показывать краткую справку в списке (если разрешена в карточке)','checkbox']],
        'gratitude'=>['show_section'=>['Показывать отзывы на главной','checkbox'],
            'name_section'=>['Название блока отзывов','text'],'amt_reviews'=>['Количество отзывов на главной','number'],
            'review_home_order'=>['Выбор отзывов на главной','select',['random'=>'Случайные','reverse'=>'Последние добавленные','catalog'=>'Первые в каталоге']],
            'review_archive_order'=>['Порядок полного архива','select',$orders]],
        'mod.sitemap'=>['show_style'=>['Использовать стили шаблона','checkbox'],'filtr_page'=>['Исключаемые страницы (идентификаторы через запятую)','textarea'],
            'map_tabs'=>['Вкладки информационных страниц','checkbox'],'map_news'=>['Карточки новостей','checkbox'],
            'map_jobs'=>['Карточки выполненных работ','checkbox'],'map_scientific'=>['Научные публикации','checkbox'],
            'map_events'=>['Анонсы мероприятий','checkbox'],'map_topics'=>['Тематические каталоги новостей','checkbox'],
            'map_experts'=>['Карточки специалистов','checkbox'],'map_expert_docs'=>['Документы специалистов (при включенных карточках)','checkbox']],
        default=>throw new InvalidArgumentException('Неизвестный раздел настроек.')
    };
}
function sps_admin_module_settings_input(string $id,array $post,array $current): array {
    if ($id==='events' && !array_key_exists('amt_events',$post) && array_key_exists('amt_news',$post))
        $post['amt_events']=$post['amt_news']; // previous event form
    foreach (sps_admin_module_settings_schema($id) as $key=>$def) {
        if (!isset($post['expanded_settings']) && !array_key_exists($key,$post)
            && (isset(sps_module_extra_defaults($id)[$key]) || ($id==='gratitude' && in_array($key,['name_section','amt_reviews'],true)))) continue;
        if ($def[1]==='checkbox') {
            $value=$post[$key] ?? '0';
            if (!is_string($value) || !in_array($value,['0','1','x'],true))
                throw new InvalidArgumentException('Проверьте поле «'.$def[0].'».');
            $current[$key]=$value==='0'?'0':'1';
        } else {
            if (!is_string($post[$key] ?? null)) throw new InvalidArgumentException('Проверьте поле «'.$def[0].'».');
            $current[$key]=$post[$key];
        }
    }
    return $current;
}
function sps_admin_module_settings_screen(string $id,string $action): void {
    global $Config;
    $h='sps_panel_h';
    $schema=sps_admin_module_settings_schema($id);
    $view=$id==='experts'?'settings':'cfg';
    $write=$id==='experts'?'addsettings':'addcfg';
    $url=sps_admin_module_url($id,$view);
    $values=sps_module_settings($id);
    if ($action==='info') {
        $key=array_search($id,sps_feed_modules(),true);
        if ($key===false) {http_response_code(404);return;}
        $section=sps_feed_section($id);
        ?><section class="content"><h2>Ленты RSS и JSON</h2><p><?=$h(sps_text($values['name_rss']))?></p>
        <?php if (!$section): ?><p role="status">Ленты пока недоступны: нет открытой страницы раздела.</p><?php else: ?>
        <p><?=sps_publication_feed_links($key) ?: 'Оба формата выключены.'?></p>
        <?php endif; ?><p><a href="<?=$h($url)?>">Название, описание, количество</a> · <a href="<?=$h(sps_admin_module_url('publication','feeds'))?>">Форматы и собственные ленты</a> · <a href="<?=$h(sps_admin_module_url($id))?>">К материалам</a></p></section><?php
        return;
    }
    $message='';$failed=false;
    if ($action===$write) {
        sps_admin_post();
        try {
            $revision=$_POST['settings_revision'] ?? null;
            if ($revision!==null && (!is_string($revision) || !preg_match('/^[a-f0-9]{64}$/D',$revision)))
                throw new InvalidArgumentException('Некорректная ревизия формы.');
            $input=sps_admin_module_settings_input($id,$_POST,$values);
            sps_module_settings_save($id,$input,$revision);
            $values=sps_module_settings($id);
            $message='Настройки сохранены.';
        } catch (InvalidArgumentException|RuntimeException $e) {
            http_response_code($e instanceof InvalidArgumentException?422:409);
            $message=$e->getMessage();$failed=true;
        }
    }
    ?><section class="content"><h2>Настройки раздела</h2>
    <?php if ($message!==''): ?><p role="<?=$failed?'alert':'status'?>"><?=$h($message)?></p><?php endif; ?>
    <form method="post" action="<?=$h(sps_admin_module_url($id))?>" class="settings-fields">
    <?=sps_admin_csrf_input()?><input type="hidden" name="act" value="<?=$h($write)?>"><input type="hidden" name="settings_revision" value="<?=$h(sps_module_settings_revision($id))?>">
    <input type="hidden" name="expanded_settings" value="1">
    <?php if ($id==='documents'): ?><p>Настройки меняют только оформление каждого каталога. Видимость и доступ к файлам задаются в карточках документов и страницах.</p><?php endif; ?>
    <?php if ($id==='mod.sitemap'): ?><p>Управление составом HTML- и XML-карты сайта. Исключение из карты не закрывает доступ к странице.</p><?php endif; ?>
    <div class="settings-grid">
    <?php foreach ($schema as $name=>$def): $value=html_entity_decode($values[$name],ENT_QUOTES|ENT_HTML5,'UTF-8'); ?>
    <?php if ($def[1]==='checkbox'): ?><label class="settings-checkbox"><span><input type="checkbox" name="<?=$h($name)?>" value="1"<?=$value==='1'?' checked':''?>> <?=$h($def[0])?></span></label>
    <?php else: ?><label><?=$h($def[0])?>
    <?php if ($def[1]==='select'): ?><select name="<?=$h($name)?>"><?php foreach ($def[2] as $option=>$label): ?><option value="<?=$h($option)?>"<?=$value===(string)$option?' selected':''?>><?=$h($label)?></option><?php endforeach; ?></select>
    <?php elseif ($def[1]==='textarea'): ?><textarea name="<?=$h($name)?>" rows="3"><?=$h($value)?></textarea>
    <?php elseif ($def[1]==='page'): ?>
    <select name="<?=$h($name)?>">
    <?php $options=[];foreach (System::listPages() as $pageId) {
        if (!Page::exists($pageId)) continue;
        $page=new Page($pageId,$Config);
        if ($page->module===$id) $options[$pageId]=sps_text($page->name).' ('.$pageId.')';
    }
    if (in_array($id,sps_feed_modules(),true)) foreach(sps_material_placement_pages($id) as $placement)
        $options[$placement->id]=sps_text($placement->name).' ('.$placement->id.')';
    if (!isset($options[$value])) $options=[$value=>($value!==''?$value.' — сохраненное значение':'Не назначена')]+$options;
    foreach ($options as $option=>$label): ?><option value="<?=$h($option)?>"<?=$value===(string)$option?' selected':''?>><?=$h($label)?></option><?php endforeach; ?></select>
    <?php else: ?><input type="<?=$def[1]==='number'?'number':'text'?>" name="<?=$h($name)?>" value="<?=$h($value)?>"<?=$def[1]==='number'?' min="0" step="1" required':''?>>
    <?php endif; ?></label><?php endif; endforeach; ?>
    </div><div class="page-editor-toolbar"><button type="submit">Сохранить</button><a href="<?=$h(sps_admin_module_url($id))?>">К материалам</a><?php if (in_array($id,sps_feed_modules(),true)): ?><a href="<?=$h(sps_admin_module_url($id,'info'))?>">RSS и JSON</a><a href="<?=$h(sps_admin_module_url('publication','cfg'))?>">Витрина публикаций</a><?php endif; ?></div>
    </form></section><?php
}
