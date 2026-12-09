<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/package-catalog.php';
require dirname(__DIR__).'/system/admin-release.php';
$n=0;
function package_catalog_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Catalogue check failed.');++$n;}
function package_catalog_reject(callable $run): void {
    try {$run();} catch (InvalidArgumentException|JsonException $e) {package_catalog_check(true);return;}
    throw new LogicException('Invalid catalogue accepted.');
}
function package_catalog_json(string $kind,array $rows): string {return json_encode(['format'=>1,'kind'=>$kind,'packages'=>$rows],JSON_THROW_ON_ERROR);}
$m=['id'=>'rss','title'=>'RSS','description'=>'Feed','purpose'=>'distribution','group'=>'materials','version'=>'1.2.3','core_api'=>1,'file'=>'rss-1.2.3.zip','bytes'=>100,'sha256'=>str_repeat('a',64)];
$v=array_replace($m,['id'=>'photoswipe','title'=>'PhotoSwipe','file'=>'photoswipe-1.2.3.zip','upstream_version'=>'5.4.4','license'=>'MIT']);
unset($v['group']);
package_catalog_check(cms_package_catalog_parse('modules',package_catalog_json('modules',[]))===[]);
package_catalog_check(cms_package_catalog_parse('vendor',package_catalog_json('vendor',[$v]))===[$v]);
package_catalog_check(cms_package_catalog_parse('modules',package_catalog_json('modules',[$m+['url'=>'https://example.test/','handler'=>'exec']]))===[$m]);
foreach(['modules','vendor'] as $kind) {
    $row=$kind==='modules'?$m:$v;
    package_catalog_check(cms_package_catalog_read($kind,static function($path,$limit) use($kind,$row) {
        package_catalog_check($path===$kind.'/manifest.json'&&$limit===1048576);
        return package_catalog_json($kind,[$row]);
    })===[$row]);
    package_catalog_reject(fn()=>cms_package_catalog_parse($kind,package_catalog_json($kind,[$row,$row])));
    foreach(['id'=>'../rss','file'=>'../rss.zip','version'=>'01.2.3','bytes'=>0,'sha256'=>'wrong','core_api'=>'1','title'=>"\n"] as $field=>$bad)
        package_catalog_reject(fn()=>cms_package_catalog_parse($kind,package_catalog_json($kind,[array_replace($row,[$field=>$bad])])));
}
$bad=$m;$bad['group']=['materials','services'];package_catalog_reject(fn()=>cms_package_catalog_parse('modules',package_catalog_json('modules',[$bad])));
$bad=array_replace($m,['version'=>'1.2.4','file'=>'rss-1.2.4.zip','group'=>'services']);package_catalog_reject(fn()=>cms_package_catalog_parse('modules',package_catalog_json('modules',[$m,$bad])));
foreach(['{}','{"format":1,"kind":"modules","packages":{}}','{"format":2,"kind":"modules","packages":[]}','{"format":1,"kind":"vendor","packages":[]}','invalid'] as $bad)
    package_catalog_reject(fn()=>cms_package_catalog_parse('modules',$bad));
package_catalog_reject(fn()=>cms_package_catalog_parse('vendor',package_catalog_json('vendor',[$m])));
package_catalog_reject(fn()=>cms_package_catalog_read('../vendor',static fn()=>throw new LogicException('Network called.')));
foreach(['blocks','templates'] as $kind) {
    $row=$m;unset($row['group']);
    package_catalog_check(cms_package_catalog_parse($kind,package_catalog_json($kind,[$row]))===[$row]);
    package_catalog_check(sps_release_source_url($kind.'/manifest.json')===SPS_RELEASE_SOURCE.$kind.'/manifest.json');
    package_catalog_reject(fn()=>cms_package_catalog_parse($kind,package_catalog_json('vendor',[$row])));
}
foreach(['channel.json','vendor/manifest.json','modules/rss-1.2.3.zip','vendor/abc-1.2.3-RC.zip'] as $path)
    package_catalog_check(sps_release_source_url($path)===SPS_RELEASE_SOURCE.$path);
foreach(['../manifest.json','vendor/../channel.json','vendor/%2e%2e.zip','https://example.test/a','/channel.json','..','vendor/other.json','foo/manifest.json'] as $path)
    package_catalog_reject(fn()=>sps_release_source_url($path));
package_catalog_check(cms_package_catalog_model('vendor',[],1,false,static fn()=>throw new LogicException('Unexpected network request.'))['state']==='idle');
$packageCatalog=cms_package_catalog_model('vendor',['photoswipe'=>'1.0.0'],1,true,static fn()=>package_catalog_json('vendor',[$v,array_replace($m,['id'=>'test','file'=>'test-1.2.3.zip','title'=>'<script>','upstream_version'=>'2.0','license'=>'MIT','core_api'=>2])]));
package_catalog_check($packageCatalog['state']==='ready'&&$packageCatalog['rows'][0]['installed']==='1.0.0'&&$packageCatalog['rows'][0]['compatible']&&!$packageCatalog['rows'][1]['compatible']);
package_catalog_check(cms_package_catalog_model('modules',[],1,true,static fn()=>throw new RuntimeException('network'))['state']==='error');
function cms_h($x): string {return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function cms_t($x): string {return $x;}
ob_start();require dirname(__DIR__).'/templates/admin/components/package-catalog.php';$html=ob_get_clean();
package_catalog_check(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>')&&str_contains($html,'href="'.SPS_RELEASE_SOURCE.'vendor/photoswipe-1.2.3.zip"')&&!str_contains($html,'href="'.SPS_RELEASE_SOURCE.'vendor/test-1.2.3.zip"'));
echo "PASS: $n package catalogue, source contract and escaped rendering checks.\n";
