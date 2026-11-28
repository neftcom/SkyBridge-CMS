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
require DR.'/templates/base-minimal/chrome.php';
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
$Config=(object)['template'=>'base-minimal','header'=>'Тестовый &amp; сайт','emailAddress'=>'old@example.test','adminEmail'=>'admin@example.test'];
base_check(sps_contact_default_email($Config)==='','no implicit recipient');
base_check(!sps_contact_channels(['mail'=>['enabled'=>true,'to'=>'']]),'unconfigured mail unavailable');
base_check(array_keys(sps_contact_channels(['mail'=>['enabled'=>true,'to'=>'mail@example.test']]))===['mail'],'explicit mail configured');
base_check(sps_contact_default_email((object)['template'=>'sps-expert','emailAddress'=>'mail@example.test'])===(sps_site_is_generic()?'':'mail@example.test'),'installation profile governs fallback independently of theme');
ob_start();
base_minimal_head($Config,'Заголовок','Описание','https://example.test/');
base_minimal_header($Config,new Page());
base_minimal_footer($Config);
$html=ob_get_clean();
base_check(str_contains($html,'Тестовый &amp; сайт'),'configured text brand');
base_check(str_contains($html,'/templates/base-minimal/style.css') && str_contains($html,'href="/about"'),'neutral styles and menu');
base_check(!str_contains($html,'<img') && !str_contains($html,'sps-expert.com') && !str_contains($html,'/templates/sps-expert/'),'no corporate markup');
base_check(str_contains($html,'https://example.test/'),'canonical origin');
$css=file_get_contents(DR.'/templates/base-minimal/style.css');
base_check(!preg_match('/@import|url\s*\(/i',$css),'no font or image downloads');
echo "PASS: $n neutral theme, origin and contact checks.\n";
