<?php
if(!empty($m['reviewing'])&&($item['state']??'published')!=='published'): ?><small class="cms-topic-state"><?=cms_h(cms_t('content_'.$item['state']))?></small><?php endif;
$showAuthor=$flags['author']&&($item['author']??'')!=='';
$plainMeta=in_array($view,['list','cards'],true)&&empty($m['detail']);
if($plainMeta&&$flags['type']) echo '<p><small>'.cms_theme_field($m,$view,$item,'type').'</small></p>';
if(($flags['type']&&!$plainMeta)||$flags['date']||$showAuthor): ?><p<?=$plainMeta?'':' class="cms-record-meta"'?>><small><?php if($flags['type']&&!$plainMeta): ?><span><?=cms_theme_field($m,$view,$item,'type')?></span> <?php endif; ?><?php if($flags['date']): ?><time datetime="<?=cms_h($item['date'])?>"><?=cms_theme_field($m,$view,$item,'date')?></time> <?php endif; ?><?php if($showAuthor): ?><?=$plainMeta?cms_h(cms_t('content_author')).': ':'<span>'?><?=cms_theme_field($m,$view,$item,'author')?><?=$plainMeta?' ':'</span>'?><?php endif; ?></small></p><?php endif; ?>
