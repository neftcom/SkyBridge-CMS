<?php
// SPDX-License-Identifier: MIT
// Additive, explicit owner recipe application. Never reset a site to a
// manifest or remove records, permissions, credentials, or executable code.
require_once dirname(__DIR__).'/install-site.php';
require_once __DIR__.'/db-update.php';
require_once __DIR__.'/blocks.php';
require_once dirname(__DIR__).'/classes/Module.dat';

function cms_theme_reconfigure_state(PDO $db): array {
    $state=sps_storage_json_read(sps_data_path('config/module-state.dat'),[],$db);
    foreach($state as $id=>$enabled) if(!is_string($id)||!is_bool($enabled))
        throw new RuntimeException('Invalid module state.');
    ksort($state,SORT_STRING);
    return $state;
}
function cms_theme_reconfigure_page(PDO $db,string $slug): ?array {
    return cms_query($db,'SELECT uid,slug,revision,access,published FROM core_pages WHERE slug=? COLLATE NOCASE',[$slug])->fetch()?:null;
}
function cms_theme_reconfigure_review(PDO $db,string $theme,string $origin,string $language): array {
    $language=cms_language($language);
    $origin=cms_origin_normalize($origin);
    $recipe=cms_theme_setup($theme);$packages=cms_module_installation_packages();
    $composition=cms_theme_setup_component_plan($recipe,$packages);
    $distribution=cms_core_distribution_block_preflight($packages);
    $selected=cms_core_site_blocks_preflight($db,$packages);
    $state=cms_theme_reconfigure_state($db);$registry=cms_module_raw_registry();
    $requested=static fn(string $id)=>isset($registry[$id])&&cms_module_requested_state($registry[$id],$state,$id);
    $actions=[];$unchanged=[];$conflicts=[];$observed=[];
    foreach($composition['blocks'] as $id) {
        if(in_array($id,$selected,true)) {$unchanged[]='block:'.$id;continue;}
        $needs=[];
        foreach(array_keys(cms_core_service_blocks()[$id]['dependencies']) as $dep)
            if(!in_array($dep,$selected,true)) $needs[]='block:'.$dep;
        $actions['block:'.$id]=['kind'=>'block','target'=>$id,'requires'=>$needs];
    }
    foreach($composition['activate'] as $id) {
        if($requested($id)) {
            if(!cms_module_runtime_enabled($id,$registry,$state,$db)) $conflicts['module:'.$id]='not_ready';
            else $unchanged[]='module:'.$id;
            continue;
        }
        $needs=[];
        foreach(array_keys($packages[$id]['core_blocks']??[]) as $block)
            if(!in_array($block,$selected,true)) $needs[]='block:'.$block;
        $actions['module:'.$id]=['kind'=>'module','target'=>$id,'requires'=>$needs];
    }
    foreach(cms_component_settings_plan($recipe,$packages) as $target=>$entry) {
        [$kind,$id]=explode(':',$target,2);$needs=[];
        if($kind==='block'&&!in_array($id,$selected,true)) $needs[]='block:'.$id;
        if($kind==='module'&&!$requested($id)) $needs[]='module:'.$id;
        $before=cms_component_settings_read($db,$target,$entry);
        $observed['settings:'.$target]=['entry'=>$entry,'before'=>$before];
        foreach($entry['desired'] as $field=>$value) {
            $key='setting:'.$target.':'.$field;
            if(isset($conflicts['module:'.$id])) {$conflicts[$key]='not_ready';continue;}
            if($before['values'][$field]===$value) {$unchanged[]=$key;continue;}
            $actions[$key]=['kind'=>'setting','target'=>$target.':'.$field,'requires'=>$needs,
                'component'=>$target,'field'=>$field,'before'=>$before['values'][$field],'value'=>$value,'entry'=>$entry,'snapshot'=>$before];
        }
    }
    $builder=sps_install_profile_model(cms_site_builder_model(null,$origin),$language,true,$recipe);
    foreach($recipe['profiles'] as $preset=>$definition) {
        $key='section:'.$preset;$draft=$builder['rows']['new-'.$preset];
        $route=$draft['address'];
        $existing=cms_query($db,"SELECT preset,page_uid FROM core_site_sections WHERE host_origin IS NULL AND route_path=? COLLATE NOCASE",[$route])->fetch();
        // Existing managed sections remain untouched; never bind to a different
        // collection or overwrite access policy under a matching address.
        if($existing) {
            $observed[$key]=$existing;
            if($existing['preset']===$preset) $unchanged[]=$key;
            else $conflicts[$key]='other_section';
            continue;
        }
        if(cms_theme_reconfigure_page($db,ltrim($route,'/'))) {$conflicts[$key]='existing_page';continue;}
        $actions[$key]=['kind'=>'section','target'=>$route,'requires'=>[],'draft'=>$draft];
    }
    foreach(sps_install_module_plan($origin,$language,$recipe,$composition) as $entry) {
        $id=$entry['module'];$slug=$entry['slug'];$key='placement:'.$slug;
        $needs=$requested($id)?[]:['module:'.$id];
        if(isset($conflicts['module:'.$id])) {$conflicts[$key]='not_ready';continue;}
        $desired=['title'=>$entry['title']]+$entry['config'];
        if(cms_query($db,"SELECT 1 FROM core_site_sections WHERE host_origin IS NULL AND route_path=? COLLATE NOCASE",['/'.$slug])->fetchColumn()!==false) {
            $conflicts[$key]='managed_section';continue;
        }
        $page=cms_theme_reconfigure_page($db,$slug);
        if(!$page) {
            $actions[$key]=['kind'=>'page','target'=>'/'.$slug,'requires'=>$needs,'entry'=>$entry];
            continue;
        }
        if(cms_query($db,'SELECT 1 FROM core_site_sections WHERE page_uid=?',[$page['uid']])->fetchColumn()!==false) {
            $conflicts[$key]='managed_section';continue;
        }
        $rows=cms_query($db,'SELECT id,module_id,revision,position,enabled,scope_key,config_json FROM core_page_blocks WHERE page_uid=? ORDER BY id',[$page['uid']])->fetchAll();
        $matches=array_values(array_filter($rows,static fn($r)=>$r['module_id']===$id));
        $observed[$key]=['page'=>$page,'placements'=>array_map(static fn($r)=>[$r['id'],$r['module_id'],$r['revision'],hash('sha256',$r['config_json'])],$rows)];
        if(count($matches)!==1||$page['slug']!==$slug) {$conflicts[$key]='ambiguous';continue;}
        $row=$matches[0];
        $saved=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($saved)) throw new RuntimeException('Invalid stored placement configuration.');
        $delta=[];foreach($desired as $field=>$value) if(!array_key_exists($field,$saved)||$saved[$field]!==$value) $delta[$field]=$value;
        if(!$delta) {$unchanged[]=$key;continue;}
        $actions[$key]=['kind'=>'placement','target'=>'/'.$slug,'requires'=>$needs,'page'=>$page,'row'=>$row,
            'changes'=>$delta,'input'=>array_replace($saved,$delta),'preserve'=>array_diff_key($saved,$delta)];
    }
    // A digest covers recipe, requirements, observed revisions and actual
    // configuration. The browser never supplies a patch, record or handler.
    $manifest=sps_site_template_root($theme).'/template.json';
    $manifestHash=hash_file('sha256',$manifest);
    if(!is_string($manifestHash)) throw new RuntimeException('Theme manifest unavailable.');
    $stamp=hash('sha256',json_encode([$theme,$manifestHash,$recipe,$origin,$language,$packages,$distribution,$selected,$state,
        cms_site_settings_read($db),cms_function_policy($db,true),$observed,$actions,$unchanged,$conflicts],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    return compact('theme','origin','language','actions','unchanged','conflicts','stamp');
}
function cms_theme_reconfigure_choose(array $plan,array $ids): array {
    if(!array_is_list($ids)||!$ids) throw new InvalidArgumentException('Choose changes to apply.');
    $seen=[];
    foreach($ids as $id) {
        if(!is_string($id)||!isset($plan['actions'][$id])||isset($seen[$id])) throw new InvalidArgumentException('Unknown or duplicate change.');
        $seen[$id]=true;
    }
    foreach($seen as $id=>$_) foreach($plan['actions'][$id]['requires'] as $need)
        if(!isset($seen[$need])) throw new DomainException('Also select required change: '.$need);
    return array_intersect_key($plan['actions'],$seen); // dependency order is server-owned
}
function cms_theme_reconfigure_inside(PDO $db,string $theme,string $origin,string $language,string $stamp,array $ids,?int $expectedDataVersion=null): array {
    if(!$db->inTransaction()) throw new LogicException('Reconfiguration transaction required.');
    // Reserve the writer before reviewing the snapshot again.
    require_once dirname(__DIR__).'/database/adapter.php';
    cms_database_reserve_writer($db);
    if($expectedDataVersion!==null&&(int)$db->query('PRAGMA data_version')->fetchColumn()!==$expectedDataVersion)
        throw new DomainException('Database changed after backup; review again.');
    $plan=cms_theme_reconfigure_review($db,$theme,$origin,$language);
    if(!hash_equals($plan['stamp'],$stamp)) throw new DomainException('Site or manifest changed; review again.');
    $chosen=cms_theme_reconfigure_choose($plan,$ids);$state=cms_theme_reconfigure_state($db);
    $blocks=cms_core_site_block_selection($db);$next=$blocks;
    foreach($chosen as $action) if($action['kind']==='block') $next[]=$action['target'];
    $next=cms_core_service_block_require_selection($next,cms_core_service_block_selection());
    if($next!==$blocks) {
        $path=sps_data_path('config/site-profile.json');
        $profile=sps_storage_json_read($path,[],$db);
        if(($profile['schema']??null)!=='cms.site-profile'||($profile['version']??null)!==1||($profile['profile']??null)!=='generic')
            throw new RuntimeException('Invalid installed site profile.');
        $profile['core_blocks']=$next;
        cms_store_write_inside($db,cms_store_address($path),json_encode($profile,JSON_THROW_ON_ERROR));
    }
    $oldState=$state;
    foreach($chosen as $action) if($action['kind']==='module') $state[$action['target']]=true;
    foreach($chosen as $action) if($action['kind']==='module') Module::prepareActivationInside($db,$action['target'],$state);
    if($state!==$oldState) cms_store_write_inside($db,cms_store_address(sps_data_path('config/module-state.dat')),json_encode($state,JSON_THROW_ON_ERROR));
    // Group selected settings into one validated patch per component.
    $settings=[];
    foreach($chosen as $action) if($action['kind']==='setting') {
        $target=$action['component'];
        $settings[$target]['entry']=$action['entry'];$settings[$target]['snapshot']=$action['snapshot'];
        $settings[$target]['delta'][$action['field']]=$action['value'];
    }
    foreach($settings as $target=>$setting) {
        // Rebase only if the previous declared values still match.
        $before=cms_component_settings_read($db,$target,$setting['entry']);
        if($before['values']!==$setting['snapshot']['values']) throw new DomainException('Component settings changed during apply.');
        cms_component_settings_write_inside($db,$target,$setting['entry'],$before,$setting['delta']);
    }
    foreach($chosen as $action) {
        if($action['kind']==='section') {
            $draft=$action['draft'];
            cms_site_builder_apply_inside($db,['sections_complete'=>'1','sections'=>[$draft['id']=>$draft]],$origin,true);
        } elseif($action['kind']==='page') {
            $entry=$action['entry'];sps_install_module_pages_inside($db,[$entry]);
            $page=cms_theme_reconfigure_page($db,$entry['slug']);
            foreach(cms_theme_setup($theme)['module_pages'] as $declared)
                if($declared['slug']===$entry['slug']) sps_install_page_titles_inside($db,$page['uid'],$language,$declared['titles']);
            $raw=cms_query($db,'SELECT config_json FROM core_page_blocks WHERE page_uid=? AND module_id=?',[$page['uid'],$entry['module']])->fetchColumn();
            $config=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            foreach(['title'=>$entry['title']]+$entry['config'] as $field=>$value)
                if(!array_key_exists($field,$config)||$config[$field]!==$value) throw new DomainException('Recipe parameter was not accepted exactly: '.$field);
        } elseif($action['kind']==='placement') {
            $r=$action['row'];$page=$action['page'];
            $post=['page_uid'=>$page['uid'],'module_id'=>$r['module_id'],'block_id'=>(int)$r['id'],
                'revision'=>(int)$r['revision'],'position'=>(int)$r['position'],'config'=>$action['input']];
            if((int)$r['enabled']===1) $post['enabled']=1;
            cms_block_save_inside($db,$post);
            $after=cms_query($db,'SELECT scope_key,config_json FROM core_page_blocks WHERE id=?',[(int)$r['id']])->fetch();
            if(!$after||$after['scope_key']!==$r['scope_key']) throw new DomainException('Recipe cannot change placement scope.');
            $config=json_decode($after['config_json'],true,32,JSON_THROW_ON_ERROR);
            foreach($action['preserve'] as $field=>$value)
                if(!array_key_exists($field,$config)||$config[$field]!==$value) throw new DomainException('Recipe would reset an undeclared setting: '.$field);
            foreach($action['changes'] as $field=>$value)
                if(!array_key_exists($field,$config)||$config[$field]!==$value) throw new DomainException('Recipe parameter was not accepted exactly: '.$field);
        }
    }
    cms_core_site_blocks_preflight($db,cms_module_installation_packages());
    cms_db_integrity($db,true);
    return array_keys($chosen);
}
// The ordinary backup writer creates a private verified SQLite snapshot,
// not an automatic restore over a live site. All changes then commit together.
class CmsThemeReconfigureBusy extends RuntimeException {}
function cms_theme_reconfigure_apply(PDO $db,string $theme,string $origin,string $language,string $stamp,array $ids): array {
    if($db->inTransaction()) throw new LogicException('Idle configuration database required.');
    require_once dirname(__DIR__).'/content-backup.php';
    // The recipe owns its full lock chain. A competing operation is a conflict,
    // not an unbounded PHP worker wait; maintain schema -> backup -> modules.
    $schema=sps_storage_lock(sps_private_area('core').'/schema.lock',true,false,true,true);
    if($schema===null) throw new CmsThemeReconfigureBusy('Schema operation busy.');
    $backup=null;$modules=null;
    try {
        $backup=sps_backup_lock(true,true,true);
        if($backup===null) throw new CmsThemeReconfigureBusy('Content backup barrier busy.');
        $modules=sps_storage_lock(sps_data_path('config/module-state.lock'),true,false,true,true);
        if($modules===null) throw new CmsThemeReconfigureBusy('Module operation busy.');
        $plan=cms_transaction($db,static fn(PDO $db)=>cms_theme_reconfigure_review($db,$theme,$origin,$language));
        if(!hash_equals($plan['stamp'],$stamp)) throw new DomainException('Site or manifest changed; review again.');
        cms_theme_reconfigure_choose($plan,$ids);
        $name='core-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)).'.sqlite3';
        $version=(int)$db->query('PRAGMA data_version')->fetchColumn();
        $checkpoint=cms_db_snapshot_file($db,sps_private_area('core-backups').'/'.$name);
        $applied=cms_transaction($db,static fn(PDO $db)=>cms_theme_reconfigure_inside($db,$theme,$origin,$language,$stamp,$ids,$version));
        return ['applied'=>$applied,'backup'=>$name,'sha256'=>$checkpoint['sha256']];
    } finally {if(is_resource($modules)) fclose($modules);if(is_resource($backup)) fclose($backup);fclose($schema);}
}
