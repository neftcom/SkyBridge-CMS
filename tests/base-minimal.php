<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
class Module {
    public static function registry(): array {return require DR.'/system/module-registry.php';}
    public static function isTemlate($id): bool {return in_array('template',self::registry()[$id]['hooks'] ?? [],true);}
}
class Page {
    public string $id='index';
    public static function exists($id): bool {return false;}
    public function menuModel($config): array {return [['href'=>'/about','label'=>'О сайте','current'=>false]];}
}
require DR.'/templates/base-minimal/common/chrome.php';
require DR.'/modules/contact-inbox/public.php';
$n=0;
function base_check($ok,$label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$server=['SERVER_NAME'=>'Example.test','SERVER_PORT'=>'443','HTTPS'=>'on','HTTP_HOST'=>'evil.test'];
base_check(sps_site_origin_from_server($server,'')==='https://example.test','server origin');
base_check(sps_site_origin_from_server($server,'https://other.test:8443/')==='https://other.test:8443','explicit origin');
base_check(sps_site_origin_from_server(['SERVER_NAME'=>'localhost','SERVER_PORT'=>'8080'],'')==='http://localhost:8080','local port');
foreach (['https://user@evil.test','https://example.test/path','http://example.test:0','javascript:bad'] as $bad) {
    try {sps_site_origin_from_server($server,$bad);throw new LogicException('invalid origin accepted');}
    catch (RuntimeException $e) {base_check(true,'invalid explicit origin');}
}
try {sps_site_origin_from_server(['SERVER_NAME'=>'evil.test/path','SERVER_PORT'=>'443'],'');throw new LogicException('invalid host accepted');}
catch (RuntimeException $e) {base_check(true,'invalid server name');}
foreach ([['','https://Example.test:443/','https://example.test'],['https://example.test','', 'https://example.test'],['https://example.test/','https://EXAMPLE.test:443','https://example.test'],['','',''],['','https://example.test:8443','https://example.test:8443']] as [$stored,$deployment,$expected])
    base_check(sps_site_primary_choice($stored,$deployment)===$expected,'stable primary origin');
foreach (['https://other.test','http://example.test','https://example.test:8443','https://example.test/path'] as $bad) {
    try {sps_site_primary_choice('https://example.test',$bad);throw new LogicException('primary drift accepted');}
    catch (RuntimeException $e) {base_check(true,'reject primary drift');}
}
base_check(sps_site_setup_primary('https://example.test','https://example.test')==='https://example.test','confirmed primary');
foreach ([null,[], 'https://forum.example.test','https://example.test/vid',''] as $bad) {
    try {sps_site_setup_primary($bad,'https://example.test');throw new LogicException('untrusted setup origin');}
    catch (DomainException $e) {base_check(true,'reject forged primary');}
}
$Config=(object)['template'=>'base-minimal','header'=>'Тестовый &amp; сайт','emailAddress'=>'old@example.test','adminEmail'=>'admin@example.test'];
base_check(sps_contact_default_email($Config)==='','no implicit recipient');
base_check(!sps_contact_channels(['mail'=>['enabled'=>true,'to'=>'']]),'unconfigured mail unavailable');
base_check(array_keys(sps_contact_channels(['mail'=>['enabled'=>true,'to'=>'mail@example.test']]))===['mail'],'explicit mail configured');
base_check(sps_contact_default_email((object)['template'=>'unavailable','emailAddress'=>'mail@example.test'])==='','no implicit recipient even with invalid theme');
ob_start();
base_minimal_head($Config,'Заголовок','Описание','https://example.test/');
base_minimal_header($Config,new Page());
base_minimal_footer($Config);
$html=ob_get_clean();
base_check(str_contains($html,'Тестовый &amp; сайт'),'configured text brand');
base_check(str_contains($html,'/templates/base-minimal/style.css') && str_contains($html,'href="/about"'),'neutral styles and menu');
base_check(!str_contains($html,'<img'),'no preset brand image');
preg_match_all('~(?:href|src)="([^"]+)"~i',$html,$links);
foreach($links[1] as $link) {
    $parts=parse_url(html_entity_decode($link,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    base_check(is_array($parts)&&(!isset($parts['host'])||$parts['host']==='example.test'),'no unconfigured external address');
    $path=$parts['path']??'';
    if (str_starts_with($path,'/templates/'))
        base_check(str_starts_with($path,'/templates/base-minimal/'),'only current template assets');
}
base_check(str_contains($html,'https://example.test/'),'canonical origin');
$css=file_get_contents(DR.'/templates/base-minimal/style.css');
base_check(!preg_match('/@import|url\s*\(/i',$css),'no font or image downloads');
ob_start();base_minimal_account_menu($Config);$menu=ob_get_clean();
base_check(str_contains($menu,'data-account-menu')&&str_contains($menu,'/account.php')&&!str_contains($menu,'/vid/')&&!str_contains($menu,'tab=chat')&&!str_contains($menu,'?avatar=1'),'guest menu has no admin entry');
$GLOBALS['status']='admin';$_SESSION=['csrf'=>str_repeat('a',64)];
ob_start();base_minimal_account_menu($Config);$menu=ob_get_clean();
base_check(str_contains($menu,'tab=profile')&&str_contains($menu,'tab=preferences')&&str_contains($menu,'tab=security')&&str_contains($menu,'tab=chat')&&str_contains($menu,'/vid/index.php')&&str_contains($menu,'/vid/out.php')&&str_contains($menu,'/account.php?avatar=1'),'owner cabinet and explicit panel link');
unset($GLOBALS['status'],$_SESSION);
require_once DR.'/system/user-session.php';
$GLOBALS['User']=(object)['authorized'=>true,'id'=>7];
$_COOKIE['__Host-cms_user']=str_repeat('b',64);
$GLOBALS['cms_host']=['origin'=>'https://example.test'];
ob_start();base_minimal_account_menu($Config);$menu=ob_get_clean();
base_check(str_contains($menu,'tab=profile')&&str_contains($menu,'tab=security')&&str_contains($menu,'tab=chat')&&str_contains($menu,'name="csrf"')&&str_contains($menu,'/account.php?avatar=1')&&!str_contains($menu,'/vid/'),'registered account never exposes owner controls');
base_check(str_contains($menu,hash_hmac('sha256','cms-user-csrf:https://example.test',str_repeat('b',64))),'account CSRF bound to origin');
unset($GLOBALS['User'],$_COOKIE['__Host-cms_user'],$GLOBALS['cms_host']);
echo "PASS: $n neutral theme, origin, contact and account menu checks.\n";
