<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

require_once DR.'/modules/site-editor/history.php';

function sps_page_visibility_button($page,bool $icon=false) {
    static $revisions=[];
    $revisions[$page->id] ??= sps_history_current('page',$page->id)['revision'];
    return sps_admin_button('pages.php',[
        'act'=>'visibility','page'=>$page->id,'display'=>$page->published?'hide':'show','revision'=>$revisions[$page->id]
    ],$page->published?'Не выводить':'Вернуть на сайт',false,$icon?($page->published?'eye-off':'eye'):null);
}

function sps_page_visibility_panel() {
    $message=$_SESSION['page_visibility_message'] ?? '';
    unset($_SESSION['page_visibility_message']);
    ?>
    <section id="page-visibility" class="page-visibility" aria-labelledby="visibility-heading">
    <h2 id="visibility-heading">Вывод страниц верхнего меню</h2>
    <?php if ($message!==''): ?><p role="status"><?=sps_panel_h($message)?></p><?php endif;?>
    <ul>
    <?php
    $listed=[];
    foreach (file(sps_data_root().'/navigation/links_gorizont.dat',FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) ?: [] as $row) {
        [$type,$id,$title]=array_pad(explode('<||>',$row),3,'');
        $id=Page::menuTargetId($type,$id);
        if ($id===null || isset($listed[$id]) || !Page::exists($id)) continue;
        $listed[$id]=true;
        $page=new Page($id);
        $state=$page->published?(['0'=>'Только администратору','1'=>'На сайте','2'=>'С ограниченным доступом'][$page->access] ?? 'Доступ ограничен'):'Скрыта';
        ?>
        <li><a href="editor.php?page=<?=rawurlencode($id)?>"><?=sps_panel_h(html_entity_decode($title,ENT_QUOTES|ENT_HTML5,'UTF-8'))?></a>
        <span><?=sps_panel_h($state)?></span><?=sps_page_visibility_button($page,true)?></li>
    <?php } ?>
    </ul></section>
    <?php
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
            sps_history_page_write($id,implode('<||>',$fields),file_get_contents($dir.'/page_'.$id.'.dat'));
        }
        $name=html_entity_decode($fields[0],ENT_QUOTES|ENT_HTML5,'UTF-8');
        $_SESSION['page_visibility_message']=$display==='hide'?'Страница «'.$name.'» скрыта.':'Для страницы «'.$name.'» восстановлен прежний режим доступа.';
    } finally {fclose($lock);}
    header('Location: pages.php#page-visibility',true,303);
    exit;
}
