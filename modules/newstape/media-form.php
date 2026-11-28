<?php
require_once dirname(__DIR__).'/publication/covers.php';
require_once dirname(__DIR__,2).'/system/core/files.php';
function sps_news_media_form($row=[],string $suggestedCover='') {
    $h=static fn($v)=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $cover=html_entity_decode($row[5] ?? '',ENT_QUOTES,'UTF-8');
    if ($cover==='/modules/newstape/default.jpg') $cover='';
    if ($cover==='' && sps_pub_cover_allowed('newstape',$suggestedCover)) $cover=$suggestedCover;
    $auto=sps_pub_cover_auto('newstape',$row[1] ?? '');
    $rules=json_encode(sps_pub_cover_rules('newstape'),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $file=html_entity_decode($row[3] ?? '',ENT_QUOTES,'UTF-8');
    $extras=sps_news_attachments_from_row($row);
    $owner=$row?sps_news_ref($row):bin2hex(random_bytes(16));
    ob_start();
    ?>
    <tr><td>Обложка новости</td><td>
      <section id="news-media" data-token="<?=$h($_SESSION['csrf'])?>" data-cover-auto="<?=$h($auto)?>" data-cover-rules="<?=$h($rules)?>">
        <input type="hidden" name="news_owner" value="<?=$h($owner)?>">
        <p class="comment">Вложения сохраняют постоянный идентификатор независимо от изменения адреса новости.</p>
        <label>Адрес фото <input name="link_prev" id="inputimg" value="<?=$h($cover)?>"></label>
        <button type="button" id="news-photo">Выбрать и обработать фото</button>
        <?=sps_pub_cover_selector($cover,'newstape')?>
        <button type="button" id="news-default">Убрать обложку</button>
        <div><img id="news-preview" <?=$auto!==''?'src="'.$h($auto).'"':'hidden'?> alt="Обложка новости" style="max-width:min(100%,600px);max-height:240px;width:auto;height:auto"></div>
      </section>
    </td></tr>
    <tr><td>Файлы к новости</td><td>
      <label>Основная ссылка <input type="text" name="link_file" value="<?=$h($file)?>"></label>
      <div id="news-drop" style="padding:.6rem;border:1px dashed #80909e"><?php $upload=cms_file_upload_model('admin','news-files');require DR.'/templates/components/file-upload.php'; ?>
      <button type="button" id="news-library">Из файлов сайта</button>
      <button type="button" id="news-retry" hidden>Повторить неудачные</button>
      <p>Можно перетащить несколько файлов в эту область.</p></div>
      <input type="hidden" name="news_media_form" value="1">
      <ul id="news-attachments">
      <?php foreach($extras as $path): ?><li><input type="hidden" name="news_attachments[]" value="<?=$h($path)?>"><a target="_blank" rel="noopener" href="<?=$h('/vid/media-preview.php?path='.rawurlencode($path))?>"><?=$h(rawurldecode(basename($path)))?></a> <button type="button">Убрать из новости</button></li><?php endforeach; ?>
      </ul><div id="news-media-status" role="status"></div>
    </td></tr>
    <script type="module" src="/modules/newstape/media-form.js?v=20261128-1"></script>
    <?php return ob_get_clean();
}
