<?php
// Internal persistence boundary shared by ordinary pages, typed pages and the
// structure builder. Domain callers still authorize and validate their content.
const CMS_PAGE_WRITE_FIELDS=['slug','name','title','keywords','description','access','published','module','layout','sitemap','modified','body_json'];
function cms_page_write_fields(array $input,bool $create): array {
    if (!$input||array_diff(array_keys($input),CMS_PAGE_WRITE_FIELDS)) throw new InvalidArgumentException('Invalid page write fields.');
    if ($create) {
        $input+=['keywords'=>'','description'=>'','module'=>'no/module','layout'=>'def/template'];
        if (array_diff(CMS_PAGE_WRITE_FIELDS,array_keys($input))) throw new InvalidArgumentException('Incomplete new page.');
    }
    $out=[];
    foreach(CMS_PAGE_WRITE_FIELDS as $field) {
        if (!array_key_exists($field,$input)) continue;
        $value=$input[$field];
        $valid=match($field) {
            'access'=>in_array($value,[0,1,2],true),
            'published','sitemap'=>in_array($value,[0,1],true),
            'modified'=>is_int($value)&&$value>=0,
            'body_json'=>is_string($value)&&json_validate($value),
            'slug'=>is_string($value)&&strlen($value)<=180&&preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$value)===1,
            default=>is_string($value)&&preg_match('//u',$value)===1&&!str_contains($value,"\0")
        };
        if (!$valid) throw new InvalidArgumentException('Invalid page field: '.$field);
        $out[$field]=$value;
    }
    return $out;
}
function cms_page_write_plan(string $uid,int $revision,array $input): array {
    if (!preg_match('/^[a-f0-9]{32}$/D',$uid)||$revision<0) throw new InvalidArgumentException('Invalid page identity or revision.');
    $fields=cms_page_write_fields($input,$revision===0);$keys=array_keys($fields);$args=array_values($fields);
    if ($revision===0) {
        $sql='INSERT INTO core_pages('.implode(',',$keys).',uid,position) VALUES('.implode(',',array_fill(0,count($keys)+1,'?')).', (SELECT coalesce(max(position),-1)+1 FROM core_pages))';
        $args[]=$uid;
    } else {
        $sql='UPDATE core_pages SET '.implode(',',array_map(static fn($field)=>$field.'=?',$keys)).',revision=revision+1 WHERE uid=? AND revision=?';
        array_push($args,$uid,$revision);
    }
    return compact('sql','args');
}
function cms_page_address_plan(string $uid,string $slug): array {
    // Internal section slugs are not the public address. Check both namespaces
    // in the writer transaction; another origin has its own managed routes.
    $sql='SELECT 1 FROM core_pages WHERE uid<>? AND slug=? COLLATE NOCASE
        UNION ALL SELECT 1 FROM core_site_sections WHERE page_uid<>? AND host_origin IS NULL AND route_path=? COLLATE NOCASE LIMIT 1';
    return ['sql'=>$sql,'args'=>[$uid,$slug,$uid,'/'.$slug]];
}
function cms_page_address_guard_inside(PDO $db,string $uid,string $slug): void {
    if (!$db->inTransaction()) throw new LogicException('Page address transaction required.');
    $plan=cms_page_address_plan($uid,$slug);
    if (cms_query($db,$plan['sql'],$plan['args'])->fetchColumn()!==false)
        throw new DomainException('Page address already used.');
}
function cms_page_store_inside(PDO $db,string $uid,int $revision,array $input): string {
    if (!$db->inTransaction()) throw new LogicException('Page write transaction required.');
    $plan=cms_page_write_plan($uid,$revision,$input);
    // Obtain the SQLite writer lock before checking the other namespace.
    // The following CAS still rejects stale revision tokens.
    if (isset($input['slug'])) {
        $db->exec('UPDATE core_pages SET revision=revision WHERE 0');
        cms_page_address_guard_inside($db,$uid,$input['slug']);
    }
    if (cms_query($db,$plan['sql'],$plan['args'])->rowCount()!==1) throw new DomainException('Page changed.');
    return $uid;
}

// Common cleanup after the domain caller has resolved protected addresses,
// attached materials and managed structures. Retain the material itself.
function cms_page_remove_inside(PDO $db,string $uid,int $revision): void {
    if (!$db->inTransaction()) throw new LogicException('Page removal transaction required.');
    if (!preg_match('/^[a-f0-9]{32}$/D',$uid)||$revision<1) throw new InvalidArgumentException('Invalid page identity or revision.');
    $db->exec('UPDATE core_pages SET revision=revision WHERE 0');
    if (cms_query($db,'SELECT 1 FROM core_pages WHERE uid=? AND revision=?',[$uid,$revision])->fetchColumn()===false)
        throw new DomainException('Page changed.');
    if (cms_query($db,'SELECT 1 FROM core_content_pages WHERE page_uid=? UNION ALL
        SELECT 1 FROM core_site_sections WHERE page_uid=? UNION ALL
        SELECT 1 FROM core_site_hosts WHERE home_uid=? LIMIT 1',[$uid,$uid,$uid])->fetchColumn()!==false)
        throw new DomainException('Resolve page dependencies first.');
    cms_query($db,'UPDATE core_navigation_groups SET revision=revision+1 WHERE group_id IN (SELECT group_id FROM core_navigation_links WHERE page_uid=?)',[$uid]);
    require_once __DIR__.'/media-references.php';
    cms_media_owner_replace_inside($db,'@page',$uid,$uid,[]);
    if (cms_query($db,'DELETE FROM core_pages WHERE uid=? AND revision=?',[$uid,$revision])->rowCount()!==1)
        throw new DomainException('Page changed.');
}
