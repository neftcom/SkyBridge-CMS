<?php
require_once dirname(__DIR__,3).'/modules/sps-expert/page-tabs.php';
function sps_page_block_fields(string $name,array $blocks): void {
    $blocks=sps_page_blocks_validate($blocks); ?>
    <div class="page-block-picker" data-page-blocks>
      <label>Динамическое содержимое</label>
      <input type="hidden" data-block-values name="<?=sps_site_h($name)?>" value="<?=sps_site_h(json_encode($blocks,JSON_THROW_ON_ERROR))?>">
      <div class="block-picker-add"><select aria-label="Тип блока" data-block-choice>
        <?php foreach (sps_page_block_catalog() as $code=>$label): ?>
        <option value="<?=sps_site_h($code)?>"><?=sps_site_h($label)?></option>
        <?php endforeach;?>
      </select><button type="button" data-block-add>Добавить блок</button></div>
      <ol data-block-list></ol>
      <template data-block-template><li><span data-block-label></span><div class="sps-row-actions">
        <button type="button" data-block-move="-1"<?=sps_admin_icon_attrs('up','Выше')?>><?=sps_admin_icon_svg('up')?></button>
        <button type="button" data-block-move="1"<?=sps_admin_icon_attrs('down','Ниже')?>><?=sps_admin_icon_svg('down')?></button>
        <button type="button" data-block-remove<?=sps_admin_icon_attrs('delete','Удалить блок')?>><?=sps_admin_icon_svg('delete')?></button>
      </div></li></template>
      <noscript>Для изменения состава блоков включите JavaScript.</noscript>
    </div>
    <?php
}
function sps_page_tab_fields($id,$article) {
    $record=$article ?? sps_article_empty();
    $tabs=sps_site_tabs($id,$record);
    $tabMode=(bool)$tabs;
    if (!$tabs && ($record['page_tabs_source_hash'] ?? '')===sps_article_hash($record['source_html'])) $tabs=sps_page_tab_composition($id,$record['page_tabs'] ?? []);
    $tabs=sps_page_tabs_identify($id,$tabs);
    $row=static function($tab) use($id) { ?>
      <fieldset data-tab-row><legend>Вкладка</legend>
        <input type="hidden" name="tab_uid[]" value="<?=sps_site_h($tab['uid'] ?? '')?>">
        <label>Название <input name="tab_title[]" value="<?=sps_site_h($tab['title'])?>"></label>
        <details><summary>Адрес вкладки</summary><input aria-label="Адрес вкладки" name="tab_id[]" value="<?=sps_site_h($tab['id'])?>" <?=sps_page_tab_address_fixed($id,$tab['id'])?'readonly':''?>></details>
        <label>Содержимое<textarea class="editor" name="tab_html[]" rows="6"><?=sps_site_h($tab['html'])?></textarea></label>
        <?php sps_page_block_fields('tab_blocks[]',$tab['blocks'] ?? []);?>
        <label>Оформление <select name="tab_appearance[]">
        <?php foreach (sps_page_tab_appearances() as $key=>$label): ?>
        <option value="<?=sps_site_h($key)?>" <?=($tab['appearance'] ?? 'standard')===$key?'selected':''?>><?=sps_site_h($label)?></option>
        <?php endforeach;?></select></label>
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
    <template><?php $row(['id'=>'','title'=>'','html'=>'']); ?></template></div>
    <div id="plain-page-blocks" <?=$tabMode?'hidden':''?>><?php sps_page_block_fields('page_blocks',$record['page_blocks'] ?? []);?></div>
    <script src="/templates/admin/assets/core/site-editor/page-tabs.js?v=3" defer></script>
    <script src="/templates/admin/assets/core/site-editor/page-blocks.js" defer></script>
    <?php
}
