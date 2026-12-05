<?php
require_once __DIR__.'/document-finalization.php';
// All placement persistence enters here after the domain has authorized the
// operation and validated the provider's configuration. No module is loaded
// to toggle/remove an unavailable provider or to edit trusted core fields.
function cms_placement_store_inside(PDO $db,string $uid,string $module,int $id,int $revision,array $fields,?int $expectedEnabled=null): int {
    if (!$db->inTransaction()) throw new LogicException('Placement write transaction required.');
    if (!cms_revision_record_identity('page_uid',$uid)||!cms_revision_record_identity('module_id',$module)||$id<0||$revision<0||($id===0)!==($revision===0)||
        !$fields||array_diff(array_keys($fields),['scope_key','position','config','enabled'])||($expectedEnabled!==null&&!in_array($expectedEnabled,[0,1],true)))
        throw new InvalidArgumentException('Invalid placement write.');
    if ($id===0&&(array_diff(['scope_key','position','config','enabled'],array_keys($fields))||$expectedEnabled!==null))
        throw new InvalidArgumentException('Incomplete new placement.');
    if (array_key_exists('config',$fields)) {
        $config=$fields['config'];
        if (!is_array($config)||($config&&array_is_list($config))||array_key_exists('_placement',$config)) throw new InvalidArgumentException('Invalid placement configuration.');
        unset($fields['config']);$fields['config_json']=json_encode($config,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }
    $ordered=[];
    foreach(['scope_key','position','config_json','enabled'] as $key) if (array_key_exists($key,$fields)) $ordered[$key]=$fields[$key];
    if ($id===0) {
        cms_revision_record_validate_fields('placement',$ordered);
        cms_query($db,'INSERT INTO core_page_blocks(page_uid,module_id,scope_key,position,config_json,enabled) VALUES(?,?,?,?,?,?)',[$uid,$module,...array_values($ordered)]);
        $id=(int)$db->lastInsertId();
        cms_document_revision_event_inside($db,'placement',(string)$id,1);
        return $id;
    }
    $identity=['id'=>$id,'page_uid'=>$uid,'module_id'=>$module];
    if ($expectedEnabled!==null) $identity['enabled']=$expectedEnabled;
    cms_revision_record_write_inside($db,'placement',$identity,$revision,$ordered);
    cms_document_revision_event_inside($db,'placement',(string)$id,$revision+1);
    return $id;
}
// A deletion set is complete: dependencies between two doomed placements do
// not prevent deletion of the page, but every surviving reference does.
function cms_placement_prepare_removal_inside(PDO $db,array $ids): void {
    if (!$db->inTransaction()) throw new LogicException('Placement removal transaction required.');
    if (!$ids) return;
    $doomed=[];foreach($ids as $id) {
        if (!is_int($id)||$id<1||isset($doomed[$id])) throw new InvalidArgumentException('Invalid removal set.');
        $doomed[$id]=true;
    }
    require_once __DIR__.'/selection-block.php';
    foreach(cms_query($db,"SELECT id,module_id,config_json FROM core_page_blocks WHERE module_id IN ('@content','@selection')") as $row) {
        if (isset($doomed[(int)$row['id']])) continue;
        $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($config)) throw new RuntimeException('Invalid placement configuration.');
        $sources=$row['module_id']==='@content'?cms_content_feed_source_ids($config['feed_sources']??''):
            (($config['source_scope']??'')==='selected'?cms_selection_source_ids($config['selection_sources']??''):[]);
        foreach($sources as $source) if (isset($doomed[$source]))
            throw new DomainException($row['module_id']==='@selection'?'Remove this placement from selected widgets first.':'Remove this placement from combined feeds first.');
    }
    // FK SET NULL alone would silently alter branding without its CAS token.
    $brand=cms_query($db,'SELECT rss_block_id,json_block_id,revision FROM core_site_branding WHERE singleton=1')->fetch();
    if ($brand) {
        $rss=isset($doomed[(int)$brand['rss_block_id']])?null:$brand['rss_block_id'];
        $json=isset($doomed[(int)$brand['json_block_id']])?null:$brand['json_block_id'];
        if (($rss!==$brand['rss_block_id']||$json!==$brand['json_block_id'])&&cms_query($db,'UPDATE core_site_branding SET rss_block_id=?,json_block_id=?,revision=revision+1 WHERE singleton=1 AND revision=?',[$rss,$json,(int)$brand['revision']])->rowCount()!==1)
            throw new DomainException('Branding changed.');
    }
}
function cms_placement_delete_inside(PDO $db,string $uid,int $id,int $revision): void {
    cms_revision_record_reserve_inside($db,'placement');
    if (!cms_revision_record_identity('page_uid',$uid)||$id<1||$revision<1) throw new InvalidArgumentException('Invalid placement identity.');
    $row=cms_query($db,'SELECT module_id FROM core_page_blocks WHERE id=? AND page_uid=? AND revision=?',[$id,$uid,$revision])->fetch();
    if (!$row) throw new DomainException('Block changed.');
    if (cms_query($db,'SELECT 1 FROM core_site_sections WHERE block_id=?',[$id])->fetchColumn()!==false) throw new DomainException('Disable this section in the site builder.');
    cms_placement_prepare_removal_inside($db,[$id]);
    cms_revision_record_write_inside($db,'placement',['id'=>$id,'page_uid'=>$uid,'module_id'=>$row['module_id']],$revision,null);
    cms_document_revision_event_inside($db,'placement',(string)$id,$revision+1,'removed');
}
