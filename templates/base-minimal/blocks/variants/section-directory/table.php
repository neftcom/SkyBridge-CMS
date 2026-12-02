<?php if (empty($model['items'])) return; ?>
<table class="cms-section-table">
<caption><?=cms_h(cms_t('nav_sections'))?></caption>
<thead><tr><th scope="col"><?=cms_h(cms_t('title'))?></th><th scope="col"><?=cms_h(cms_t('description'))?></th></tr></thead>
<tbody><?php foreach ($model['items'] as $item): ?><tr>
<th scope="row"><a href="<?=cms_h($item['href'])?>"><?=cms_h($item['label'])?></a></th><td><?=cms_h($item['description']??'')?></td>
</tr><?php endforeach; ?></tbody></table>
