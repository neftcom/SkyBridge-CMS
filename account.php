<?php
require __DIR__.'/system/global.dat';
require_once DR.'/system/admin-entry.php';
require_once DR.'/system/site-templates.php';
require_once DR.'/system/core/account-lifecycle.php';
require_once DR.'/system/core/account-email-change.php';
if (!cms_login_public_accounts($Config)&&$status!=='admin') {http_response_code(404);header('Cache-Control: no-store');exit;}
header('Cache-Control: private, no-store');header('Content-Type: text/html; charset=utf-8');
header('Referrer-Policy: strict-origin');header('X-Robots-Tag: noindex, nofollow');
if (!HTTPS) {http_response_code(403);exit(cms_t('https_required'));}
require_once sps_site_template_root($Config->template).'/common/chrome.php';
require_once DR.'/system/core/content-management.php';
$method=$_SERVER['REQUEST_METHOD']??'GET';
$owner=$status==='admin';
$actor=$owner?(int)($_SESSION['account_id']??0):($User->authorized?(int)$User->id:0);
$tab=cms_account_self_tab($_GET,$owner);
if (array_key_exists('avatar',$_GET)) {
    if (!in_array($method,['GET','HEAD'],true)||$actor<1||$_GET['avatar']!=='1') {http_response_code(404);exit;}
    require_once DR.'/system/core/account-avatar.php';
    try {$avatar=cms_account_avatar_display(cms_db(),$actor,$owner);}
    catch(Throwable $e) {http_response_code(404);exit;}
    header('Content-Type: '.$avatar['mime']);header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Content-Length: '.strlen($avatar['bytes']));if ($method==='GET') echo $avatar['bytes'];exit;
}
// The unqualified account address is the public login form; old links to
// private management views are not login entrypoints. Downloads keep 404.
if (!$User->authorized&&$status!=='admin'&&
    (array_key_exists('manage_type',$_GET)||array_key_exists('manage_block',$_GET)||array_key_exists('p',$_GET))&&
    cms_request_redirect_home('/account.php',$_SERVER)) exit;

$notice='';$error=false;$nativeReview=null;
if (!in_array($method,['GET','HEAD','POST'],true)) {header('Allow: GET, HEAD, POST');http_response_code(405);exit;}
try {
    if ($method==='POST') {
        if (!sps_same_origin()) throw new DomainException(cms_t('access_denied'));
        if(!$owner&&$User->authorized&&in_array($act,['native_review','native_decide','native_revoke'],true)) {
            require_once DR.'/system/core/native-auth.php';
            require_once DR.'/system/content-backup.php';
            $tab='native';$origin=cms_current_origin();
            if($origin!==cms_primary_origin()||empty($GLOBALS['cms_host']['primary'])) throw new DomainException(cms_t('access_denied'));
            cms_user_require_post();
            $lock=sps_backup_lock(false);
            try {
                $out=cms_transaction(cms_db(),static function(PDO $db)use($actor,$origin,$act): array {
                    cms_user_require_post();$now=time();
                    if(!cms_rate_reserve_inside($db,'native-browser-review',(string)$actor,12,60,$now)||
                        !cms_rate_reserve_inside($db,'native-browser-review-ip',hash('sha256',IP),20,60,$now)||
                        !cms_rate_reserve_inside($db,'native-browser-review-site','site',300,60,$now)) return ['error'=>'rate'];
                    if($act==='native_revoke') {
                        if(($_POST['confirm']??null)!=='1'||array_diff(array_keys($_POST),['act','csrf','grant_id','confirm'])) return ['error'=>'invalid'];
                        try {$ok=cms_native_account_revoke_inside($db,$actor,$origin,$_POST['grant_id']??null,$now);}
                        catch(InvalidArgumentException $e) {$ok=false;}
                        return $ok?['saved'=>true]:['error'=>'invalid'];
                    }
                    try {$review=cms_native_device_review($db,$actor,$origin,$_POST['user_code']??null,$now);}
                    catch(InvalidArgumentException $e) {$review=null;}
                    if($review===null) return ['error'=>'invalid'];
                    $proof=cms_native_review_proof($review,$actor,$origin,$_COOKIE['__Host-cms_user']??null);
                    if($act==='native_review') {
                        if(array_diff(array_keys($_POST),['act','csrf','user_code'])) return ['error'=>'invalid'];
                        return ['review'=>$review+['proof'=>$proof]];
                    }
                    if(array_diff(array_keys($_POST),['act','csrf','user_code','proof','decision','confirm'])||
                        !is_string($_POST['proof']??null)||!hash_equals($proof,$_POST['proof'])||
                        !in_array($_POST['decision']??null,['approve','deny'],true)||
                        ($_POST['confirm']??null)!=='1') return ['error'=>'invalid'];
                    return cms_native_device_decide_inside($db,$actor,$origin,$review['user_code'],$_POST['decision']==='approve',$now)
                        ?['saved'=>true]:['error'=>'invalid'];
                });
            } finally {fclose($lock);}
            if(isset($out['error'])) {
                if($out['error']==='rate') http_response_code(429);
                throw new DomainException(cms_t('native_request_failed'));
            }
            if(isset($out['saved'])) {header('Location: /account.php?tab=native&saved=1',true,303);exit;}
            $nativeReview=$out['review'];
        } elseif ($actor>0&&in_array($act,['account_profile','account_preferences','account_password','account_email_request','account_email_finish','account_avatar','account_avatar_remove'],true)) {
            if ($owner) sps_admin_post();else cms_user_require_post();
            require_once DR.'/system/content-backup.php';
            $lock=sps_backup_lock(false);
            try {
                if (in_array($act,['account_password','account_email_request','account_email_finish'],true)&&
                    !cms_rate_reserve($act==='account_password'?'account-password':'account-email-change',(string)$actor,8,600)) {
                    http_response_code(429);throw new DomainException(cms_t('j0044'));
                }
                $authorize=static function() use($owner,$actor,$Config) {
                    if ($owner) {
                        if (!sps_is_admin($Config)||($_SESSION['account_id']??null)!==$actor) throw new DomainException(cms_t('access_denied'));
                    } else cms_user_require_post();
                };
                if ($act==='account_email_request') {
                    $authorize();
                    cms_account_email_change_request(cms_db(),$actor,$owner,$_POST,cms_current_origin(),time());
                } elseif ($act==='account_email_finish') {
                    cms_account_email_change_finish(cms_db(),$actor,$owner,$_POST,cms_current_origin(),time(),null,$authorize);
                } elseif (in_array($act,['account_avatar','account_avatar_remove'],true)) {
                    require_once DR.'/system/core/account-avatar.php';
                    $authorize();
                    $encoded=$act==='account_avatar'?cms_account_avatar_upload($_FILES['avatar']??[],$owner):null;
                    cms_transaction(cms_db(),static function(PDO $db) use($authorize,$owner,$actor,$encoded) {
                        $authorize();cms_account_avatar_write_inside($db,$actor,$owner,$_POST,$encoded);
                    });
                } else cms_transaction(cms_db(),static function(PDO $db) use($authorize,$owner,$actor,$act) {
                    $authorize();cms_account_self_write_inside($db,$actor,$owner,$act,$_POST);
                });
            } finally {fclose($lock);}
            if ($act==='account_email_request') {
                header('Location: '.cms_local_path('/account.php?tab=security&email_sent=1'),true,303);exit;
            }
            if (in_array($act,['account_password','account_email_finish'],true)) {
                if ($owner) {
                    $_SESSION=[];session_destroy();
                    setcookie(cms_security_admin_cookie(HTTPS),'',['expires'=>1,'path'=>'/','domain'=>'','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
                }
                setcookie('__Host-cms_user','',['expires'=>1,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
                $return=$owner?cms_login_owner_return($Config):'/account.php';
                header('Location: '.$return.($return==='/account.php'?($act==='account_email_finish'?'?email_changed=1':'?password_changed=1'):''),true,303);exit;
            }
            if ($act==='account_preferences') {
                cms_account_self_language_cookie($_POST['ui_language']);
                header('Location: /account.php?tab=preferences&saved=1&lang='.rawurlencode($_POST['ui_language']),true,303);exit;
            }
            header('Location: '.cms_local_path('/account.php?tab=profile&saved=1'),true,303);exit;
        } elseif (!$User->authorized&&!$owner&&in_array($act,['register_request','register_finish','reset_request','reset_finish'],true)) {
            if (!cms_security_token_match($_COOKIE['__Host-cms_login']??null,$_POST['csrf']??null)) throw new DomainException(cms_t('access_denied'));
            [$purpose,$phase]=explode('_',$act,2);
            if (!cms_account_challenge_allowed($purpose,$Config)) throw new DomainException(cms_t('access_denied'));
            $rateActor=hash('sha256',IP);
            if (!cms_rate_reserve('account-'.$phase,$rateActor,8,600)) {
                http_response_code(429);throw new DomainException(cms_t('j0044'));
            }
            if ($phase==='request') {
                cms_account_challenge_send($purpose,$_POST['email']??null,cms_current_origin());
                $notice=cms_t('j0043');
            } else {
                if (!cms_account_challenge_finish(cms_db(),$purpose,$_POST['email']??null,cms_current_origin(),
                    $_POST['code']??null,$_POST['login']??null,$_POST['password']??null,$_POST['confirm']??null,time()))
                    throw new DomainException(cms_t('j0044'));
                $notice=cms_t('j0045');
            }
        } elseif ($act==='login'&&$actor===0) {
            $token=$_COOKIE['__Host-cms_login']??null;$csrf=$_POST['csrf']??null;
            if (!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)||!is_string($csrf)||!hash_equals($token,$csrf))
                throw new DomainException(cms_t('access_denied'));
            if (cms_login_owner_identity($_POST['login']??null,$Config)) {
                $result=cms_owner_login_attempt($Config,'public',$_POST['login']??null,$_POST['password']??null,$_POST['factor_code']??'',$_POST['csrf']??null);
                if ($result!=='ok') {
                    http_response_code(cms_owner_login_status($result));
                    throw new DomainException(cms_t('j0486'));
                }
                header('Location: /account.php',true,303);exit;
            }
            if (!sps_user_login_with_password($_POST['login']??null,$_POST['password']??null))
                throw new DomainException(cms_t('j0486'));
            setcookie('__Host-cms_login','',['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
        } elseif (!$owner&&$act==='logout'&&$User->authorized) {
            cms_user_require_post();
            sps_user_session_revoke($_COOKIE['__Host-cms_user']??null);
            setcookie('__Host-cms_user','',['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
        } elseif (!$owner&&$User->authorized&&in_array($act,['scope_placement_settings','scope_settings'],true)) {
            require_once DR.'/system/core/api.php';
            if (($_POST['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete settings form.');
            $common=['csrf'=>true,'act'=>true,'complete'=>true];
            $context=CmsCoreApiContext::session(cms_db(),cms_current_origin());
            if ($act==='scope_placement_settings') {
                if (array_diff_key($_POST,$common+array_flip(['block_id','block_revision','accept_entries']))) throw new InvalidArgumentException('Invalid placement settings form.');
                $result=cms_core_api_call('placements.submission.write',[
                    'block_id'=>cms_content_revision($_POST['block_id']??null,1),'revision'=>cms_content_revision($_POST['block_revision']??null,1),
                    'accept_entries'=>cms_content_policy_flag($_POST['accept_entries']??null)],$context);
                $params=['manage_block'=>$result['block_id']];
            } else {
                if (array_diff_key($_POST,$common+cms_content_rule_labels()+array_flip(['manage_type','type_revision']))) throw new InvalidArgumentException('Invalid type settings form.');
                $result=cms_core_api_call('types.rules.write',[
                    'type_key'=>cms_content_key($_POST['manage_type']??null),'revision'=>cms_content_revision($_POST['type_revision']??null,1),
                    'rules'=>cms_content_rule_values($_POST)],$context);
                $params=['manage_type'=>$result['type_key']];
            }
            header('Location: '.cms_local_path('/account.php?'.http_build_query(['saved'=>1]+$params)),true,303);exit;
        } elseif (!$owner&&$User->authorized&&$act==='project_action') {
            require_once DR.'/system/core/project-account.php';
            try {$result=cms_project_account_submit($_POST,CmsCoreApiContext::session(cms_db(),cms_current_origin()));}
            catch(DomainException|InvalidArgumentException $e) {throw new DomainException(cms_t('project_request_rejected'));}
            $params=['tab'=>'projects','saved'=>1];
            if (!in_array($_POST['operation'],['project.member.leave','project.group.detach'],true)&&
                !($_POST['operation']==='project.member.reply'&&$_POST['accept']==='0'))
                $params['group']=$result['group_id'];
            header('Location: '.cms_local_path('/account.php?'.http_build_query($params)),true,303);exit;
        } elseif (!$owner&&$User->authorized&&$act==='workspace_action') {
            require_once DR.'/system/core/workspace-account.php';
            try {$params=cms_workspace_account_submit($_POST,CmsCoreApiContext::session(cms_db(),cms_current_origin()));}
            catch(DomainException|InvalidArgumentException $e) {throw new DomainException(cms_t('workspace_request_rejected'));}
            header('Location: '.cms_local_path('/account.php?'.http_build_query($params)),true,303);exit;
        } else throw new DomainException(cms_t('access_denied'));
        if (!in_array($act,['register_request','register_finish','reset_request','reset_finish','native_review'],true)) {
            header('Location: '.cms_local_path('/account.php'),true,303);exit;
        }
    }
} catch(Throwable $e) {
    $error=true;$notice=$e instanceof DomainException?$e->getMessage():cms_t('j0397');
    $tab=match($act) {'account_profile','account_avatar','account_avatar_remove'=>'profile','account_preferences'=>'preferences','account_password','account_email_request','account_email_finish'=>'security',default=>$tab};
    if (http_response_code()<400) http_response_code($e instanceof DomainException?403:503);
}
$csrf=$owner?(string)$_SESSION['csrf']:($User->authorized?cms_user_csrf():bin2hex(random_bytes(32)));
if ($actor===0) setcookie('__Host-cms_login',$csrf,['expires'=>time()+900,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
if ($notice===''&&$actor>0&&($_GET['saved']??null)==='1') $notice=cms_t('saved');
if ($notice===''&&$actor===0&&($_GET['password_changed']??null)==='1') $notice=cms_t('account_password_changed');
if ($notice===''&&$actor===0&&($_GET['email_changed']??null)==='1') $notice=cms_t('account_email_changed');
if ($notice===''&&$actor>0&&($_GET['email_sent']??null)==='1') $notice=cms_t('account_email_code_sent');
$vm=['title'=>cms_t('account'),'login'=>$owner?'owner':($User->authorized?(string)$User->login:''),
    'authorized'=>$actor>0,'owner'=>$owner,'tab'=>$tab,'notice'=>$notice,'error'=>$error,'csrf'=>$csrf,
    'owner_login'=>cms_login_owner_public($Config)&&cms_current_origin()===cms_primary_origin(),
    'register'=>cms_account_challenge_allowed('register',$Config),'reset'=>cms_account_challenge_allowed('reset',$Config),
    'challenge_action'=>$act,'profile'=>null,'management'=>null,'structures'=>[],'chats'=>[],'email_pending'=>null,'avatar_upload'=>false,'creations'=>[],'profile_sections'=>[],'projects'=>null,'workspaces'=>null];
if (!$owner&&$User->authorized&&$tab==='native') {
    require_once DR.'/system/core/native-auth.php';
    $vm['native_review']=$nativeReview;$vm['native_grants']=[];
    if(cms_current_origin()===cms_primary_origin()&&!empty($GLOBALS['cms_host']['primary'])) {
        try {$vm['native_grants']=cms_transaction(cms_db(),static fn(PDO $db)=>cms_native_account_grants($db,$actor,cms_current_origin(),time()));}
        catch(Throwable $e) {http_response_code(503);$vm['notice']=cms_t('native_request_failed');$vm['error']=true;}
    } else {$vm['notice']=cms_t('native_primary_required');$vm['error']=true;}
}
if ($actor>0) {
    try {
        $vm['profile']=cms_account_self_model(cms_db(),$actor,$owner);
        if ($tab==='security') $vm['email_pending']=cms_account_email_change_pending(cms_db(),$actor,$owner,cms_current_origin(),time());
        if ($tab==='profile') {
            require_once DR.'/system/core/account-avatar.php';
            $vm['avatar_upload']=cms_account_avatar_upload_allowed($owner,$Config);
        }
    }
    catch(Throwable $e) {http_response_code(503);$vm['notice']=cms_t('j0397');$vm['error']=true;}
}
if (!$owner&&$User->authorized&&in_array($tab,['profile','projects'],true)) {
    require_once DR.'/system/core/project-account.php';
    try {
        $context=CmsCoreApiContext::session(cms_db(),cms_current_origin());
        if ($tab==='profile') {
            $surfaces=cms_profile_surface_model($context);
            $vm['profile_sections']=$surfaces['section'];unset($surfaces['section']);
            $vm['profile_surfaces']=$surfaces;
        } else $vm['projects']=cms_project_account_read($_GET,$context);
    } catch(Throwable $e) {
        $vm['notice']=cms_t('project_request_rejected');$vm['error']=true;
        if (http_response_code()<400) http_response_code($e instanceof DomainException||$e instanceof InvalidArgumentException?403:503);
    }
}
if (!$owner&&$User->authorized&&$tab==='preferences') {
    try {$vm['creations']=cms_account_creation_links(cms_db(),$User,$Config);}
    catch(Throwable $e) {http_response_code(503);$vm['notice']=cms_t('j0397');$vm['error']=true;}
}
if (!$owner&&$User->authorized&&$tab==='chat') {
    try {$vm['chats']=cms_account_chat_links(cms_db(),$User,$Config);}
    catch(Throwable $e) {http_response_code(503);$vm['notice']=cms_t('j0397');$vm['error']=true;}
}
if (!$owner&&$User->authorized&&$tab==='structures') {
    require_once DR.'/system/core/api.php';
    try {$vm['structures']=cms_core_api_call('structures.catalog',[],CmsCoreApiContext::session(cms_db(),cms_primary_origin()))['structures'];}
    catch(Throwable $e) {http_response_code(503);$vm['notice']=cms_t('j0397');$vm['error']=true;}
    try {
        $input=array_intersect_key($_GET,array_flip(['manage_type','manage_block']));
        if (array_key_exists('manage_block',$input)&&$input['manage_block']!=='') $input['manage_block']=cms_content_revision($input['manage_block'],1);
        else unset($input['manage_block']);
        $vm['management']=cms_core_api_call('content.management',$input,CmsCoreApiContext::session(cms_db(),cms_current_origin()))['model'];
    }
    catch(Throwable $e) {http_response_code(403);$vm['notice']=cms_t('j0530');$vm['error']=true;}
}
if (!$owner&&$User->authorized&&$tab==='files') {
    try {
        require_once DR.'/system/core/workspace-account.php';
        $vm['workspaces']=cms_workspace_account_read($_GET,CmsCoreApiContext::session(cms_db(),cms_current_origin()));
    } catch(Throwable $e) {
        $vm['notice']=cms_t('workspace_request_rejected');$vm['error']=true;
        if (http_response_code()<400) http_response_code($e instanceof DomainException||$e instanceof InvalidArgumentException?403:503);
    }
}
require_once DR.'/system/core/ui-surfaces.php';
$vm['shell_surfaces']=cms_ui_surface_shell();
$page=Page::find($Config->indexPage,$Config);
if (!$page) {http_response_code(503);exit;}
require sps_site_template_root($Config->template).'/account/index.php';
ob_end_flush();
