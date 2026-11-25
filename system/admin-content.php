<?php
// All eight legacy content modules enter here before executing a write.
function sps_admin_content_write($module,$act) {
    if (!in_array($module,['newstape','scientific','jobs','events','experts','documents','advantages','gratitude'],true)
        || !in_array($act,['dell','up_link','down_link','addblock','edblock','addsettings','addcfg'],true)) return;
    sps_admin_post();
    $dir=sps_data_root().'/modules/'.$module;
    $lock=fopen($dir.'/write.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) {http_response_code(503);exit('Не удалось открыть раздел для записи.');}
    if (!in_array($act,['dell','up_link','down_link'],true)) return ['lock'=>$lock];
    $position=filter_var($_POST['row'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    $rows=file($dir.'/list.dat',FILE_IGNORE_NEW_LINES);
    if ($position===false || !isset($rows[$position]) || !is_string($_POST['revision'] ?? null)
        || !hash_equals(hash('sha256',$rows[$position]),$_POST['revision'])) {
        http_response_code(409); exit('Список изменился. Обновите страницу раздела.');
    }
    if ($act!=='dell') {
        $reverse=in_array($module,['newstape','scientific','jobs','events'],true);
        $next=$position+(($act==='up_link')===$reverse ? 1 : -1);
        if (isset($rows[$next])) {
            [$rows[$position],$rows[$next]]=[$rows[$next],$rows[$position]];
            require_once DR.'/modules/site-editor/article.php';
            sps_article_atomic($dir.'/list.dat',implode("\n",$rows)."\n");
        }
        header('Location: module.php?module='.$module,true,303);exit;
    }
    $id=explode('^',$rows[$position],2)[0];
    if (!System::validPath($id)) {http_response_code(400);exit('Некорректный ID записи.');}
    return ['lock'=>$lock,'row'=>$position,'id'=>$id];
}
