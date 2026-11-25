<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/chrome.php';
require_once DR.'/modules/sps-expert/search.php';
header('Cache-Control: private, no-store');
header('Content-Type: text/html; charset=utf-8');
$method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method,['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);return;}
$query=$_GET['q'] ?? '';$kind=$_GET['kind'] ?? 'all';
$results=[];$terms=[];$error='';
try {
    $terms=sps_search_terms($query);
    if (!is_string($kind) || !isset(sps_search_kinds()[$kind])) throw new InvalidArgumentException('Выберите тип материала.');
    $number=filter_var($_GET['p'] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($number===false) throw new InvalidArgumentException('Некорректная страница результатов.');
    if ($terms) $results=sps_search_results(sps_search_public_items($kind),$terms,$kind);
} catch(InvalidArgumentException $exception) {
    http_response_code(400);$error=$exception->getMessage();$number=1;
} catch(Throwable $exception) {
    http_response_code(503);$error='Поиск временно недоступен.';$number=1;error_log('SPS: public search failed');
}
$query=is_string($query)&&strlen($query)<=480?$query:'';
$kind=is_string($kind)&&isset(sps_search_kinds()[$kind])?$kind:'all';
$size=12;$total=count($results);$pages=max(1,(int)ceil($total/$size));$number=min($number,$pages);
$pager=static fn($p)=>'/search?'.http_build_query(['q'=>$query,'kind'=>$kind,'p'=>$p],'','&',PHP_QUERY_RFC3986);
$page=new Page($Config->indexPage,$Config);$page->id='search';$page->module='no/module';
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Поиск по сайту</title><meta name="robots" content="noindex,follow">
<link rel="icon" href="/templates/sps-expert/assets/images/favicon.svg">
<link rel="stylesheet" href="/templates/sps-expert/assets/style.min.css"><?php sps_site_head_assets(); ?></head>
<body class="sps-layout"><?php sps_site_header($page,$Config); ?>
<main class="sps-inner" id="main"><?php sps_site_title_band($page,'Поиск по сайту'); ?>
<form class="sps-search-form" role="search" action="/search" method="get">
<label>Поисковый запрос<input type="search" name="q" value="<?=sps_site_h($query)?>" maxlength="120" required></label>
<label>Материалы<select name="kind"><?php foreach(sps_search_kinds() as $value=>$label):?>
<option value="<?=$value?>" <?=$value===$kind?'selected':''?>><?=sps_site_h($label)?></option><?php endforeach;?></select></label>
<button type="submit" class="sps-button">Найти</button></form>
<?php if ($error!==''): ?><p role="alert"><?=sps_site_h($error)?></p>
<?php elseif ($terms): ?>
<p role="status">Найдено материалов: <?=$total?></p>
<?php if (!$total): ?><p>Совпадений нет. Попробуйте сократить запрос или изменить тип материала.</p><?php endif; ?>
<ol class="sps-search-results"><?php foreach(array_slice($results,($number-1)*$size,$size) as $item):?>
<li><small><?=sps_site_h(sps_search_kinds()[$item['kind']])?><?=!empty($item['pdf_text'])?' · текст PDF':''?></small>
<h2><a href="<?=sps_site_h($item['url'])?>"><?=sps_site_h($item['title'])?></a></h2>
<?php if ($item['excerpt']!==''): ?><p><?=sps_site_h($item['excerpt'])?></p><?php endif; ?></li>
<?php endforeach;?></ol>
<?php if ($pages>1): ?><nav class="sps-pager" aria-label="Страницы результатов">
<?=sps_pub_nav_button('prev',$number>1?$pager($number-1):null,'Предыдущая страница')?>
<span>Страница <?=$number?> из <?=$pages?></span>
<?=sps_pub_nav_button('next',$number<$pages?$pager($number+1):null,'Следующая страница')?></nav><?php endif;?>
<?php else: ?><p>Введите название, термин или номер документа. Поиск охватывает опубликованные страницы и материалы сайта.</p><?php endif;?>
</main><?php sps_site_footer($page);?></body></html>
