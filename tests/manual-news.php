<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);define('DR',sys_get_temp_dir().'/sps-manual-'.bin2hex(random_bytes(8)));
require_once $root.'/system/storage/paths.php';
require $root.'/modules/news-digest/actions.php';
function check($ok,$label) {if (!$ok) throw new RuntimeException($label);}
function clean($p) {if (!is_dir($p)) return;foreach(new FilesystemIterator($p,FilesystemIterator::SKIP_DOTS) as $e) {if($e->isDir()&&!$e->isLink())clean($e->getPathname());else unlink($e->getPathname());}rmdir($p);}
mkdir(DR,0700);register_shutdown_function(static fn()=>clean(DR));
foreach (['digest','digest-draft'] as $profile) {
    [$def,$dir,$file]=sps_ai_prompt_paths($profile);
    if (!is_dir($dir)) mkdir($dir,0700,true);
    copy($root.'/data/modules/news-digest/prompts/'.$profile.'.txt',$file);
}
$post=['manual_text'=>'Инженеры испытали новый метод контроля. Исходные данные предоставлены редактором.','manual_confirmed'=>'1'];
$id=sps_digest_manual_import($post);
check($id===sps_digest_manual_import($post),'deduplication');
check(sps_digest_read()['items'][$id]['url']==='','no invented URL');
$mock=static fn($messages)=>json_encode(['title'=>'Испытание метода контроля','summary'=>'Испытания метода','paragraphs'=>['Инженеры испытали новый метод контроля.'],'phrase'=>'метод контроля','seo_title'=>'Испытания','description'=>'Испытания метода контроля'],JSON_UNESCAPED_UNICODE);
try {sps_digest_manual_draft($id,static fn()=>throw new RuntimeException('AI offline'));throw new LogicException('Unexpected success');}catch(RuntimeException $expected){}
check(isset(sps_digest_read()['items'][$id]) && empty(sps_digest_read()['items'][$id]['draft']),'source retained on model failure');
$item=sps_digest_manual_draft($id,$mock);
check(sps_digest_draft_current($item) && $item['draft']['title']==='Испытание метода контроля','draft without topic match');
check(sps_digest_published_news()===[] && sps_digest_catalogs(sps_digest_read())===[],'never publishes');
$web=sps_digest_manual_import(['manual_url'=>'https://example.test/a','manual_confirmed'=>'1'],static fn($u)=>['url'=>$u,'type'=>'text/plain; charset=UTF-8','body'=>'Полевые испытания проведены.']);
check(sps_digest_read()['items'][$web]['url']==='https://example.test/a','real source URL');
check(sps_digest_manual_draft($id,static fn()=>throw new RuntimeException('Must not request again'))===$item,'current draft reused');
try {sps_digest_manual_text(str_repeat('а',12001));throw new LogicException('Oversized text accepted');}catch(InvalidArgumentException $expected){}
if (class_exists('DOMDocument')) {
    $html='<html><head><title>Испытания</title></head><body><nav>MENU</nav><article><p>'.str_repeat('Инженерные испытания. ',12).'</p><script>SECRET_SCRIPT</script></article></body></html>';
    $entry=sps_digest_manual_extract(['type'=>'text/html; charset=UTF-8','body'=>$html]);
    check($entry['title']==='Испытания' && str_contains($entry['text'],'Инженерные испытания') && !str_contains($entry['text'],'MENU') && !str_contains($entry['text'],'SECRET_SCRIPT'),'HTML extraction');
}
foreach ([['manual_text'=>'тест'],['manual_url'=>'https://t.me/test/1','manual_text'=>'тест','manual_confirmed'=>'1'],['manual_url'=>'http://127.0.0.1/','manual_confirmed'=>'1']] as $bad) {
    try{sps_digest_manual_import($bad);throw new LogicException('Invalid import accepted');}catch(RuntimeException|InvalidArgumentException $e){}
}
try {sps_digest_manual_import(['manual_url'=>'https://example.test/a','manual_confirmed'=>'1'],static fn($u)=>['url'=>'https://t.me/test/1','type'=>'text/plain','body'=>'blocked']);throw new LogicException('Telegram redirect accepted');}catch(RuntimeException $e){}
echo "OK: manual source, draft without scoring, duplicate handling, provenance, no publication, protected sources.\n";
