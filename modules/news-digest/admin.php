<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

if (($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once __DIR__.'/actions.php';
$h='sps_news_h';$message='';
if($_SERVER['REQUEST_METHOD']==='POST') {
    sps_admin_post();
    try {
        $action=$_POST['action'] ?? '';
        if($action==='settings')sps_digest_settings($_POST);
        elseif(in_array($action,['publish','dismiss','return'],true))sps_digest_moderate($_POST['id'],$action,$_POST['chosen'] ?? [],$_POST['note'] ?? '');
        else throw new RuntimeException('Неизвестное действие.');
        header('Location: module.php?module=news-digest',true,303);exit;
    } catch(Throwable $e){$message=$e->getMessage();}
}
$s=sps_digest_read(); $csrf='<input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'">';
$filter=$_GET['filter'] ?? 'pending';
$items=array_filter($s['items'],static fn($i)=>match($filter){'published'=>(bool)$i['published'],'dismissed'=>$i['dismissed'],default=>!$i['published']&&!$i['dismissed']});
$best=static fn($i)=>max(array_merge([0],array_column($i['review']['matches'] ?? [],'score')));
uasort($items,static fn($a,$b)=>($best($b)<=>$best($a)) ?: ($b['added']<=>$a['added']));
$published=[];
foreach(file(sps_data_root().'/modules/newstape/list.dat',FILE_IGNORE_NEW_LINES) ?: [] as $line){$r=explode('^',$line);if(!empty($r[15]))$published[$r[15]]=$r[0];}
?>
<div class="header"><h1>Подбор новостей</h1></div><div class="content" id="news-digest">
<?php if($message): ?><p role="alert"><?=$h($message)?></p><?php endif; ?>
<details><summary>Темы и источники</summary>
<form method="post"><?=$csrf?><p><label>Адреса RSS или Atom, по одному в строке<br><textarea name="sources" rows="4" cols="68"><?=$h(implode("\n",$s['sources']))?></textarea></label></p>
<table><thead><tr><th>Адрес каталога</th><th>Тема</th><th>Критерии для ИИ</th><th></th></tr></thead><tbody>
<?php $topics=$s['topics'];$topics['']=['name'=>'','criteria'=>''];$n=0;foreach($topics as $id=>$t): ?>
<tr><td><input name="topics[<?=$n?>][id]" value="<?=$h($id)?>" <?=($id!==''?'readonly':'placeholder="novaya-tema"')?>></td>
<td><input name="topics[<?=$n?>][name]" value="<?=$h($t['name'])?>"></td>
<td><textarea name="topics[<?=$n?>][criteria]"><?=$h($t['criteria'])?></textarea></td>
<td><?php if($id!==''): ?><label><input type="checkbox" name="topics[<?=$n?>][remove]"> Удалить тему</label><?php endif; ?></td></tr>
<?php ++$n;endforeach; ?></tbody></table><button name="action" value="settings">Сохранить настройки</button></form></details>
<p><button type="button" id="digest-fetch">Обновить RSS</button> <button type="button" id="digest-ai">Оценить новые материалы</button> <button type="button" id="digest-stop" hidden>Остановить</button></p>
<div role="status" id="digest-progress"></div>
<p><a href="setting.php?act=ai">Настройки подключения ИИ</a> · <a href="setting.php?act=ai#ai-prompts">Промты</a></p>
<nav><?php foreach(['pending'=>'На рассмотрении','published'=>'В каталогах','dismissed'=>'Отложенные'] as $key=>$label): ?> <a href="?module=news-digest&amp;filter=<?=$key?>"><?=$label?></a><?php endforeach; ?></nav>
<?php $pageNum=max(1,min(max(1,(int)ceil(count($items)/20)),(int)($_GET['page'] ?? 1)));
foreach(array_slice($items,($pageNum-1)*20,20,true) as $id=>$i): ?>
<article><h3><a href="<?=$h($i['url'])?>" target="_blank" rel="noopener"><?=$h($i['title'])?></a></h3>
<p><?=$h(parse_url($i['url'],PHP_URL_HOST))?> · <?=$h($i['date'])?></p><p><?=$h($i['excerpt'])?></p>
<?php if($i['review']): ?><p><b>Оценка ИИ.</b> <?=$h($i['review']['summary'])?></p>
<?php foreach($i['review']['matches'] as $t=>$m): if(!isset($s['topics'][$t]))continue; ?><p><?=$h($s['topics'][$t]['name'])?> · <?=$m['score']?>/100 · <?=$h($m['reason'])?></p><?php endforeach;endif; ?>
<form method="post"><?=$csrf?><input type="hidden" name="id" value="<?=$h($id)?>">
<?php foreach($s['topics'] as $t=>$topic): ?><label><input type="checkbox" name="chosen[]" value="<?=$h($t)?>" <?=in_array($t,$i['published'],true)?'checked':''?>> <?=$h($topic['name'])?></label> <?php endforeach; ?>
<p><label>Заметка для каталога<br><textarea name="note" rows="2" cols="68"><?=$h($i['note'] ?? $i['review']['summary'] ?? '')?></textarea></label></p>
<button name="action" value="publish">Сохранить в выбранных каталогах</button>
<?php if($i['dismissed']||$i['published']): ?><button name="action" value="return">Вернуть на рассмотрение</button><?php else: ?><button name="action" value="dismiss">Отложить</button><?php endif; ?>
<?php if(isset($published[$id])): ?>Новость создана<?php else: ?><a href="?module=newstape&amp;act=add_block&amp;candidate=<?=$id?>">Создать новость</a><?php endif; ?>
</form></article><?php endforeach; ?>
<?php if(!$items): ?><p>В этом списке пока нет материалов.</p><?php endif; ?>
<?php foreach ([-1=>'Назад',1=>'Дальше'] as $d=>$label): $next=$pageNum+$d;if($next>0&&$next<=ceil(count($items)/20)): ?><a href="?module=news-digest&amp;filter=<?=$h($filter)?>&amp;page=<?=$next?>"><?=$label?></a> <?php endif;endforeach; ?>
</div><script src="/modules/news-digest/admin.js" defer></script>
