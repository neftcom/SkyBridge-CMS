<?php
if (!defined('DR')||($status??'')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/core/sitemap.php';
require_once DR.'/system/storage-atomic.php';

$directory=sps_module_data('indexnow');
if (!is_dir($directory)&&!mkdir($directory,0700,true)&&!is_dir($directory))
    throw new RuntimeException('Каталог IndexNow недоступен.');
$storage=new EngineStorage('module.indexnow');
$readHistory=static function() use($storage): array {
    $rows=json_decode($storage->get('listHistory')?:'[]',true,512,JSON_THROW_ON_ERROR);
    if (!is_array($rows)||!array_is_list($rows)) throw new RuntimeException('Повреждена история запросов.');
    return $rows;
};
$keyValid=static fn($value)=>is_string($value)&&preg_match('/^[a-zA-Z0-9-]{8,128}$/D',$value)===1;
$notice='';$historyView=$act==='history';
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    sps_admin_post();
    $guard=sps_storage_lock($directory.'/write.lock',true);
    try {
        $return=($_POST['return_view']??'')==='history'?'history':'index';
        switch($act) {
            case 'clear':
                $storage->set('listHistory','[]');$notice='История очищена.';break;
            case 'add':
                $url=$_POST['indexNowUrl']??'';
                if ($url==='') $url=$_POST['known_url']??'';
                if (!is_string($url)||!filter_var($url,FILTER_VALIDATE_URL)||
                    !str_starts_with($url,cms_current_origin().'/'))
                    throw new InvalidArgumentException('Укажите полный адрес этого сайта.');
                $key=$storage->get('key');
                if (!$keyValid($key)) {
                    $key=bin2hex(random_bytes(16));
                    if (!$storage->set('key',$key)) throw new RuntimeException('Не удалось создать ключ.');
                }
                $history=$readHistory();
                $endpoint='https://api.indexnow.org/indexnow?'.http_build_query(['url'=>$url,'key'=>$key],'','&',PHP_QUERY_RFC3986);
                $context=stream_context_create(['http'=>['timeout'=>5,'ignore_errors'=>true,'follow_location'=>0]]);
                $response=@file_get_contents($endpoint,false,$context);
                $headers=function_exists('http_get_last_response_headers')?http_get_last_response_headers():($http_response_header??[]);
                $accepted=$response!==false&&preg_match('~^HTTP/\S+ (?:200|202)\b~',$headers[0]??'')===1;
                $history[]=['url'=>$url,'status'=>$accepted?'ok':'error','time'=>time()];
                if (!$storage->set('listHistory',json_encode($history,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)))
                    throw new RuntimeException('История не сохранена.');
                $notice=$accepted?'Запрос принят.':'Запрос не принят. Повтор доступен в истории.';
                break;
            default: throw new DomainException('Неизвестное действие.');
        }
        $_SESSION['indexnow_notice']=$notice;
        header('Location: '.sps_admin_module_url('indexnow',$return),true,303);exit;
    } catch(Throwable $e) {
        http_response_code(409);
        $notice=$e instanceof InvalidArgumentException||$e instanceof DomainException?$e->getMessage():'Не удалось выполнить запрос IndexNow.';
    } finally {fclose($guard);}
}
$history=$readHistory();$key=$storage->get('key');
if ($notice==='') $notice=(string)($_SESSION['indexnow_notice']??'');
unset($_SESSION['indexnow_notice']);
$rootUrl=sps_admin_module_url('indexnow');
$historyUrl=sps_admin_module_url('indexnow','history');
$h='cms_h';
?>
<section class="content">
<?php if($notice!==''): ?><p role="status"><?=$h($notice)?></p><?php endif; ?>
<?php if(!$historyView): ?>
<h2>Индексирование страницы</h2>
<p>Выберите страницу либо введите адрес вручную. Введённый адрес имеет приоритет; удалённые страницы также можно отправлять.</p>
<form action="<?=$h($rootUrl)?>" method="post" class="settings-fields">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="add">
<div class="settings-grid"><label>Страница<select name="known_url"><option value="">—</option>
<?php foreach(sps_sitemap_rows() as $row): ?><option value="<?=$h($row['url'])?>"><?=$h($row['title'].' — '.$row['url'])?></option><?php endforeach; ?>
</select></label><label>Полный URL<input type="url" name="indexNowUrl" placeholder="<?=$h(cms_current_origin().'/')?>"></label></div>
<button>Отправить</button></form>
<p>Ключ: <?=$keyValid($key)?'создан':'создаётся при первом запросе'?>. Всего запросов: <?=count($history)?>.</p>
<?php if($keyValid($key)): ?><p><a rel="noopener" target="_blank" href="/<?=$h($key)?>.txt">Проверить ключ</a></p><?php endif; ?>
<p><a href="<?=$h($historyUrl)?>">История запросов</a></p>
<?php else:
    $filter=$_GET['result']??'all';
    if (!in_array($filter,['all','ok','error'],true)) $filter='all';
    $filtered=array_values(array_filter(array_reverse($history),static fn($row)=>$filter==='all'||($row['status']??null)===$filter));
    $pages=max(1,(int)ceil(count($filtered)/50));
    $number=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    $number=min($pages,$number);
?>
<h2>История запросов</h2>
<form action="module.php" method="get" class="settings-fields"><input type="hidden" name="module" value="indexnow"><input type="hidden" name="act" value="history">
<label>Результат<select name="result"><?php foreach(['all'=>'Все','ok'=>'Принятые','error'=>'Ошибки'] as $value=>$label): ?><option value="<?=$h($value)?>" <?=$filter===$value?'selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label><button>Показать</button></form>
<p>Всего: <?=count($history)?> · В выборке: <?=count($filtered)?></p>
<?php if($filtered): ?><table class="tables"><thead><tr><th>Адрес</th><th>Время</th><th>Ответ</th><th>Повтор</th></tr></thead><tbody>
<?php foreach(array_slice($filtered,($number-1)*50,50) as $row): ?>
<tr><td style="overflow-wrap:anywhere"><?=$h($row['url'])?></td><td><?=$h(date('d.m.Y H:i',(int)$row['time']))?></td><td><?=$row['status']==='ok'?'Принят':'Ошибка'?></td>
<td><?=sps_admin_button($rootUrl,['act'=>'add','indexNowUrl'=>$row['url'],'return_view'=>'history'],'Повторить')?></td></tr>
<?php endforeach; ?></tbody></table>
<nav aria-label="Страницы истории"><?php foreach([$number-1=>'Назад',$number+1=>'Далее'] as $p=>$label): if($p>=1&&$p<=$pages): ?><a href="<?=$h($historyUrl.'&result='.$filter.'&page='.$p)?>"><?=$h($label)?></a> <?php endif; endforeach; ?><?=$number?> / <?=$pages?></nav>
<?php else: ?><p>Запросы отсутствуют.</p><?php endif; ?>
<?php endif; ?>
<?php if($history) echo sps_admin_button($rootUrl,['act'=>'clear','return_view'=>$historyView?'history':'index'],'Очистить историю',true); ?>
</section>
