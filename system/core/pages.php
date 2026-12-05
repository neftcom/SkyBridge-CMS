<?php
require_once __DIR__.'/page-write.php';
// The structured page row is authoritative. The record-address adapter only
// projects the current editor protocol in memory; no page data file is read.
function cms_page_seed(): array {
    static $seed=null;
    if ($seed!==null) return $seed;
    $raw=file_get_contents(__DIR__.'/page-seed.json');
    if ($raw===false) throw new RuntimeException('Missing page seed.');
    $row=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    $row['body_json']=json_encode($row['body'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    unset($row['body']);return $seed=$row+['position'=>0,'modified'=>0,'revision'=>1];
}
function cms_content_page_empty_body(): string {
    $body=json_decode(cms_page_seed()['body_json'],true,32,JSON_THROW_ON_ERROR);
    $body['source_html']='';
    return json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}
function cms_page_assert_clean(?string $site=null): void {
    $site??=defined('DR')?DR:dirname(__DIR__,2);
    static $checked=[];
    if (isset($checked[$site])) return;
    foreach(['pages/list.dat','pages/cfg_*.dat','pages/page_*.dat','navigation/links_*.dat','navigation/html_*.dat','navigation/*_bloks.dat'] as $pattern)
        if (glob($site.'/data/'.$pattern)) throw new RuntimeException('Use a clean site root; existing file pages are not imported.');
    $checked[$site]=true;
}
function cms_page_initialize(PDO $db): void {
    cms_page_assert_clean();
    $s=cms_page_seed();
    cms_page_store_inside($db,$s['uid'],0,array_intersect_key($s,array_fill_keys(CMS_PAGE_WRITE_FIELDS,true)));
    cms_query($db,"INSERT INTO core_navigation_groups(group_id,kind,side,position) VALUES('gorizont','links','top',0)");
    cms_query($db,"INSERT INTO core_navigation_links(group_id,page_uid,label,position) VALUES('gorizont',?,?,0)",[$s['uid'],$s['name']]);
}
function cms_page_db(?string $site=null): ?PDO {
    $site??=defined('DR')?DR:dirname(__DIR__,2);
    cms_page_assert_clean($site);
    return cms_store_db($site);
}
function cms_page_get(string $slug,?string $site=null): ?array {
    if (!preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$slug)) return null;
    $db=cms_page_db($site);
    if (!$db) {$s=cms_page_seed();return $slug===$s['slug']?$s:null;}
    $row=cms_query($db,'SELECT p.*,e.entry_id,e.title AS object_title,e.summary AS object_summary,e.updated_at AS object_modified
        FROM core_page_document_rows p LEFT JOIN core_content_pages cp ON cp.page_uid=p.uid
        LEFT JOIN core_content_entries e ON e.entry_id=cp.entry_id WHERE p.slug=?',[$slug])->fetch();
    if (!$row) return null;
    if ($row['entry_id']!==null) {
        $row['body_json']=cms_content_page_empty_body();
        $row['name']=$row['title']=htmlspecialchars($row['object_title'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $row['description']=htmlspecialchars($row['object_summary'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $row['modified']=max((int)$row['modified'],(int)$row['object_modified']);
    }
    unset($row['object_title'],$row['object_summary'],$row['object_modified'],$row['document_subject'],$row['binding_uid']);
    return $row;
}
function cms_page_list(?string $site=null): array {
    $db=cms_page_db($site);
    return $db?$db->query('SELECT slug FROM core_pages ORDER BY position,uid')->fetchAll(PDO::FETCH_COLUMN):[cms_page_seed()['slug']];
}
function cms_page_fields(array $p): array {
    return [$p['name'],$p['title'],$p['keywords'],$p['description'],(string)$p['access'],$p['module'],(string)$p['modified'],$p['layout'],(string)$p['sitemap'],$p['published']?'':'hidden',$p['uid']];
}
function cms_page_record_read(array $a): ?string {
    if ($a['key']==='list.dat') return json_encode(cms_page_list($a['site']),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    if (!preg_match('/^(cfg_|page_)([a-zA-Z0-9._-]+)\.dat$/D',$a['key'],$m)) throw new InvalidArgumentException('Invalid page record.');
    $p=cms_page_get($m[2],$a['site']);
    if (!$p) return null;
    return $m[1]==='cfg_'?implode('<||>',cms_page_fields($p)):$p['body_json'];
}
function cms_page_validate_row(string $slug,string $row,string $bytes): array {
    require_once __DIR__.'/site-editor/article.php';
    $f=explode('<||>',$row);
    if (!sps_page_slug_valid($slug)||count($f)!==11||!preg_match('/^[a-f0-9]{32}$/D',$f[10])
        ||!in_array($f[4],['0','1','2'],true)||!in_array($f[8],['0','1'],true)
        ||!in_array($f[9],['','hidden'],true)||!ctype_digit($f[6]))
        throw new InvalidArgumentException('Invalid page metadata.');
    if ($f[5]!=='no/module'&&(!cms_module_id_valid($f[5])||!Module::isIntegrationPage($f[5])||!empty(Module::registry()[$f[5]]['block']))) throw new InvalidArgumentException('Use a universal page block for this module.');
    if (!preg_match('//u',$row)||str_contains($row,"\0")) throw new InvalidArgumentException('Invalid page text.');
    // Decode/encode current article contract before persistent storage.
    $body=sps_article_bytes(sps_article_decode($bytes));
    return ['uid'=>$f[10],'slug'=>$slug,'name'=>$f[0],'title'=>$f[1],'keywords'=>$f[2],'description'=>$f[3],
        'access'=>(int)$f[4],'published'=>$f[9]===''?1:0,'module'=>$f[5],'modified'=>(int)$f[6],
        'layout'=>$f[7],'sitemap'=>(int)$f[8],'body_json'=>$body];
}
// One raw edit snapshot, with the binding guard in the same SQL read.
// Do not use the public projection: its title and modified fields may be derived.
function cms_page_edit_snapshot(PDO $db,string $slug): ?array {
    return cms_query($db,'SELECT p.*,cp.entry_id AS bound_entry_id FROM core_page_document_rows p
        LEFT JOIN core_content_pages cp ON cp.page_uid=p.uid WHERE p.slug=?',[$slug])->fetch()?:null;
}
function cms_page_write_inside(PDO $db,string $slug,string $row,string $bytes,?string $previous,?string $expectedRow,?string $expectedBody): void {
    if (!$db->inTransaction()) throw new LogicException('Page transaction required.');
    $p=cms_page_validate_row($slug,$row,$bytes);
    $old=$previous===null?null:cms_page_edit_snapshot($db,$previous);
    $fields=array_diff_key($p,['uid'=>true]);
    if ($previous===null) {
        cms_page_store_document_inside($db,$p['uid'],0,$fields,null);
        return;
    }
    if ($old&&$old['bound_entry_id']!==null) throw new DomainException('Edit this page through its content object.');
    if (!$old||$old['uid']!==$p['uid']||implode('<||>',cms_page_fields($old))!==$expectedRow||$old['body_json']!==$expectedBody)
        throw new DomainException('Page changed.');
    if ($p['module']!=='no/module'&&cms_query($db,'SELECT 1 FROM core_site_sections WHERE page_uid=?',[$p['uid']])->fetchColumn()!==false)
        throw new DomainException('A site builder page must use core content blocks.');
    if ($p['access']!==1||$p['published']!==1) {
        if (cms_query($db,'SELECT 1 FROM core_site_hosts WHERE home_uid=?',[$p['uid']])->fetchColumn()!==false)
            throw new DomainException('Select another public homepage for the registered subdomains first.');
    }
    cms_page_store_document_inside($db,$p['uid'],(int)$old['revision'],$fields,$old);
}
// The ordinary editor and related-document relinking use the same domain
// boundary. The history snapshot, row CAS and media references share the
// caller's database transaction, including during address changes.
function cms_page_store_document_inside(PDO $db,string $uid,int $revision,array $fields,?array $old): void {
    if (!$db->inTransaction()) throw new LogicException('Page document transaction required.');
    require_once __DIR__.'/site-editor/history.php';
    if (($old===null)!==($revision===0)||($old!==null&&($old['uid']!==$uid||(int)$old['revision']!==$revision)))
        throw new DomainException('Page changed.');
    $record=sps_article_decode($fields['body_json']);
    $prior=$old===null?null:sps_article_decode($old['body_json']);
    cms_page_document_validate_changed_html($record,$prior);
    // History identity is controlled by the live document, never a submitted
    // document. A newly copied page receives its own lineage when edited.
    unset($record['history_id'],$record['history_version']);
    $history=null;
    if ($old!==null) {
        $next=array_replace($old,$fields);
        $prepared=sps_history_prepare_inside($db,implode('<||>',cms_page_fields($old)),
            implode('<||>',cms_page_fields($next)),$prior,$record,$uid);
        $record=$prepared['record'];$history=$prepared['history'];
    }
    $fields['body_json']=sps_article_bytes($record);
    cms_page_store_inside($db,$uid,$revision,$fields);
    require_once __DIR__.'/page-media.php';
    require_once __DIR__.'/document-finalization.php';
    $site=defined('DR')?DR:dirname(__DIR__,2);
    cms_document_finalize_inside($db,'page',$uid,$revision+1,cms_page_media_refs($fields['body_json'],$site),$history);
}
function cms_page_body_write_inside(PDO $db,array $a,string $bytes): void {
    if (!$db->inTransaction()) throw new LogicException('Page write transaction required.');
    require_once __DIR__.'/site-editor/article.php';
    if (!preg_match('/^page_([a-zA-Z0-9._-]+)\.dat$/D',$a['key'],$m)) throw new LogicException('Page metadata and list require the page service.');
    $record=sps_article_bytes(sps_article_decode($bytes));
    $old=cms_page_edit_snapshot($db,$m[1]);
    if ($old&&$old['bound_entry_id']!==null) throw new DomainException('Edit this page through its content object.');
    if (!$old) throw new DomainException('Page not found.');
    $uid=$old['uid'];
    cms_page_store_document_inside($db,$uid,(int)$old['revision'],['body_json'=>$record,'modified'=>time()],$old);
}
function cms_page_delete(string $slug): bool {
    if (sps_page_protected_address($slug,$GLOBALS['Config']->indexPage??'index')) throw new DomainException('The main page cannot be deleted.');
    $db=cms_db();
    return cms_transaction($db,static function(PDO $db) use($slug) {
        // Registered homepage references are RESTRICT; blocks, translations
        // and navigation entries cascade by immutable UID.
        $page=cms_query($db,'SELECT uid,revision FROM core_pages WHERE slug=?',[$slug])->fetch();
        if (!$page) return false;
        $uid=$page['uid'];
        if (cms_query($db,'SELECT 1 FROM core_content_pages WHERE page_uid=?',[$uid])->fetchColumn()!==false) throw new DomainException('Manage this page in the content editor.');
        if (cms_query($db,'SELECT 1 FROM core_site_sections WHERE page_uid=?',[$uid])->fetchColumn()!==false) throw new DomainException('Disable this section in the site builder.');
        if (cms_query($db,'SELECT 1 FROM core_site_hosts WHERE home_uid=?',[$uid])->fetchColumn()!==false) throw new DomainException('Select another homepage for the registered subdomains first.');
        cms_page_remove_inside($db,$uid,(int)$page['revision']);
        return true;
    });
}
