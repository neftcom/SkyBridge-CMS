<?php
require_once dirname(__DIR__).'/sps-expert/page-tabs.php';
function sps_page_tab_fields($id,$article) {
    $record=$article ?? sps_article_empty();
    $tabs=sps_site_tabs($id,$record);
    $tabMode=(bool)$tabs;
    if (!$tabs && ($record['page_tabs_source_hash'] ?? '')===sps_article_hash($record['source_html'])) $tabs=$record['page_tabs'] ?? [];
    $row=static function($tab) { ?>
      <fieldset data-tab-row><legend>Вкладка</legend>
        <label>Название <input name="tab_title[]" value="<?=sps_site_h($tab['title'])?>"></label>
        <details><summary>Адрес вкладки</summary><input aria-label="Адрес вкладки" name="tab_id[]" value="<?=sps_site_h($tab['id'])?>"></details>
        <label>Содержимое<textarea class="editor" name="tab_html[]" rows="6"><?=sps_site_h($tab['html'])?></textarea></label>
        <div class="sps-row-actions" role="group" aria-label="Действия с вкладкой">
        <button type="button" data-move="-1"<?=sps_admin_icon_attrs('up','Выше')?>><?=sps_admin_icon_svg('up')?></button>
        <button type="button" data-move="1"<?=sps_admin_icon_attrs('down','Ниже')?>><?=sps_admin_icon_svg('down')?></button>
        <button type="button" data-remove<?=sps_admin_icon_attrs('delete','Удалить вкладку')?>><?=sps_admin_icon_svg('delete')?></button>
        </div>
      </fieldset>
    <?php };
    ?>
    <label>Вид страницы <select name="page_view" id="page-view"><option value="simple">Обычная</option>
    <option value="tabs" <?=$tabMode?'selected':''?>>С вкладками</option></select></label>
    <div id="page-tabs-editor" <?=$tabMode?'':'hidden'?>><div data-tab-rows><?php foreach ($tabs as $tab) $row($tab);?></div>
    <button type="button" data-add>Добавить вкладку</button>
    <?php if ($id!=='' && Page::exists($id)): ?><a href="history.php?kind=page&amp;id=<?=rawurlencode($id)?>">История правок</a><?php endif;?>
    <template><?php $row(['id'=>'','title'=>'','html'=>'']); ?></template></div>
    <script src="/modules/site-editor/page-tabs.js" defer></script>
    <?php
}
