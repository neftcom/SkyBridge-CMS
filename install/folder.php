<?php
// The launcher and payload are placed by the owner through the hosting file manager.
if (!defined('SPS_FOLDER_PACKAGE')) {http_response_code(404);exit;}

require_once __DIR__.'/template.php';

function folder_text(string $key): string {
    static $messages=[
        'ru'=>['Обновление сайта','Проверить БД','База данных проверена','Обновить','Продолжить','Обновление завершено.','Открыть сайт','Установить сайт','Откройте установщик по HTTPS.','Пароль владельца','Проверьте архив и права на запись.','Обнаружен измененный файл','База данных не прошла проверку.','Сайт обслуживает другой запрос. Повторите попытку.','Изменения отменены.','Для установки нужен пустой каталог сайта.','Операция прервана. Продолжите из этого окна.'],
        'en'=>['Site update','Check database','Database checked','Update','Continue','Update complete.','Open site','Install site','Open the installer over HTTPS.','Owner password','Check the archive and write permissions.','Modified file found','Database check failed.','Another request is using the site. Retry.','Changes rolled back.','Installation requires an empty site directory.','Operation interrupted. Continue here.'],
        'de'=>['Website aktualisieren','Datenbank prüfen','Datenbank geprüft','Aktualisieren','Weiter','Aktualisierung abgeschlossen.','Website öffnen','Website installieren','Öffnen Sie das Installationsprogramm über HTTPS.','Inhaberpasswort','Prüfen Sie Archiv und Schreibrechte.','Geänderte Datei','Datenbankprüfung fehlgeschlagen.','Website beschäftigt. Bitte erneut versuchen.','Änderungen zurückgenommen.','Ein leeres Website-Verzeichnis ist erforderlich.','Vorgang unterbrochen. Hier fortsetzen.'],
        'fr'=>['Mise à jour du site','Vérifier la base','Base vérifiée','Mettre à jour','Continuer','Mise à jour terminée.','Ouvrir le site','Installer le site','Ouvrez le programme en HTTPS.','Mot de passe du propriétaire','Vérifiez l’archive et les droits en écriture.','Fichier modifié','Échec de la vérification de la base.','Site occupé. Réessayez.','Modifications annulées.','Un répertoire de site vide est nécessaire.','Opération interrompue. Continuez ici.'],
        'it'=>['Aggiornamento sito','Verifica database','Database verificato','Aggiorna','Continua','Aggiornamento completato.','Apri sito','Installa sito','Apri il programma tramite HTTPS.','Password del proprietario','Verifica archivio e permessi di scrittura.','File modificato','Verifica del database fallita.','Sito occupato. Riprova.','Modifiche annullate.','Serve una cartella del sito vuota.','Operazione interrotta. Continua qui.'],
        'be'=>['Абнаўленне сайта','Праверыць базу','База праверана','Абнавіць','Працягнуць','Абнаўленне скончана.','Адкрыць сайт','Усталяваць сайт','Адкрыйце ўсталёўшчык праз HTTPS.','Пароль уладальніка','Праверце архіў і правы на запіс.','Зменены файл','Праверка базы не пройдзена.','Сайт заняты. Паўтарыце спробу.','Змены адменены.','Патрэбны пусты каталог сайта.','Аперацыя перапынена. Працягніце тут.']
    ];
    $extra=[
        'queued'=>['Проверка комплекта','Check package','Paket prüfen','Vérification du paquet','Verifica pacchetto','Праверка камплекта'],
        'backup'=>['Создание и проверка копии БД','Create and verify database backup','Sicherung erstellen und prüfen','Créer et vérifier la sauvegarde','Crea e verifica il backup','Стварэнне і праверка копіі БД'],
        'migrate'=>['Обновление БД','Update database','Datenbank aktualisieren','Mise à jour de la base','Aggiornamento database','Абнаўленне БД'],
        'files_step'=>['Замена файлов','Replace files','Dateien ersetzen','Remplacement des fichiers','Sostituzione file','Замена файлаў'],
        'finish'=>['Проверка результата','Verify result','Ergebnis prüfen','Vérification du résultat','Verifica risultato','Праверка выніку'],
        'undo'=>['Восстановление предыдущей версии','Restore previous version','Vorherige Version wiederherstellen','Restauration de la version précédente','Ripristino versione precedente','Аднаўленне папярэдняй версіі'],
        'no_migrations'=>['Миграция БД не требуется.','No migration required.','Keine Migration erforderlich.','Aucune migration requise.','Nessuna migrazione richiesta.','Міграцыя БД не патрабуецца.'],
        'zip_required'=>['Для распаковки требуется PHP ZIP.','Unpacking requires PHP ZIP.','Zum Entpacken ist PHP ZIP erforderlich.','PHP ZIP est requis pour décompresser.','Per estrarre serve PHP ZIP.','Для распакоўкі патрэбны PHP ZIP.'],
        'sqlite_backup'=>['Для восстановления БД при ошибке миграции требуется расширение SQLite3.','Migration recovery requires the SQLite3 extension.','SQLite3 für die Wiederherstellung erforderlich.','La restauration nécessite SQLite3.','Il ripristino richiede SQLite3.','Аднаўленне патрабуе SQLite3.'],
        'panel'=>['Обновление в админке','Admin update panel','Updateverwaltung','Mise à jour dans l’administration','Aggiornamento in amministrazione','Абнаўленне ў панэлі'],
        'retry'=>['Обновить статус','Refresh status','Status aktualisieren','Actualiser l’état','Aggiorna stato','Абнавіць стан'],
        'cleanup'=>['Очистить папку install','Clear the install folder','Installationsordner leeren','Nettoyer le dossier install','Svuota la cartella install','Ачысціць папку install'],
        'cleared'=>['Обновление завершено. Папка install очищена.','Update complete. The install folder was cleared.','Aktualisierung abgeschlossen. Der Installationsordner wurde geleert.','Mise à jour terminée. Le dossier install a été nettoyé.','Aggiornamento completato. La cartella install è stata svuotata.','Абнаўленне завершана. Папка install ачышчана.'],
        'cleanup_partial'=>['Папка install снята с сайта. Часть файлов осталась в закрытом каталоге обновлений.','The install folder is offline. Some files remain in the private update directory.','Der Installationsordner ist offline. Einige Dateien liegen noch im privaten Update-Verzeichnis.','Le dossier install a été retiré du site. Certains fichiers restent dans le répertoire privé.','La cartella install è stata rimossa dal sito. Alcuni file restano nella directory privata.','Папка install прыбрана з сайта. Частка файлаў засталася ў закрытым каталогу.'],
        'cleanup_blocked'=>['Обновление завершено. Проверьте содержимое папки install и удалите комплект через файловый менеджер хостинга.','Update complete. Review the install folder and remove the package with the hosting file manager.','Aktualisierung abgeschlossen. Prüfen und entfernen Sie das Paket im Dateimanager.','Mise à jour terminée. Vérifiez le dossier install et retirez le paquet avec le gestionnaire de fichiers.','Aggiornamento completato. Verifica e rimuovi il pacchetto dal gestore file.','Абнаўленне завершана. Праверце папку install і выдаліце камплект праз файлавы менеджар.'],
        'recover'=>['Код восстановления','Recovery code','Wiederherstellungscode','Code de récupération','Codice di recupero','Код аднаўлення'],
        'working'=>['Применяется обновление','Updating the site','Aktualisierung läuft','Mise à jour en cours','Aggiornamento in corso','Ідзе абнаўленне'],
        'installed'=>['Установка завершена. Войдите в панель и очистите папку install.','Installation complete. Sign in to clear the install folder.','Installation abgeschlossen. Melden Sie sich an und leeren Sie den Installationsordner.','Installation terminée. Connectez-vous pour nettoyer le dossier install.','Installazione completata. Accedi per svuotare la cartella install.','Усталяванне скончана. Увайдзіце ў панэль і ачысціце папку install.'],
        'unsupported'=>['Версия базы вне диапазона обновления.','Database version outside the supported range.','Datenbankversion außerhalb des unterstützten Bereichs.','Version de base de données non prise en charge.','Versione del database non supportata.','Версія базы не падтрымліваецца.'],
        'managed'=>['База проверена. Этой установке требуется обновление файлов через учетную запись развертывания сервера.','Database checked. This installation requires the server deployment account to update files.','Datenbank geprüft. Die Dateien müssen über das Bereitstellungskonto aktualisiert werden.','Base vérifiée. Le compte de déploiement du serveur doit mettre à jour les fichiers.','Database verificato. Aggiornare i file con l’account di distribuzione del server.','База праверана. Для абнаўлення файлаў патрэбны ўліковы запіс разгортвання сервера.']
    ];
    $keys=['title','check','checked','apply','continue','done','home','install','https','password','files','conflict','db','busy','reverted','empty','resume'];
    $lang=$_COOKIE['cms_lang']??'ru';
    $lang=is_string($lang)&&isset($messages[$lang])?$lang:'ru';
    if (isset($extra[$key])) return $extra[$key][array_search($lang,array_keys($messages),true)];
    return $messages[$lang][array_search($key,$keys,true)];
}

function folder_h(string $text): string {return htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}

function folder_page(string $message,string $form='',string $detail=''): void {
    header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store');header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin');header('X-Robots-Tag: noindex');
    $hasPanel=is_file(dirname(__DIR__).'/vid/update.php');
    $panel=$hasPanel&&is_file(dirname(__DIR__).'/data/private/core/site.sqlite3');
    folder_view_page($message,$form,$detail,$hasPanel,$panel);
}

function folder_files(): array {
    $meta=__DIR__.'/release.json';$payload=__DIR__.'/release.zip';
    if (!is_file($meta)||realpath($meta)!==$meta||!hash_equals(SPS_FOLDER_PACKAGE,hash_file('sha256',$meta)))
        throw new RuntimeException('files');
    $m=json_decode(file_get_contents($meta),true,512,JSON_THROW_ON_ERROR);
    if (!is_file($payload)||realpath($payload)!==$payload||!hash_equals($m['zip'],hash_file('sha256',$payload)))
        throw new RuntimeException('files');
    return $m;
}

function folder_path(string $root,string $name): string {
    $path=$root;
    foreach (explode('/',$name) as $part) {
        if ($part===''||$part==='.'||$part==='..'||str_contains($part,'\\')) throw new RuntimeException('files');
        $path.='/'.$part;
        if (is_link($path)) throw new RuntimeException('files');
    }
    return $path;
}

function folder_write(string $path,string $bytes,int $mode=0644): void {
    $parent=dirname($path);
    if ((!is_dir($parent)&&!mkdir($parent,0755,true))||realpath($parent)!==$parent) throw new RuntimeException('files');
    $tmp=tempnam($parent,'.cms-');
    try {
        if (!$tmp||dirname($tmp)!==$parent||file_put_contents($tmp,$bytes)!==strlen($bytes)||!chmod($tmp,$mode)||!rename($tmp,$path))
            throw new RuntimeException('files');
        clearstatcache(true,$path);
        if (function_exists('opcache_invalidate')) @opcache_invalidate($path,true);
    } finally {if ($tmp&&is_file($tmp)) unlink($tmp);}
}

function folder_record(string $dir,string $name,array $value): void {
    folder_write($dir.'/'.$name.'.json',json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),0600);
}

function folder_read(string $dir,string $name): array {
    $path=folder_path($dir,$name.'.json');
    return is_file($path)?json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR):[];
}

function folder_hash(string $path): ?string {
    if (!file_exists($path)) return null;
    if (!is_file($path)||realpath($path)!==$path) throw new RuntimeException('files');
    return hash_file('sha256',$path);
}

function folder_runtime_files(array $m): array {
    return array_filter($m['files'],static fn($name)=>!str_starts_with($name,'update/'),ARRAY_FILTER_USE_KEY);
}
function folder_verify_external_update(string $site,array $m): void {
    $root=$site.'/update';
    if (!file_exists($root)&&!is_link($root)) return;
    if (realpath($root)!==$root||!is_dir($root)) throw new DomainException('update');
    $expected=array_filter($m['files'],static fn($name)=>str_starts_with($name,'update/'),ARRAY_FILTER_USE_KEY);
    if (!$expected) throw new DomainException('update');
    $found=[];$allowed=[];
    foreach($expected as $name=>$sha) {
        if (!preg_match('~^update/(?:\.htaccess|manifest\.json|(?:core|modules/[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*)/[0-9]{6}\.sql)$~D',$name)) throw new DomainException('update');
        for($parent=dirname($name);$parent!=='update';$parent=dirname($parent)) $allowed[$parent]=true;
    }
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $entry) {
        $path=$entry->getPathname();$name='update/'.substr($path,strlen($root)+1);
        if ($entry->isLink()||realpath($path)!==$path) throw new DomainException('update');
        if ($entry->isDir()) {if (!isset($allowed[$name])) throw new DomainException('update');continue;}
        if (!$entry->isFile()||!isset($expected[$name])||!hash_equals($expected[$name],hash_file('sha256',$path))) throw new DomainException('update');
        $found[$name]=true;
    }
    if (array_diff_key($expected,$found)) throw new DomainException('update');
}
function folder_plan(string $site,array $m,array $previous): array {
    folder_verify_external_update($site,$m);
    $changes=[];
    $known=$previous?:$m['prior'];
    foreach (array_keys($m['files']+$known) as $name) {
        if (str_starts_with($name,'install/')||str_starts_with($name,'update/')) continue;
        $path=folder_path($site,$name);$old=folder_hash($path);$new=$m['files'][$name]??null;
        $mutable=str_starts_with($name,'data/')&&!in_array($name,['data/.htaccess','data/layout.json'],true);
        if ($old===$new||($mutable&&($old!==null||$new===null))) continue;
        $allowed=(array)($known[$name]??[]);
        if ($old!==null&&$new!==null&&$allowed===[$new]) continue; // This release does not change the supplied file.
        if ($old!==null&&!in_array($old,$allowed,true)) throw new DomainException($name);
        $changes[$name]=['old'=>$old,'new'=>$new,'mode'=>$old===null?0644:fileperms($path)&0777];
    }
    return $changes;
}

function folder_overlay(string $site,string $backup,array $changes,bool $reverse=false): void {
    $zip=null;
    if (!$reverse) {
        if (!class_exists('ZipArchive')) throw new RuntimeException('zip_required');
        $zip=new ZipArchive();
        if ($zip->open(__DIR__.'/release.zip',ZipArchive::RDONLY)!==true) throw new RuntimeException('files');
    }
    try {
        foreach ($changes as $name=>$item) {
            $path=folder_path($site,$name);$actual=folder_hash($path);
            $dest=$item[$reverse?'old':'new'];$from=$item[$reverse?'new':'old'];
            if ($actual===$dest) continue;
            if ($actual!==$from) throw new DomainException($name);
            if ($dest===null) {
                if (!unlink($path)) throw new RuntimeException('files');
                if (function_exists('opcache_invalidate')) @opcache_invalidate($path,true);
            } else {
                $bytes=$reverse?file_get_contents($backup.'/'.hash('sha256',$name)):$zip->getFromName($name);
                if (!is_string($bytes)||hash('sha256',$bytes)!==$dest) throw new RuntimeException('files');
                folder_write($path,$bytes,$item['mode']);
            }
        }
    } finally {if ($zip!==null) $zip->close();}
}

function folder_dir(string $site,bool $create=false): ?string {
    $explicit=getenv('SKYBRIDGE_MAINTENANCE_DIR');
    if ($explicit==='') {if ($create) throw new RuntimeException('files');return null;}
    $external=dirname($site).'/.skybridge-'.basename($site);
    $internal=$site.'/data/private/folder-deployment';
    $paths=$explicit!==false&&$explicit!==''?[$explicit]:[$external,$internal];
    foreach ($paths as $dir) {
        if ($dir===''||$dir[0]!=='/'||is_link($dir)||($dir!==$internal&&($dir===$site||str_starts_with($dir,$site.'/')||str_starts_with($site,$dir.'/')))) throw new RuntimeException('files');
        if (!is_file($dir.'/deployment.json')) continue;
        if (realpath($dir)!==$dir||(fileperms($dir)&0077)!==0||(folder_read($dir,'deployment')['site']??null)!==$site) throw new RuntimeException('files');
        return $dir;
    }
    if (!$create) return null;
    // Older releases discover the private sibling. New sites also support a
    // private directory inside data on hosting with a read-only parent.
    $dir=$explicit!==false&&$explicit!==''?$explicit:(function_exists('sps_folder_offline')?$internal:$external);
    if (!is_dir($dir)&&!mkdir($dir,0700)&&!is_dir($dir)) throw new RuntimeException('files');
    if (realpath($dir)!==$dir||(fileperms($dir)&0077)!==0) throw new RuntimeException('files');
    foreach (['control','traffic'] as $name) {
        $path=folder_path($dir,$name.'.lock');
        $file=fopen($path,'c+b');if (!$file) throw new RuntimeException('files');fclose($file);
    }
    folder_record($dir,'deployment',['site'=>$site]);
    return $dir;
}

function folder_lock(string $dir,string $name) {
    $file=fopen(folder_path($dir,$name.'.lock'),'c+b');
    if (!$file||!flock($file,LOCK_EX|LOCK_NB)) {
        if ($file) fclose($file);
        throw new RuntimeException('busy');
    }
    return $file;
}

function folder_origin(): bool {
    $expected='https://'.strtolower($_SERVER['HTTP_HOST']??'');
    return strtolower($_SERVER['HTTP_ORIGIN']??'')===$expected;
}

function folder_cookie(string $name,string $token): void {
    setcookie('__Host-cms_folder_'.$name,$token,['expires'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
}



function folder_error(Throwable $e): void {
    $key=$e instanceof DomainException?'conflict':$e->getMessage();
    if (!in_array($key,['conflict','files','db','busy','empty','resume','zip_required','sqlite_backup'],true)) $key='files';
    error_log('CMS folder installer: '.get_class($e).' '.$e->getMessage());
    http_response_code($key==='busy'?409:422);
    folder_page($key,'',$e instanceof DomainException?$e->getMessage():'');
}

function folder_clean(string $site): void {
    $flag=__DIR__.'/.unpacking';
    if (($_SERVER['REQUEST_METHOD']??'GET')!=='POST') {
        $token=bin2hex(random_bytes(24));folder_cookie('setup',$token);
        folder_page('install',folder_form('install',$token));return;
    }
    $token=$_COOKIE['__Host-cms_folder_setup']??'';
    if (!folder_origin()||!is_string($token)||$token===''||!is_string($_POST['csrf']??null)||!hash_equals($token,$_POST['csrf'])||($_POST['folder']??'')!=='install') {http_response_code(403);return;}
    if (!class_exists('ZipArchive')) throw new RuntimeException('zip_required');
    $m=folder_files();
    $lock=folder_lock(__DIR__,'.unpack');
    try {
        if (!file_exists($flag)) {
            if (array_diff(scandir($site),['.','..','install','update','.well-known'])) throw new RuntimeException('empty');
            folder_verify_external_update($site,$m);
            folder_write($flag,SPS_FOLDER_PACKAGE,0600);
        }
        if (file_get_contents($flag)!==SPS_FOLDER_PACKAGE) throw new RuntimeException('files');
        $barrier="RewriteEngine On\nRewriteRule !^install(?:/|$) - [R=503,END]\nErrorDocument 503 default\n";
        $access=$site.'/.htaccess';
        $current=folder_hash($access);
        if ($current===null) folder_write($access,$barrier);
        elseif (!in_array($current,[hash('sha256',$barrier),$m['files']['.htaccess']],true)) throw new DomainException('.htaccess');
        $changes=[];
        foreach (folder_runtime_files($m) as $name=>$digest) $changes[$name]=['old'=>null,'new'=>$digest,'mode'=>0644];
        unset($changes['.htaccess']);
        folder_overlay($site,'',$changes);
        require_once $site.'/system/site-maintenance.php';
        $dir=folder_dir($site,true);
        folder_record($dir,'folder-baseline',['files'=>folder_runtime_files($m)]);
        folder_overlay($site,'',['.htaccess'=>['old'=>hash('sha256',$barrier),'new'=>$m['files']['.htaccess'],'mode'=>0644]]);
        unlink($flag);
    } finally {fclose($lock);}
    header('Location: /install/',true,303);
}

function folder_authorized(array $job): bool {
    $cookie=$_COOKIE['__Host-cms_folder_job']??null;
    return is_string($cookie)&&isset($job['secret'])&&hash_equals($job['secret'],hash('sha256',$cookie));
}

function folder_open_site(string $dir,array $job,bool $success,array $m): void {
    if ($success) {
        foreach (['.htaccess','folder.php','index.php','template.php'] as $name)
            $job['launchers'][$name]=folder_hash(__DIR__.'/'.$name);
        folder_record($dir,'folder-baseline',['files'=>folder_runtime_files($m)]);
        // A deployment which already used the optional scheduler can keep using it.
        if (is_file($dir.'/baseline.json')) folder_record($dir,'baseline',['sha'=>$m['zip'],'files'=>folder_runtime_files($m)]);
    }
    folder_record($dir,'update',$success?['phase'=>'accepted']:($job['previous']?:['phase'=>'rolled_back']));
    $job['phase']=$success?'done':'reverted';
    folder_record($dir,'folder-job',$job);
    $key=folder_path(dirname(__DIR__),'data/private/install-recovery.dat');
    if (is_file($key)&&!@unlink($key)) error_log('CMS folder installer: unused recovery file could not be removed');
}

function folder_stage_runtime(string $site,string $backup,array $meta,array $changes): void {
    $root=$backup.'/target';
    // Stage the actual post-update code and templates, including unchanged
    // locally installed extensions. Do not copy paths scheduled for removal
    // or replacement. Manifest discovery also checks owned template files.
    $isRuntime=static fn(string $name): bool=>str_starts_with($name,'system/')||
        str_starts_with($name,'modules/')||str_starts_with($name,'templates/');
    foreach(['system','modules','templates'] as $directory) {
        $live=folder_path($site,$directory);
        if(!is_dir($live)) continue;
        foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($live,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $file) {
            $name=substr($file->getPathname(),strlen($site)+1);
            if($file->isLink()) throw new RuntimeException('files');
            if($file->isDir()) continue;
            if(!$file->isFile()) throw new RuntimeException('files');
            if(isset($changes[$name])) continue;
            $bytes=file_get_contents(folder_path($site,$name));
            if(!is_string($bytes)) throw new RuntimeException('files');
            folder_write(folder_path($root,$name),$bytes);
        }
    }
    $files=[];
    foreach($changes as $name=>$item) {
        if($isRuntime($name)&&$item['new']!==null)
            $files[$name]=['old'=>null,'new'=>$item['new'],'mode'=>0644];
    }
    foreach($meta['files'] as $name=>$hash) if(str_starts_with($name,'update/'))
        $files[$name]=['old'=>null,'new'=>$hash,'mode'=>0644];
    folder_overlay($root,'',$files);
}

function folder_step_runtime(string $site,string $backup): void {
    if (!defined('DR')) define('DR',$site);
    if (!defined('SPS_FOLDER_LIVE_SITE')) define('SPS_FOLDER_LIVE_SITE',$site);
    require_once $backup.'/target/system/core/db-update.php';
}

function folder_restore_database(string $site,string $backup,array $job): void {
    $file=$backup.'/before.sqlite3';
    if (!hash_equals($job['restore_sha'],(string)folder_hash($file))) throw new RuntimeException('db');
    if (!class_exists('SQLite3')||!method_exists('SQLite3','backup')) throw new RuntimeException('sqlite_backup');
    $src=new SQLite3($file,SQLITE3_OPEN_READONLY);
    $dst=new SQLite3(folder_path($site,'data/private/core/site.sqlite3'),SQLITE3_OPEN_READWRITE);
    try {
        if (!$src->backup($dst)||$dst->querySingle('PRAGMA integrity_check')!=='ok') throw new RuntimeException('db');
    } finally {$dst->close();$src->close();}
}

// Remove only the known private migration tree, never arbitrary user paths.
function folder_remove_staged_update(string $backup,array $meta): void {
    $root=$backup.'/target/update';
    if (!file_exists($root)&&!is_link($root)) return;
    if (realpath($root)!==$root||!is_dir($root)) throw new RuntimeException('files');
    $expected=array_filter($meta['files'],static fn($name)=>str_starts_with($name,'update/'),ARRAY_FILTER_USE_KEY);
    $found=[];$dirs=[];
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $path=$entry->getPathname();
        if ($entry->isLink()||realpath($path)!==$path) throw new RuntimeException('files');
        if ($entry->isDir()) {$dirs[]=$path;continue;}
        $name='update/'.substr($path,strlen($root)+1);
        if (!$entry->isFile()||!isset($expected[$name])||!hash_equals($expected[$name],hash_file('sha256',$path))) throw new RuntimeException('files');
        $found[]=$path;
    }
    foreach($found as $path) if (!unlink($path)) throw new RuntimeException('files');
    foreach($dirs as $path) if (!rmdir($path)) throw new RuntimeException('files');
    if (!rmdir($root)) throw new RuntimeException('files');
}
function folder_auto_cleanup(string $site): bool {
    try {
        if (!defined('DR')) define('DR',$site);
        require_once $site.'/system/site-maintenance.php';
        require_once $site.'/system/private-storage.php';
        require_once $site.'/system/storage-atomic.php';
        require_once $site.'/system/admin-release.php';
        $target=sps_install_cleanup_target($site);
        if ($target===null) return !file_exists($site.'/install')&&!file_exists($site.'/update');
        if ($target['kind']!=='local') return false;
        sps_install_cleanup($site,$target['token']);
        return !file_exists($site.'/install')&&!file_exists($site.'/update');
    } catch(Throwable $e) {error_log('CMS accepted package cleanup pending: '.get_class($e));return false;}
}
function folder_work(string $site,string $dir): void {
    $control=folder_lock($dir,'control');$accepted=false;
    try {
        $job=folder_read($dir,'folder-job');
        if (!folder_authorized($job)||$job['package']!==SPS_FOLDER_PACKAGE) {http_response_code(403);return;}
        $phase=$job['phase'];
        if (in_array($phase,['done','reverted'],true)) {folder_page($phase);return;}
        if (($_SERVER['REQUEST_METHOD']??'GET')!=='POST') {
            folder_page($phase==='files'?'files_step':$phase,folder_form('continue',$job['csrf'],false,true,$phase),$phase==='migrate'&&empty($job['changed'])?folder_text('no_migrations'):'');return;
        }
        if (!folder_origin()||($_POST['folder']??'')!=='continue'||!is_string($_POST['csrf']??null)||!hash_equals($job['csrf'],$_POST['csrf'])) {http_response_code(403);return;}
        if (($_POST['phase']??null)!==$phase) {header('Location: /install/',true,303);return;}
        $traffic=folder_lock($dir,'traffic');
        $GLOBALS['sps_folder_traffic']=$traffic;
        try {
            $m=folder_files();$backup=$dir.'/folder-'.$job['id'];
            switch ($phase) {
                case 'queued':
                    $changes=folder_plan($site,$m,folder_read($dir,'folder-baseline')['files']??folder_read($dir,'baseline')['files']??[]);
                    if (!is_dir($backup)&&!mkdir($backup,0700)) throw new RuntimeException('files');
                    foreach ($changes as $name=>$item) {
                        if ($item['old']===null) continue;
                        $bytes=file_get_contents(folder_path($site,$name));
                        if (!is_string($bytes)||hash('sha256',$bytes)!==$item['old']) throw new DomainException($name);
                        folder_write($backup.'/'.hash('sha256',$name),$bytes,0600);
                    }
                    folder_stage_runtime($site,$backup,$m,$changes);
                    $job['changes']=$changes;$job['phase']='backup';
                    break;
                case 'backup':
                    folder_step_runtime($site,$backup);$db=cms_db_open_existing();$plan=cms_db_update_preflight();
                    $job['plan']=$plan['id'];$job['changed']=$plan['changed'];
                    if ($plan['changed']) {
                        if (!class_exists('SQLite3')||!method_exists('SQLite3','backup')) throw new RuntimeException('sqlite_backup');
                        $tmp=$backup.'/before.tmp';
                        if (is_file($tmp)) unlink($tmp);
                        $db->exec('VACUUM INTO '.$db->quote($tmp));
                        $snapshot=folder_readonly($tmp);cms_db_integrity($snapshot,true);
                        if (cms_db_update_plan($snapshot)['id']!==$plan['id']) throw new RuntimeException('db');
                        $snapshot=null;
                        if (!chmod($tmp,0600)||!rename($tmp,$backup.'/before.sqlite3')) throw new RuntimeException('files');
                        $job['restore_sha']=folder_hash($backup.'/before.sqlite3');
                    } else {
                        $job['checkpoint']=cms_db_checkpoint_create($db,$plan)['id'];
                    }
                    $job['phase']='migrate';break;
                case 'migrate':
                    folder_step_runtime($site,$backup);$plan=cms_db_update_preflight();
                    if ($plan['changed']) cms_db_apply_update(cms_db_open_existing(),$job['plan']);
                    if (cms_db_update_preflight()['changed']) throw new RuntimeException('db');
                    $job['phase']='files';break;
                case 'files':
                    folder_overlay($site,$backup,$job['changes']);
                    $job['phase']='finish';break;
                case 'finish':
                    if (!defined('DR')) define('DR',$site);
                    require_once $site.'/system/core/db-update.php';
                    if (cms_db_update_preflight()['changed']) throw new RuntimeException('db');
                    folder_remove_staged_update($backup,$m);
                    folder_open_site($dir,$job,true,$m);$accepted=true;break;
                case 'undo':
                    folder_overlay($site,$backup,$job['changes']??[],true);
                    if (isset($job['restore_sha'])) folder_restore_database($site,$backup,$job);
                    folder_open_site($dir,$job,false,[]);break;
                default: throw new RuntimeException('resume');
            }
            if (!in_array($phase,['finish','undo'],true)) folder_record($dir,'folder-job',$job);
        } catch (Throwable $e) {
            if ($phase==='undo') throw $e;
            error_log('CMS folder installer: '.$e->getMessage());
            $job['phase']='undo';
            $job['reason']=in_array($phase,['backup','migrate','finish'],true)?'db':'files';
            if ($e->getMessage()==='sqlite_backup') $job['reason']='sqlite_backup';
            folder_record($dir,'folder-job',$job);
        } finally {unset($GLOBALS['sps_folder_traffic']);fclose($traffic);}
    } finally {fclose($control);}
    $cleaned=$accepted&&folder_auto_cleanup($site);
    header('Location: '.($cleaned?'/':'/install/'),true,303);
}

// Recover an interrupted operation from another browser using the private hosting file.
function folder_recovery(string $site,string $dir): void {
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    if ($method==='GET') {
        $csrf=bin2hex(random_bytes(24));folder_cookie('recover',$csrf);
        $form=folder_recover_form($csrf);
        folder_page('resume',$form,'data/private/install-recovery.dat');return;
    }
    $csrf=$_COOKIE['__Host-cms_folder_recover']??null;
    if ($method!=='POST'||!folder_origin()||!is_string($csrf)||$csrf===''||!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])) {http_response_code(403);return;}
    $control=folder_lock($dir,'control');
    try {
        $job=folder_read($dir,'folder-job');$file=folder_path($site,'data/private/install-recovery.dat');
        $given=$_POST['key']??null;
        if ($job['package']!==SPS_FOLDER_PACKAGE||in_array($job['phase'],['done','reverted'],true)||!is_string($given)||!is_file($file)||!preg_match('/^[a-f0-9]{64}$/D',trim($given))||!hash_equals(trim(file_get_contents($file)),trim($given))) {http_response_code(403);return;}
        $key=bin2hex(random_bytes(32));$job['secret']=hash('sha256',$key);$job['csrf']=bin2hex(random_bytes(24));
        folder_write($file,bin2hex(random_bytes(32)),0600);
        folder_record($dir,'folder-job',$job);folder_cookie('job',$key);
        header('Location: /install/',true,303);
    } finally {fclose($control);}
}

function folder_readonly(string $file): PDO {
    $db=new PDO('sqlite:'.$file,null,null,[PDO::SQLITE_ATTR_OPEN_FLAGS=>PDO::SQLITE_OPEN_READONLY,
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA query_only=ON; PRAGMA trusted_schema=OFF; PRAGMA busy_timeout=1000');
    return $db;
}

function folder_entry(string $site): void {
    try {
        if (is_file(__DIR__.'/.unpacking')||!is_file($site.'/system/global.dat')) {folder_clean($site);exit;}
        $dir=folder_dir($site);
        $job=$dir?folder_read($dir,'folder-job'):[];
        if ($job&&($job['package']??'')===SPS_FOLDER_PACKAGE&&!in_array($job['phase'],['done','reverted'],true)&&($_GET['recover']??'')==='1') {
            folder_recovery($site,$dir);exit;
        }
        if ($job&&!in_array($job['phase'],['done','reverted'],true)&&($job['package']??'')===SPS_FOLDER_PACKAGE&&folder_authorized($job)) {folder_work($site,$dir);exit;}
        if ($job&&($job['package']??'')===SPS_FOLDER_PACKAGE&&$job['phase']==='reverted'&&folder_authorized($job)&&!isset($_GET['retry'])) {
            folder_page('reverted',folder_retry_link(),folder_text($job['reason']??'files'));exit;
        }
        // Read a populated database without running the live application's initialization.
        $file=folder_path($site,'data/private/core/site.sqlite3');
        if (is_file($file)) {
            $db=folder_readonly($file);
            $version=(int)$db->query('PRAGMA user_version')->fetchColumn();
            if ($version<SPS_FOLDER_BASE||$version>SPS_FOLDER_TARGET) {
                http_response_code(422);folder_page('unsupported','','SQLite '.$version.' → '.SPS_FOLDER_TARGET);exit;
            }
        }
    } catch (Throwable $e) {folder_error($e);exit;}
}

// Called only after primary-origin owner authentication. Detach the finished package
// in one rename before removing it, so a failed precondition leaves the wizard usable.
function folder_completed(string $dir): void {
    $site=dirname(__DIR__);
    // The accepted transaction already authorized cleanup. Repeat GET/POST
    // can finish an interrupted detachment without rerunning the update.
    if (folder_auto_cleanup($site)) {header('Location: /',true,303);return;}
    if (is_file($site.'/system/install-cleanup.php')&&is_file($site.'/vid/update.php')) {
        require_once $site.'/system/admin-release.php';
        $target=sps_install_cleanup_target($site);
        $form=$target&&$target['kind']!=='host'?folder_panel_cleanup_form($target['token'],$_SESSION['csrf']):'';
        folder_page('done',$form);return;
    }
    if ($_SERVER['REQUEST_METHOD']!=='POST'||($_POST['folder']??'')!=='cleanup') {
        folder_page('done',folder_form('cleanup',$_SESSION['csrf']));return;
    }
    sps_admin_post();
    $lock=folder_lock($dir,'control');
    try {
        $job=folder_read($dir,'folder-job');
        if (($job['package']??null)!==SPS_FOLDER_PACKAGE||($job['phase']??null)!=='done'
            ||(folder_read($dir,'update')['phase']??null)!=='accepted'||is_file($dir.'/update-request.json')) {
            http_response_code(409);folder_page('busy');return;
        }
        $names=['.htaccess','folder.php','index.php','release.json','release.zip','template.php'];
        if (($job['kind']??'')==='install'&&is_file(__DIR__.'/.unpack.lock')&&filesize(__DIR__.'/.unpack.lock')===0)
            array_splice($names,1,0,['.unpack.lock']);
        $found=array_values(array_diff(scandir(__DIR__),['.','..']));
        $dest=$dir.'/removed-install-'.bin2hex(random_bytes(12));
        if ($found!==$names) {http_response_code(409);folder_page('cleanup_blocked');return;}
        foreach($names as $n) if (realpath(__DIR__.'/'.$n)!==__DIR__.'/'.$n||!is_file(__DIR__.'/'.$n)) {
            http_response_code(409);folder_page('cleanup_blocked');return;
        }
        folder_files();
        if (!@rename(__DIR__,$dest)) {http_response_code(409);folder_page('cleanup_blocked');return;}
        foreach($names as $n) {
            if (function_exists('opcache_invalidate')) @opcache_invalidate(__DIR__.'/'.$n,true);
            if (!@unlink($dest.'/'.$n)) error_log('CMS folder installer: private package cleanup pending');
        }
        if (!@rmdir($dest)) {http_response_code(409);folder_page('cleanup_partial');return;}
        folder_page('cleared');
    } finally {fclose($lock);}
}

function folder_owner(string $site): void {
    try {
        $m=folder_files();$dir=folder_dir($site);$job=$dir?folder_read($dir,'folder-job'):[];
        if (($job['package']??'')===SPS_FOLDER_PACKAGE&&($job['phase']??'')==='done') {folder_completed($dir);return;}
        $post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
        if ($post) sps_admin_post();
        $checked=false;
        if ($post&&in_array($_POST['folder']??'',['check','apply'],true)) {
            require_once $site.'/system/core/db-update.php';
            $file=folder_path($site,'data/private/core/site.sqlite3');
            if (!is_file($file)||(fileperms($file)&0077)!==0) throw new RuntimeException('db');
            $db=folder_readonly($file);
            $version=(int)$db->query('PRAGMA user_version')->fetchColumn();
            if ($version<$m['base']||$version>$m['target']) {
                http_response_code(422);folder_page('unsupported','','SQLite '.$version.' → '.$m['target']);return;
            }
            try {
                cms_db_require_version($db);$db->beginTransaction();
                try {$plan=cms_db_update_plan($db);} finally {$db->rollBack();}
            } catch (Throwable $e) {throw new RuntimeException('db',0,$e);}
            if (!function_exists('sps_maintenance_gate')||!is_writable($site.'/system')) {
                unset($_SESSION['folder_check']);
                folder_page('managed','','SQLite '.$version.' → '.$m['target']);return;
            }
            if (!$job||in_array($job['phase'],['done','reverted'],true))
                folder_plan($site,$m,$dir?(folder_read($dir,'folder-baseline')['files']??folder_read($dir,'baseline')['files']??[]):[]);
            $checked=true;
            if ($_POST['folder']==='check') $_SESSION['folder_check']=SPS_FOLDER_PACKAGE;
            if ($_POST['folder']==='apply') {
                if (!class_exists('ZipArchive')) throw new RuntimeException('zip_required');
                if (!empty($plan['changed'])&&(!class_exists('SQLite3')||!method_exists('SQLite3','backup'))) throw new RuntimeException('sqlite_backup');
                if (($_SESSION['folder_check']??'')!==SPS_FOLDER_PACKAGE||!sps_admin_password_verify($_POST['password']??null,$GLOBALS['Config']->adminPassword)) {http_response_code(403);return;}
                $dir=folder_dir($site,true);$control=folder_lock($dir,'control');
                try {
                    $job=folder_read($dir,'folder-job');$previous=folder_read($dir,'update');
                    if (!$job||in_array($job['phase'],['done','reverted'],true)) {
                        if (is_file($dir.'/update-request.json')||in_array($previous['phase']??'',['trial','switching','accepting','reverting'],true)) throw new RuntimeException('busy');
                        $job=['id'=>bin2hex(random_bytes(16)),'phase'=>'queued','package'=>SPS_FOLDER_PACKAGE,'previous'=>$previous];
                    } elseif ($job['package']!==SPS_FOLDER_PACKAGE) throw new RuntimeException('busy');
                    $secret=bin2hex(random_bytes(32));$job['secret']=hash('sha256',$secret);$job['csrf']=bin2hex(random_bytes(24));
                    folder_write(folder_path($site,'data/private/install-recovery.dat'),bin2hex(random_bytes(32)),0600);
                    folder_record($dir,'folder-job',$job);folder_cookie('job',$secret);
                    folder_record($dir,'update',['phase'=>'trial','deadline'=>PHP_INT_MAX,'ticket'=>$job['id']]);
                } finally {fclose($control);}
                header('Location: /install/',true,303);return;
            }
        }
        folder_page($checked?'checked':'title',folder_form($checked?'apply':'check',$_SESSION['csrf'],$checked),$checked?'SQLite '.$plan['from'].' → '.$m['target'].' · '.$m['version']:$m['version']);
    } catch (Throwable $e) {folder_error($e);}
}
