<?php
// Execute the real route dispatcher and Sitemap protocol adapter without
// a host database. Activation, the locale predicate and public-address
// data are fixtures; native lifecycle/HTTP acceptance remains separate.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/diagnostic-log-fixture.php';
$assertDiagnostics=fixture_diagnostic_log(['CMS: public module route unavailable: RuntimeException','CMS: public module route unavailable: RuntimeException','CMS: public module route unavailable: RuntimeException','CMS: public module route unavailable: RuntimeException','CMS: public module route unavailable: RuntimeException']);
$source=dirname(__DIR__);
$root=sys_get_temp_dir().'/cms-document-routes-'.bin2hex(random_bytes(12));
mkdir($root.'/system/core',0700,true);mkdir($root.'/modules/sitemap',0700,true);
register_shutdown_function(static function() use($root) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($root);
});
foreach(['system/core/module-public-routes.php','system/core/output-format.php','system/core/query-page.php','modules/sitemap/format.php','modules/sitemap/sitemap.php','modules/sitemap/routes.php'] as $member)
    if (!copy($source.'/'.$member,$root.'/'.$member)) throw new RuntimeException('Fixture copy failed.');
foreach(['module-catalog.php','public-addresses.php','dictionary.php'] as $file) file_put_contents($root.'/system/core/'.$file,"<?php\n");
define('DR',$root);
function cms_locale_code($lang): bool {return is_string($lang)&&preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/D',$lang)===1;}
function cms_current_origin(): string {return 'https://example.test';}
function cms_local_path(string $path): string {return $path.'?lang=en';}
function cms_public_address_rows(): iterable {
    ++$GLOBALS['reads'];
    if (!empty($GLOBALS['fail'])) throw new RuntimeException('Fixture catalog unavailable.');
    if (isset($GLOBALS['activeDb'])&&!$GLOBALS['activeDb']->queryOnly) throw new LogicException('Expected guarded read.');
    yield from $GLOBALS['rows'];
}
function cms_module_discovery(): array {return ['packages'=>$GLOBALS['packages'],'errors'=>[]];}
function cms_module_package(string $id): array {return $GLOBALS['packages'][$id];}
function cms_package_directory(string $id): string {return DR.'/modules/'.$id;}
class Module {
    public static bool $enabled=true;
    public static function enabled($id): bool {return self::$enabled&&is_dir(cms_package_directory($id));}
}
class RouteValue extends PDOStatement {
    public function __construct(private mixed $value) {}
    public function fetchColumn(int $column=0): mixed {return $this->value;}
}
class RouteDb extends PDO {
    public bool $queryOnly=false;
    public bool $active=true;
    public function __construct() {}
    public function inTransaction(): bool {return $this->active;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {
        if ($query!=='PRAGMA query_only') throw new LogicException('Unexpected fixture query.');
        return new RouteValue((int)$this->queryOnly);
    }
    public function exec(string $sql): int|false {
        if (!in_array($sql,['PRAGMA query_only=ON','PRAGMA query_only=OFF'],true)) throw new LogicException('Unexpected fixture command.');
        $this->queryOnly=str_ends_with($sql,'=ON');return 0;
    }
}
require $root.'/system/core/module-public-routes.php';
$n=0;function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function rejected(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException $e){ck(true,'rejected');return;}throw new RuntimeException('Expected rejection.');}
$packages=['sitemap'=>['public_routes'=>['/sitemap.xml','/{key}.txt']]];$reads=0;
$rows=[['url'=>'https://example.test/a?x=1&y=2','title'=>'A','modified'=>1700000000,'child'=>false],
       ['url'=>'https://example.test/b','title'=>'B','modified'=>0,'child'=>true]];
$routes=static fn(array $query=[],string $method='GET',?PDO $db=null)=>cms_module_public_route_response('/sitemap.xml',$query,$method,$db);
ck(cms_module_public_routes_validate(['/sitemap.xml','/feed.json'])===['/sitemap.xml','/feed.json'],'exact document routes');
ck(cms_module_public_route_match('/'.str_repeat('a',32).'.txt')===['/{key}.txt',['key'=>str_repeat('a',32)]],'typed IndexNow key route');
ck(cms_module_public_routes_validate(['/{key}.txt'])===['/{key}.txt'],'declared key route');
foreach(['/robots.txt','/short.txt','/'.str_repeat('z',32).'.txt'] as $bad) ck(cms_module_public_route_match($bad)===null,'unrelated text path untouched');
foreach(['/','/search','/feeds/a.xml','/../sitemap.xml','/a.php','/a.xml?x=1','//a.xml','/A.XML'] as $bad) rejected(fn()=>cms_module_public_routes_validate([$bad]));
rejected(fn()=>cms_module_public_routes_validate(['/a.xml','/a.xml']));
ck(cms_module_public_routes_validate(['/feeds/block-{id}/rss.xml','/feeds/block-{id}/feed.json'])===['/feeds/block-{id}/rss.xml','/feeds/block-{id}/feed.json'],'typed templates');
ck(cms_module_public_route_match('/feeds/block-17/rss.xml')===['/feeds/block-{id}/rss.xml',['id'=>17]],'typed RSS placement');
ck(cms_module_public_route_match('/feeds/block-17/feed.json')===['/feeds/block-{id}/feed.json',['id'=>17]],'typed JSON placement');
foreach(['/feeds/block-0/rss.xml','/feeds/block-01/rss.xml','/feeds/block-999999999999999999999/rss.xml','/feeds/block-1/rss.xml/','/feeds/block-1/rss.xml?lang=en'] as $bad)
    ck(cms_module_public_route_match($bad)===null,'invalid placement path');
rejected(fn()=>cms_module_public_routes_validate(['/feeds/block-{other}/rss.xml']));
rejected(fn()=>cms_module_public_route_require_unique(['a'=>['public_routes'=>['/feeds/block-{id}/rss.xml']],'b'=>['public_routes'=>['/feeds/block-{id}/rss.xml']]]));
file_put_contents($root.'/collision.xml','static');rejected(fn()=>cms_module_public_routes_validate(['/collision.xml']));
$conflicts=$packages+['other'=>['public_routes'=>['/sitemap.xml','/other.json']]];
ck(cms_module_public_route_owners($conflicts)===['routes'=>[],'conflicts'=>['sitemap','other']],'conflicts fail closed for both providers');
rejected(fn()=>cms_module_public_route_require_unique($conflicts));
ck(cms_module_public_route_response('/missing.xml',[],'GET')===['status'=>404,'body'=>''],'unknown route unavailable');
Module::$enabled=false;
ck($routes()===['status'=>404,'body'=>'']&&$reads===0&&!function_exists('cms_sitemap_response'),'disabled provider never loaded');
Module::$enabled=true;
ck($routes([],'POST')===['status'=>405,'body'=>'']&&$reads===0&&!function_exists('cms_sitemap_response'),'wrong method never loads provider');
$result=$routes();
ck($result['status']===200&&substr_count($result['body'],'<url>')===2&&str_contains($result['body'],'a?x=1&amp;y=2'),'actual XML adapter');
ck($routes([],'HEAD')===['status'=>200,'body'=>''],'HEAD suppresses body');
foreach([0,-1,'bad',[],null,true] as $part) ck($routes(['part'=>$part])===['status'=>400,'body'=>''],'invalid part');
ck($routes(['part'=>2])===['status'=>404,'body'=>''],'unknown part');
$activeDb=new RouteDb();
ck($routes([],'GET',$activeDb)===$result&&!$activeDb->queryOnly,'guard restored after successful read');
$fail=true;ck($routes([],'GET',$activeDb)===['status'=>503,'body'=>'']&&!$activeDb->queryOnly,'guard restored on failure');$fail=false;
$activeDb->queryOnly=true;ck($routes([],'GET',$activeDb)===$result&&$activeDb->queryOnly,'existing query-only preserved');
$activeDb->active=false;rejected(fn()=>$routes([],'GET',$activeDb));unset($activeDb);
Module::$enabled=false;ck($routes()===['status'=>404,'body'=>''],'disable after provider loaded');
Module::$enabled=true;ck($routes()===$result,'reenable restores XML');
rename($root.'/modules/sitemap',$root.'/removed');
ck($routes()===['status'=>404,'body'=>''],'physical absence');
rename($root.'/removed',$root.'/modules/sitemap');
$file=$root.'/modules/sitemap/routes.php';
file_put_contents($file,"<?php return ['unexpected'=>static fn()=>[]];");
ck($routes()===['status'=>503,'body'=>''],'manifest/provider mismatch rejected');
file_put_contents($file,"<?php return ['/sitemap.xml'=>static function(){echo 'leak';return ['status'=>200,'body'=>''];}];");
ck($routes()===['status'=>503,'body'=>''],'unexpected direct output suppressed');
file_put_contents($file,"<?php return ['/sitemap.xml'=>static fn()=>['status'=>302,'body'=>'']];");
ck($routes()===['status'=>503,'body'=>''],'undeclared status rejected');
unlink($file);ck($routes()===['status'=>503,'body'=>''],'missing provider fails closed');
// Typed providers use the same guarded route and may return lazy chunks.
mkdir($root.'/modules/feeds',0700);
$packages['feeds']=['public_routes'=>['/feeds/block-{id}/rss.xml','/feeds/block-{id}/feed.json']];
file_put_contents($root.'/modules/feeds/routes.php',<<<'PHP'
<?php
return [
 '/feeds/block-{id}/rss.xml'=>static function($query,$params,$db){
     return ['status'=>200,'body'=>(static function()use($params,$db){
         if (!$db->queryOnly) throw new LogicException('Expected guarded lazy read.');
         yield '<doc>';yield (string)$params['id'];yield '</doc>';
     })()];
 },
 '/feeds/block-{id}/feed.json'=>static function(){return ['status'=>200,'body'=>(static function(){yield 'partial';throw new RuntimeException('broken');})()];}
];
PHP);
$activeDb=new RouteDb();
ck(cms_module_public_route_response('/feeds/block-9/rss.xml',[],'GET',$activeDb)===['status'=>200,'body'=>'<doc>9</doc>']&&!$activeDb->queryOnly,'typed lazy provider same snapshot');
ck(cms_module_public_route_response('/feeds/block-9/rss.xml',[],'HEAD',$activeDb)===['status'=>200,'body'=>''],'typed HEAD');
ck(cms_module_public_route_response('/feeds/block-9/feed.json',[],'GET',$activeDb)===['status'=>503,'body'=>'']&&!$activeDb->queryOnly,'failed generator never publishes partial output');
Module::$enabled=false;
ck(cms_module_public_route_response('/feeds/block-9/rss.xml',[],'GET',$activeDb)===['status'=>404,'body'=>''],'typed disabled provider');
unset($activeDb);
$assertDiagnostics();
echo "PASS: $n document route, activation, method, XML and snapshot guard checks (fixture).\n";
