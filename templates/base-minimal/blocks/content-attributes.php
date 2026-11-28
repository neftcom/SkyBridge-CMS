<?php foreach($item['attribute_sections']??($item['attributes']?[['title'=>'','fields'=>$item['attributes']]]:[]) as $section): ?>
<?php if($section['title']!==''): ?><h4 class="cms-field-section-title"><?=cms_h($section['title'])?></h4><?php endif; ?>
<dl class="cms-content-attributes<?=($item['field_labels']??'show')==='hide'?' cms-field-labels-hidden':''?>"><?php foreach($section['fields'] as $f): ?><dt><?=cms_h($f['title'])?></dt><dd class="cms-preserve"><?php require __DIR__.'/content-field-value.php'; ?></dd><?php endforeach; ?></dl><?php endforeach; ?>
