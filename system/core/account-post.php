<?php
// Internal POST continuation of account.php; all request/session checks remain here.
if(!defined('DR')||($method??null)!=='POST'||!isset($actor,$owner,$tab)) {http_response_code(404);exit;}
try {
    if ($method==='POST') {
        if (!sps_same_origin()) throw new CmsAccountPublicError('access_denied');
        if(!$owner&&$User->authorized&&in_array($act,['native_review','native_decide','native_revoke'],true)) {
            require_once DR.'/system/core/native-auth.php';
            require_once DR.'/system/content-backup.php';
            $tab='native';$origin=cms_current_origin();
            if($origin!==cms_primary_origin()||empty($GLOBALS['cms_host']['primary'])) throw new CmsAccountPublicError('access_denied');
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
                throw new CmsAccountPublicError('native_request_failed');
            }
            if(isset($out['saved'])) {header('Location: '.cms_ui_path('/account.php?tab=native&saved=1'),true,303);exit;}
            $nativeReview=$out['review'];
        } elseif ($actor>0&&in_array($act,['account_profile','account_preferences','account_password','account_email_request','account_email_finish','account_avatar','account_avatar_remove'],true)) {
            if ($owner) sps_admin_post();else cms_user_require_post();
            require_once DR.'/system/content-backup.php';
            $lock=sps_backup_lock(false);
            try {
                if (in_array($act,['account_password','account_email_request','account_email_finish'],true)&&
                    !cms_rate_reserve($act==='account_password'?'account-password':'account-email-change',(string)$actor,8,600)) {
                    http_response_code(429);throw new CmsAccountPublicError('j0044');
                }
                $authorize=static function() use($owner,$actor,$Config) {
                    if ($owner) {
                        if (!sps_is_admin($Config)||($_SESSION['account_id']??null)!==$actor) throw new CmsAccountPublicError('access_denied');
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
                header('Location: '.cms_ui_path('/account.php?tab=security&email_sent=1'),true,303);exit;
            }
            if (in_array($act,['account_password','account_email_finish'],true)) {
                if ($owner) {
                    $_SESSION=[];session_destroy();
                    setcookie(cms_security_admin_cookie(HTTPS),'',['expires'=>1,'path'=>'/','domain'=>'','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
                }
                setcookie('__Host-cms_user','',['expires'=>1,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
                $return=$owner?cms_login_owner_return($Config):'/account.php';
                header('Location: '.cms_ui_path($return.($return==='/account.php'?($act==='account_email_finish'?'?email_changed=1':'?password_changed=1'):'')),true,303);exit;
            }
            if ($act==='account_preferences') {
                cms_account_self_language_cookie($_POST['ui_language']);
                header('Location: /account.php?tab=preferences&saved=1&lang='.rawurlencode($_POST['ui_language']),true,303);exit;
            }
            header('Location: '.cms_ui_path('/account.php?tab=profile&saved=1'),true,303);exit;
        } elseif (!$User->authorized&&!$owner&&in_array($act,['register_request','register_finish','reset_request','reset_finish'],true)) {
            if (!cms_security_token_match($_COOKIE['__Host-cms_login']??null,$_POST['csrf']??null)) throw new CmsAccountPublicError('access_denied');
            [$purpose,$phase]=explode('_',$act,2);
            if (!cms_account_challenge_allowed($purpose,$Config)) throw new CmsAccountPublicError('access_denied');
            $rateActor=hash('sha256',IP);
            if (!cms_rate_reserve('account-'.$phase,$rateActor,8,600)) {
                http_response_code(429);throw new CmsAccountPublicError('j0044');
            }
            if ($phase==='request') {
                cms_account_challenge_send($purpose,$_POST['email']??null,cms_current_origin());
                $notice=cms_t('j0043');
            } else {
                if (!cms_account_challenge_finish(cms_db(),$purpose,$_POST['email']??null,cms_current_origin(),
                    $_POST['code']??null,$_POST['login']??null,$_POST['password']??null,$_POST['confirm']??null,time()))
                    throw new CmsAccountPublicError('j0044');
                $notice=cms_t('j0045');
            }
        } elseif ($act==='login'&&$actor===0) {
            $token=$_COOKIE['__Host-cms_login']??null;$csrf=$_POST['csrf']??null;
            if (!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)||!is_string($csrf)||!hash_equals($token,$csrf))
                throw new CmsAccountPublicError('access_denied');
            if (cms_login_owner_identity($_POST['login']??null,$Config)) {
                $result=cms_owner_login_attempt($Config,'public',$_POST['login']??null,$_POST['password']??null,$_POST['factor_code']??'',$_POST['csrf']??null);
                if ($result!=='ok') {
                    http_response_code(cms_owner_login_status($result));
                    throw new CmsAccountPublicError('j0486');
                }
                header('Location: '.cms_ui_path('/account.php'),true,303);exit;
            }
            if (!sps_user_login_with_password($_POST['login']??null,$_POST['password']??null))
                throw new CmsAccountPublicError('j0486');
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
            header('Location: '.cms_ui_path('/account.php?'.http_build_query(['saved'=>1]+$params)),true,303);exit;
        } elseif (!$owner&&$User->authorized&&$act==='project_action') {
            require_once DR.'/system/core/project-account.php';
            try {$result=cms_project_account_submit($_POST,CmsCoreApiContext::session(cms_db(),cms_current_origin()));}
            catch(DomainException|InvalidArgumentException $e) {throw new CmsAccountPublicError('project_request_rejected');}
            $params=['tab'=>'projects','saved'=>1];
            if (!in_array($_POST['operation'],['project.member.leave','project.group.detach'],true)&&
                !($_POST['operation']==='project.member.reply'&&$_POST['accept']==='0'))
                $params['group']=$result['group_id'];
            header('Location: '.cms_ui_path('/account.php?'.http_build_query($params)),true,303);exit;
        } elseif (!$owner&&$User->authorized&&$act==='workspace_action') {
            require_once DR.'/system/core/workspace-account.php';
            try {$params=cms_workspace_account_submit($_POST,CmsCoreApiContext::session(cms_db(),cms_current_origin()));}
            catch(DomainException|InvalidArgumentException $e) {throw new CmsAccountPublicError('workspace_request_rejected');}
            header('Location: '.cms_ui_path('/account.php?'.http_build_query($params)),true,303);exit;
        } else throw new CmsAccountPublicError('access_denied');
        if (!in_array($act,['register_request','register_finish','reset_request','reset_finish','native_review'],true)) {
            header('Location: '.cms_ui_path('/account.php'),true,303);exit;
        }
    }
} catch(Throwable $e) {
    $error=true;$notice=cms_account_error_notice($e);
    $tab=match($act) {'account_profile','account_avatar','account_avatar_remove'=>'profile','account_preferences'=>'preferences','account_password','account_email_request','account_email_finish'=>'security',default=>$tab};
    if (http_response_code()<400) http_response_code(cms_account_error_status($e));
}
