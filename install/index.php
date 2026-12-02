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
$advanced=($_GET['advanced']??'')==='1'||defined('SPS_SETUP_ADVANCED');
$vm=['ready'=>$ready,'notice'=>'','origin'=>$origin,'advanced'=>$advanced,'title'=>'SkyBridge CMS','email'=>'',
    'language'=>cms_ui_locale(),'profiles'=>[],'setup_mode'=>'clean'];
if (!$ready) {
    $vm['new_key']=bin2hex(random_bytes(24));
    $vm['proof']=json_encode(['origin'=>cms_current_origin(),'token_sha256'=>hash('sha256',$vm['new_key'])],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
}
if ($ready) {
    require_once DR.'/system/runtime-check.php';
    $runtime=sps_runtime_report();$vm['runtime_ready']=$runtime['core_ready'];
    $vm['runtime_features']=array_values(array_filter($runtime['checks'],static fn($c)=>$c['scope']==='feature'&&$c['status']!=='ok'));
    $vm['builder']=cms_site_builder_model(null,$origin);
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
            $vm['language']=cms_ui_language($_POST['site_language']??$vm['language']);
            $mode=$_POST['setup_mode']??'clean';
            if (!in_array($mode,['clean','demo'],true)) throw new InvalidArgumentException('Unknown setup mode.');
            $vm['setup_mode']=$mode;$demo=null;
            if ($mode==='demo') {
                require_once DR.'/system/install-demo.php';
                $demo=sps_install_demo_upload($_FILES['demo_package']??[]);
                $plan=sps_install_demo_plan($vm['builder'],$demo,$vm['language']);
            } elseif ($advanced) {
                if (!is_array($_POST['sections']??null)||array_diff_key($_POST['sections'],$vm['builder']['rows']))
                    throw new InvalidArgumentException('Unknown installation section.');
                // Only editable scalar values are redisplayed. Model identity, choices and tokens stay server-owned.
                foreach ($vm['builder']['rows'] as $key=>&$row) {
                    $input=$_POST['sections'][$key]??null;
                    if (is_array($input)) foreach (array_intersect_key($input,$row) as $field=>$value) {
                        if (is_string($value)&&!in_array($field,['token','id','preset'],true)) $row[$field]=$value;
                    }
                }
                unset($row);
                $plan=['sections'=>$_POST['sections']??[],'sections_complete'=>$_POST['sections_complete']??null];
            } else {
                $plan=sps_install_profile_plan($vm['builder'],$_POST,$vm['language']);
                $vm['profiles']=array_column($plan['sections'],'preset');
            }
            $password=$_POST['password']??null;
            if (!$vm['runtime_ready']) {
                http_response_code(503);$vm['notice']=cms_t('setup_runtime');
            } elseif (!is_string($password)||$password!==($_POST['confirm']??null)) {
                http_response_code(422);$vm['notice']=cms_t('setup_password_match');
            } else {
                $plan['site_language']=$vm['language'];
                sps_install_site(DR,$vm['title'],$vm['email'],$origin,$password,$plan,$demo);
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
    } catch (DomainException|InvalidArgumentException $failure) {
        http_response_code($authorized?422:403);
        $vm['notice']=cms_t($authorized?'setup_input':'j0489');
    } catch (Throwable $failure) {
        error_log('CMS setup: '.get_class($failure));
        http_response_code(503);$vm['notice']=cms_t('setup_runtime');
    }
}
require DR.'/templates/admin/setup.php';
