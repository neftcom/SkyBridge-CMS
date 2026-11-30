<?php
$plainMeta=in_array($view,['list','cards'],true)&&empty($m['detail']);
if($plainMeta&&$flags['type']) echo '<p><small>'.cms_h($item['type_label']).'</small></p>';
if(($flags['type']&&!$plainMeta)||$flags['date']||$flags['author']): ?><p<?=$plainMeta?'':' class="cms-record-meta"'?>><small><?php if($flags['type']&&!$plainMeta): ?><span><?=cms_h($item['type_label'])?></span> <?php endif; ?><?php if($flags['date']): ?><time datetime="<?=cms_h($item['date'])?>"><?=cms_h($item['date'])?></time> <?php endif; ?><?php if($flags['author']): ?><?=$plainMeta?cms_h(cms_t('content_author')).': ':'<span>'?><?=cms_h($item['author']??'—')?><?=$plainMeta?' ':'</span>'?><?php endif; ?></small></p><?php endif; ?>
