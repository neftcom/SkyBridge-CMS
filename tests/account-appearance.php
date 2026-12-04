<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require DR.'/system/core/locale.php';
require_once DR.'/system/core/account-appearance.php';
if (($argv[1]??'')==='--render') {
    class Module {
        public static function registry(): array {return require DR.'/system/module-registry.php';}
        public static function isTemlate($id): bool {return in_array('template',self::registry()[$id]['hooks']??[],true);}
    }
    class Page {
        public string $id='index';
        public static function exists($id): bool {return false;}
        public function menuModel($config): array {return [['href'=>'/forum','label'=>'Forum','current'=>false],['href'=>'/gallery','label'=>'Gallery','current'=>false]];}
    }
    require DR.'/templates/base-minimal/common/chrome.php';
    require_once DR.'/system/core/account-lifecycle.php';
    require_once DR.'/system/user-session.php';
    $Config=(object)['template'=>'base-minimal','header'=>'SkyBridge CMS'];$page=new Page();$status='gost';
    $User=(object)['authorized'=>true,'id'=>7,'data'=>cms_account_appearance(['ui_theme'=>$argv[2]??'light','ui_density'=>$argv[3]??'50','ui_scale'=>$argv[4]??'100'])];
    $_COOKIE['__Host-cms_user']=str_repeat('b',64);$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true];
    $vm=['title'=>'Account','notice'=>'','error'=>false,'authorized'=>true,'owner'=>false,'tab'=>'preferences','csrf'=>str_repeat('a',64),'creations'=>[],
        'profile'=>['revision'=>1,'language'=>'en','timezone'=>'UTC','appearance'=>$User->data]];
    require DR.'/templates/base-minimal/account/index.php';exit;
}
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('Appearance check '.($n+1));++$n;}
$default=['ui_theme'=>'light','ui_density'=>'50','ui_scale'=>'100'];
ck(cms_account_appearance()===$default);
ck(cms_account_appearance(['ui_theme'=>['dark'],'ui_density'=>'<script>','ui_scale'=>200])===$default);
foreach(cms_account_appearance_values() as $key=>$choices) foreach($choices as $value) {
    $input=[$key=>$value];$saved=cms_account_appearance_write(['private'=>'keep'],$input);
    ck($saved===['private'=>'keep']+$input);
    ck(cms_account_appearance($saved)===array_replace($default,$input));
    ck(cms_account_appearance_write($saved,['unrelated'=>'ignored'])===$saved);
}
foreach(['ui_theme'=>['Dark','<script>',null,[],1],'ui_density'=>['-5','101','33','00',50,[]],'ui_scale'=>['0','201','99','100%','1e2',[]]] as $key=>$invalid) foreach($invalid as $value) {
    try {cms_account_appearance_write([],[$key=>$value]);throw new LogicException('Invalid preference accepted.');}
    catch(DomainException $e) {ck(true);}
}
$GLOBALS['User']=(object)['authorized'=>false,'data'=>['ui_theme'=>'dark']];ck(cms_account_appearance_current()===$default);
$GLOBALS['User']->authorized=true;ck(cms_account_appearance_current()['ui_theme']==='dark');
$GLOBALS['status']='admin';$_SESSION=[];ck(cms_account_appearance_current()===$default);
unset($GLOBALS['status'],$GLOBALS['User'],$_SESSION);
echo "PASS: $n account appearance validation, isolation and defaults.\n";
