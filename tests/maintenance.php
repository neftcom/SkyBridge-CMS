<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require __DIR__.'/publication.php';
require_once $source.'/system/content-backup.php';
require_once $source.'/system/admin-factor.php';
require_once $source.'/modules/site-editor/history.php';

check(sps_article_video_field('https://example.test/watch?a=1&b=2')==='https://example.test/watch?a=1&amp;b=2'
    && sps_article_video_field('/files/Расчет.mp4')==='/files/Расчет.mp4' && sps_article_video_field('file:///tmp/video')===null,
    'compatible and validated video URLs');
$priv=DR.'/data/private';
if (!is_dir(DR.'/data/config')) mkdir(DR.'/data/config');
check(sps_factor_code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ',1,8)==='94287082','RFC 6238 vector at 59 seconds');
$secret=sps_factor_secret();$step=intdiv(time(),30);
[$marker,$recovery]=sps_factor_enable('',$secret,sps_factor_code($secret,$step));
check(sps_factor_marker()===$marker && count(array_unique($recovery))===8,'confirmed enrollment');
unlink(DR.'/data/config/admin-factor.dat');
check(sps_factor_marker()===$marker,'private factor survives a missing deployment marker');
check(sps_factor_auth(sps_factor_code($secret,$step))===false && sps_factor_auth('')===false,'used or missing time code');
check(sps_factor_auth($recovery[0])===$marker && sps_factor_auth($recovery[0])===false,'consume recovery code exactly once');
check(sps_factor_auth(sps_factor_code($secret,$step+1))===$marker,'next time code');
$off=sps_factor_auth($recovery[1],true,$marker);
check(str_starts_with($off,'off-') && sps_factor_auth('')===$off && !is_file($priv.'/login/'.$marker.'.json'),'disable rotates generation');

$dir=DR.'/data/modules/newstape';
$base=array_fill(0,16,'');$base[0]='revision-test';$base[1]='Первый вариант';$base[9]='123';
$base[12]=rawurlencode(json_encode(['/files/отчет.pdf']));$base[13]=rawurlencode(json_encode([['title'=>'Источник','url'=>'https://example.test/source']]));
$base[14]='stable-test-reference';
$first=sps_article_empty('<p>Первый текст</p>');$first['summary']='Первый анонс';
sps_article_save_row($dir,$base[0],null,implode('^',$base),sps_article_bytes($first));
$base[9]='456';
sps_article_save_row($dir,$base[0],$base[0],implode('^',$base),sps_article_bytes($first));
check(!sps_history_current('newstape',$base[0])['history'],'saving an unchanged form creates no snapshot');
$changed=$base;$changed[0]='revision-renamed';$changed[1]='Следующий заголовок';$changed[12]=$changed[13]='';
$second=$first;$second['source_html']='<p>Следующий текст</p>';$second['summary']='Анонс 2';
sps_article_save_row($dir,$changed[0],$base[0],implode('^',$changed),sps_article_bytes($second));
$live=sps_history_current('newstape',$changed[0]);$files=sps_history_versions($live['history']);
check(count($files)===1,'rename and edit share one version');
$version=basename($files[0],'.dat');
try {sps_history_restore('newstape',$changed[0],$live,$version,'stale');throw new LogicException('accepted stale restore');}
catch (RuntimeException $e) {check(str_contains($e->getMessage(),'изменен'),'stale restore message');}
sps_history_restore('newstape',$changed[0],$live,$version,$live['revision']);
$live=sps_history_current('newstape',$changed[0]);$fields=explode('^',$live['row']);
check($fields[0]===$changed[0] && $fields[1]===$base[1] && $fields[12]===$base[12] && $fields[13]===$base[13] && $fields[14]===$base[14]
    && $live['article']['source_html']===$first['source_html'] && $live['article']['summary']===$first['summary']
    && count(sps_history_versions($live['history']))===2,'restore text, summary, links and files and preserve the current URL');

Page::add('page-history','До','До','','','1','no/module','def/template','<p>До</p>',true);
Page::add('page-history','После','После','','','0','no/module','def/template','<p>После</p>',false);
$page=sps_history_current('page','page-history');$version=basename(sps_history_versions($page['history'])[0],'.dat');
sps_history_restore('page','page-history',$page,$version,$page['revision']);
check(Page::contentDat('page-history')==='<p>До</p>' && (new Page('page-history'))->inSitemap,'restore page metadata, sitemap visibility and HTML');

if (!is_dir(DR.'/data/media')) mkdir(DR.'/data/media');
file_put_contents(DR.'/data/media/отчет.pdf',random_bytes(1500));
require_once $source.'/system/site-text.php';
sps_site_text_save(DR,'/robots.txt',"User-agent: *\n",sps_site_text_revision(null));
file_put_contents(DR.'/data/config/config.dat',json_encode(['header'=>'Company','adminPassword'=>'test-hash','ipBan'=>'']));
chmod(DR.'/data/config/config.dat',0640);
$config=System::getConfig();
check($config->ipBan===[],'normalize old empty IP list');
file_put_contents(DR.'/data/config/config.dat',json_encode(['header'=>'Company','adminPassword'=>'rotated','ipBan'=>'']));
$config->header='New company';
check(System::saveConfig($config) && json_decode(file_get_contents(DR.'/data/config/config.dat'))->adminPassword==='rotated','independent setting changes merge');
clearstatcache();
check((fileperms(DR.'/data/config/config.dat')&0777)===0640,'CLI save preserves configuration permissions');
$config=System::getConfig();
file_put_contents(DR.'/data/config/config.dat',json_encode(['header'=>'Parallel edit','adminPassword'=>'rotated','ipBan'=>'']));
$config->header='Stale edit';
check(!System::saveConfig($config),'concurrent edit of the same setting conflicts');
$page=new Page('page-history');
$page->show='2';
check(!$page->visibleTo((object)['authorized'=>false,'preferences'=>1])
    && !$page->visibleTo((object)['authorized'=>true,'preferences'=>0])
    && $page->visibleTo((object)['authorized'=>true,'preferences'=>1]),'restricted page membership');
require_once $source.'/modules/events/save.php';
sps_event_save(null,'sample-a',sps_event_record_encode(['name_event'=>'sample record']),'sample body');
sps_event_save('sample-a','sample-b',sps_event_record_encode(['name_event'=>'new record']),'new body');
$eventDir=DR.'/data/modules/events/';
check(!file_exists($eventDir.'cfg_sample-a.dat') && file_get_contents($eventDir.'content_sample-b.dat')==='new body'
    && in_array('sample-b',file($eventDir.'list.dat',FILE_IGNORE_NEW_LINES),true),'atomic event index rename');
file_put_contents(DR.'/data/config/config.dat','private fixture');
mkdir(DR.'/data/modules/contact-inbox');file_put_contents(DR.'/data/modules/contact-inbox/queue.dat','private fixture');
if (!is_dir(DR.'/data/modules/telegram')) mkdir(DR.'/data/modules/telegram');
file_put_contents(DR.'/data/modules/telegram/telegram.dat','private fixture');
for ($i=0;$i<23;$i++) Page::add('page-history','Правка '.$i,'До','','','1','no/module','def/template','<p>До</p>',true);
$page=sps_history_current('page','page-history');
check(count(sps_history_versions($page['history']))===20,'cap page history and preserve a separate version for metadata-only changes');
require_once $source.'/system/storage/media-trash.php';
$trashFixture=DR.'/data/media/trash-backup-test.txt';file_put_contents($trashFixture,'recoverable fixture');
$trashResult=sps_trash_move([$trashFixture]);$trashId=$trashResult['moved'][0];
check($trashResult['error']==='' && !file_exists($trashFixture),'trash fixture is recoverable');
$backupDir=sps_private_area('backups');
for ($i=1;$i<=8;$i++) touch($backupDir.'/'.date('Y-m-d',strtotime("-$i days")).'.zip');
$day=sps_backup_create();$zip=$backupDir.'/'.$day.'.zip';
check(count(sps_backup_list($backupDir))===7,'seven daily archives');
$restored=$priv.'/verified';$manifest=sps_backup_unpack($zip,$restored);
foreach (sps_backup_files() as $name) if (!str_ends_with($name,'/'))
    check(hash_file('sha256',DR.'/'.$name)===hash_file('sha256',$restored.'/'.$name),'staged roundtrip '.$name);
foreach (['data/config/config.dat','data/config/emails.dat','data/config/admin-factor.dat',
    'data/modules/contact-inbox','data/modules/telegram','data/private/login','data/private/ai','data/private/editor-drafts','login'] as $excluded)
    check(!file_exists($restored.'/'.$excluded),'excluded protected state: '.$excluded);
$trashRelative='data/private/media-trash/'.$trashId;
check(file_get_contents($restored.'/'.$trashRelative.'/payload')==='recoverable fixture'
    && is_file($restored.'/'.$trashRelative.'/entry.json'),'trash payload and metadata preserved in verified archive');
$hash=hash_file('sha256',$zip);file_put_contents(DR.'/data/media/отчет.pdf','updated');
check(sps_backup_create()===$day && hash_file('sha256',$zip)===$hash,'daily run is idempotent');
sps_backup_create(true);
check(hash_file('sha256',$zip)!==$hash,'manual refresh captures new content');
$broken=$priv.'/broken.zip';copy($zip,$broken);$z=new ZipArchive();$z->open($broken);
$z->addFromString('data/media/отчет.pdf','different');$z->close();
try {sps_backup_unpack($broken,$priv.'/broken-stage');throw new LogicException('corrupt content accepted');}
catch (RuntimeException $e) {check(!is_dir($priv.'/broken-stage') && str_contains($e->getMessage(),'SHA-256'),'discard corrupt restore');}
echo "OK: 2FA, recovery, article/page history, backup retention and verified restoration.\n";
