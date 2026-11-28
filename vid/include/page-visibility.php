<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

require_once DR.'/system/core/site-editor/history.php';

function sps_page_visibility_button($page,bool $icon=false,?string $revision=null) {
    $revision ??= sps_history_current('page',$page->id)['revision'];
    return sps_admin_button('pages.php',[
        'act'=>'visibility','page'=>$page->id,'display'=>$page->published?'hide':'show','revision'=>$revision
    ],$icon?sps_admin_visibility_label((bool)$page->published):($page->published?'Не выводить':'Вернуть на сайт'),false,$icon?sps_admin_visibility_icon((bool)$page->published):null);
}

function sps_page_visibility_notice() {
    $message=$_SESSION['page_visibility_message'] ?? '';
    unset($_SESSION['page_visibility_message']);
    if ($message!=='') echo '<p role="status">'.sps_panel_h($message).'</p>';
}

function sps_page_update_visibility() {
    sps_admin_post();
    $id=$_POST['page'] ?? null;
    $display=$_POST['display'] ?? null;
    if (!System::validPath($id) || !in_array($display,['hide','show'],true) || !is_string($_POST['revision'] ?? null)) {
        http_response_code(400);exit('Некорректные параметры вывода страницы.');
    }
    $dir=sps_data_root().'/pages';
    $lock=sps_history_lock($dir);
    try {
        if (!Page::exists($id)) {http_response_code(404);exit('Страница больше недоступна.');}
        $current=sps_history_current('page',$id);
        $row=$current['row'];
        if (!hash_equals($current['revision'],$_POST['revision'])) {
            http_response_code(409);exit('Настройки страницы изменились. Обновите список страниц.');
        }
        $fields=explode('<||>',$row);
        $currentlyHidden=trim($fields[9] ?? '')==='hidden';
        if ($currentlyHidden!==($display==='hide')) {
            $fields[6]=(string)time();
            $fields[7] ??= 'def/template';
            $fields[8] ??= '1';
            if ($display==='hide') $fields[9]='hidden';
            elseif (count($fields)===10) array_pop($fields);
            else $fields[9]='';
            sps_history_page_write($id,implode('<||>',$fields),sps_editor_revision_file($dir.'/page_'.$id.'.dat'));
        }
        $name=html_entity_decode($fields[0],ENT_QUOTES|ENT_HTML5,'UTF-8');
        $_SESSION['page_visibility_message']=$display==='hide'?'Страница «'.$name.'» скрыта.':'Для страницы «'.$name.'» восстановлен прежний режим доступа.';
    } finally {fclose($lock);}
    header('Location: pages.php#page-visibility',true,303);
    exit;
}
