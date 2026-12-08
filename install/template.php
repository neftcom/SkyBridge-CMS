<?php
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

function folder_view_page(string $message,string $form,string $detail,bool $hasPanel,bool $panel): void {
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>SkyBridge CMS</title><style>body{font:1.05rem/1.5 system-ui;color:#172734;background:#f5f7f8;margin:0}main{max-width:42rem;margin:1rem auto;background:white;padding:2rem;border-radius:12px}button,input{font:inherit;padding:.45rem;margin:.4rem 0}label{display:block}button{cursor:pointer}nav,.steps{display:flex;flex-wrap:wrap;gap:.55rem 1rem;margin:1rem 0}nav a{padding:.45rem;color:#204e75}.steps{padding-left:1.6rem;column-gap:2rem}.steps [aria-current]{font-weight:700;text-decoration:underline}a:focus-visible,button:focus-visible{outline:3px solid #24569a}</style><main><h1>'.folder_h(folder_text('title')).'</h1><p role="status">'.folder_h(folder_text($message)).'</p>';
    if ($detail!=='') echo '<p><code>'.folder_h($detail).'</code></p>';
    if ($panel) {
        $active=array_search($message,['title','queued','backup','migrate','files_step','finish','done'],true);
        if ($active!==false||$message==='checked') {
            echo '<ol class="steps">';
            foreach (['check','backup','migrate','files_step','finish'] as $n=>$label) {
                $current=match($message){'title','queued','checked'=>0,'backup'=>1,'migrate'=>2,'files_step'=>3,'finish'=>4,default=>5};
                echo '<li'.($n===$current?' aria-current="step"':'').'>'.folder_h(folder_text($label)).'</li>';
            }
            echo '</ol>';
        }
    }
    echo $form.'<nav>';
    if ($message!=='cleared') echo '<a href="/install/">'.folder_h(folder_text('retry')).'</a> ';
    if ($message==='installed') echo '<a target="_top" href="/vid/update.php">'.folder_h(folder_text('panel')).'</a> ';
    elseif ($hasPanel) echo '<a target="_top" href="/vid/update.php">'.folder_h(folder_text('panel')).'</a> ';
    echo '<a target="_top" href="/">'.folder_h(folder_text('home')) .'</a></nav></main>';
}

function folder_panel_cleanup_form(string $package,string $csrf): string {
    return '<form method="post" target="_top" action="/vid/update.php"><input type="hidden" name="release" value="cleanup"><input type="hidden" name="package" value="'.folder_h($package).'"><input type="hidden" name="csrf" value="'.folder_h($csrf).'"><button>'.folder_h(folder_text('cleanup')).'</button></form>';
}

function folder_form(string $action,string $token,bool $password=false,bool $automatic=false,string $phase=''): string {
    $input=$password?'<label>'.folder_h(folder_text('password')).' <input type="password" name="password" autocomplete="current-password" required></label>':'';
    return '<form method="post" action="/install/" id="next"><input type="hidden" name="folder" value="'.$action.'"><input type="hidden" name="csrf" value="'.folder_h($token).'">'.$input.'<input type="hidden" name="phase" value="'.folder_h($phase).'"><button>'.folder_h(folder_text($action)).'</button></form>'.
        ($automatic?'<script>document.getElementById("next").requestSubmit()</script>':'');
}

function folder_recover_form(string $csrf): string {
    return '<form method="post"><input type="hidden" name="csrf" value="'.folder_h($csrf).'"><label>'.folder_h(folder_text('recover')).' <input name="key" type="password" required></label><button>'.folder_h(folder_text('continue')).'</button></form>';
}
function folder_retry_link(): string {return '<a href="/install/?retry=1">'.folder_h(folder_text('check')).'</a>';}
