<?php
function cms_nav_record_keys(?string $site=null): array {
    $keys=['left_bloks.dat','right_bloks.dat'];
    foreach(cms_nav_groups($site) as $g) if ($g['kind']!=='module')
        $keys[]=($g['kind']==='links'?'links_':'html_').$g['group_id'].'.dat';
    return $keys;
}
function cms_nav_record_side(array $groups,string $side): string {
    $lines=[];
    foreach($groups as $g) if ($g['side']===$side)
        $lines[]=implode('<||>',[$g['group_id'],$g['kind'],cms_h($g['title'])]);
    return $lines?implode("\n",$lines)."\n":'';
}
function cms_nav_record_group(array $g,iterable $links): string {
    if ($g['kind']==='html') return $g['content'];
    $lines=[];
    foreach($links as $link)
        $lines[]=implode('<||>',[$link['page_uid']!==null?'page':'http',$link['page_uid']!==null?$link['slug']:$link['url'],cms_h($link['label'])]);
    return $lines?implode("\n",$lines)."\n":'';
}
function cms_nav_record_read(array $a): ?string {
    $key=$a['key'];$site=$a['site'];
    if (in_array($key,['left_bloks.dat','right_bloks.dat'],true))
        return cms_nav_record_side(cms_nav_groups($site),explode('_',$key,2)[0]);
    if (!preg_match('/^(links|html)_([a-zA-Z0-9._-]+)\.dat$/D',$key,$m)) return null;
    $g=cms_nav_group($m[2],$site);
    if (!$g||$g['kind']!==$m[1]) return null;
    return cms_nav_record_group($g,$g['kind']==='links'?cms_nav_links($m[2],$site):[]);
}
// Only the relinker uses the record-address write interface. Group creation,
// deletion, changing target and ordering use the structured service below.
function cms_nav_record_write(PDO $db,array $a,string $bytes): void {
    if (!$db->inTransaction()) throw new LogicException('Navigation transaction required.');
    if (!preg_match('/^(links|html)_([a-zA-Z0-9._-]+)\.dat$/D',$a['key'],$m)) throw new InvalidArgumentException('Invalid navigation record.');
    $g=cms_query($db,'SELECT * FROM core_navigation_groups WHERE group_id=? AND kind=?',[$m[2],$m[1]])->fetch();
    if (!$g) throw new DomainException('Navigation group changed.');
    if ($m[1]==='html') {
        cms_query($db,'UPDATE core_navigation_groups SET content=?,revision=revision+1 WHERE group_id=?',[$bytes,$g['group_id']]);return;
    }
    $before=cms_query($db,'SELECT n.*,p.slug FROM core_navigation_links n LEFT JOIN core_pages p ON p.uid=n.page_uid WHERE group_id=? ORDER BY position,n.id',[$g['group_id']])->fetchAll();
    $rows=$bytes===''?[]:explode("\n",rtrim($bytes,"\n"));
    if (count($rows)!==count($before)) throw new DomainException('Navigation relink may not change link count.');
    foreach($rows as $i=>$row) {
        $f=explode('<||>',rtrim($row,"\r"));
        $old=$before[$i];
        if (count($f)!==3||$f[2]!==cms_h($old['label'])) throw new DomainException('Navigation link changed.');
        if ($old['page_uid']!==null) {
            if ($f[0]!=='page'||$f[1]!==$old['slug']) throw new DomainException('Page targets use immutable identities.');
            continue;
        }
        if ($f[0]!=='http'||Page::menuHttpUrl($f[1])==='') throw new DomainException('Invalid navigation URL.');
        if ($f[1]!==$old['url']) cms_query($db,'UPDATE core_navigation_links SET url=? WHERE id=?',[$f[1],(int)$old['id']]);
    }
    cms_query($db,'UPDATE core_navigation_groups SET revision=revision+1 WHERE group_id=?',[$g['group_id']]);
}
function cms_nav_record_delete(array $a): bool {
    throw new LogicException('Delete navigation groups through the navigation service.');
}
