<?php
require_once __DIR__.'/profile.php';

function sps_expert_document_fields($row=[],$cfg=[]) {
    $docs=sps_expert_documents($row,$cfg);
    $render=static function($d) { ?>
    <fieldset data-credential><legend>Документ</legend>
    <label>Название <input name="credential_title[]" required value="<?=sps_site_h($d['title'])?>"></label>
    <label>Номер <input name="credential_number[]" value="<?=sps_site_h($d['number'])?>"></label>
    <label>Срок действия <input name="credential_period[]" value="<?=sps_site_h($d['period'])?>"></label>
    <label>Скан или PDF <input name="credential_file[]" value="<?=sps_site_h($d['file'])?>"></label>
    <button type="button" data-pick-document>Выбрать или загрузить файл</button>
    <label>Вывод <select name="credential_visible[]"><option value="0" <?=$d['visible']?'':'selected'?>>Скрыт</option><option value="1" <?=$d['visible']?'selected':''?>>На сайте</option></select></label>
    <button type="button" data-remove-document>Убрать из карточки</button></fieldset>
    <?php };
    ob_start(); ?>
    <details class="expert-doc-editor"><summary>Документы специалиста (<?=count($docs)?>)</summary>
    <input type="hidden" name="expert_documents_form" value="1">
    <?php if ($row): ?><input type="hidden" name="profile_revision" value="<?=sps_expert_revision($row[0],$row)?>"><?php endif;?>
    <div data-document-rows><?php foreach ($docs as $doc) $render($doc);?></div>
    <button type="button" data-add-document>Добавить документ</button>
    <template><?php $render(['title'=>'','number'=>'','period'=>'','file'=>'','visible'=>false]);?></template>
    </details><script type="module" src="/modules/experts/editor.js?v=20261126-2"></script>
    <?php return ob_get_clean();
}

function sps_expert_document_column($row) {
    if (!isset($_POST['expert_documents_form'])) return $row[7] ?? '';
    $fields=[];
    foreach (['title','number','period','file','visible'] as $field) {
        $values=$_POST['credential_'.$field] ?? [];
        if (!is_array($values) || !array_is_list($values) || ($fields && count($values)!==count($fields['title'])))
            throw new InvalidArgumentException('Проверьте поля документов.');
        $fields[$field]=$values;
    }
    $docs=[];
    foreach ($fields['title'] as $i=>$title) {
        $doc=[];
        foreach ($fields as $key=>$values) {
            if (!is_string($values[$i])) throw new InvalidArgumentException('Некорректное поле документа.');
            $doc[$key]=trim($values[$i]);
        }
        if ($doc['title']==='' || !in_array($doc['visible'],['0','1'],true))
            throw new InvalidArgumentException('Укажите название и режим вывода документа.');
        $doc['visible']=$doc['visible']==='1';
        if ($doc['file']!=='') {
            $doc['file']=sps_public_media_file($doc['file'],['pdf','jpg','jpeg','png','webp','gif'],true);
            if ($doc['file']==='') throw new InvalidArgumentException('Выберите существующий PDF или изображение в файлах сайта.');
        }
        $docs[]=$doc;
    }
    return rawurlencode(json_encode($docs,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
}
