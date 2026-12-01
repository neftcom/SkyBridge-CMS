<?php
// The launcher and payload are placed by the owner through the hosting file manager.
if (!defined('SPS_FOLDER_PACKAGE')) {http_response_code(404);exit;}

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
        'cleanup'=>['Очистить папку install','Clear the install folder','Installationsordner leeren','Nettoyer le dossier install','Svuota la cartella install','Ачысціць папку install'],
        'cleared'=>['Обновление завершено. Папка install очищена.','Update complete. The install folder was cleared.','Aktualisierung abgeschlossen. Der Installationsordner wurde geleert.','Mise à jour terminée. Le dossier install a été nettoyé.','Aggiornamento completato. La cartella install è stata svuotata.','Абнаўленне завершана. Папка install ачышчана.'],
        'cleanup_blocked'=>['Обновление завершено. Проверьте содержимое папки install и удалите комплект через файловый менеджер хостинга.','Update complete. Review the install folder and remove the package with the hosting file manager.','Aktualisierung abgeschlossen. Prüfen und entfernen Sie das Paket im Dateimanager.','Mise à jour terminée. Vérifiez le dossier install et retirez le paquet avec le gestionnaire de fichiers.','Aggiornamento completato. Verifica e rimuovi il pacchetto dal gestore file.','Абнаўленне завершана. Праверце папку install і выдаліце камплект праз файлавы менеджар.'],
        'recover'=>['Код восстановления','Recovery code','Wiederherstellungscode','Code de récupération','Codice di recupero','Код аднаўлення'],
        'working'=>['Применяется обновление','Updating the site','Aktualisierung läuft','Mise à jour en cours','Aggiornamento in corso','Ідзе абнаўленне'],
        'installed'=>['Установка завершена. Удалите папку install через файловый менеджер хостинга.','Installation complete. Delete the install folder.','Installation abgeschlossen. Löschen Sie den Ordner install.','Installation terminée. Supprimez le dossier install.','Installazione completata. Elimina la cartella install.','Усталяванне скончана. Выдаліце папку install.'],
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
    header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store');
    header('Referrer-Policy: strict-origin');header('X-Robots-Tag: noindex');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>SkyBridge CMS</title><style>body{font:1.05rem/1.5 system-ui;color:#172734;background:#f5f7f8;margin:0}main{max-width:36rem;margin:10vh auto;background:white;padding:2rem;border-radius:12px}button,input{font:inherit;padding:.45rem;margin:.4rem 0}label{display:block}button{cursor:pointer}</style><main><h1>'.folder_h(folder_text('title')).'</h1><p role="status">'.folder_h(folder_text($message)).'</p>';
    if ($detail!=='') echo '<p><code>'.folder_h($detail).'</code></p>';
    echo $form.'<p><a href="/">'.folder_h(folder_text('home')).'</a></p></main>';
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

function folder_plan(string $site,array $m,array $previous): array {
    $changes=[];
    $known=$previous?:$m['prior'];
    foreach (array_keys($m['files']+$known) as $name) {
        if (str_starts_with($name,'install/')) continue;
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
    $zip=new ZipArchive();
    if (!$reverse&&$zip->open(__DIR__.'/release.zip',ZipArchive::RDONLY)!==true) throw new RuntimeException('files');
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
    } finally {if (!$reverse) $zip->close();}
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

function folder_form(string $action,string $token,bool $password=false,bool $automatic=false): string {
    $input=$password?'<label>'.folder_h(folder_text('password')).' <input type="password" name="password" autocomplete="current-password" required></label>':'';
    return '<form method="post" action="/install/" id="next"><input type="hidden" name="folder" value="'.$action.'"><input type="hidden" name="csrf" value="'.folder_h($token).'">'.$input.'<button>'.folder_h(folder_text($action)).'</button></form>'.
        ($automatic?'<script>document.getElementById("next").requestSubmit()</script>':'');
}

function folder_error(Throwable $e): void {
    $key=$e instanceof DomainException?'conflict':$e->getMessage();
    if (!in_array($key,['conflict','files','db','busy','empty','resume'],true)) $key='files';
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
    $m=folder_files();
    $lock=folder_lock(__DIR__,'.unpack');
    try {
        if (!file_exists($flag)) {
            if (array_diff(scandir($site),['.','..','install','.well-known'])) throw new RuntimeException('empty');
            folder_write($flag,SPS_FOLDER_PACKAGE,0600);
        }
        if (file_get_contents($flag)!==SPS_FOLDER_PACKAGE) throw new RuntimeException('files');
        $barrier="RewriteEngine On\nRewriteRule !^install(?:/|$) - [R=503,END]\nErrorDocument 503 default\n";
        $access=$site.'/.htaccess';
        $current=folder_hash($access);
        if ($current===null) folder_write($access,$barrier);
        elseif (!in_array($current,[hash('sha256',$barrier),$m['files']['.htaccess']],true)) throw new DomainException('.htaccess');
        $changes=[];
        foreach ($m['files'] as $name=>$digest) $changes[$name]=['old'=>null,'new'=>$digest,'mode'=>0644];
        unset($changes['.htaccess']);
        folder_overlay($site,'',$changes);
        require_once $site.'/system/site-maintenance.php';
        $dir=folder_dir($site,true);
        folder_record($dir,'folder-baseline',['files'=>$m['files']]);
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
        folder_record($dir,'folder-baseline',['files'=>$m['files']]);
        // A deployment which already used the optional scheduler can keep using it.
        if (is_file($dir.'/baseline.json')) folder_record($dir,'baseline',['sha'=>$m['zip'],'files'=>$m['files']]);
    }
    folder_record($dir,'update',$success?['phase'=>'accepted']:($job['previous']?:['phase'=>'rolled_back']));
    $job['phase']=$success?'done':'reverted';
    folder_record($dir,'folder-job',$job);
    $key=folder_path(dirname(__DIR__),'data/private/install-recovery.dat');
    if (is_file($key)&&!@unlink($key)) error_log('CMS folder installer: unused recovery file could not be removed');
}

function folder_work(string $site,string $dir): void {
    $control=folder_lock($dir,'control');
    try {
        $job=folder_read($dir,'folder-job');
        if (!folder_authorized($job)||$job['package']!==SPS_FOLDER_PACKAGE) {http_response_code(403);return;}
        if (in_array($job['phase'],['done','reverted'],true)) {folder_page($job['phase']);return;}
        if (($_SERVER['REQUEST_METHOD']??'GET')!=='POST') {
            folder_page('working',folder_form('continue',$job['csrf'],false,true));return;
        }
        if (!folder_origin()||($_POST['folder']??'')!=='continue'||!is_string($_POST['csrf']??null)||!hash_equals($job['csrf'],$_POST['csrf'])) {http_response_code(403);return;}
        $traffic=folder_lock($dir,'traffic');
        $GLOBALS['sps_folder_traffic']=$traffic;
        try {
            $m=folder_files();
            $backup=$dir.'/folder-'. $job['id'];
            if ($job['phase']==='undo') {
                folder_overlay($site,$backup,$job['changes']??[],true);
                folder_open_site($dir,$job,false,[]);folder_page('reverted');return;
            }
            if ($job['phase']==='queued') {
                // Both the previous and current bootstrap recognize this fence.
                folder_record($dir,'update',['phase'=>'trial','deadline'=>PHP_INT_MAX,'ticket'=>$job['id']]);
                $changes=folder_plan($site,$m,folder_read($dir,'folder-baseline')['files']??folder_read($dir,'baseline')['files']??[]);
                if (!is_dir($backup)&&!mkdir($backup,0700)) throw new RuntimeException('files');
                foreach ($changes as $name=>$item) {
                    if ($item['old']===null) continue;
                    $bytes=file_get_contents(folder_path($site,$name));
                    if (!is_string($bytes)||hash('sha256',$bytes)!==$item['old']) throw new DomainException($name);
                    folder_write($backup.'/'.hash('sha256',$name),$bytes,0600);
                }
                $job['changes']=$changes;$job['phase']='files';folder_record($dir,'folder-job',$job);
            }
            if ($job['phase']==='files') {
                folder_overlay($site,$backup,$job['changes']);
                $job['phase']='database';folder_record($dir,'folder-job',$job);
            }
            if ($job['phase']==='database') {
                if (!defined('DR')) define('DR',$site);
                require_once $site.'/system/core/db-update.php';
                $plan=cms_db_update_preflight();
                // The database API uses a transaction and a checkpoint when migrations are pending.
                // Persist the plan before a possible commit; a retry checks the real schema.
                $job['plan']=$plan['id'];$job['phase']='migrate';folder_record($dir,'folder-job',$job);
            }
            if ($job['phase']==='migrate') {
                if (!defined('DR')) define('DR',$site);
                require_once $site.'/system/core/db-update.php';
                $plan=cms_db_update_preflight();
                if ($plan['changed']) cms_db_apply_update(cms_db_open_existing(),$plan['id']);
                if (cms_db_update_preflight()['changed']) throw new RuntimeException('db');
                $job['phase']='finish';folder_record($dir,'folder-job',$job);
            }
            if ($job['phase']==='finish') folder_open_site($dir,$job,true,$m);
            header('Location: /install/',true,303);
        } catch (Throwable $e) {
            $databaseFailure=in_array($job['phase'],['database','migrate'],true);
            if ($job['phase']==='migrate'&&isset($job['plan'])) {
                // A failed transaction with the original plan intact may return to the old files.
                try {
                    $unchanged=cms_db_update_preflight();
                    if ($unchanged['changed']&&$unchanged['id']===$job['plan']) $job['phase']='undo';
                } catch (Throwable $unverified) {error_log('CMS folder installer: database requires verification');}
            }
            if (in_array($job['phase'],['queued','files','database','undo'],true)) {
                $job['phase']='undo';folder_record($dir,'folder-job',$job);
                folder_overlay($site,$dir.'/folder-'.$job['id'],$job['changes']??[],true);
                folder_open_site($dir,$job,false,[]);
                if ($databaseFailure) {
                    error_log('CMS folder installer: '.$e->getMessage());
                    http_response_code(422);folder_page('db','<p>'.folder_h(folder_text('reverted')).'</p>');return;
                }
            }
            throw $e;
        } finally {unset($GLOBALS['sps_folder_traffic']);fclose($traffic);}
    } finally {fclose($control);}
}

// Recover an interrupted operation from another browser using the private hosting file.
function folder_recovery(string $site,string $dir): void {
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    if ($method==='GET') {
        $csrf=bin2hex(random_bytes(24));folder_cookie('recover',$csrf);
        $form='<form method="post"><input type="hidden" name="csrf" value="'.folder_h($csrf).'"><label>'.folder_h(folder_text('recover')).' <input name="key" type="password" required></label><button>'.folder_h(folder_text('continue')).'</button></form>';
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
        $names=['.htaccess','folder.php','index.php','release.json','release.zip'];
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
        @rmdir($dest);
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
