<?php
$src=' src="'.cms_h($item['image']).'"';$alt=' alt="'.cms_h($item['title']??'').'"';$lazy=' loading="lazy" decoding="async"';
$class='<img class="cms-content-image'.($view==='gallery-photo'?' cms-photo-original':'').'"';
echo $class.(match(true) {
    !empty($model['detail'])=>$src.$alt,
    in_array($view,['list','cards'],true)=>$lazy.$src.$alt,
    $view==='gallery'=>$src.$lazy.$alt,
    default=>$src.$alt.$lazy
}).'>';
