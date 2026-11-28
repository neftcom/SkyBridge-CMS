<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/core/sitemap.php';
$dir=sps_data_root().'/modules/indexnow';
if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Каталог IndexNow недоступен.');
$store=new EngineStorage('module.indexnow');
$key=(string)$store->get('key');
$notice='';
$view=$act==='history'?'history':'index';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    sps_admin_post();
    $lock=fopen($dir.'/write.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) {http_response_code(503);exit('Модуль временно занят.');}
    try {
        if ($act==='clear') {
            sps_storage_atomic($dir.'/listHistory.dat','[]');$notice='История очищена.';
        } elseif ($act==='add') {
            $url=$_POST['indexNowUrl'] ?? '';
            if (is_string($url) && $url==='' && is_string($_POST['known_url'] ?? null)) $url=$_POST['known_url'];
            if (!is_string($url) || !str_starts_with($url,cms_current_origin().'/') || !filter_var($url,FILTER_VALIDATE_URL))
                throw new RuntimeException('Введите полный адрес страницы этого сайта.');
            $key=(string)$store->get('key');
            if (!preg_match('/^[a-zA-Z0-9-]{8,128}$/D',$key)) {
                $key=bin2hex(random_bytes(16));sps_storage_atomic($dir.'/key.dat',$key);
            }
            $ctx=stream_context_create(['http'=>['ignore_errors'=>true,'timeout'=>5,'follow_location'=>0]]);
            $result=@cms_record_contents('https://api.indexnow.org/indexnow?'.http_build_query(['url'=>$url,'key'=>$key]),false,$ctx);
            $headers=function_exists('http_get_last_response_headers')?http_get_last_response_headers():($http_response_header ?? []);
            $ok=$result!==false && preg_match('~^HTTP/\S+ (200|202)\b~',$headers[0] ?? '');
            $history=json_decode($store->get('listHistory') ?: '[]',true,512,JSON_THROW_ON_ERROR);
            $history[]=['url'=>$url,'status'=>$ok?'ok':'error','time'=>time()];
            sps_storage_atomic($dir.'/listHistory.dat',json_encode($history,JSON_THROW_ON_ERROR));
            $notice=$ok?'Адрес принят.':'IndexNow не принял адрес. Запрос можно повторить из истории.';
        }
        $_SESSION['indexnow_notice']=$notice;
        header('Location: '.sps_admin_module_url('indexnow',($_POST['return_view'] ?? '')==='history'?'history':'index'),true,303);exit;
    } catch (Throwable $e) {$notice=$e instanceof RuntimeException?$e->getMessage():'Не удалось сохранить запрос.';}
    finally {fclose($lock);}
}
$history=json_decode($store->get('listHistory') ?: '[]',true,512,JSON_THROW_ON_ERROR);
if (!is_array($history)) throw new RuntimeException('История IndexNow недоступна.');
$notice=$notice ?: ($_SESSION['indexnow_notice'] ?? '');unset($_SESSION['indexnow_notice']);
$h='sps_panel_h';
?>
<div class="content">
<?php if ($notice): ?><p role="status"><?=$h($notice)?></p><?php endif; ?>
<?php if ($view==='index'): ?>
<h2>Отправка страницы на индексацию</h2>
<p>Выберите существующую страницу из карты сайта или укажите полный адрес вручную, в том числе адрес удаленного материала. Запрос отправляется только после нажатия кнопки.</p>
<form class="settings-fields" method="post" action="<?=$h(sps_admin_module_url('indexnow'))?>">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="add">
<div class="settings-grid"><label>Страница из карты сайта<select name="known_url"><option value="">Не выбрана</option>
<?php foreach (sps_sitemap_rows() as $row): ?><option value="<?=$h($row['url'])?>"><?=$h($row['title'].' — '.$row['url'])?></option><?php endforeach; ?>
</select></label><label>Или полный адрес страницы<input type="url" name="indexNowUrl" placeholder="<?=$h(cms_current_origin().'/')?>"></label></div>
<p class="comment">Если введен адрес вручную, он имеет приоритет.</p>
<button type="submit">Отправить на индексацию</button></form>
<h2>Состояние</h2>
<p>Ключ: <?=preg_match('/^[a-zA-Z0-9-]{8,128}$/D',$key)?'настроен':'будет создан при первой отправке'?>. Запросов в истории: <?=count($history)?>.</p>
<?php if (preg_match('/^[a-zA-Z0-9-]{8,128}$/D',$key)): ?><p><a href="/<?=$h($key)?>.txt" target="_blank" rel="noopener">Проверить публикацию ключа</a></p><?php endif; ?>
<p><a href="<?=$h(sps_admin_module_url('indexnow','history'))?>">Открыть историю отправок</a></p>
<?php else:
    $filter=$_GET['result'] ?? 'all';if (!in_array($filter,['all','ok','error'],true)) $filter='all';
    $rows=array_values(array_filter(array_reverse($history),static fn($r)=>$filter==='all'||($r['status'] ?? '')===$filter));
    $page=max(1,min(max(1,(int)ceil(count($rows)/50)),(int)($_GET['page'] ?? 1)));
    $url=sps_admin_module_url('indexnow','history');
?>
<h2>История отправок</h2><p>Запросов: <?=count($history)?> · Принято: <?=count(array_filter($history,static fn($r)=>($r['status'] ?? '')==='ok'))?>.</p>
<form method="get" action="module.php" class="settings-fields"><input type="hidden" name="module" value="indexnow"><input type="hidden" name="act" value="history"><label>Результат <select name="result"><?php foreach (['all'=>'Все','ok'=>'Принятые','error'=>'Ошибки'] as $value=>$label): ?><option value="<?=$h($value)?>" <?=$filter===$value?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label><button>Показать</button></form>
<?php if (!$rows): ?><p>Запросов с таким результатом нет.</p><?php else: ?>
<table class="tables"><thead><tr><th>Адрес</th><th>Время</th><th>Результат</th><th>Повтор</th></tr></thead><tbody>
<?php foreach(array_slice($rows,($page-1)*50,50) as $entry): $target=html_entity_decode($entry['url'] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8');?>
<tr><td style="overflow-wrap:anywhere"><?=$h($target)?></td><td><?=$h(date('d.m.Y H:i',(int)$entry['time']))?></td><td><?=$entry['status']==='ok'?'Принят':'Ошибка'?></td>
<td><?=sps_admin_button('module.php?module=indexnow',['act'=>'add','indexNowUrl'=>$target,'return_view'=>'history'],'Повторить')?></td></tr><?php endforeach;?></tbody></table>
<p>Страница <?=$page?> из <?=max(1,(int)ceil(count($rows)/50))?>. <?php if ($page>1): ?><a href="<?=$h($url.'&result='.$filter.'&page='.($page-1))?>">Назад</a> <?php endif; ?><?php if ($page*50<count($rows)): ?><a href="<?=$h($url.'&result='.$filter.'&page='.($page+1))?>">Дальше</a><?php endif; ?></p>
<?php endif; ?>
<?php if ($history) echo sps_admin_button('module.php?module=indexnow',['act'=>'clear','return_view'=>'history'],'Очистить историю',true); ?>
<?php endif; ?></div>
