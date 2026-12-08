<?php if($flags['summary']&&$item['summary']!==''): ?><p class="cms-record-summary" lang="<?=cms_h($item['summary_locale']??$item['locale'])?>"><?=cms_theme_field($m,$view,$item,'summary')?></p><?php endif; ?>
<?php if(!empty($item['body'])): ?><div class="base-prose" lang="<?=cms_h($item['body_locale']??$item['locale'])?>"><?=cms_theme_field($m,$view,$item,'body')?></div><?php endif; ?>
