<?php
require_once __DIR__.'/article.php';
require_once dirname(__DIR__,3).'/system/core/locale.php';
function sps_article_form($kind,$record=null,$id=null) {
    $revision=$record===null?'':hash('sha256',sps_article_bytes($record));
    $record ??= sps_article_empty();
    $h=static fn($s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $layout=$record['layout']?json_encode(['ops'=>$record['layout'],'hash'=>sps_article_hash($record['source_html'])],JSON_THROW_ON_ERROR):'';
    ob_start(); ?>
    <div class="article-tools" data-kind="<?=$h($kind)?>" data-token="<?=$h($_SESSION['csrf'])?>">
    <label><?=cms_h(cms_t('ai_language'))?> <select data-ai-language><option value="auto"><?=cms_h(cms_t('source_language'))?></option><?php foreach(cms_languages() as $code=>$name): ?><option value="<?=cms_h($code)?>"><?=cms_h($name)?></option><?php endforeach; ?></select></label>
    <button type="button" data-suggest>Оформить с ИИ</button>
    <a href="setting.php?act=ai" target="_blank" rel="noopener">Подключение ИИ</a>
    <a href="setting.php?act=ai#ai-prompts" target="_blank" rel="noopener">Промты</a>
    <?php if ($id!==null): ?><a target="_blank" rel="noopener" title="Открыть историю в новой вкладке" href="history.php?kind=<?=rawurlencode($kind)?>&amp;id=<?=rawurlencode($id)?>">История правок</a><?php endif;?>
    <span role="status"></span>
    <input type="hidden" name="article_revision" value="<?=$h($revision)?>">
    <input type="hidden" name="article_layout" value="<?=$h($layout)?>">
    <?php if ($kind!=='page'): ?><details><summary>Анонс и поиск</summary>
    <p><label>Анонс для каталога<br><textarea name="article_summary" rows="2" cols="65"><?=$h($record['summary'])?></textarea></label></p>
    <p><label>Поисковая фраза <input name="article_phrase" value="<?=$h($record['seo']['phrase'])?>"></label></p>
    <p><label>Заголовок для поиска <input name="article_title" value="<?=$h($record['seo']['title'])?>"></label></p>
    <p><label>Описание для поиска<br><textarea name="article_description" rows="2" cols="65"><?=$h($record['seo']['description'])?></textarea></label></p>
    </details><?php endif; ?>
    </div><script type="module" src="/templates/admin/assets/core/site-editor/article-form.js?v=5"></script>
    <?php return ob_get_clean();
}
