<form class="cms-language" method="get" aria-label="<?=cms_h(cms_t('language'))?>">
<?php foreach($query as $key=>$value): ?><input type="hidden" name="<?=cms_h($key)?>" value="<?=cms_h($value)?>"><?php endforeach; ?>
<select name="lang" onchange="this.form.requestSubmit()" required aria-label="<?=cms_h(cms_t('language'))?>">
<?php if (!isset($languages[$current])): ?><option value="" disabled selected><?=cms_h($current)?></option><?php endif; ?>
<?php foreach($languages as $id=>$name): ?><option lang="<?=cms_h($id)?>" value="<?=cms_h($id)?>"<?=$id===$current?' selected':''?>><?=cms_h($name)?></option><?php endforeach; ?>
</select><noscript><?php foreach($languages as $id=>$name): ?><a lang="<?=cms_h($id)?>" href="<?=cms_h($links[$id])?>"><?=cms_h($name)?></a> <?php endforeach; ?></noscript></form>
