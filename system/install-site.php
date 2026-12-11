<?php
require_once __DIR__.'/site-origin.php';
require_once __DIR__.'/core/owner.php';
require_once __DIR__.'/core/site-builder.php';
require_once __DIR__.'/site-templates.php';
require_once __DIR__.'/core/theme-setup.php';
require_once __DIR__.'/database/adapter.php';
require_once __DIR__.'/install-localization.php';

// The same constructor handles theme recipes and manual setup.
function sps_install_profile_model(array $builder,string $language,bool $selected,array $config): array {
    if(array_diff_key($config['profiles'],$builder['presets'])) throw new RuntimeException('Invalid starter sections.');
    foreach($builder['rows'] as &$row) {$row['locale']=$language;$row['active']=0;}
    unset($row);
    $addresses=[];
    foreach ($config['profiles'] as $preset=>$profile) {
        $key='new-'.$preset;$title=$profile['titles'][$language]??$profile['titles']['en'];
        $address=cms_structure_address_parse($profile['address'],$builder['primary']);
        if (!isset($builder['rows'][$key],$builder['views'][$profile['view']])||!is_string($title)||trim($title)===''
            ||$address['origin']!==cms_origin_normalize($builder['primary'])||$address['path']==='/'||isset($addresses[$address['path']])
            ||!in_array($profile['allow_create'],[0,1],true))
            throw new RuntimeException('Invalid starter profile.');
        $addresses[$address['path']]=true;
        $builder['presets'][$preset]=$title;
        $builder['rows'][$key]=array_replace($builder['rows'][$key],[
            'title'=>$title,'address'=>$address['path'],'locale'=>$language,'view'=>$profile['view'],
            'active'=>$selected?1:0,'allow_create'=>$profile['allow_create'],'moderated'=>1,'submit_moderated'=>1
        ]);
    }
    return $builder;
}

// The short web form uses the same server-owned defaults and transaction as the full builder.
function sps_install_profile_plan(array $builder,array $input,string $language,array $config): array {
    $profiles=$input['profiles']??[];
    if (($input['profiles_complete']??null)!=='1'||!is_array($profiles)||!array_is_list($profiles))
        throw new InvalidArgumentException('Incomplete installation form.');
    $builder=sps_install_profile_model($builder,$language,false,$config);
    $rows=[];
    foreach ($profiles as $preset) {
        if (!is_string($preset)||!isset($builder['presets'][$preset])||isset($rows['new-'.$preset]))
            throw new InvalidArgumentException('Invalid installation profile.');
        $key='new-'.$preset;
        $rows[$key]=array_replace($builder['rows'][$key],['active'=>1]);
    }
    return ['sections'=>$rows,'sections_complete'=>'1'];
}

// Generic, deployment-owned module-page declarations. The core coordinates
// activation, schema, page and block writers; no module knows the site profile.
function sps_install_module_plan(string $origin,string $language,array $setup,array $selection): array {
    $out=[];$slugs=[];
    foreach ($setup['module_pages'] as $entry) {
        if (!is_array($entry)||array_diff(array_keys($entry),['module','slug','titles','config','localized_config'])
            ||!cms_module_id_valid($entry['module']??null)||!sps_page_slug_valid($entry['slug']??null)
            ||!is_array($entry['titles']??null)||!is_array($entry['config']??null)||!is_array($entry['localized_config']??null))
            throw new InvalidArgumentException('Invalid installation module placement.');
        $id=$entry['module'];$slug=$entry['slug'];
        $route=cms_structure_address_parse('/'.$slug,$origin);
        if ($route['path']!=='/'.$slug||isset($slugs[$slug])) throw new InvalidArgumentException('Duplicate module page.');
        $slugs[$slug]=true;$package=cms_module_package($id);
        if(!in_array($id,$selection['activate'],true)) throw new DomainException('Placement requires an activated module.');
        cms_core_require_module_blocks($package,$selection['blocks']);
        if (cms_core_package($id)||($package['block']??null)!==true) throw new InvalidArgumentException('A declared module block is required.');
        $title=$entry['titles'][$language]??$entry['titles']['en']??null;
        $localized=$entry['localized_config'][$language]??$entry['localized_config']['en']??null;
        if (!is_string($title)||trim($title)===''||!is_array($localized)
            ||array_key_exists('title',$entry['config'])||array_key_exists('title',$localized))
            throw new InvalidArgumentException('Invalid localized module placement.');
        $out[]=['module'=>$id,'slug'=>$slug,'title'=>cms_plain_text($title,4096),
            'config'=>array_replace($entry['config'],$localized)];
    }
    return $out;
}
function sps_install_module_pages_inside(PDO $db,array $plan): void {
    if (!$db->inTransaction()) throw new LogicException('Installation transaction required.');
    if (!$plan) return;
    require_once __DIR__.'/classes/Module.dat';
    require_once __DIR__.'/core/blocks.php';
    // The setup lock protects this clean, not-yet-installed root. Activation
    // and all schema/page writes participate in the owner's transaction.
    foreach($plan as $entry) {
        $id=$entry['module'];$slug=$entry['slug'];
        if (!Module::exists($id)||cms_module_package_pending($id)||cms_query($db,
            "SELECT 1 FROM core_site_sections WHERE host_origin IS NULL AND route_path=?",['/'.$slug])->fetchColumn()!==false
            ||cms_query($db,'SELECT 1 FROM core_pages WHERE slug=?',[$slug])->fetchColumn()!==false)
            throw new DomainException('Installation module page unavailable or address already used.');
        if (!Module::enabled($id)) throw new RuntimeException('Module activation unavailable.');
        $uid=cms_site_builder_create_page($db,$slug,$entry['title'],1);
        cms_block_save_inside($db,['page_uid'=>$uid,'module_id'=>$id,'position'=>0,'enabled'=>1,
            'config'=>['title'=>$entry['title']]+$entry['config']]);
    }
}

// Manual selection starts with the base theme. All parameter values go
// through the same module placement and site-builder validators.
function sps_install_choice(array $input): array {
    // Explicitly refuse an unqualified backend before composing the site,
    // never silently initialize SQLite for a PostgreSQL request.
    $engine=cms_database_install_engine(array_key_exists('database_engine',$input)?$input['database_engine']:'sqlite');
    unset($input['database_engine']);
    return sps_install_composition($input)+['database_engine'=>$engine];
}
function sps_install_composition(array $input): array {
    $mode=$input['mode']??null;
    if($mode==='theme') {
        if(array_diff(array_keys($input),['mode','theme'])||!is_string($input['theme']??null))
            throw new InvalidArgumentException('Invalid theme setup choice.');
        $theme=$input['theme'];$setup=cms_theme_setup($theme);
    } elseif($mode==='manual') {
        if(array_diff(array_keys($input),['mode','blocks','modules','module_pages','component_settings','public_features']))
            throw new InvalidArgumentException('Invalid manual setup choice.');
        $theme='base-minimal';$setup=cms_theme_setup($theme);
        $setup['core_blocks']=[];$setup['modules']=[];$setup['module_pages']=[];
        $setup['component_settings']=$input['component_settings']??[];
        $setup['public_features']=$input['public_features']??[];
        $known=cms_core_service_blocks();$packages=cms_module_installation_packages();
        foreach(['blocks','modules'] as $kind) {
            $list=$input[$kind]??[];
            if(!is_array($list)||!array_is_list($list)) throw new InvalidArgumentException('Invalid manual component selection.');
            $seen=[];
            foreach($list as $id) {
                if(!cms_module_id_valid($id)||isset($seen[$id])) throw new InvalidArgumentException('Invalid manual component ID.');
                $seen[$id]=true;
                if($kind==='blocks') {
                    $p=$known[$id]??throw new InvalidArgumentException('Unknown thematic block.');
                    $setup['core_blocks'][$id]=['api'=>$p['api'],'version'=>$p['version']];
                } else {
                    $p=$packages[$id]??throw new InvalidArgumentException('Unknown module.');
                    if(cms_core_package($id)||!is_string($p['version']??null)) throw new InvalidArgumentException('Not an optional versioned module.');
                    $setup['modules'][$id]=['api'=>$p['api'],'min_version'=>$p['version'],'activate'=>true];
                }
            }
        }
        $pages=$input['module_pages']??[];
        if(!is_array($pages)||!array_is_list($pages)) throw new InvalidArgumentException('Invalid manual placements.');
        foreach($pages as $page) {
            if(!is_array($page)||array_diff(array_keys($page),['module','slug','title','config'])||
                !is_string($page['module']??null)||!isset($setup['modules'][$page['module']])||
                !is_string($page['slug']??null)||!is_string($page['title']??null)||!is_array($page['config']??null))
                throw new InvalidArgumentException('Invalid manual module placement.');
            $setup['module_pages'][]=['module'=>$page['module'],'slug'=>$page['slug'],'titles'=>['en'=>$page['title']],
                'config'=>$page['config'],'localized_config'=>['en'=>[]]];
        }
    } else throw new InvalidArgumentException('Select a theme or manual setup.');
    $packages=cms_module_installation_packages();
    $selection=cms_theme_setup_component_plan($setup,$packages);
    return ['theme'=>$theme,'setup'=>$setup,'selection'=>$selection,'packages'=>$packages,'settings_plan'=>cms_component_settings_plan($setup,$packages)];
}
function sps_install_components_inside(PDO $db,array $plan,string $origin): void {
    if(!$db->inTransaction()) throw new LogicException('Installation transaction required.');
    require_once __DIR__.'/classes/Module.dat';
    // Store site selection and activation in the same DB transaction as
    // ownership and pages. No write to the deployment catalogue.
    $profile=sps_site_profile_record(null,$db);$profile['origin']=$origin;
    $profile['core_blocks']=$plan['selection']['blocks'];
    $address=cms_store_address(sps_data_path('config/site-profile.json'));
    cms_store_write_inside($db,$address,json_encode($profile,JSON_THROW_ON_ERROR));
    $registry=Module::registry();$state=[];
    foreach($registry as $id=>$def) if(!empty($def['optional']))
        $state[$id]=in_array($id,$plan['selection']['activate'],true);
    foreach($plan['selection']['activate'] as $id) Module::prepareActivationInside($db,$id,$state);
    $address=cms_store_address(sps_data_path('config/module-state.dat'));
    cms_store_write_inside($db,$address,json_encode($state,JSON_THROW_ON_ERROR));
    foreach($plan['selection']['activate'] as $id)
        if(!cms_module_runtime_enabled($id,$registry,$state,$db)) throw new RuntimeException('Module activation unavailable: '.$id);
    cms_component_settings_install_inside($db,$plan['setup'],$plan['packages']);
}

function sps_install_language_inside(PDO $db,string $language): void {
    $address=cms_store_address(sps_data_path('config/languages.json'));
    cms_store_write_inside($db,$address,json_encode(['default'=>$language,'digest'=>$language],JSON_THROW_ON_ERROR));
}
function sps_install_identity(string $title,string $email,string $origin): array {
    $title=trim($title);$email=cms_account_email(trim($email));
    if ($title===''||!preg_match('//u',$title)||preg_match('/[\x00-\x1f\x7f]/',$title)) throw new InvalidArgumentException('Invalid site name.');
    $origin=sps_site_primary_choice('',sps_site_origin_from_server([],$origin));
    if (!str_starts_with(strtolower($origin),'https://')) throw new InvalidArgumentException('HTTPS required.');
    return [$title,$email,$origin];
}
function sps_install_owner_inside(PDO $db,string $title,string $email,string $password,string $theme): array {
    if (cms_owner_row($db)!==null||(int)$db->query('SELECT count(*) FROM core_accounts')->fetchColumn()!==0)
        throw new DomainException('Site already contains accounts.');
    $config=cms_site_config($db);
    cms_owner_create_inside($db,$email,$password);
    $owner=cms_owner_row($db);
    $config['header']=htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $config['template']=$theme;
    $config['adminEmail']=$owner['email'];$config['adminPassword']=$owner['password_hash'];
    $config['adminRecoveryHash']='';$config['salt']=bin2hex(random_bytes(32));
    $config['ticketSalt']=bin2hex(random_bytes(32));$config['protocol']='https';$config['httpsRule']=1;
    return $config;
}

function sps_install_site_inside(PDO $db,array $plan,string $title,string $email,string $origin,string $password,
    array $sections,array $modulePages): void {
    $setup=$plan['setup'];
    $config=sps_install_owner_inside($db,$title,$email,$password,$plan['theme']);
    $language=cms_ui_language($sections['site_language']??$setup['default_locale']);
    sps_install_home_language($db,$language,$setup);
    if (array_key_exists('site_language',$sections??[])) {
        sps_install_language_inside($db,$language);
    }
    sps_install_components_inside($db,$plan,$origin);
    if(!empty($setup['public_features']))
        cms_access_named_role_save_inside($db,null,CMS_PUBLIC_FEATURE_ROLE,'Public features',0,$setup['public_features']);
    cms_site_config_write_inside($db,$config);
    sps_install_start_pages_inside($db,$sections,$origin,$modulePages,$language,$setup);
}
function sps_install_start_pages_inside(PDO $db,array $sections,string $origin,array $modulePages,string $language,array $setup): void {
    cms_site_builder_apply_inside($db,$sections,cms_origin_normalize($origin));
    sps_install_module_pages_inside($db,$modulePages);
    sps_install_section_translations_inside($db,$language,$setup);
}
function sps_install_site(string $site,string $title,string $email,string $origin,string $password,?array $sections=null,?array $choice=null): void {
    $choice??=['mode'=>'manual'];
    $plan=sps_install_choice($choice);$setup=$plan['setup'];
    if ($site!==(defined('DR')?DR:dirname(__DIR__))||realpath($site)!==$site) throw new InvalidArgumentException('Invalid site root.');
    [$title,$email,$origin]=sps_install_identity($title,$email,$origin);
    if (!sps_site_is_generic($site)) throw new DomainException('Clean installation required.');
    $configured=sps_site_origin_configured($site);
    if ($configured!==''&&$configured!==$origin) throw new DomainException('Installation primary origin does not match deployment.');
    // No plan means the same complete, real site profile as the web installer.
    if ($sections===null) {
        $language=$setup['default_locale'];
        $model=sps_install_profile_model(cms_site_builder_model(null,$origin),$language,true,$setup);
        $sections=['sections'=>$model['rows'],'sections_complete'=>'1','site_language'=>$language];
    }
    // Fail before owner/account, page or module-schema writes. The full
    // candidate includes inactive packages; installation never hides an
    // incompatible package by silently dropping it from the manifest scan.
    cms_core_distribution_block_preflight($plan['packages']);
    $language=cms_ui_language($sections['site_language']??$setup['default_locale']);
    $modulePages=sps_install_module_plan(cms_origin_normalize($origin),$language,$setup,$plan['selection']);
    sps_storage_assert_layout();
    $lock=sps_storage_lock(sps_data_path('config/setup.lock'),true);
    try {
        if(cms_database_site_receipt()!==null||file_exists(cms_database_binding_path().'.pending'))
            throw new DomainException('PostgreSQL installation already selected.');
        $checked=sps_install_choice($choice);
        if($checked!==$plan) throw new DomainException('Installation composition changed. Review again.');
        cms_core_distribution_block_preflight($checked['packages']);
        $db=cms_db();
        cms_transaction($db,static function(PDO $db) use($title,$email,$origin,$password,$sections,$modulePages,$plan) {
            sps_install_site_inside($db,$plan,$title,$email,$origin,$password,$sections,$modulePages);
        });
    } finally {fclose($lock);}
}
