<?php
require_once __DIR__.'/site-origin.php';
require_once __DIR__.'/core/owner.php';
require_once __DIR__.'/core/site-builder.php';

// The short web form uses the same server-owned defaults and transaction as the full builder.
function sps_install_profile_plan(array $builder,array $input,string $language): array {
    $profiles=$input['profiles']??[];
    if (($input['profiles_complete']??null)!=='1'||!is_array($profiles)||!array_is_list($profiles))
        throw new InvalidArgumentException('Incomplete installation form.');
    $rows=[];
    foreach ($profiles as $preset) {
        if (!is_string($preset)||!isset($builder['presets'][$preset])||isset($rows['new-'.$preset]))
            throw new InvalidArgumentException('Invalid installation profile.');
        $key='new-'.$preset;
        $rows[$key]=array_replace($builder['rows'][$key],['active'=>1,'locale'=>$language,'title'=>cms_t('ctype_'.$preset,$language)]);
    }
    return ['sections'=>$rows,'sections_complete'=>'1'];
}

// A preconfigured landing page may already contain editorial work.
function sps_install_home_language(PDO $db,string $language): void {
    if ($language==='ru') return;
    $seed=cms_page_seed();
    $title=cms_t('settings_homepage',$language);
    $body=json_decode($seed['body_json'],true,32,JSON_THROW_ON_ERROR);
    $body['source_html']='<p>'.cms_h(cms_t('setup_home_ready',$language)).'</p>';
    cms_revision_record_reserve_inside($db,'page');
    if (cms_query($db,'SELECT 1 FROM core_page_document_rows WHERE uid=? AND slug=? AND revision=1 AND name=? AND title=? AND body_json=?',
        [$seed['uid'],$seed['slug'],$seed['name'],$seed['title'],$seed['body_json']])->fetchColumn()!==false)
        cms_page_store_inside($db,$seed['uid'],1,['name'=>cms_h($title),'title'=>cms_h($title),'body_json'=>json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'modified'=>time()]);
}

function sps_install_site(string $site,string $title,string $email,string $origin,string $password,?array $sections=null,?array $demo=null): void {
    if ($site!==(defined('DR')?DR:dirname(__DIR__))||realpath($site)!==$site) throw new InvalidArgumentException('Invalid site root.');
    $title=trim($title);$email=cms_account_email(trim($email));
    if ($title===''||!preg_match('//u',$title)||preg_match('/[\x00-\x1f\x7f]/',$title)) throw new InvalidArgumentException('Invalid site name.');
    $origin=sps_site_primary_choice('',sps_site_origin_from_server([],$origin));
    if (!str_starts_with(strtolower($origin),'https://')) throw new InvalidArgumentException('HTTPS required.');
    if (!sps_site_is_generic($site)) throw new DomainException('Clean installation required.');
    $configured=sps_site_origin_configured($site);
    if ($configured!==''&&$configured!==$origin) throw new DomainException('Installation primary origin does not match deployment.');
    sps_storage_assert_layout();
    $lock=sps_storage_lock(sps_data_path('config/setup.lock'),true);$createdImages=[];
    try {
        $db=cms_db();
        cms_transaction($db,static function(PDO $db) use($title,$email,$origin,$password,$sections,$demo,&$createdImages) {
            if (cms_owner_row($db)!==null||(int)$db->query('SELECT count(*) FROM core_accounts')->fetchColumn()!==0)
                throw new DomainException('Site already contains accounts.');
            $config=cms_site_config($db);
            cms_owner_create_inside($db,$email,$password);
            $owner=cms_owner_row($db);
            $config['header']=htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
            $config['adminEmail']=$owner['email'];$config['adminPassword']=$owner['password_hash'];
            $config['adminRecoveryHash']='';$config['salt']=bin2hex(random_bytes(32));
            $config['ticketSalt']=bin2hex(random_bytes(32));$config['protocol']='https';$config['httpsRule']=1;
            if (array_key_exists('site_language',$sections??[])) {
                $language=cms_ui_language($sections['site_language']);
                sps_install_home_language($db,$language);
                sps_storage_json_write(sps_data_path('config/languages.json'),['default'=>$language,'digest'=>$language]);
            }
            if ($demo!==null) {
                require_once __DIR__.'/install-demo.php';
                $sections=sps_install_demo_plan(cms_site_builder_model(null,$origin),$demo,$sections['site_language']??'ru');
            }
            $pages=$sections!==null?cms_site_builder_apply_inside($db,$sections,cms_origin_normalize($origin)):[];
            if ($demo!==null) sps_install_demo_fill($db,$demo,$pages,(int)$owner['id'],$createdImages,$origin);
            $profile=sps_site_profile_record();$profile['origin']=$origin;
            sps_storage_json_write(sps_data_path('config/site-profile.json'),$profile);
            cms_site_config_write_inside($db,$config);
        });
    } catch(Throwable $e) {
        foreach($createdImages as $createdImage) if (is_file($createdImage)&&!is_link($createdImage)) unlink($createdImage);
        throw $e;
    } finally {fclose($lock);}
}
