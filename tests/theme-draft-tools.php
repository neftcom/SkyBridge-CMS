<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));$_GET=['lang'=>'en'];
require DR.'/docs/tools/theme-review.php';
require DR.'/system/core/site-editor/translate-label.php';
require DR.'/templates/base-minimal/components/field-control.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();} catch(InvalidArgumentException|RuntimeException|ParseError|JsonException $e) {ck(true,'rejected');return;}throw new LogicException('Invalid review accepted.');}
$root=DR.'/templates';$dir=$root.'/base-minimal/locales';$original=cms_locale_index($dir);$sources=[];
foreach(cms_theme_locale_files(true) as $file) $sources[$file]=cms_locale_read($root.'/base-minimal/'.$file);
$index=$original;$bundle=compact('index','original','sources');
$values=cms_theme_locale_row($bundle,'skip_to_content');ck(array_keys($values)===array_keys(cms_ui_languages()),'one row in all languages');
$next=cms_theme_locale_row($bundle,'skip_to_content',array_replace($values,['en'=>'Revised {id}']));
$expected=preg_replace('/^[^\n]*\n/',"Revised {id}\n",$sources['locales/en.txt'],1);
ck($next['locales/en.txt']===$expected&&array_diff_assoc($next,$sources)===['locales/en.txt'=>$expected],'only selected locale row changed');
foreach(['menu','missing','../secret'] as $bad) reject(fn()=>cms_theme_locale_row($bundle,$bad));
foreach([array_slice($values,1,true),$values+['xx'=>'extra'],array_replace($values,['en'=>"two\nrows"]),array_replace($values,['en'=>[]]),array_replace($values,['en'=>"\xef\xbb\xbftext"])] as $bad) reject(fn()=>cms_theme_locale_row($bundle,'skip_to_content',$bad));
foreach([['custom.one'=>$index['count']+1,'custom.two'=>$index['count']+1],['custom.one'=>$index['count']+2]] as $bad) {
    $changed=$sources;$changed['locales/ids.json']=json_encode($index['ids']+$bad);
    foreach(array_keys($values) as $lang) $changed['locales/'.$lang.'.txt'].=str_repeat("New\n",max($bad)-$index['count']);
    reject(fn()=>cms_theme_locale_validate_bundle($changed,$original));
}
$labels=cms_theme_locale_labels(['index'=>$index,'sources'=>$next],'en');
ck($labels['skip_to_content']==='Revised {id}'&&isset($labels['menu']),'saved locale labels and core reference in editor');
$sample=cms_presentation_example('field','title');
$sentinel=sys_get_temp_dir().'/preview-'.bin2hex(random_bytes(12));
$source='<article><h2><?=cms_theme_field($m,$view,$item,\'title\')?></h2><?php file_put_contents('.var_export($sentinel,true).', "bad"); ?><p>Static</p><script>window.parent.bad=1</script></article>';
$preview=cms_theme_preview_markup($source,[$sample=>'<unsafe>']);
ck(str_contains($preview['html'],'[&lt;unsafe&gt;]')&&str_contains($preview['html'],'<p>Static</p>'),'declared sample, static markup');
ck(!str_contains($preview['html'],'file_put_contents')&&!file_exists($sentinel)&&$preview['omitted']===1,'PHP never evaluated');
ck(cms_theme_preview_markup('<?= cms_theme_field($m,$view,$item,\'secret\') ?>',[$sample=>'Title'])===['html'=>'','omitted'=>1],'undeclared field not sampled');
reject(fn()=>cms_theme_preview_markup('<?php if (',[]));
$file='blocks/text.php';$active=file_get_contents($root.'/base-minimal/'.$file);$candidate=$active."\n<!-- review fixture -->\n";
$review=cms_theme_review_create($root,[$file=>$candidate],[$file=>hash('sha256',$active)]);
ck(cms_theme_review_validate($root,$review)===['templates/base-minimal/'.$file=>$candidate],'checked review path and contents');
ck(file_get_contents($root.'/base-minimal/'.$file)===$active,'no live write');
reject(fn()=>cms_theme_review_create($root,[$file=>$candidate],[$file=>str_repeat('0',64)]));
foreach(['base','next'] as $key) {$bad=$review;$bad['files'][$file][$key]=str_repeat('0',64);reject(fn()=>cms_theme_review_validate($root,$bad));}
$bad=$review;$bad['files']=['../system/global.dat'=>reset($review['files'])];reject(fn()=>cms_theme_review_validate($root,$bad));
$bad=$review;$bad['files'][$file]['source']='<?php if (';$bad['files'][$file]['next']=hash('sha256',$bad['files'][$file]['source']);reject(fn()=>cms_theme_review_validate($root,$bad));
// A component review belongs to the same theme, with the same revision gates.
$component='components/field-control.php';$componentSource=file_get_contents($root.'/base-minimal/'.$component);
$componentReview=cms_theme_review_create($root,[$component=>$componentSource."\n"],[$component=>hash('sha256',$componentSource)]);
ck(cms_theme_review_validate($root,$componentReview)===['templates/base-minimal/'.$component=>$componentSource."\n"],'component review targets its theme only');
$localeReview=cms_theme_review_create($root,$next,array_map(static fn($v)=>hash('sha256',$v),$sources));
ck(count(cms_theme_review_validate($root,$localeReview))===count($sources),'complete reviewed locale bundle');
unset($localeReview['files']['locales/de.txt']);reject(fn()=>cms_theme_review_validate($root,$localeReview));
$result=cms_label_translation('Value {id} %s','en',static function($messages){$request=json_decode($messages[1]['content'],true);ck($request['target_languages']===['de'=>'German'],'only selected locale targets');return '{"de":"Wert %s {id}"}';},['en','de']);
ck($result===['en'=>'Value {id} %s','de'=>'Wert %s {id}'],'placeholder-preserving translation');
foreach(['{"de":"No placeholder"}','{"de":"%s %s {id}"}','{"de":"%s {other}"}','{"de":"%s {id}","fr":"x"}'] as $bad) reject(fn()=>cms_label_translation('Value {id} %s','en',static fn()=>$bad,['en','de']));
if (($argv[1]??'')==='--review') {echo json_encode($review,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);exit;}
if (($argv[1]??'')==='--fixture') {
    echo '<form data-theme-editor><textarea name="source"></textarea><button type="button" data-theme-copy>Copy</button><button type="button" data-theme-download>Download</button></form><section data-theme-preview><textarea hidden>'.cms_h($preview['html'].'<meta http-equiv="refresh" content="0;url=https://example.test/evil"><img src="https://example.test/secret" onerror="window.parent.bad=1"><a href="javascript:alert(1)">Link</a><iframe src="https://example.test/frame"></iframe><svg onload="alert(1)"></svg><form action="https://example.test/form"><input name="secret"></form><div style="background:url(https://example.test/css)" onclick="alert(1)">Visible</div>').'</textarea><iframe sandbox="" referrerpolicy="no-referrer"></iframe></section>';
    echo '<form id="row"><input name="csrf" value="fixture">'.cms_field_translations(cms_languages(),['en'=>'Original {id}','de'=>'Existing'],true,true).'</form>';exit;
}
echo "PASS: $n theme projection, review, locale bundle, translation and tamper checks.\n";
