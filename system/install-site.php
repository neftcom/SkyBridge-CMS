<?php
require_once __DIR__.'/site-origin.php';
require_once __DIR__.'/core/owner.php';
require_once __DIR__.'/core/site-builder.php';

function sps_install_site(string $site,string $title,string $email,string $origin,string $password,?array $sections=null): void {
    if ($site!==(defined('DR')?DR:dirname(__DIR__))||realpath($site)!==$site) throw new InvalidArgumentException('Invalid site root.');
    $title=trim($title);$email=cms_account_email(trim($email));
    if ($title===''||!preg_match('//u',$title)||preg_match('/[\x00-\x1f\x7f]/',$title)) throw new InvalidArgumentException('Invalid site name.');
    $origin=sps_site_primary_choice('',sps_site_origin_from_server([],$origin));
    if (!str_starts_with(strtolower($origin),'https://')) throw new InvalidArgumentException('HTTPS required.');
    if (!sps_site_is_generic($site)) throw new DomainException('Clean installation required.');
    $configured=sps_site_origin_configured($site);
    if ($configured!==''&&$configured!==$origin) throw new DomainException('Installation primary origin does not match deployment.');
    sps_storage_assert_layout();
    $lock=sps_storage_lock(sps_data_path('config/setup.lock'),true);
    try {
        $db=cms_db();
        cms_transaction($db,static function(PDO $db) use($title,$email,$origin,$password,$sections) {
            if (cms_owner_row($db)!==null||(int)$db->query('SELECT count(*) FROM core_accounts')->fetchColumn()!==0)
                throw new DomainException('Site already contains accounts.');
            $config=cms_site_config($db);
            cms_owner_create_inside($db,$email,$password);
            $owner=cms_owner_row($db);
            $config['header']=htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
            $config['adminEmail']=$owner['email'];$config['adminPassword']=$owner['password_hash'];
            $config['adminRecoveryHash']='';$config['salt']=bin2hex(random_bytes(32));
            $config['ticketSalt']=bin2hex(random_bytes(32));$config['protocol']='https';$config['httpsRule']=1;
            if ($sections!==null) cms_site_builder_apply_inside($db,$sections,cms_origin_normalize($origin));
            $profile=sps_site_profile_record();$profile['origin']=$origin;
            sps_storage_json_write(sps_data_path('config/site-profile.json'),$profile);
            cms_site_config_write_inside($db,$config);
        });
    } finally {fclose($lock);}
}
