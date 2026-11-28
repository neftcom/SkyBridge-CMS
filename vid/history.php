<?php
require '../system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/core/site-editor/history.php';
require_once DR.'/modules/newstape/related.php';
require_once DR.'/modules/newstape/attachments.php';

function history_fields($kind,$record,$index) {
    $a=$record['article'];$row=explode($kind==='page'?'<||>':'^',$record['row']);
    $labels=[
        'page'=>['Название','Заголовок страницы','Ключевые слова','Описание страницы','Доступность','Модуль',7=>'Шаблон',8=>'Карта сайта'],
        'newstape'=>[1=>'Название','Дата','Файл','Видео','Обложка','Источник','Дата публикации','Время публикации'],
        'jobs'=>[1=>'Название','Видео','Обложка','Дата публикации','Время публикации'],
        'scientific'=>[1=>'Название','Дата','Файл','Видео','Обложка','Дата публикации','Время публикации']
    ];
    $values=[];
    if ($kind==='events') {
        require_once DR.'/modules/events/record.php';
        $fields=sps_event_record_decode($record['row']);
        foreach (['name_event'=>'Название','data_event'=>'Дата события','link_img'=>'Обложка','link_file'=>'Файл','link_source'=>'Источник',
            'data_for_rss'=>'Дата публикации','time_for_rss'=>'Время публикации','title_event'=>'Заголовок для поиска',
            'keywords_event'=>'Ключевые слова','description_event'=>'Описание для поиска'] as $key=>$label)
            $values[$label]=html_entity_decode($fields[$key],ENT_QUOTES|ENT_HTML5,'UTF-8');
    }
    foreach ($labels[$kind] ?? [] as $i=>$label) {
        $value=html_entity_decode($row[$i] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8');
        if ($kind==='page' && $i===4) $value=['Только администратору','Всем','Пользователям с доступом'][$value] ?? $value;
        if ($kind==='page' && $i===8) $value=($row[$i] ?? '1')==='1'?'Включена':'Выключена';
        $values[$label]=$value;
    }
    if ($kind==='page') {
        $values['Вывод страницы']=trim($row[9] ?? '')==='hidden'?'Скрыта':'Включен';
        $values['Вид страницы']=$a['page_view'] ?? 'По исходному шаблону';
        $values['Вкладки']=implode("\n",array_map(static fn($t)=>$t['title'].' ['.$t['id'].']'."\n".$t['html'],$a['page_tabs'] ?? []));
    }
    if ($kind==='newstape') {
        $values['Вложения']=implode("\n",array_map('rawurldecode',sps_news_attachments_from_row($row)));
        $links=[];
        foreach (sps_news_related($row) as $item)
            $links[]=isset($item['ref'])?($index[$item['ref']]['title'] ?? 'Удаленная новость').' ['.($index[$item['ref']]['id'] ?? $item['ref']).']':($item['title'] ?? '').' '.($item['url'] ?? '');
        $values['Читайте также']=implode("\n",$links);
    }
    $values['Текст']=trim(html_entity_decode(strip_tags(preg_replace('~</(?:p|div|li|tr|h[1-6])>|<br\s*/?>~i',"$0\n",$a['source_html'])),ENT_QUOTES|ENT_HTML5,'UTF-8'));
    $values['HTML и оформление']=sps_article_html($a);
    if ($kind!=='events') {
        $values['Анонс']=$a['summary'];$values['Поисковая фраза']=$a['seo']['phrase'];
        $values['Заголовок для поиска']=$a['seo']['title'];$values['Описание для поиска']=$a['seo']['description'];
    }
    return $values;
}

$kind=$_GET['kind'] ?? '';$id=$_GET['id'] ?? '';
$h=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$notice='';$versions=[];$changes=[];
try {
    if (!in_array($kind,['newstape','scientific','jobs','events','page'],true) || !System::validPath($id)) throw new RuntimeException('Материал не найден.');
    $post=$_SERVER['REQUEST_METHOD']==='POST';
    if ($post) sps_admin_post();
    $dir=$kind==='page'?sps_data_root().'/pages':sps_data_root().'/modules/'.$kind;
    $lock=sps_history_lock($dir,$post);
    $current=sps_history_current($kind,$id);
    $url='history.php?'.http_build_query(['kind'=>$kind,'id'=>$id]);
    if ($post) {
        sps_history_restore($kind,$id,$current,$_POST['version'] ?? '',$_POST['revision'] ?? '');
        header('Location: '.$url.'&restored=1',true,303);exit;
    }
    if ($current['history']) $versions=array_map(static fn($f)=>basename($f,'.dat'),sps_history_versions($current['history']));
    $version=$_GET['version'] ?? ($versions[0] ?? null);
    if ($version!==null) {
        $saved=sps_history_load($current,$version);
        $index=$kind==='newstape'?sps_news_index($current['lines']):[];
        $past=history_fields($kind,$saved,$index);$now=history_fields($kind,$current,$index);
        foreach ($past as $label=>$value) if ($value!==($now[$label] ?? '')) $changes[$label]=[$now[$label] ?? '',$value];
    }
    if (isset($_GET['restored'])) $notice='Версия восстановлена. Предыдущий вариант сохранен в истории.';
} catch (Throwable $e) {
    http_response_code(isset($post) && $post?409:404);
    $notice=$e instanceof RuntimeException && !($e instanceof JsonException)?$e->getMessage():'Не удалось прочитать историю материала.';
} finally {if (isset($lock)) fclose($lock);}
require DR.'/templates/admin/start.php';
?>
<div class="header"><h1>История правок</h1></div>
<div class="menu_page"><a href="<?=$h($current['edit'] ?? 'index.php')?>">Вернуться к редактированию</a></div>
<div class="content">
<?php if ($notice): ?><p role="status"><?=$h($notice)?></p><?php endif; ?>
<?php if (!$versions && !$notice): ?><p>Первая версия появится после изменения материала.</p><?php endif;?>
<?php if ($versions): ?>
<form method="get"><input type="hidden" name="kind" value="<?=$h($kind)?>"><input type="hidden" name="id" value="<?=$h($id)?>">
<label>Версия до правки <select name="version"><?php foreach($versions as $i=>$v): $date=DateTimeImmutable::createFromFormat('Ymd-His-u',substr($v,0,22)); ?>
<option value="<?=$h($v)?>" <?=$v===$version?'selected':''?>><?=$h($date->format('d.m.Y H:i:s'))?> (<?=count($versions)-$i?>)</option><?php endforeach;?></select></label> <button>Сравнить</button></form>
<?php if ($changes): ?><table class="tables" style="table-layout:fixed;width:100%;overflow-wrap:anywhere"><thead><tr><th>Сейчас на сайте</th><th>В выбранной версии</th></tr></thead><tbody>
<?php foreach($changes as $label=>$pair): ?><tr><th colspan="2"><?=$h($label)?></th></tr><tr><?php foreach($pair as $val): ?><td style="white-space:pre-wrap;vertical-align:top"><?php if ($label==='HTML и оформление'): ?><details><summary>Показать разметку</summary><?=$h($val)?></details><?php else: ?><?=$h($val===''?'—':$val)?><?php endif;?></td><?php endforeach;?></tr><?php endforeach;?>
</tbody></table><p><?=sps_admin_button($url,['version'=>$version,'revision'=>$current['revision']],'Восстановить эту версию',true)?></p>
<?php elseif (!$notice): ?><p>Содержимое версий совпадает.</p><?php endif;endif;?></div>
<?php require DR.'/templates/admin/end.php';
