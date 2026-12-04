<?php
require_once dirname(__DIR__).'/page-tabs.php';
require_once dirname(__DIR__,3).'/templates/base-minimal/components/field-control.php';
function sps_page_tab_fields($id,$article) {
    $record=$article ?? sps_article_empty();
    $tabs=cms_page_authored_tabs($record);
    $tabMode=(bool)$tabs;
    // Inactive authored tabs are still stored content. A source change
    // must not silently remove them from the next editable form.
    if (!$tabs) $tabs=$record['page_tabs']??[];
    $tabs=sps_page_tabs_identify($id,$tabs);
    $row=static function($tab) { ?>
      <fieldset data-tab-row><legend>Вкладка</legend>
        <input type="hidden" name="tab_uid[]" value="<?=cms_h($tab['uid'] ?? '')?>">
        <label>Название <input name="tab_title[]" value="<?=cms_h($tab['title'])?>"></label>
        <details><summary>Адрес вкладки</summary><input aria-label="Адрес вкладки" name="tab_id[]" value="<?=cms_h($tab['id'])?>"></details>
        <label>Содержимое<?=cms_field_control('tab_html[]',['type'=>'textarea','class'=>'editor','rows'=>6],$tab['html'])?></label>
        <input type="hidden" name="tab_blocks[]" value="[]">
        <input type="hidden" name="tab_appearance[]" value="standard">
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
    <button type="button" data-merge-tabs><?=cms_h(cms_mt('site-editor','tabs_merge_source'))?></button>
    <template><?php $row(['id'=>'','title'=>'','html'=>'']); ?></template></div>
    <input type="hidden" name="page_blocks" value="[]">
    <script src="/templates/admin/assets/core/site-editor/page-tabs.js?v=5" defer></script>
    <?php
}
