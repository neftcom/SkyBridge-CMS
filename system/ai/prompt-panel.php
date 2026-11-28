<?php
require_once __DIR__.'/prompts.php';
function sps_ai_prompt_panel(?array $only=null,string $base='setting.php?act=ai&view=prompts',array $hidden=[],bool $settings=true): void {
    if (!defined('DR') || ($GLOBALS['status'] ?? '')!=='admin') {http_response_code(403);return;}
    $locale=$_GET['prompt_lang'] ?? null;
    $locale=is_string($locale)&&isset(cms_languages()[$locale])?$locale:cms_locale();
    $h='cms_h';
    $url=$base.'&prompt_lang='.rawurlencode($locale);
    ?>
<section id="ai-prompts">
<h2><?=$h(cms_t('prompts'))?></h2>
<p><?=$h(cms_t('prompt_explanation'))?> <?=$h(cms_t('prompt_change_notice'))?></p>
<?php if ($settings):
    $languageSettings=cms_language_settings(); ?>
<form method="post" action="<?=$h($url)?>" class="settings-fields">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="language_revision" value="<?=$h(cms_language_revision($languageSettings))?>">
<input type="hidden" name="prompt_locale" value="<?=$h($locale)?>">
<h3><?=$h(cms_t('language_settings'))?></h3>
<?php foreach(['default'=>'default_language','digest'=>'digest_language'] as $name=>$key): ?>
<label><?=$h(cms_t($key))?> <select name="<?=$h($name)?>"><?php foreach(cms_languages() as $code=>$label): ?><option value="<?=$h($code)?>" <?=$languageSettings[$name]===$code?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label>
<?php endforeach; ?>
<button type="submit" name="action" value="language-save"><?=$h(cms_t('save'))?></button>
</form>
<?php endif; ?>
<nav aria-label="<?=$h(cms_t('prompt_locale'))?>"><strong><?=$h(cms_t('prompt_locale'))?>: </strong>
<?php foreach(cms_languages() as $code=>$label): ?>
<a href="<?=$h($base.'&prompt_lang='.rawurlencode($code))?>" lang="<?=$h($code)?>" <?=$locale===$code?'aria-current="true"':''?>><?=$h($label)?></a> 
<?php endforeach; ?></nav>
<?php foreach(sps_ai_prompt_registry() as $id=>$entry):
    if ($only!==null&&!in_array($id,$only,true)) continue;
    $prompt=sps_ai_prompt($id,$locale,$locale);
    ?>
<details>
<summary><?=$h($prompt['title'])?> — <?=$h(cms_t($prompt['custom']?'prompt_custom':'prompt_default'))?></summary>
<?php if (in_array($id,['chat','translation','summary','moderation'],true)): ?><p class="comment"><?=$h(cms_t('prompt_prepared'))?></p><?php endif; ?>
<p><small><?=$h(substr($prompt['revision'],0,12))?></small></p>
<form method="post" action="<?=$h($url)?>" class="settings-fields">
<?=sps_admin_csrf_input()?>
<?php foreach($hidden as $name=>$value): ?><input type="hidden" name="<?=$h($name)?>" value="<?=$h($value)?>"><?php endforeach; ?>
<input type="hidden" name="prompt_id" value="<?=$h($id)?>">
<input type="hidden" name="prompt_locale" value="<?=$h($locale)?>">
<input type="hidden" name="revision" value="<?=$h($prompt['revision'])?>">
<label><?=$h(cms_t('prompt_text'))?> <textarea name="prompt_text" rows="8" cols="72" lang="<?=$h($locale)?>" required><?=$h($prompt['editable'])?></textarea></label>
<button name="action" value="prompt-save"><?=$h(cms_t('save'))?></button>
<button name="action" value="prompt-reset" formnovalidate><?=$h(cms_t('prompt_reset'))?></button>
</form>
<details><summary><?=$h(cms_t('prompt_default'))?></summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere" lang="<?=$h($locale)?>"><?=$h($prompt['standard'])?></pre></details>
<details><summary><?=$h(cms_t('prompt_contract'))?></summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere" lang="en"><?=$h($prompt['contract_text'])?></pre></details>
<details><summary><?=$h(cms_t('prompt_preview'))?></summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere"><?=$h($prompt['text'])?></pre></details>
</details>
<?php endforeach; ?>
</section>
<?php
}
