<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-import-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);mkdir(DR.'/data/media',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return $id==='file_manager';}
}
require $source.'/system/core/blocks.php';
require $source.'/system/core/content-import.php';
require $source.'/system/core/content-query.php';
function import_check(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
function import_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){return;}throw new LogicException('Invalid import accepted.');}
$db=cms_db();$key=cms_content_type_save($db,['type_key'=>'import-fixture','title'=>'Fixture','revision'=>0,'enabled'=>1]);
cms_content_field_save($db,['type_key'=>$key,'type_revision'=>cms_content_type($db,$key)['revision'],'field_key'=>'number','title'=>'Number','field_type'=>'number','required'=>1]);
$post=['type_key'=>$key,'type_revision'=>cms_content_type($db,$key)['revision'],'title'=>'Source','summary'=>'Summary',
    'paragraphs'=>['<script>alert(1)</script> & "text"'],'locale'=>'en','source_url'=>'https://example.test/material'];
$id=hash('sha256','item');$evidence=hash('sha256','revision 1');
$alias=cms_content_import_alias_hash('url:example.test/material');
$post['aliases']=[$alias];
$r=cms_content_import_draft($db,'fixture',$id,$evidence,$post);
$entry=cms_content_entry($db,$r['entry_id']);
import_check($r['created']&&$entry['state']==='draft'&&(int)$entry['revision']===1,'draft only');
import_check($entry['body']==='<p>&lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;text&quot;</p>','source text escaped');
import_check(cms_content_import_for_entry($db,$entry['entry_id'])['source_url']===$post['source_url'],'private provenance');
import_check(cms_content_public_entry($db,['type'=>$key],$entry['entry_id'])===null,'no anonymous draft');
$second=cms_content_import_draft($db,'fixture',$id,$evidence,$post);
import_check(!$second['created']&&!$second['source_changed']&&$second['entry_id']===$r['entry_id'],'idempotent');
$changed=cms_content_import_draft($db,'fixture',$id,hash('sha256','revision 2'),array_replace($post,['title'=>'New source title']));
import_check($changed['source_changed']&&cms_content_entry($db,$r['entry_id'])['title']==='Source','no overwrite');
import_reject(fn()=>cms_content_import_draft($db,'fixture',$id,$evidence,array_replace($post,['type_key'=>'page','type_revision'=>1])));
import_check(cms_content_import_alias_map($db,'fixture')===[$alias=>$id],'stable alias index');
$duplicate=hash('sha256','different source ID');
import_reject(fn()=>cms_content_import_draft($db,'fixture',$duplicate,$evidence,$post));
import_check(cms_content_import_lookup($db,'fixture',$duplicate)===null,'alias conflict rolls back claim');
$bad=hash('sha256','invalid');
$badPost=array_replace($post,['aliases'=>[cms_content_import_alias_hash('invalid')]]);
import_reject(fn()=>cms_content_import_draft($db,'fixture',$bad,$evidence,$badPost+['values'=>['number'=>'bad']]));
import_check(cms_content_import_lookup($db,'fixture',$bad)===null,'rollback reserved identity');
import_reject(fn()=>cms_content_import_draft($db,'fixture',$bad,$evidence,$badPost+['state'=>'published']));
import_reject(fn()=>cms_content_import_draft($db,'fixture',$bad,$evidence,array_replace($badPost,['type_revision'=>999])));
import_check(cms_content_import_lookup($db,'fixture',$bad)===null,'rollback obsolete definition');
// A caller-owned transaction binds an import to a source snapshot.
$outer=hash('sha256','outer transaction');
$outerPost=array_replace($post,['aliases'=>[cms_content_import_alias_hash('outer transaction')]]);
$db->beginTransaction();
$outerResult=cms_content_import_draft($db,'fixture',$outer,$evidence,$outerPost);
$db->rollBack();
import_check(cms_content_import_lookup($db,'fixture',$outer)===null&&cms_content_entry($db,$outerResult['entry_id'])===null,'outer rollback removes document and receipt');
import_check((int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn()===1,'one record');
import_check((int)$db->query("SELECT count(*) FROM core_history_snapshots WHERE kind='material'")->fetchColumn()===1,'one history revision');
cms_query($db,'DELETE FROM core_content_entries WHERE entry_id=?',[$r['entry_id']]);
import_check(cms_content_import_lookup($db,'fixture',$id)['entry_id']===null,'deletion receipt');
import_reject(fn()=>cms_content_import_draft($db,'fixture',$id,$evidence,$post));
import_reject(fn()=>cms_content_import_draft($db,'fixture',$duplicate,$evidence,$post));
import_check(cms_content_import_alias_map($db,'fixture')===[$alias=>$id],'alias survives deletion');
import_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: universal draft import, atomic identity, source changes, privacy, rollback and tombstone.\n";
