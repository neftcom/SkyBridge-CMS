<?php
// Run as the site account against a NEW release, never against the live source.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/storage/paths.php';
require_once DR.'/system/record-fields.php';
require_once DR.'/system/storage-atomic.php';
require_once DR.'/system/page-routes.php';

function migration_remove($dir) {
    if (!is_dir($dir) || is_link($dir)) return;
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $entry) {
        $path=$entry->getPathname();
        if ($entry->isDir() && !$entry->isLink()) rmdir($path);else unlink($path);
    }
    rmdir($dir);
}
function migration_dir($dir) {
    if (is_link($dir) || (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)))
        throw new RuntimeException('Не удалось создать каталог: '.basename($dir));
}
function migration_copy($source,$target,&$receipt,$relative='',$skipControls=false,?callable $include=null) {
    if ($include!==null && !$include($relative,$source)) return;
    if (is_link($source) || (file_exists($source) && realpath($source)!==$source)) throw new RuntimeException('Символическая ссылка в исходном хранилище: '.$relative);
    if (!file_exists($source)) return;
    if (is_dir($source)) {
        if (file_exists($target) && !is_dir($target)) throw new RuntimeException('Конфликт типа: '.$relative);
        migration_dir($target);
        foreach (new FilesystemIterator($source,FilesystemIterator::SKIP_DOTS) as $entry) {
            $name=$entry->getFilename();
            if ($skipControls && (in_array($name,['.htaccess','.gitignore','.gitkeep'],true) || str_ends_with($name,'.lock'))) continue;
            migration_copy($entry->getPathname(),$target.'/'.$name,$receipt,ltrim($relative.'/'.$name,'/'),$skipControls,$include);
        }
        return;
    }
    if (!is_file($source) || is_link($target) || is_dir($target)) throw new RuntimeException('Недопустимый объект: '.$relative);
    migration_dir(dirname($target));
    $tmp=tempnam(dirname($target),'.migrate-');
    if (!$tmp || dirname($tmp)!==dirname($target)) throw new RuntimeException('Не удалось создать временный файл.');
    try {
        $digest=hash_file('sha256',$source);
        if (isset($receipt[$relative]) && $receipt[$relative]!==$digest) throw new RuntimeException('Конфликт двух источников: '.$relative);
        if ($digest===false || !copy($source,$tmp) || !hash_equals($digest,(string)hash_file('sha256',$tmp))
            || !hash_equals($digest,(string)hash_file('sha256',$source)) || !chmod($tmp,0600) || !rename($tmp,$target))
            throw new RuntimeException('Файл изменился или не прошел проверку: '.$relative);
        if ($relative!=='') $receipt[$relative]=$digest;
    }finally{if (is_file($tmp)) unlink($tmp);}
}
function migration_json($path,$data) {
    migration_dir(dirname($path));
    sps_storage_atomic($path,json_encode($data,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
}
function migration_legacy_private($source,$stage,&$receipt) {
    if (!$source) return;
    if (!is_dir($source) || is_link($source) || realpath($source)!==$source) throw new RuntimeException('Некорректный путь прежнего закрытого каталога.');
    foreach (new FilesystemIterator($source,FilesystemIterator::SKIP_DOTS) as $entry) {
        $name=$entry->getFilename();
        if (in_array($name,['.gitkeep','.htaccess','.gitignore'],true) || str_ends_with($name,'.lock')) continue;
        $dest=match($name) {
            'connection.json'=>'private/ai/connection.json',
            'login'=>'private/login',
            'backups'=>'backups',
            'partial-uploads'=>'temp/partial-uploads',
            default=>'private/legacy/'.$name
        };
        migration_copy($entry->getPathname(),$stage.'/'.$dest,$receipt,$dest,true);
    }
}
// A v2 upgrade is a preservation operation, not a merge of two editorial
// databases. Carry the old content, settings and private state, never resurrect
// deleted seed publications or overwrite live data with the shipped examples.
function migration_v2($source,$stage,&$receipt) {
    $seedRoot=sps_data_root();
    $deploymentFile=static fn($relative)=>$relative==='layout.json'
        || in_array(basename($relative),['.htaccess','.gitignore','.gitkeep'],true)
        || (preg_match('~^modules/(?:[a-z0-9._-]+/defaults\.json|(?:news-digest|site-editor)/prompts/[a-z-]+\.txt)$~D',$relative)
            && is_file($seedRoot.'/'.$relative));
    $seed=[];
    migration_copy($seedRoot,$stage,$seed,'',false,
        static fn($relative,$path)=>$relative==='' || (is_dir($path)&&!is_link($path)) || $deploymentFile($relative));
    migration_copy($source.'/data',$stage,$receipt,'',true,
        static fn($relative,$path)=>$relative===''
            || ($relative!=='cache' && $relative!=='logs/migration.json' && !$deploymentFile($relative)));
    // Keep the previous receipt instead of replacing its bytes with this run.
    $previous=$source.'/data/logs/migration.json';
    if (file_exists($previous) || is_link($previous)) {
        if (is_link($previous) || !is_file($previous) || ($digest=hash_file('sha256',$previous))===false)
            throw new RuntimeException('Недоступен прежний отчет миграции.');
        $dest='logs/migration-previous-'.$digest.'.json';
        migration_copy($previous,$stage.'/'.$dest,$receipt,$dest);
    }
    // A stopped source is required. Also catch edits/removals of copied
    // files that occurred after the individual copy was verified.
    foreach ($receipt as $relative=>$digest) {
        $original=$source.'/data/'.$relative;
        if (isset($dest) && $relative===$dest && !is_file($original)) $original=$previous;
        if (is_link($original) || !is_file($original) || realpath($original)!==$original
            || !hash_equals($digest,(string)hash_file('sha256',$original)))
            throw new RuntimeException('Исходный файл изменился во время переноса: '.$relative);
    }
}
$usage="php system/cli/migrate-storage.php /путь/к/СТАРОМУ/сайту [--private-dir=/старый/закрытый] [--ai-dir=/старый/ии] [--dry-run]\n";
$stage=null;$saved=null;$activated=false;$exitCode=0;
try {
    $source=realpath($argv[1] ?? '');
    if (in_array('--help',$argv,true)) {echo $usage;exit;}
    if (!$source || !is_dir($source.'/data') || $source===DR || str_starts_with(DR.'/', $source.'/') || str_starts_with($source.'/',DR.'/'))
        throw new RuntimeException('Укажите отдельную старую установку. Новая распаковка и старый сайт не должны пересекаться.');
    sps_storage_assert_layout();
    $targetConfig=json_decode(sps_editor_revision_file(sps_data_path('config/config.dat')),false,512,JSON_THROW_ON_ERROR);
    if (!is_object($targetConfig) || ($targetConfig->adminPassword ?? null)!=='')
        throw new RuntimeException('Целевая установка уже настроена или повреждена. Используйте новую распаковку.');
    foreach (['logs/migration.json','private/ai/connection.json','config/admin-factor.dat'] as $file)
        if (file_exists(sps_data_path($file)))
            throw new RuntimeException('Целевая установка уже настроена. Используйте новую распаковку, не перезаписывайте данные действующей установки.');
    if (realpath($source.'/data')!==$source.'/data') throw new RuntimeException('Недопустимый исходный каталог данных.');
    $layoutPath=sps_data_path('layout.json',$source);
    $modern=file_exists($layoutPath);
    if ($modern) {
        if (!is_file($layoutPath)) throw new RuntimeException('Недоступна версия исходного хранилища.');
        $layout=sps_storage_json_read($layoutPath);
        if (($layout['schema'] ?? '')!=='sps.storage' || ($layout['version'] ?? null)!==2)
            throw new RuntimeException('Неподдерживаемая версия исходного хранилища.');
        $configPath=sps_data_path('config/config.dat',$source);
        if (!is_file($configPath)) throw new RuntimeException('Не найдены исходные настройки.');
        $config=json_decode(sps_editor_revision_file($configPath),false,512,JSON_THROW_ON_ERROR);
        if (!is_object($config) || !is_string($config->adminPassword ?? null))
            throw new RuntimeException('Повреждены исходные настройки.');
        $routes=sps_page_route_list($source);
        if (!$routes) throw new RuntimeException('Не найден реестр исходных страниц.');
        foreach ($routes as $id)
            if (sps_page_read_metadata($id,$source,$routes)===null)
                throw new RuntimeException('Недоступна исходная страница: '.$id);
        if (isset($config->indexPage) && !in_array($config->indexPage,$routes,true))
            throw new RuntimeException('Главная страница отсутствует в исходном реестре.');
        foreach (['modules','media','navigation','users'] as $dir)
            if (!is_dir(sps_data_path($dir,$source))) throw new RuntimeException('Не найден исходный каталог: '.$dir);
    } elseif (realpath($source.'/data/cfg')!==$source.'/data/cfg' || realpath($source.'/data/storage')!==$source.'/data/storage'
        || !is_file($source.'/data/cfg/config.dat') || !is_dir($source.'/data/pages'))
        throw new RuntimeException('Не найдена исходная структура данных.');
    $private=null;$ai=null;$dry=false;
    foreach (array_slice($argv,2) as $arg) {
        if ($arg==='--dry-run') $dry=true;
        elseif (str_starts_with($arg,'--private-dir=')) $private=substr($arg,14);
        elseif (str_starts_with($arg,'--ai-dir=')) $ai=substr($arg,9);
        else throw new RuntimeException('Неизвестный параметр.');
    }
    if ($modern && ($private!==null || $ai!==null))
        throw new RuntimeException('Для хранилища версии 2 закрытые данные переносятся из data/private; внешние каталоги не принимаются.');
    $stage=DR.'/.sps-migration-'.bin2hex(random_bytes(12));
    migration_dir($stage);
    $receipt=[];
    if ($modern) migration_v2($source,$stage,$receipt);
    else {
    // The legacy layout needs the original migration rules and explicit
    // external private paths. Do not reinterpret v2 as a legacy source.
    $default=dirname($source).'/.sps-ai-'.substr(hash('sha256',$source),0,12);
    $private=$private ?? (getenv('SPS_SITE_PRIVATE_DIR') ?: (is_dir($default)?$default:null));
    $ai=$ai ?? (getenv('SPS_AI_PRIVATE_DIR') ?: null);
    $seed=[];migration_copy(sps_data_root(),$stage,$seed);
    foreach (['cfg'=>'config','pages'=>'pages','bloks'=>'navigation','users'=>'users'] as $old=>$new) {
        $from=$source.'/data/'.$old;
        if ($old==='cfg') {
            foreach (new FilesystemIterator($from,FilesystemIterator::SKIP_DOTS) as $entry) {
                $name=$entry->getFilename();
                if (in_array($name,['.htaccess','.gitignore','.gitkeep'],true) || str_ends_with($name,'.lock')) continue;
                $dest=$name==='notifications.dat'?'logs/notifications.dat':'config/'.$name;
                migration_copy($entry->getPathname(),$stage.'/'.$dest,$receipt,$dest,true);
            }
        }else migration_copy($from,$stage.'/'.$new,$receipt,$new,true);
    }
    if (is_dir($source.'/files')) {
        migration_remove($stage.'/media');
        migration_copy($source.'/files',$stage.'/media',$receipt,'media',true);
        foreach (['.htaccess','.gitignore'] as $control) migration_copy(sps_data_path('media').'/'.$control,$stage.'/media/'.$control,$seed);
    }
    foreach (new FilesystemIterator($source.'/data/storage',FilesystemIterator::SKIP_DOTS) as $entry) {
        $name=$entry->getFilename();
        if ($name[0]==='.' || str_ends_with($name,'.lock')) continue;
        if ($entry->isLink()) throw new RuntimeException('Символическая ссылка в исходном хранилище.');
        if ($name==='module-settings') {
            foreach (new FilesystemIterator($entry->getPathname(),FilesystemIterator::SKIP_DOTS) as $setting) {
                $file=$setting->getFilename();
                if ($file[0]==='.' || str_ends_with($file,'.lock')) continue;
                if ($file==='showcase.dat') $dest='modules/sps-expert/showcase.dat';
                elseif (preg_match('/^([a-z0-9][a-z0-9._-]*)\.dat$/D',$file,$m) && !str_contains($m[1],'..')) $dest='modules/'.$m[1].'/config.json';
                else $dest='private/legacy-settings/'.$file;
                migration_copy($setting->getPathname(),$stage.'/'.$dest,$receipt,$dest,true);
            }
            continue;
        }
        if (preg_match('/^module\.([a-z0-9][a-z0-9._-]*)$/D',$name,$m) && !str_contains($m[1],'..')) $dest='modules/'.$m[1];
        else $dest=match($name) {
            'article-history'=>'history','site-files'=>'config/site-files','contact-pending'=>'modules/contact-inbox',
            'admin-login'=>'temp/admin-login','backup-retry.dat'=>'logs/backup-retry.dat',
            default=>'private/legacy-storage/'.$name
        };
        migration_copy($entry->getPathname(),$stage.'/'.$dest,$receipt,$dest,true);
    }
    foreach (new FilesystemIterator($source.'/data',FilesystemIterator::SKIP_DOTS) as $entry) {
        $name=$entry->getFilename();
        if ($name[0]==='.' || in_array($name,['cfg','pages','bloks','users','storage'],true)) continue;
        migration_copy($entry->getPathname(),$stage.'/private/legacy-data/'.$name,$receipt,'private/legacy-data/'.$name,true);
    }
    foreach (['/robots.txt'=>'robots.txt','/ads.txt'=>'ads.txt','/.well-known/security.txt'=>'security.txt',
        '/googleb144fea6f243ba4f.html'=>'googleb144fea6f243ba4f.html','/yandex_54633c2abb85851b.html'=>'yandex_54633c2abb85851b.html'] as $route=>$name) {
        $dest='config/site-files/'.$name;
        if (!isset($receipt[$dest])) migration_copy($source.$route,$stage.'/'.$dest,$receipt,$dest);
    }
    // Archive any extra historical expert files as inert data; known routes ship as JSON.
    $legacyExperts=$source.'/expert';
    if (is_link($legacyExperts)) throw new RuntimeException('Недопустимая ссылка на старый каталог экспертов.');
    if (is_dir($legacyExperts)) {
        $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($legacyExperts,FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $entry) {
            if ($entry->isLink() || !$entry->isFile()) throw new RuntimeException('Недопустимый объект в старом каталоге экспертов.');
            $relative=substr($entry->getPathname(),strlen($legacyExperts)+1);
            if (in_array($relative,['гергарт-юрий-александрович/index.php','плешко-марианна-викторовна/index.php','временная-папка.txt'],true)) continue;
            if (preg_match('~(^|/)(?:\.|\.\.)($|/)|[\x00-\x1f\\\\]~',$relative)) throw new RuntimeException('Недопустимое имя архивных данных.');
            $dest='modules/experts/legacy-import/'.$relative.'.archive';
            migration_copy($entry->getPathname(),$stage.'/'.$dest,$receipt,$dest);
        }
    }
    foreach (['newstape','jobs','scientific','events','gratitude','mod.sitemap','experts'] as $id) {
        $dest='modules/'.$id.'/config.json';
        $file=$source.'/modules/'.$id.'/'.($id==='experts'?'config.dat':'cfg.dat');
        if (!is_file($stage.'/'.$dest) && is_file($file)) {
            if (is_link($file)) throw new RuntimeException('Недопустимая ссылка настроек модуля.');
            $settings=sps_fields($file,sps_module_settings_fields($id));
            if ($settings) migration_json($stage.'/'.$dest,$settings);
        }
        if (is_file($stage.'/'.$dest)) sps_storage_json_read($stage.'/'.$dest);
    }
    $info=$source.'/modules/file_manager/info.ini';
    if (is_file($info) && !is_link($info)) {
        $policy=parse_ini_file($info,false,INI_SCANNER_RAW);
        $limit=(int)($policy['file_size'] ?? 0);
        if ($limit>0 && !is_file($stage.'/modules/file_manager/config.json'))
            migration_json($stage.'/modules/file_manager/config.json',['max_file_bytes'=>$limit*1000000]);
    }
    foreach (array_unique(array_filter([$private,$ai])) as $dir) migration_legacy_private(rtrim($dir,'/'),$stage,$receipt);
    }
    $markerPath=$stage.'/config/admin-factor.dat';
    if (is_file($markerPath)) {
        $marker=file_get_contents($markerPath);
        if (str_starts_with($marker,'on-') && (!preg_match('/^on-[a-f0-9]{32}$/D',$marker) || !is_file($stage.'/private/login/'.$marker.'.json')))
            throw new RuntimeException('Не найдены данные второго фактора. Укажите прежний закрытый каталог.');
    }
    foreach (['private','backups','temp','cache','logs','history','modules','media','navigation','pages','users','config'] as $dir)
        migration_dir($stage.'/'.$dir);
    foreach (['private','backups','temp'] as $dir) if (!chmod($stage.'/'.$dir,0700)) throw new RuntimeException('Не удалось закрыть каталог.');
    // Recheck every copied source byte after all overlays. The source remains untouched.
    foreach ($receipt as $relative=>$digest) {
        if (!hash_equals($digest,(string)hash_file('sha256',$stage.'/'.$relative)))
            throw new RuntimeException('Конфликт переноса: '.$relative);
    }
    migration_json($stage.'/logs/migration.json',['schema'=>'sps.migration','version'=>1,'mode'=>$modern?'preserve-v2':'legacy','created'=>date(DATE_ATOM),'files'=>$receipt]);
    if ($dry) {echo 'Режим: '.($modern?'сохранение данных версии 2':'перенос старой структуры').PHP_EOL;
        echo 'Проверено файлов: '.count($receipt).". Исходная и целевая установки не изменены.\n";}
    else {
    $saved=DR.'/.sps-migration-old-'.bin2hex(random_bytes(12));
    if (!rename(sps_data_root(),$saved)) throw new RuntimeException('Не удалось сохранить исходное состояние новой распаковки.');
    if (!rename($stage,sps_data_root())) {
        if (!rename($saved,sps_data_root())) throw new RuntimeException('Не удалось активировать и вернуть данные; исходный сайт не изменен.');
        $saved=null;throw new RuntimeException('Не удалось активировать новое хранилище.');
    }
    $stage=null;$activated=true;
    echo 'Режим: '.($modern?'сохранение данных версии 2':'перенос старой структуры').PHP_EOL;
    echo 'Перенесено файлов: '.count($receipt).". Старый сайт не изменен.\n";
    }
}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n".$usage);$exitCode=1;}
finally{
    if ($stage!==null && is_dir($stage)) migration_remove($stage);
    if ($activated && $saved!==null && is_dir($saved)) migration_remove($saved);
}

exit($exitCode);
