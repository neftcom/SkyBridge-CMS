<?php
require_once dirname(__DIR__,2).'/system/core/catalogs.php';
require_once __DIR__.'/catalog.php';

function cms_catalog_admin_model(string $module,array $query): array {
    $db=cms_db_exists()?cms_db():null;$catalogs=cms_catalog_rows($module,$db);$scope=$query['scope']??'catalog';
    if ($scope!=='unassigned') cms_catalog_scope($scope);
    foreach($catalogs as &$catalog) $catalog['translations']=cms_text_versions_read($catalog['title_i18n']??'{}',4096);
    unset($catalog);
    $options=cms_catalog_options($module);
    if ($scope!=='unassigned'&&!isset($options[$scope])) throw new InvalidArgumentException('Catalog not found.');
    $page=filter_var($query['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    $items=[];$total=0;$pages=1;$size=50;
    if ($db&&cms_catalog_ready($db,$module)) {
        $p=cms_catalog_prefix($module);
        $where='r.space=? AND r.record_key=?';$args=['module:'.$module,'list.dat'];
        if ($scope==='unassigned') $where.=' AND NOT EXISTS (SELECT 1 FROM '.$p.'catalog_members m WHERE m.item_id=r.item_id)';
        else {$where.=' AND EXISTS (SELECT 1 FROM '.$p.'catalog_members m WHERE m.item_id=r.item_id AND m.scope_key=?)';$args[]=$scope;}
        $total=(int)cms_query($db,'SELECT count(*) FROM '.$p.'record_rows r WHERE '.$where,$args)->fetchColumn();
        $pages=max(1,(int)ceil($total/$size));$page=min($page,$pages);
        $rows=cms_query($db,'SELECT r.item_id,r.fields_json FROM '.$p.'record_rows r WHERE '.$where.' ORDER BY r.position DESC,r.item_id LIMIT ? OFFSET ?',[...$args,$size,($page-1)*$size]);
        foreach($rows as $row) {
            $fields=json_decode($row['fields_json'],true,32,JSON_THROW_ON_ERROR);
            $title=sps_text($fields[1]??'');
            if ($module==='events') {
                $event=cms_query($db,'SELECT payload FROM '.$p.'records WHERE space=? AND record_key=?',['module:'.$module,'cfg_'.$row['item_id'].'.dat'])->fetchColumn();
                if (is_string($event)) $title=sps_text(json_decode($event,true,32,JSON_THROW_ON_ERROR)['fields']['name_event']??'');
            }
            $items[]=['id'=>$row['item_id'],'title'=>$title!==''?$title:$row['item_id']];
        }
    }
    return compact('catalogs','scope','options','items','total','pages','page')+['module'=>$module,'csrf'=>$_SESSION['csrf'],'languages'=>cms_languages()];
}
function cms_catalog_classification_model(string $module): array {
    $db=cms_db_exists()?cms_db():null;
    return ['module'=>$module,'csrf'=>$_SESSION['csrf'],'categories'=>$db?cms_meta_categories($db,$module):[],
        'fields'=>$db?cms_meta_fields($db,$module):[],'types'=>cms_material_field_types(),'languages'=>cms_languages()];
}
function cms_catalog_admin_controller(string $module,string $act): ?array {
    $error='';$view=match($act) {
        'classification','save_category','delete_category','save_material_field','delete_material_field'=>'classification',
        'metadata','save_metadata'=>'metadata',default=>'catalogs'
    };
    try {
        if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
            sps_admin_post();
            $suffix='';
            switch($act) {
                case 'save_catalog': $suffix='&scope='.rawurlencode(cms_catalog_save($module,$_POST));break;
                case 'delete_catalog': cms_catalog_delete($module,$_POST);break;
                case 'save_category': cms_meta_save_category($module,$_POST);break;
                case 'delete_category': cms_meta_delete_definition($module,'category',$_POST);break;
                case 'save_material_field': cms_meta_save_field($module,$_POST);break;
                case 'delete_material_field': cms_meta_delete_definition($module,'field',$_POST);break;
                case 'save_metadata': $suffix='&id='.rawurlencode(cms_meta_save_record($module,$_POST));break;
                default: throw new InvalidArgumentException('Unknown catalog action.');
            }
            header('Location: '.sps_admin_module_url($module,$view).$suffix,true,303);return null;
        }
    } catch(Throwable $e) {
        $error=$e instanceof DomainException||$e instanceof InvalidArgumentException?$e->getMessage():cms_t('block_error');
        http_response_code($e instanceof InvalidArgumentException?422:409);
    }
    try {
        $vm=match($view) {
            'classification'=>cms_catalog_classification_model($module),
            'metadata'=>cms_meta_editor(cms_db(),$module,$_GET['id']??$_POST['id']??'')+['module'=>$module,'csrf'=>$_SESSION['csrf']],
            default=>cms_catalog_admin_model($module,$_GET)
        };
    } catch(Throwable $e) {$vm=null;$error=$error?:cms_t('unavailable');http_response_code(503);}
    return ['vm'=>$vm,'error'=>$error,'view'=>$view];
}
