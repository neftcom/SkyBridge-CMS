<?php
// Internal companion of site-builder-admin.php; loaded by its existing entry.
function cms_structure_review(PDO $db,array $post,string $primary): array {
    return cms_rollback_snapshot($db,static function(PDO $db) use($post,$primary): array {
        if (($post['review']??null)==='layout') {
            $source=$post['layout_source']??null;$target=$post['section_uid']??null;
            if (!is_string($source)||!preg_match('/^([a-f0-9]{32}):([a-f0-9]{64})$/D',$source,$match)||
                !is_string($target)||$match[1]===$target||!is_array($post['sections'][$target]??null))
                throw new InvalidArgumentException(cms_t('structure_layout_from'));
            $peer=cms_site_builder_model($db,$primary)['rows'][$match[1]]??null;
            if (!$peer||!hash_equals($peer['token'],$match[2])) throw new DomainException(cms_t('mt_stale'));
            $appearance=cms_content_layout_enums()+cms_content_field_flags()+array_flip(['view','size','show_fields']);
            foreach (cms_block_variant_fields('core-content') as $field) {
                $key=$field['key'];
                $appearance[$key]=true;
                if (!isset($field['options'][$peer[$key]])) $peer[$key]='';
            }
            $post['sections'][$target]=array_replace($post['sections'][$target],array_intersect_key($peer,$appearance));
        }
        $uid=cms_structure_save_inside($db,$post,$primary);
        $row=cms_site_builder_model($db,$primary)['rows'][$uid];
        // The form still belongs to the revision against which the review ran.
        $row['token']=$post['sections'][$uid]['token'];
        return $row;
    });
}
function cms_structure_toggle(PDO $db,array $post): string {
    return cms_transaction($db,static function(PDO $db) use($post) {
        $old=cms_structure_row($db,$post['section_uid']??null,$post['token']??null);
        $active=cms_site_builder_bool($post['active']??null);$uid=$old['page_uid'];
        if ($active&&!(int)$old['type_enabled']) throw new DomainException('Enable the content definition separately before publishing.');
        if ($active&&$old['host_origin']!==null&&$old['route_path']==='/'&&(int)$old['access']!==1)
            throw new DomainException('The homepage of an independent host must be public.');
        if (!$active&&!(int)$old['shared_route']&&sps_page_protected_address($old['slug'],$GLOBALS['Config']->indexPage??'index'))
            throw new DomainException('Select another main page first.');
        cms_page_store_inside($db,$uid,(int)$old['page_revision'],['published'=>(int)$old['shared_route']?max($active,(int)$old['published']):$active,'modified'=>time()]);
        cms_placement_store_inside($db,$uid,'@content',(int)$old['block_id'],(int)$old['block_revision'],['enabled'=>$active]);
        return $old['preset'];
    });
}
function cms_structure_delete(PDO $db,array $post): string {
    if (($post['confirm']??null)!=='1') throw new DomainException('Confirm section deletion.');
    return cms_transaction($db,static function(PDO $db) use($post) {
        $old=cms_structure_row($db,$post['section_uid']??null,$post['token']??null);$uid=$old['page_uid'];
        // Transfer the routing anchor only. The shared page, its address,
        // other instances, navigation and both material catalogs survive.
        $peer=cms_query($db,"SELECT * FROM (".cms_site_section_instance_relation_sql(true,$db).")
            WHERE block_id<>primary_id ORDER BY enabled DESC,type_enabled DESC,position,block_id LIMIT 1",[$uid])->fetch();
        if ($peer) {
            $before=json_decode($old['config_json'],true,32,JSON_THROW_ON_ERROR);
            $after=json_decode($peer['config_json'],true,32,JSON_THROW_ON_ERROR);
            // Section-wide module output belongs to the address, not the removed forum.
            if (array_key_exists('module_output',$before)) $after['module_output']=$before['module_output'];
            else unset($after['module_output']);
            cms_placement_store_inside($db,$uid,'@content',(int)$peer['block_id'],(int)$peer['revision'],['config'=>$after]);
            cms_query($db,'DELETE FROM core_site_sections WHERE page_uid=?',[$uid]);
            cms_query($db,'INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,host_origin,route_path) VALUES(?,?,?,?,?,?,?)',
                [$uid,(int)$peer['block_id'],$old['preset'],$peer['type_key'],$peer['set_key'],$old['host_origin'],$old['route_path']]);
            cms_placement_delete_inside($db,$uid,(int)$old['block_id'],(int)$old['block_revision']);
            return $old['preset'];
        }
        if (sps_page_protected_address($old['slug'],$GLOBALS['Config']->indexPage??'index')) throw new DomainException('Select another main page first.');
        $page=cms_query($db,'SELECT body_json,description,keywords FROM core_page_document_rows WHERE uid=?',[$uid])->fetch();
        $seed=json_decode(cms_page_seed()['body_json'],true,32,JSON_THROW_ON_ERROR);$seed['source_html']='';
        // Never silently delete independently authored pages, translations or other blocks.
        if (json_decode($page['body_json'],true,32,JSON_THROW_ON_ERROR)!=$seed||$page['description']!==''||$page['keywords']!==''||
            cms_query($db,'SELECT 1 FROM core_page_blocks WHERE page_uid=? AND id<>?',[$uid,(int)$old['block_id']])->fetchColumn()!==false||
            cms_query($db,'SELECT 1 FROM core_content_translations WHERE subject=?',[$uid])->fetchColumn()!==false||
            cms_query($db,'SELECT 1 FROM core_site_hosts WHERE home_uid=? AND origin<>?',[$uid,$old['host_origin']??''])->fetchColumn()!==false)
            throw new DomainException('The landing page has independent content or dependencies. Resolve them first.');
        // Delete the instance and its own address. The common type, catalog and
        // records remain recoverable in the data editor, not in this instance list.
        cms_query($db,'DELETE FROM core_site_sections WHERE page_uid=?',[$uid]);
        if ($old['host_origin']!==null) cms_site_section_release_origin($db,$old['host_origin'],$uid);
        cms_page_remove_inside($db,$uid,(int)$old['page_revision']);
        return $old['preset'];
    });
}
function cms_structure_block_action(PDO $db,string $action,array $post,?string $profile=null): void {
    cms_transaction($db,static function(PDO $db) use($action,$post,$profile) {
        if ($action==='create_structure_block') {
            if ($profile!==null) throw new DomainException('Select a structure instance.');
            $uid=$post['page_uid']??null;$module=$post['module_id']??null;
            if (!is_string($uid)||!is_string($module)) throw new InvalidArgumentException('Select a page and a block type.');
            $types=cms_block_types(cms_section_output_modes($db,$uid),cms_function_policy($db,true));
            if (!isset($types[$module])) throw new InvalidArgumentException('Select a page and a block type.');
            $config=['title'=>cms_plain_text($post['title']??null,4096)];
            foreach($types[$module]['fields'] as $field) if (array_key_exists('default',$field)) $config[$field['key']]=$field['default'];
            $position=(int)cms_query($db,'SELECT coalesce(max(position)+1,0) FROM core_page_blocks WHERE page_uid=?',[$uid])->fetchColumn();
            cms_block_save_inside($db,['page_uid'=>$uid,'module_id'=>$module,'position'=>$position,'config'=>$config]);
            return;
        }
        $id=cms_input_integer($post['block_id']??null,1);$rev=cms_input_integer($post['revision']??null,1);
        $row=cms_query($db,'SELECT b.*,(SELECT s.preset FROM core_site_sections s CROSS JOIN '.cms_site_section_instances_sql($db).' WHERE '.cms_site_section_instance_match_sql().'
            AND s.page_uid=b.page_uid AND ib.id=b.id AND ib.id<>s.block_id) AS instance_profile
            FROM core_page_blocks b WHERE b.id=? AND b.revision=? AND NOT EXISTS(SELECT 1 FROM core_site_sections s WHERE s.block_id=b.id)',[$id,$rev])->fetch();
        if (!$row||$row['instance_profile']!==$profile) throw new DomainException('Block changed or wrong placement context.');
        if ($action==='toggle_structure_block') {
            $active=cms_site_builder_bool($post['active']??null);
            if ($active&&(!cms_block_available($row['module_id'])||!cms_module_placement_current($db,$row['page_uid'],$row['module_id'])))
                throw new DomainException('Block provider unavailable.');
            cms_placement_store_inside($db,$row['page_uid'],$row['module_id'],$id,$rev,['enabled'=>$active]);
        } elseif ($action==='delete_structure_block'&&($post['confirm']??null)==='1') {
            cms_placement_delete_inside($db,$row['page_uid'],$id,$rev);
        } else throw new InvalidArgumentException('Invalid block action or confirmation.');
        if ($profile!==null&&$action==='toggle_structure_block'&&$active) {
            $page=cms_query($db,'SELECT revision,published FROM core_pages WHERE uid=?',[$row['page_uid']])->fetch();
            if (!$page) throw new DomainException('Section page changed.');
            if (!(int)$page['published']) cms_page_store_inside($db,$row['page_uid'],(int)$page['revision'],['published'=>1,'modified'=>time()]);
        }
    });
}
