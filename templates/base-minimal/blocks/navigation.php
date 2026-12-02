<?php
if (!defined('DR')||!isset($model,$form)) return;
['items'=>$items,'children'=>$children,'trail'=>$trail]=$model;
$placement=isset($model['placement'])?' id="block-'.(int)$model['placement'].'"':'';
$anchor=static function(array $item): string {
    return '<a href="'.cms_h($item['href']).'"'.($item['current']?' class="active" aria-current="page"':'').'>'.cms_h($item['label']).'</a>';
};
$render=static function(array $ids) use (&$render,$items,$children,$trail,$form,$anchor): string {
    $out='<ul>';
    foreach ($ids as $id) {
        $item=$items[$id];$out.='<li>';
        if ($form==='nav_dropdown'&&isset($children[$id])) {
            $out.='<details'.(isset($trail[$id])?' open':'').'><summary>'.cms_h($item['label']).'</summary>'.$anchor($item).$render($children[$id]).'</details>';
        } else {
            $out.=$anchor($item);
            if ($form==='nav_tree'&&isset($children[$id])) $out.=$render($children[$id]);
        }
        $out.='</li>';
    }
    return $out.'</ul>';
};
if ($form==='children') {
    $rows=$model['branch'];
    if ($rows): ?><nav<?=$placement?> class="base-nav base-nav-<?=cms_h($form)?>" aria-label="<?=cms_h(cms_t('menu'))?>">
    <?php foreach ($rows as $ids) echo $render($ids); ?></nav><?php endif;return;
}
echo $items?'<nav'.$placement.' class="base-nav" aria-label="'.cms_h(cms_t('menu')).'">'.$render($form==='list'?array_keys($items):($children[0]??[])).'</nav>':'';
