<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once DR.'/modules/publication/catalog.php';
$dir=sps_data_root().'/modules/indexnow';
if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Каталог IndexNow недоступен.');
$store=new EngineStorage('module.indexnow');
$key=(string)$store->get('key');
$notice='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    sps_admin_post();
    $lock=fopen($dir.'/write.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) {http_response_code(503);exit('Модуль временно занят.');}
    try {
        if ($act==='clear') {
            sps_article_atomic($dir.'/listHistory.dat','[]');$notice='История очищена.';
        } elseif ($act==='add') {
            $url=$_POST['indexNowUrl'] ?? '';
            if (!is_string($url) || !str_starts_with($url,sps_origin().'/') || !filter_var($url,FILTER_VALIDATE_URL))
                throw new RuntimeException('Введите полный адрес страницы этого сайта.');
            $key=(string)$store->get('key');
            if (!preg_match('/^[a-zA-Z0-9-]{8,128}$/D',$key)) {
                $key=bin2hex(random_bytes(16));sps_article_atomic($dir.'/key.dat',$key);
            }
            $ctx=stream_context_create(['http'=>['ignore_errors'=>true,'timeout'=>5,'follow_location'=>0]]);
            $result=@file_get_contents('https://api.indexnow.org/indexnow?'.http_build_query(['url'=>$url,'key'=>$key]),false,$ctx);
            $headers=function_exists('http_get_last_response_headers')?http_get_last_response_headers():($http_response_header ?? []);
            $ok=$result!==false && preg_match('~^HTTP/\S+ (200|202)\b~',$headers[0] ?? '');
            $history=json_decode($store->get('listHistory') ?: '[]',true,512,JSON_THROW_ON_ERROR);
            $history[]=['url'=>$url,'status'=>$ok?'ok':'error','time'=>time()];
            sps_article_atomic($dir.'/listHistory.dat',json_encode($history,JSON_THROW_ON_ERROR));
            $notice=$ok?'Адрес принят.':'IndexNow не принял адрес. Запрос можно повторить из истории.';
        }
        $_SESSION['indexnow_notice']=$notice;header('Location: module.php?module=indexnow',true,303);exit;
    } catch (Throwable $e) {$notice=$e instanceof RuntimeException?$e->getMessage():'Не удалось сохранить запрос.';}
    finally {fclose($lock);}
}
$history=json_decode($store->get('listHistory') ?: '[]',true);
$notice=$notice ?: ($_SESSION['indexnow_notice'] ?? '');unset($_SESSION['indexnow_notice']);
?>
<div class="header"><h1>IndexNow</h1></div><div class="content">
<form method="post"><?=sps_admin_csrf_input()?><input type="hidden" name="act" value="add">
<label>Адрес измененной страницы <input type="url" name="indexNowUrl" placeholder="<?=sps_panel_h(sps_origin().'/')?>" required></label>
<button>Отправить на индексацию</button></form>
<?php if ($notice): ?><p role="status"><?=sps_panel_h($notice)?></p><?php endif;?>
<?php if ($history): ?><h2>История отправок</h2><table class="tables"><thead><tr><th>Адрес</th><th>Время</th><th>Результат</th><th></th></tr></thead><tbody>
<?php foreach(array_reverse($history) as $entry): $url=html_entity_decode($entry['url'] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8');?>
<tr><td><?=sps_panel_h($url)?></td><td><?=sps_panel_h(date('d.m.Y H:i',(int)$entry['time']))?></td><td><?=$entry['status']==='ok'?'Принят':'Ошибка'?></td>
<td><?=sps_admin_button('module.php?module=indexnow',['act'=>'add','indexNowUrl'=>$url],'Повторить')?></td></tr><?php endforeach;?></tbody></table>
<?=sps_admin_button('module.php?module=indexnow',['act'=>'clear'],'Очистить историю',true)?>
<?php endif;?></div>
