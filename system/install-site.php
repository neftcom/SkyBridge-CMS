<?php
require_once __DIR__.'/site-origin.php';
require_once __DIR__.'/storage-atomic.php';
require_once __DIR__.'/private-storage.php';
require_once __DIR__.'/admin-credentials.php';

// One-time initialization of the distributed neutral seed. No live CMS
// bootstrap, no default password, no network requests and no copied secrets.
function sps_install_site(string $site,string $title,string $email,string $origin,string $password): void {
    if (realpath($site)!==$site || !is_dir($site)) throw new InvalidArgumentException('Некорректный корень сайта.');
    $title=trim($title);$email=trim($email);
    if ($title==='' || strlen($title)>480 || !preg_match('//u',$title) || preg_match('/[\x00-\x1f\x7f]/',$title))
        throw new InvalidArgumentException('Укажите название сайта.');
    if (strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL))
        throw new InvalidArgumentException('Укажите email администратора.');
    if (trim($origin)==='') throw new InvalidArgumentException('Укажите HTTPS-адрес сайта.');
    $origin=sps_site_origin_from_server([],$origin);
    if (!str_starts_with(strtolower($origin),'https://')) throw new InvalidArgumentException('Для установки требуется HTTPS.');
    if (!sps_admin_password_valid($password) || strlen($password)<12)
        throw new InvalidArgumentException('Пароль: от 12 до 72 байт, без нулевых символов.');
    $layout=sps_storage_json_read(sps_data_path('layout.json',$site));
    if (($layout['schema'] ?? '')!=='sps.storage' || ($layout['version'] ?? null)!==2 || !sps_site_is_generic($site))
        throw new RuntimeException('Команда предназначена только для чистой универсальной установки.');
    $configPath=sps_data_path('config/config.dat',$site);
    $profilePath=sps_data_path('config/site-profile.json',$site);
    $lock=sps_storage_lock($configPath.'.lock',true);
    try {
        $raw=sps_record_read_bytes($configPath);
        $config=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($config) || ($config['template'] ?? null)!=='base-minimal'
            || ($config['adminPassword'] ?? null)!=='' || ($config['salt'] ?? null)!==''
            || ($config['ticketSalt'] ?? null)!=='' || !empty($config['adminRecoveryHash']))
            throw new RuntimeException('Сайт уже настроен. Команда не заменяет учетные данные.');
        $profile=sps_site_profile_record($site);
        $profileRaw=sps_record_read_bytes($profilePath);
        // The script must run as the account that owns and operates the site.
        sps_private_mkdir(sps_data_path('private',$site));
        sps_private_mkdir(sps_data_path('backups',$site));
        $config['header']=htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $config['adminEmail']=$email;
        $config['adminPassword']=password_hash($password,PASSWORD_DEFAULT);
        $config['adminRecoveryHash']='';
        $config['salt']=bin2hex(random_bytes(32));
        $config['ticketSalt']=bin2hex(random_bytes(32));
        $config['protocol']='https';$config['httpsRule']=1;
        $profile['origin']=$origin;
        sps_storage_write_batch([
            $profilePath=>json_encode($profile,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
            $configPath=>json_encode($config,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)
        ],[$profilePath=>$profileRaw,$configPath=>$raw]);
    } finally {fclose($lock);}
}
