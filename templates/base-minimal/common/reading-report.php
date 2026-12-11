<?php
if(!defined('DR')||empty($m['sections'])) return;
$report=$m['report']??null;
$entryAnchor=static fn(string $id): string=>'reading-ref-'.(int)$block['id'].'-'.$id;
?>
<section data-reading-handbook>
<h3><?=cms_h(cms_t('reading_handbook'))?></h3>
<?php foreach($m['sections'] as $section): $entry=$section['reference']; ?>
<details id="<?=cms_h($entryAnchor($entry['id']))?>"><summary><?=cms_h($entry['title'])?></summary>
<p><?=cms_h($entry['text'])?></p><small><?=cms_h($entry['edition'])?> · <?=cms_h($entry['id'])?></small></details>
<?php endforeach; ?></section>
<?php if($report!==null): ?><section data-reading-report>
<h3><?=cms_h(cms_t('reading_extended'))?></h3>
<?php foreach($m['sections'] as $section): $entry=$section['reference']; ?>
<h4><?=cms_h($entry['title'])?></h4><p><?=cms_h($report['texts'][$entry['id']])?></p>
<a href="#<?=cms_h($entryAnchor($entry['id']))?>"><?=cms_h($entry['edition'].' · '.$entry['id'])?></a>
<?php endforeach; ?>
<h4><?=cms_h(cms_t('reading_synthesis'))?></h4><p><?=cms_h($report['synthesis'])?></p>
<h4><?=cms_h(cms_t('reading_limits'))?></h4><p><?=cms_h($report['limits'])?></p></section><?php endif; ?>
