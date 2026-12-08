<?php
// SPDX-License-Identifier: MIT
// Real account template and positional catalog checks. Shell-only stubs
// isolate the account view; never open a live site or issue a login request.
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require_once DR.'/system/core/account-lifecycle.php';
require_once DR.'/system/core/account-appearance.php';
require_once DR.'/system/core/native-auth.php';
require_once DR.'/system/core/file-policy.php';
$n=0;
function al_check(bool $ok,string $label): void {
    global $n;if(!$ok) throw new LogicException($label);++$n;
}
function al_literal($token): int|string|null {
    if(!is_array($token)) return null;
    if($token[0]===T_LNUMBER&&preg_match('/^[1-9][0-9]*$/D',$token[1])) return (int)$token[1];
    if($token[0]!==T_CONSTANT_ENCAPSED_STRING) return null;
    return preg_match('/^[\'"]([a-z][a-z0-9_.-]*)[\'"]$/D',$token[1],$m)?$m[1]:null;
}
function al_source_keys(string $path,bool $account=false): array {
    $tokens=array_values(array_filter(token_get_all(file_get_contents($path)),
        static fn($t)=>!is_array($t)||!in_array($t[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)));
    $out=[];
    foreach($tokens as $i=>$t) {
        if(!is_array($t)||!in_array($t[0],[T_STRING,T_VARIABLE],true)) continue;
        if(!in_array(strtolower($t[1]),$account?['cms_t','cmsaccountpublicerror','$tr']:['cms_t'],true)) continue;
        if(($tokens[$i+1]??null)!=='('||!in_array($tokens[$i+3]??null,[',',')'],true)) continue;
        $key=al_literal($tokens[$i+2]??null);
        if($key!==null) $out[(string)$key]=['key'=>$key,'line'=>$t[2]];
    }
    return $out;
}
function al_missing(int|string $key): array {
    $slot=cms_locale_slot(CMS_LOCALE_DIR,$key);$missing=[];
    foreach(CMS_LOCALE_IDS as $lang)
        if($slot<1||trim(cms_locale_rows(CMS_LOCALE_DIR,$lang)[$slot-1]??'')==='') $missing[]=$lang;
    return $missing;
}
$theme=match($argv[1]??'') {''=>'base-minimal','--veda'=>'veda',default=>throw new InvalidArgumentException('Unknown account test theme.')};
if(count($argv)>2) exit(2);
$files=[DR.'/account.php',DR.'/system/admin-session.php',DR.'/system/core/password-policy.php',
    DR.'/system/core/project-account.php',DR.'/system/core/workspace-account.php',
    ...glob(DR.'/system/core/account-*.php'),...glob(DR.'/templates/*/account/*.php')];
$keys=[];
foreach($files as $path) foreach(al_source_keys($path,true) as $record) {
    $key=$record['key'];$keys[(string)$key]=$key;
    al_check(al_missing($key)===[],'Incomplete account dictionary: '.substr($path,strlen(DR)+1).':'.$record['line'].' '.$key);
}
foreach([...CmsAccountPublicError::keys(),...array_values(cms_password_policy_modes()),
    ...array_column(cms_account_profile_fields(),0),...array_values(cms_native_scope_catalog()),
    'account_profile','settings','account_security','chat','account_structures','j0524','project_groups','native_devices',
    'account_gender_unspecified','account_gender_male','account_gender_female','account_theme_light','account_theme_dark','account_theme_system',
    'account_my_blog','account_my_gallery','account_create_blog','account_create_gallery','account_create_news','account_create_blog_entry','account_create_gallery_entry',
    'account_register','account_reset'] as $key) {
    $keys[$key]=$key;al_check(al_missing($key)===[],'Incomplete dynamic account label: '.$key);
}
$policy=['userPasswordMin'=>17,'userPasswordComplexity'=>'mixed'];
foreach(CMS_LOCALE_IDS as $lang) {
    $_GET=['lang'=>$lang];$_COOKIE=[];
    foreach(CmsAccountPublicError::keys() as $key) {
        $error=new CmsAccountPublicError($key,$key==='password_policy_hint'?$policy:null);
        $expected=$key==='password_policy_hint'?cms_password_policy_hint($policy,$lang):cms_t($key,$lang);
        al_check(cms_account_error_notice($error,$lang)===$expected&&$error->getMessage()===$expected,'typed notice '.$key.'/'.$lang);
    }
    foreach([[new DomainException('PRIVATE_FIXTURE_SECRET'),'request_rejected',403],
        [new InvalidArgumentException('PRIVATE_FIXTURE_SECRET'),'request_rejected',400],
        [new LengthException('PRIVATE_FIXTURE_SECRET'),'request_rejected',400],
        [new CmsUploadForbidden('PRIVATE_FIXTURE_SECRET'),'upload_disabled',403],
        [new RuntimeException('PRIVATE_FIXTURE_SECRET'),'unavailable',503]] as [$error,$key,$status]) {
        al_check(cms_account_error_notice($error,$lang)===cms_t($key,$lang)&&cms_account_error_status($error)===$status,'sanitized error '.$lang);
    }
    al_check(cms_ui_path('/account.php?tab=security#account-email')==='/account.php?tab=security&lang='.$lang.'#account-email','locale and fragment');
}
$_GET=[];$default=cms_language_settings()['default'];
$preferred=$default==='de'?'fr':'de';$_COOKIE=['cms_lang'=>$preferred];
al_check(cms_ui_locale()===$preferred&&cms_content_locale()!==$preferred&&cms_ui_path('/account.php')==='/account.php?lang='.$preferred,'private UI preference independent of content language');
$denied=false;try {new CmsAccountPublicError('PRIVATE_FIXTURE_SECRET');}catch(LogicException $e){$denied=true;}
al_check($denied,'arbitrary error keys denied');

function base_minimal_head(...$unused): void {}
function base_minimal_header(...$unused): void {}
function base_minimal_surface_layout_start(...$unused): void {}
function base_minimal_surface_layout_end(...$unused): void {}
function base_minimal_footer(...$unused): void {}
function al_render(string $theme,array $vm): string {
    $Config=(object)['template'=>$theme,'userPasswordMin'=>17,'userPasswordComplexity'=>'mixed'];
    $page=null;
    ob_start();try {require DR.'/templates/'.$theme.'/account/index.php';return ob_get_contents();} finally {ob_end_clean();}
}
$profile=['login'=>'fixture','email'=>'fixture@example.test','revision'=>1,'fields'=>array_fill_keys(array_keys(cms_account_profile_fields()),''),
    'gender'=>'','has_avatar'=>true,'timezone'=>'UTC','created'=>'2026-01-01 00:00 UTC','birthday'=>'','about'=>'',
    'language'=>'en','appearance'=>cms_account_appearance([])];
foreach(CMS_LOCALE_IDS as $lang) {
    $_GET=['lang'=>$lang];$_COOKIE=[];
    $base=['title'=>cms_t('account'),'notice'=>'','error'=>false,'authorized'=>true,'owner'=>true,'tab'=>'profile',
        'profile'=>$profile,'csrf'=>str_repeat('a',64),'avatar_upload'=>true,'creations'=>[],'chats'=>[],'structures'=>[],
        'email_pending'=>null,'register'=>true,'reset'=>true,'challenge_action'=>'','owner_login'=>true,
        'native_review'=>null,'native_grants'=>[],'login'=>'fixture'];
    foreach([
        ['guest',['authorized'=>false,'owner'=>false,'profile'=>null],['j0383','account_register','account_reset']],
        ['profile',[],['account_profile','account_avatar','account_avatar_remove','account_gender','account_about']],
        ['preferences',['tab'=>'preferences'],['account_appearance','account_color_scheme','account_density','settings_timezone']],
        ['security',['tab'=>'security'],['account_change_email','account_current_password','account_change_password','account_new_password']],
        ['native',['tab'=>'native','owner'=>false],['native_devices','native_code','native_review','native_empty']]
    ] as [$view,$patch,$labels]) {
        $html=al_render($theme,array_replace($base,$patch));
        foreach($labels as $key) al_check(str_contains($html,cms_h(cms_t($key,$lang))),'Rendered label '.$theme.'/'.$view.'/'.$lang.'/'.$key);
        preg_match_all('/<form\b[^>]*\baction="([^"]+)"/i',$html,$matches);
        al_check(count($matches[1])>0,'Expected account forms '.$view);
        foreach($matches[1] as $action) {
            $url=html_entity_decode($action,ENT_QUOTES|ENT_HTML5,'UTF-8');
            if(parse_url($url,PHP_URL_PATH)!=='/account.php') continue;
            parse_str(parse_url($url,PHP_URL_QUERY)??'',$query);
            al_check(($query['lang']??null)===$lang,'Lost UI locale in form '.$view.'/'.$lang);
        }
    }
}
echo 'ACCOUNT_LOCALIZATION=PASS theme='.$theme.' languages='.count(CMS_LOCALE_IDS).' keys='.count($keys).' checks='.$n.PHP_EOL;

// Repository-wide inventory of *literal* core dictionary references. Dynamic
// keys, text literals outside translation calls, module namespaces and live
// browser output require separate audits. Literal references must resolve in
// all six core dictionaries, including outside account views.
if($theme==='base-minimal') {
    $paths=glob(DR.'/*.php');
    foreach(['system','modules','templates','vid','install'] as $dir) {
        $root=DR.'/'.$dir;if(!is_dir($root)) continue;
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS));
        foreach($it as $file) {
            $path=$file->getPathname();
            if($file->isLink()||!$file->isFile()||str_contains($path,'/vendor/')) continue;
            if($file->getExtension()==='php'||($file->getExtension()==='dat'&&
                (str_contains($path,'/system/classes/')||in_array(basename($path),['global.dat','function.dat'],true)))) $paths[]=$path;
        }
    }
    $seen=[];$gaps=[];
    foreach($paths as $path) foreach(al_source_keys($path) as $r) {
        $key=$r['key'];if(isset($seen[(string)$key])) continue;
        $seen[(string)$key]=true;$missing=al_missing($key);
        if($missing) $gaps[]=['path'=>substr($path,strlen(DR)+1),'line'=>$r['line'],'key'=>$key,'missing'=>$missing];
    }
    echo 'LOCALE_SOURCE_REFERENCE_AUDIT='.json_encode(['files'=>count($paths),'unique_literal_core_keys'=>count($seen),
        'incomplete_keys'=>count($gaps),'findings'=>array_slice($gaps,0,100)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL;
    al_check(!$gaps,'All literal core localization references resolve');
}
