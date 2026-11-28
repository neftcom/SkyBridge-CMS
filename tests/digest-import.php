<?php
if (PHP_SAPI!=='cli') exit;
$root=sys_get_temp_dir().'/cms-digest-import-'.bin2hex(random_bytes(12));
define('DR',$root);
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);mkdir(DR.'/data/media',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return in_array($id,['file_manager','news-digest'],true);}
}
require_once dirname(__DIR__).'/modules/news-digest/actions.php';
require_once dirname(__DIR__).'/modules/news-digest/content-import.php';
function digest_check(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
function digest_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){return;}throw new LogicException('Invalid transfer accepted.');}
$db=cms_db();
$key=cms_content_type_save($db,['type_key'=>'fixture','title'=>'Fixture','revision'=>0,'enabled'=>1]);
foreach([['when','date'],['origin','url'],['status','text']] as [$field,$kind])
    cms_content_field_save($db,['type_key'=>$key,'type_revision'=>cms_content_type($db,$key)['revision'],
        'field_key'=>$field,'title'=>$field,'field_type'=>$kind,'public'=>1]);
$schema=cms_content_type($db,$key)['revision'];
$group=cms_content_set_save($db,['set_key'=>'fixture-group','title'=>'Group','kind'=>'catalog','revision'=>0]);
$event=['url'=>'https://example.test/event','source'=>'https://example.test/events','kind'=>'event','title'=>'Event',
    'date'=>'','event_date'=>'2099-12-01','event_status'=>'scheduled','excerpt'=>'Metadata','source_text'=>'<script>test</script>'];
$import=sps_digest_import_result([$event]);$id=$import['ids'][0];
$s=sps_digest_read();$item=$s['items'][$id];
$revision=sps_digest_candidate_revision($item,'source');
$mapping="when=event_date\norigin=source_url\nstatus=event_status";
digest_check(sps_digest_source_ready($item,$s),'event in same queue');
digest_reject(fn()=>sps_digest_transfer_to_core($id,$revision,$key,$schema,'source',false,$mapping,[$group],'en'));
digest_reject(fn()=>sps_digest_transfer_to_core($id,str_repeat('0',64),$key,$schema,'source',true,$mapping,[$group],'en'));
digest_reject(fn()=>sps_digest_transfer_to_core($id,$revision,$key,$schema,'source',true,'unknown=event_date',[],'en'));
digest_check(sps_digest_receipts()===[],'failed imports have no receipt');
$r=sps_digest_transfer_to_core($id,$revision,$key,$schema,'source',true,$mapping,[$group],'en');
$entry=cms_content_entry($db,$r['entry_id']);
$values=array_column(cms_content_values($db,$key,$entry['entry_id']),'value','field_key');
digest_check($entry['state']==='draft'&&$entry['locale']==='en','draft and chosen language');
digest_check($values===['when'=>'2099-12-01','origin'=>'https://example.test/event','status'=>'scheduled']||
    ($values['when']==='2099-12-01'&&$values['origin']==='https://example.test/event'&&$values['status']==='scheduled'),'typed metadata');
digest_check(cms_content_members($db,$entry['entry_id'])===[$group],'common group');
digest_check(str_contains($entry['body'],'&lt;script&gt;'),'source HTML escaped');
$repeat=sps_digest_transfer_to_core($id,$revision,$key,$schema,'source',true,$mapping,[$group],'en');
digest_check(!$repeat['created']&&$repeat['entry_id']===$r['entry_id'],'idempotent transfer');
$changed=sps_digest_import_result([array_replace($event,['event_status'=>'cancelled'])]);
digest_check($changed['transferred']===1&&$changed['updated']===1,'new source observation only');
digest_check(cms_content_entry($db,$entry['entry_id'])===$entry,'source does not overwrite editor');
digest_check(!sps_digest_source_ready(sps_digest_read()['items'][$id],sps_digest_read()),'cancelled source unavailable');
$alias=sps_digest_import_result([array_replace($event,['url'=>'https://example.test/event#fragment'])]);
digest_check($alias['transferred']===1&&$alias['added']===0,'stable exact URL alias');
digest_reject(fn()=>sps_digest_moderate($id,'dismiss'));
$denied=['kind'=>'telegram-reference','url'=>'https://t.me/example/1','source'=>'https://t.me/example','title'=>'Reference','date'=>'','excerpt'=>'Reference'];
digest_check(!sps_digest_source_ready($denied,sps_digest_read()),'reference without rights denied');
cms_query($db,'DELETE FROM core_content_entries WHERE entry_id=?',[$entry['entry_id']]);
digest_check(sps_digest_receipts()[$id]['entry_id']===null,'deleted record keeps receipt');
digest_check(sps_digest_import_result([$event])['transferred']===1,'no resurrection');
echo "PASS: constructor-only source import, mapping, groups, permissions, source observations and tombstones.\n";
