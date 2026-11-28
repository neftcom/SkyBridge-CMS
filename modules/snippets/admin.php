<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once __DIR__.'/records.php';
$h='sps_panel_h';$url='module.php?module=snippets';
try {
    if (in_array($act,['add2','edit2','dell'],true)) {
        sps_admin_post();
        $saved=sps_snippet_write($act,$_POST);
        $_SESSION['snippet_notice']=$saved===null?'Фрагмент удален.':'Фрагмент сохранен.';
        header('Location: '.$url.($saved!==null?'&act=edit&id='.rawurlencode($saved):''),true,303);exit;
    }
    $rows=sps_snippet_read();$revision=sps_snippet_revision($rows);
    if (isset($_SESSION['snippet_notice'])) {
        echo '<p role="status">'.$h($_SESSION['snippet_notice']).'</p>';unset($_SESSION['snippet_notice']);
    }
    if ($act==='index') {
        $query=$_GET['q'] ?? '';
        if (!is_string($query) || !preg_match('//u',$query) || strlen($query)>512) $query='';
        $query=trim($query);$shown=0;
        ?><section class="content"><p>Повторно используемые тексты, ссылки, изображения и цвета. Системные ссылки на презентацию и референс-лист используют идентификаторы presentation и referencing.</p>
        <div class="page-editor-toolbar"><form method="get" action="module.php" class="sps-publication-search">
        <input type="hidden" name="module" value="snippets"><input type="search" name="q" value="<?=$h($query)?>" placeholder="Поиск фрагментов" aria-label="Поиск фрагментов"><button type="submit">Найти</button><?php if ($query!==''): ?><a href="<?=$h($url)?>">Сбросить</a><?php endif; ?></form></div>
        <table class="tables"><thead><tr><th>Фрагмент</th><th>Тип</th><th>Действия</th></tr></thead><tbody>
        <?php foreach ($rows as $row):
            $id=$row['id'];$title=html_entity_decode($row['name'],ENT_QUOTES|ENT_HTML5,'UTF-8');
            if ($query!=='' && preg_match('~'.preg_quote($query,'~').'~iu',$title.' '.$id)!==1) continue;
            $shown++;$edit=$url.'&act=edit&id='.rawurlencode($id); ?>
            <tr><td><a class="sps-publication-title" href="<?=$h($edit)?>"><?=$h($title)?></a><div class="comment"><?=$h($id)?></div></td>
            <td><?=$h(sps_snippet_types()[$row['type']])?></td><td class="sps-action-cell"><?=sps_admin_action_group(sps_admin_icon_link($edit,'edit','Редактировать'),sps_admin_button($url,['act'=>'dell','old_id'=>$id,'revision'=>$revision],'Удалить',true,'delete'))?></td></tr>
        <?php endforeach; if (!$shown): ?><tr><td colspan="3">Фрагменты не найдены.</td></tr><?php endif; ?>
        </tbody></table></section><?php
    } else {
        $edit=$act==='edit';
        $row=['id'=>'s-'.bin2hex(random_bytes(6)),'name'=>'','type'=>'text','snippet'=>''];
        if ($edit) {
            if (array_key_exists('id',$_GET)) $row=$rows[sps_snippet_find($rows,$_GET['id'])];
            else {
                $key=filter_var($_GET['key'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
                if ($key===false || !isset($rows[$key])) throw new InvalidArgumentException('Выберите фрагмент.');
                $row=$rows[$key];
            }
        }
        $type=$row['type'];$value=$row['snippet'];
        ?><section class="content"><h2><?=$edit?'Редактирование фрагмента':'Новый фрагмент'?></h2>
        <form method="post" action="<?=$h($url)?>" data-sps-catalog-editor data-snippet-editor>
        <?=sps_admin_csrf_input()?><input type="hidden" name="act" value="<?=$edit?'edit2':'add2'?>"><input type="hidden" name="revision" value="<?=$h($revision)?>">
        <?php if ($edit): ?><input type="hidden" name="old_id" value="<?=$h($row['id'])?>"><?php endif; ?>
        <div class="settings-grid"><label>Название <input name="name" required value="<?=$h(html_entity_decode($row['name'],ENT_QUOTES|ENT_HTML5,'UTF-8'))?>"></label>
        <label>Идентификатор <input name="id" required value="<?=$h($row['id'])?>"<?=$edit?' readonly':''?>></label>
        <label>Тип <select name="type"<?=$edit?' disabled':''?>><?php foreach (sps_snippet_types() as $key=>$label): ?><option value="<?=$h($key)?>"<?=$key===$type?' selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label></div>
        <?php foreach (sps_snippet_types() as $key=>$label): if ($edit && $key!==$type) continue;
            $name=$edit?'snippet':['text'=>'snippet_t','textarea'=>'snippet_ta','pic'=>'snippet_i','color'=>'snippet_c'][$key];
            $current=$key===$type?$value:''; ?>
        <div class="sps-snippet-value" data-snippet-type="<?=$h($key)?>"<?=$key!==$type?' hidden':''?>>
        <?php if ($key==='textarea'): ?><label>Содержимое <textarea name="<?=$h($name)?>" rows="6"><?=$h($current)?></textarea></label>
        <?php elseif ($key==='pic'): ?><div class="sps-catalog-media"><label>Изображение <input name="<?=$h($name)?>" id="inputimg" data-preset-scope="body" value="<?=$h($current)?>"></label>
        <button type="button" data-image-field="inputimg">Из файлов сайта</button> <button type="button" data-clear-field="inputimg">Убрать изображение</button><img id="img" class="sps-catalog-preview" hidden alt=""></div>
        <?php else: ?><label>Содержимое <input type="<?=$key==='color'?'color':'text'?>" name="<?=$h($name)?>" value="<?=$h($key==='color' && !preg_match('/^#[a-fA-F0-9]{6}$/D',$current)?'#000000':$current)?>"></label><?php endif; ?>
        </div><?php endforeach; ?>
        <div class="page-editor-toolbar"><button type="submit">Сохранить</button><a href="<?=$h($url)?>">К списку</a></div></form></section>
        <script src="/modules/snippets/editor.js?v=1" defer></script><script src="/templates/admin/assets/core/site-editor/editor-guard.js?v=3" defer></script>
        <?php
    }
} catch (InvalidArgumentException|RuntimeException|JsonException $error) {
    http_response_code($error instanceof InvalidArgumentException?422:409);
    echo '<p role="alert">'.$h($error->getMessage()).'</p><p><a href="'.$h($url).'">К списку</a></p>';
}
