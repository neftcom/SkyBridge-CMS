<?php
if (!defined('DR')||!isset($model,$form)) return;
['items'=>$items,'children'=>$children,'trail'=>$trail]=$model;
$anchor=static function(array $item) use(&$currentLabel): string {
    if($item['current']) $currentLabel=$item['label'];
    return '<a href="'.cms_h($item['href']).'"'.($item['current']?' class="active" aria-current="page"':'').'>'.cms_h($item['label']).'</a>';
};
if ($form==='breadcrumbs') {
    if (count($trail)<2) return;
    $out='';
    foreach (array_reverse(array_keys($trail)) as $id) $out.='<li>'.$anchor($items[$id]).'</li>';
    echo '<nav class="base-crumbs" aria-label="'.cms_h(cms_t('nav_trail')).'"><ol>'.$out .'</ol></nav>';return;
}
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
if ($form==='levels'||$form==='children') {
    $rows=$form==='levels'?$model['levels']:$model['branch'];
    if ($rows): ?><nav class="base-nav base-nav-<?=cms_h($form)?>" aria-label="<?=cms_h(cms_t('menu'))?>">
    <?php foreach ($rows as $ids) echo $render($ids); ?></nav><?php endif;return;
}
echo $items?'<nav class="base-nav" aria-label="'.cms_h(cms_t('menu')).'">'.$render($form==='list'?array_keys($items):($children[0]??[])).'</nav>':'';
