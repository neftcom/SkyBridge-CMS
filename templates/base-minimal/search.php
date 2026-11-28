<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/chrome.php';
require_once DR.'/modules/sps-expert/search.php';
header('Cache-Control: private, no-store');header('Content-Type: text/html; charset=utf-8');
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET',['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);return;}
$query=$_GET['q'] ?? '';$kind=$_GET['kind'] ?? 'all';$number=1;$results=[];$terms=[];$error='';
try {
    $terms=sps_search_terms($query);
    if (!is_string($kind) || !isset(sps_search_kinds()[$kind])) throw new InvalidArgumentException('Выберите тип материала.');
    $number=filter_var($_GET['p'] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($number===false) throw new InvalidArgumentException('Некорректная страница результатов.');
    if ($terms) $results=sps_search_results(sps_search_public_items($kind),$terms,$kind);
} catch (InvalidArgumentException $e) {http_response_code(400);$error=$e->getMessage();$number=1;}
catch (Throwable $e) {http_response_code(503);$error='Поиск временно недоступен.';$number=1;error_log('Site: search failed');}
$query=is_string($query)&&strlen($query)<=480?$query:'';
$kind=is_string($kind)&&isset(sps_search_kinds()[$kind])?$kind:'all';
$total=count($results);$size=12;$pages=max(1,(int)ceil($total/$size));$number=min($number,$pages);
$pager=static fn($p)=>'/search?'.http_build_query(['q'=>$query,'kind'=>$kind,'p'=>$p],'','&',PHP_QUERY_RFC3986);
$page=new Page($Config->indexPage,$Config);$page->id='search';$page->module='no/module';
base_minimal_head($Config,'Поиск','',null,true);base_minimal_header($Config,$page);
?>
<main id="main" class="base-frame base-main"><h1>Поиск</h1>
<form class="base-search" action="/search" method="get" role="search">
<label>Запрос<input type="search" name="q" maxlength="120" value="<?=base_minimal_h($query)?>" required></label>
<label>Материалы<select name="kind"><?php foreach (sps_search_kinds() as $key=>$label): ?><option value="<?=base_minimal_h($key)?>" <?=$key===$kind?'selected':''?>><?=base_minimal_h($label)?></option><?php endforeach; ?></select></label>
<button>Найти</button></form>
<?php if ($error!==''): ?><p role="alert"><?=base_minimal_h($error)?></p><?php elseif ($terms): ?>
<p role="status">Найдено: <?=$total?></p>
<?php if (!$total): ?><p>Совпадений нет.</p><?php endif; ?>
<ol class="base-results"><?php foreach (array_slice($results,($number-1)*$size,$size) as $item): ?>
<li><small><?=base_minimal_h(sps_search_kinds()[$item['kind']])?></small><h2><a href="<?=base_minimal_h($item['url'])?>"><?=base_minimal_h($item['title'])?></a></h2>
<?php if ($item['excerpt']!==''): ?><p><?=base_minimal_h($item['excerpt'])?></p><?php endif; ?></li><?php endforeach; ?></ol>
<?php if ($pages>1): ?><nav class="base-pager" aria-label="Страницы результатов">
<?php if ($number>1): ?><a href="<?=base_minimal_h($pager($number-1))?>">← Назад</a><?php endif; ?><span><?=$number?> / <?=$pages?></span>
<?php if ($number<$pages): ?><a href="<?=base_minimal_h($pager($number+1))?>">Далее →</a><?php endif; ?></nav><?php endif; ?>
<?php else: ?><p>Введите название, слово или номер документа.</p><?php endif; ?></main><?php base_minimal_footer($Config); ?>
