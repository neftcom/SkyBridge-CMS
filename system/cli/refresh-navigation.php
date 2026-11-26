<?php
// Run from a clean release against a staged installation's existing data tree.
if (PHP_SAPI !== 'cli') {http_response_code(404); exit;}
$usage = "php system/cli/refresh-navigation.php /путь/к/сайту/data [--menu]\n";
$setMenu = in_array('--menu', $argv, true);
$paths = array_values(array_filter(array_slice($argv, 1), static fn($arg) => $arg !== '--menu'));
if (count($paths) !== 1 || in_array('--help', $argv, true)) {
    fwrite(STDERR, $usage);
    exit(in_array('--help', $argv, true) ? 0 : 2);
}
require_once dirname(__DIR__).'/storage-atomic.php';

function nav_checked_dir($root, $name) {
    $dir = $root.'/'.$name;
    if (realpath($dir) !== $dir || !is_dir($dir)) throw new RuntimeException('Каталог недоступен: '.$name);
    return $dir;
}
function nav_checked_file($file) {
    if (is_link($file) || (file_exists($file) && !is_file($file))) {
        throw new RuntimeException('Недопустимый путь: '.basename($file));
    }
    return $file;
}
function nav_read($file) {
    $bytes = file_get_contents(nav_checked_file($file));
    if ($bytes === false) throw new RuntimeException('Не удалось прочитать '.basename($file));
    return $bytes;
}
function nav_menu_rows($text) {
    return preg_split('/\R/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
}
try {
    $target = realpath($paths[0]);
    if ($target && !is_file($target.'/layout.json')) throw new RuntimeException('Сначала выполните миграцию хранилища.');
    if ($target === false) throw new RuntimeException('Укажите существующий каталог data.');
    $pages = nav_checked_dir($target, 'pages');
    $storage = nav_checked_dir($target, 'temp');
    $blocks = nav_checked_dir($target, 'navigation');
    $source = dirname(__DIR__, 2).'/data';
    $gate = fopen(nav_checked_file($storage.'/content-backup.lock'), 'c');
    if (!$gate || !flock($gate, LOCK_EX)) throw new RuntimeException('Не удалось заблокировать запись материалов.');
    $listPath = $pages.'/list.dat';
    $list = json_decode(nav_read($listPath), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($list) || !array_is_list($list) || count(array_filter($list, 'is_string')) !== count($list)) {
        throw new RuntimeException('Неверный формат списка страниц.');
    }
    $next = $list;
    $files = [];
    foreach (['expertise', 'publications', 'reviews'] as $id) {
        $cfg = nav_checked_file($pages.'/cfg_'.$id.'.dat');
        $body = nav_checked_file($pages.'/page_'.$id.'.dat');
        foreach ([$cfg, $body] as $file) {
            if (!is_file($file)) $files[$file] = nav_read($source.'/pages/'.basename($file));
        }
        if (!in_array($id, $next, true)) $next[] = $id;
    }
    // Prepare all inputs first. Keep custom menus byte-for-byte and use the
    // original site menu as the only accepted predecessor of the shipped menu.
    $menuPath = $blocks.'/links_gorizont.dat';
    $replaceMenu = false;
    if ($setMenu) {
        $menu = nav_read($menuPath);
        $newMenu = nav_read($source.'/navigation/links_gorizont.dat');
        $original = [];
        foreach (['services'=>'Услуги','laboratory'=>'ЛНК','experts'=>'Специалисты','jobs'=>'Работа',
            'documents'=>'Документы','scientific'=>'НТД','news'=>'Новости','events'=>'Анонс','contacts'=>'Контакты'] as $id=>$label) {
            $original[] = 'page<||>'.$id.'<||>'.$label.'<||>';
        }
        $previousCompany=str_replace('page<||>company<||>Компания<||>','page<||>company<||>О Компании<||>',$newMenu);
        $previousNews=static fn($v)=>str_replace('page<||>publications<||>Публикации<||>','page<||>publications<||>Новости<||>',$v);
        $predecessors=[$original,nav_menu_rows($previousCompany),nav_menu_rows($previousNews($newMenu)),nav_menu_rows($previousNews($previousCompany))];
        if (nav_menu_rows($menu) === nav_menu_rows($newMenu)) echo "Меню уже настроено.\n";
        elseif (in_array(nav_menu_rows($menu),$predecessors,true)) $replaceMenu = true;
        else echo "Сохранено пользовательское меню. Изменить его можно в панели сайта.\n";
    }
    foreach ($files as $file => $bytes) {
        sps_storage_atomic($file, $bytes);
        echo 'Добавлен '.basename($file)."\n";
    }
    if ($next !== $list) sps_storage_atomic($listPath, json_encode($next, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    if ($replaceMenu) {
        sps_storage_atomic($menuPath, $newMenu);
        echo "Установлено меню с шестью разделами.\n";
    }
    echo "Страницы зарегистрированы.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
