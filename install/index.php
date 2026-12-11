<?php
$site=dirname(__DIR__);
// An enrolled protected deployment has exactly one update authority.
if (is_file($site.'/.cms-update-agent')||is_link($site.'/.cms-update-agent')) {
    header('Cache-Control: no-store');
    if (in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) header('Location: /vid/update.php',true,303);
    else http_response_code(409);
    exit;
}
$secure=strcasecmp((string)($_SERVER['HTTPS']??''),'on')===0||(string)($_SERVER['SERVER_PORT']??'')==='443';
if (defined('SPS_FOLDER_PACKAGE')&&!defined('SPS_SETUP_ADVANCED')) {
    require_once __DIR__.'/folder.php';
    if ($secure) {
        folder_entry($site);
    } elseif (!is_file($site.'/system/install-maintenance.php')) {
        $panel=getenv('SKYBRIDGE_TLS_PANEL_URL');
        $link='';
        if (is_string($panel)&&filter_var($panel,FILTER_VALIDATE_URL)) {
            $parts=parse_url($panel);
            if (($parts['scheme']??'')==='https'&&!isset($parts['user'])&&!isset($parts['pass'])) {
                $link='<a rel="noreferrer" href="'.folder_h($panel).'">'.folder_h($parts['host']).' · HTTPS</a>';
            }
        }
        folder_page('https',$link);
        exit;
    }
}
if (!$secure&&!defined('SPS_SETUP_ADVANCED')) {
    require $site.'/system/install-maintenance.php';
    sps_install_certificate(false);
    exit;
}
if ($secure&&is_file($site.'/system/install-preflight.php')) {
    require_once $site.'/system/install-preflight.php';
    sps_install_preflight($site);
}
require $site.'/system/global.dat';
require_once DR.'/system/install-site.php';
require_once DR.'/system/install-database.php';
header('Cache-Control: no-store, private');
header('Referrer-Policy: strict-origin');
if (!HTTPS || cms_current_origin()!==cms_primary_origin()) {
    http_response_code(404);exit;
}
$owner=cms_owner_row();
if ($owner!==null&&(defined('SPS_SETUP_ADVANCED')||$status!=='admin')) {http_response_code(404);exit;}
if (!defined('SPS_SETUP_ADVANCED')&&($_GET['https']??'')==='1') {
    require_once DR.'/system/install-maintenance.php';
    sps_install_certificate($owner!==null);exit;
}
if ($owner!==null) {
    if (defined('SPS_FOLDER_PACKAGE')) {
        folder_owner($site);
        exit;
    }
    require_once DR.'/system/install-maintenance.php';
    sps_install_update();exit;
}
$origin=sps_site_origin_configured();
$tokenHash=sps_setup_key_hash();
$ready=$tokenHash!==''&&$origin!==''&&cms_origin_normalize($origin)===cms_current_origin();
$method=$_SERVER['REQUEST_METHOD']??'GET';
if (!in_array($method,['GET','HEAD','POST'],true)) {
    header('Allow: GET, HEAD, POST');http_response_code(405);exit;
}
$themes=cms_theme_setup_catalogue();
$selectedTheme=$_GET['theme']??null;
$thematic=is_string($selectedTheme)&&isset($themes[$selectedTheme]);
$theme=$thematic?$selectedTheme:'base-minimal';
$setup=$themes[$theme];
$vm=['ready'=>$ready,'notice'=>'','origin'=>$origin,'theme'=>$theme,'thematic'=>$thematic,
    'title'=>$setup['product_name'],'product_name'=>$setup['product_name'],'email'=>'','language'=>cms_ui_locale(),
    'themes'=>sps_site_template_catalog(),'recipes'=>$themes,'setup'=>$setup,'selected_blocks'=>[],'selected_modules'=>[],'placements'=>[]];
if (!$ready) {
    $vm['new_key']=bin2hex(random_bytes(24));
    $vm['proof']=json_encode(['origin'=>cms_current_origin(),'token_sha256'=>hash('sha256',$vm['new_key'])],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
}
if ($ready) {
    require_once DR.'/system/runtime-check.php';
    $vm['databases']=sps_install_database_options();
    $engine=$_POST['database_engine']??array_key_first($vm['databases']);
    $vm['engine']=is_string($engine)?$engine:'';
    $runtime=sps_runtime_report(database:isset($vm['databases']['postgresql'])&&$vm['engine']==='postgresql'?sps_install_pg_requirement():null);
    $vm['runtime_ready']=$runtime['core_ready'];
    $vm['runtime_features']=array_values(array_filter($runtime['checks'],static fn($c)=>$c['scope']==='feature'&&$c['status']!=='ok'));
    $vm['builder']=sps_install_profile_model(cms_site_builder_model(null,$origin),$vm['language'],$thematic,$setup);
    $vm['available_blocks']=cms_core_service_blocks();
    $vm['available_modules']=array_filter(cms_module_installation_packages(),static fn($p)=>!cms_core_package($p['id'])&&isset($p['version']));
}
if ($method==='POST') {
    $authorized=false;
    try {
        if (!$ready||!$vm['runtime_ready']||!sps_same_origin()) throw new DomainException();
        sps_site_setup_primary($_POST['primary_origin']??null,$origin);
        require_once DR.'/system/login-limit.php';
        $rateDirectory=sps_data_path('temp/setup-rate');
        $retry=sps_login_window($rateDirectory,IP,time());
        if ($retry) {
            header('Retry-After: '.$retry);http_response_code(429);
            $vm['notice']=cms_t('setup_retry');
        } else {
            $given=$_POST['setup_token']??null;
            if (!is_string($given)||!hash_equals($tokenHash,hash('sha256',$given))) throw new DomainException();
            $authorized=true;
            sps_login_window($rateDirectory,IP,time(),true);
            foreach (['title','email'] as $name) $vm[$name]=is_string($_POST[$name]??null)?$_POST[$name]:'';
            if(!isset($vm['databases'][$vm['engine']])) throw new InvalidArgumentException('Unavailable database.');
            $vm['language']=cms_ui_language($_POST['site_language']??$vm['language']);
            if(($_POST['setup_mode']??null)!==($thematic?'theme':'manual')||isset($_FILES['demo_package']))
                throw new InvalidArgumentException('Installation mode changed.');
            $vm['builder']=sps_install_profile_model(cms_site_builder_model(null,$origin),$vm['language'],$thematic,$setup);
            if($thematic) {
                $choice=['mode'=>'theme','theme'=>$theme];
                $plan=['sections'=>$vm['builder']['rows'],'sections_complete'=>'1'];
            } else {
                if(($_POST['components_complete']??null)!=='1'||!is_array($_POST['sections']??null)||
                    array_diff_key($_POST['sections'],$vm['builder']['rows']))
                    throw new InvalidArgumentException('Incomplete manual installation form.');
                $vm['selected_blocks']=$_POST['core_blocks']??[];$vm['selected_modules']=$_POST['modules']??[];
                if(!is_array($vm['selected_blocks'])||!is_array($vm['selected_modules'])) throw new InvalidArgumentException('Invalid component selection.');
                $vm['placements']=$_POST['placements']??[];
                if(!is_array($vm['placements'])) throw new InvalidArgumentException('Invalid placements.');
                $pages=[];
                foreach($vm['placements'] as $id=>$row) {
                    if(!is_array($row)||!isset($vm['available_modules'][$id])||
                        ($vm['available_modules'][$id]['block']??null)!==true) throw new InvalidArgumentException('Unknown placement.');
                    if(($row['place']??null)!=='1') continue;
                    $raw=$row['config']??'{}';
                    if(!is_string($raw)||strlen($raw)>65536) throw new InvalidArgumentException('Invalid placement settings.');
                    $params=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
                    $pages[]=['module'=>$id,'slug'=>$row['slug']??null,'title'=>$row['title']??null,'config'=>$params];
                }
                $choice=['mode'=>'manual','blocks'=>$vm['selected_blocks'],'modules'=>$vm['selected_modules'],'module_pages'=>$pages];
                foreach ($vm['builder']['rows'] as $key=>&$row) {
                    $input=$_POST['sections'][$key]??null;
                    if (is_array($input)) foreach (array_intersect_key($input,$row) as $field=>$value) {
                        if (is_string($value)&&!in_array($field,['token','id','preset'],true)) $row[$field]=$value;
                    }
                }
                unset($row);
                $plan=['sections'=>$_POST['sections']??[],'sections_complete'=>$_POST['sections_complete']??null];
            }
            try {sps_install_choice($choice);}
            catch(DomainException|InvalidArgumentException $e) {$vm['component_error']=$e->getMessage();throw $e;}
            $password=$_POST['password']??null;
            if (!$vm['runtime_ready']) {
                http_response_code(503);$vm['notice']=cms_t('setup_runtime');
            } elseif (!is_string($password)||$password!==($_POST['confirm']??null)) {
                http_response_code(422);$vm['notice']=cms_t('setup_password_match');
            } else {
                $plan['site_language']=$vm['language'];
                if($vm['engine']==='postgresql') {
                    $dbPassword=$_POST['pg_owner_password']??'';
                    if(!is_string($dbPassword)) throw new InvalidArgumentException();
                    try {
                        sps_install_pg_submit($choice,['title'=>$vm['title'],'email'=>$vm['email'],'origin'=>$origin,
                            'language'=>$vm['language']],$plan,$password,$dbPassword);
                    } catch(DomainException $e) {$vm['component_error']=cms_t('setup_pg_review_failed');throw $e;}
                } else sps_install_site(DR,$vm['title'],$vm['email'],$origin,$password,$plan,$choice);
                if (defined('SPS_FOLDER_PACKAGE')) {
                    $dir=folder_dir(DR,true);
                    $control=folder_lock($dir,'control');
                    try {
                        folder_open_site($dir,['kind'=>'install','package'=>SPS_FOLDER_PACKAGE],true,folder_files());
                    } finally {fclose($control);}
                    if (folder_auto_cleanup(DR)) {header('Location: /',true,303);exit;}
                    folder_page('installed');exit;
                }
                header('Location: /vid/',true,303);exit;
            }
        }
    } catch (DomainException|InvalidArgumentException|JsonException $failure) {
        http_response_code($authorized?422:403);
        $vm['notice']=cms_t($authorized?'setup_input':'j0489');
    } catch (Throwable $failure) {
        error_log('CMS setup: '.get_class($failure));
        http_response_code(503);$vm['notice']=cms_t('setup_runtime');
    }
}
require DR.'/templates/admin/setup.php';
