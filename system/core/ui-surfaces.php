<?php
require_once __DIR__.'/ui-surface-contract.php';
require_once __DIR__.'/module-store.php';
require_once __DIR__.'/api.php';
require_once __DIR__.'/presentation-functions.php';

function cms_ui_surface_current_catalog(): array {return cms_ui_surface_catalog(cms_module_discovery()['packages']);}
function cms_ui_surface_address(): array {
    $a=cms_store_address(sps_data_path('config/ui-surfaces.json'));
    if (!$a||$a['space']!=='core') throw new LogicException('UI placement record unavailable.');
    return $a;
}
function cms_ui_surface_policy(PDO $db): array {
    return cms_ui_surface_policy_decode(cms_store_read(cms_ui_surface_address(),$db));
}
function cms_ui_surface_admin_model(PDO $db,$scope='site'): array {
    $scope=cms_ui_surface_scope($scope);
    $read=static function(PDO $db) use($scope): array {
        $catalog=cms_ui_surface_current_catalog();$policy=cms_ui_surface_policy($db);
        $pages=[];
        foreach($db->query('SELECT uid,slug,title,name FROM core_pages ORDER BY position,uid') as $row)
            $pages[$row['uid']]=($row['title']?:$row['name']).' /'.$row['slug'];
        if ($scope!=='site'&&!isset($pages[$scope])) throw new DomainException(cms_t('request_rejected'));
        $rows=[];
        foreach(cms_ui_surface_catalog_scope($catalog,$scope) as $key=>$s) {
            $local=$policy[$scope][$key]??null;
            $effective=cms_ui_surface_effective($key,$s,$policy,$scope==='site'?null:$scope);
            $rows[$key]=$s+['label'=>cms_mt($s['module'],$s['title'],$s['id']),
                'mode'=>$local['mode']??'inherit','position'=>$local['position']??$effective['position'],'effective'=>$effective['mode']];
        }
        return ['scope'=>$scope,'pages'=>$pages,'rows'=>$rows,'token'=>cms_ui_surface_policy_token($catalog,$policy,$scope)];
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
function cms_ui_surface_save_inside(PDO $db,array $post): void {
    if (!$db->inTransaction()) throw new LogicException('UI placement transaction required.');
    if (($post['complete']??null)!=='1'||!is_array($post['surfaces']??null)||!is_string($post['surface_token']??null))
        throw new InvalidArgumentException(cms_t('request_rejected'));
    $scope=cms_ui_surface_scope($post['surface_scope']??null);
    cms_store_reserve_inside($db);
    if ($scope!=='site'&&cms_query($db,'SELECT 1 FROM core_pages WHERE uid=?',[$scope])->fetchColumn()===false)
        throw new DomainException(cms_t('request_rejected'));
    $catalog=cms_ui_surface_current_catalog();$policy=cms_ui_surface_policy($db);
    if (!hash_equals(cms_ui_surface_policy_token($catalog,$policy,$scope),$post['surface_token']))
        throw new DomainException(cms_t('request_rejected'));
    $next=cms_ui_surface_policy_change($catalog,$policy,$scope,$post['surfaces']);
    if ($next!==$policy) cms_store_write_inside($db,cms_ui_surface_address(),json_encode(
        ['schema'=>'cms.ui-surfaces','version'=>1,'scopes'=>(object)$next],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function cms_ui_surface_read(PDO $db,CmsCoreApiContext $context,array $contexts,?string $page=null,array $baseJobs=[]): array {
    $read=static function(PDO $db) use($context,$contexts,$page,$baseJobs): array {
        try {
            $catalog=cms_ui_surface_current_catalog();
            $policy=$catalog?cms_ui_surface_policy($db):[];
            $functionPolicy=$catalog?cms_function_policy($db,true):[];
            $modes=$catalog&&$page!==null?cms_section_output_modes($db,$page):[];
            $plan=cms_ui_surface_plan($catalog,$policy,$contexts,$page,$baseJobs,
                static fn($module)=>cms_module_placement_allowed($modes,$module,$functionPolicy));
        } catch(Throwable $e) {
            error_log('CMS: optional UI placement plan unavailable: '.get_class($e));
            $plan=['jobs'=>$baseJobs,'bindings'=>[],'private'=>false];
        }
        $result=$plan['jobs']?cms_core_api_read_jobs($plan['jobs'],$context):['results'=>[],'failed'=>[]];
        return ['zones'=>cms_ui_surface_project($plan['bindings'],$result['results'],static fn($id,$title)=>cms_mt($id,$title,$id)),
            'private'=>$plan['private'],'results'=>$result['results'],'failed'=>$result['failed']];
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
// Optional presentation failures do not hide the requested core object.
function cms_ui_surface_optional(PDO $db,CmsCoreApiContext $context,array $contexts,?string $page=null): array {
    try {
        $m=cms_ui_surface_read($db,$context,$contexts,$page);
        if ($m['private']&&PHP_SAPI!=='cli') header('Cache-Control: private, no-store');
        return $m['zones'];
    } catch(Throwable $e) {error_log('CMS: UI surfaces unavailable: '.get_class($e));return [];}
}
function cms_ui_surface_shell(): array {
    try {
        if (!cms_db_exists()) return [];
        $db=cms_db();
        return cms_ui_surface_optional($db,CmsCoreApiContext::session($db,cms_current_origin()),['site'=>['input'=>[],'public'=>true]])['site']??[];
    } catch(Throwable $e) {error_log('CMS: UI shell unavailable');return [];}
}

function cms_ui_surface_page_model(PDO $db,object $page,array $model): array {
    // The page projection and contextual module reads share the same live
    // snapshot. An ordinary account never inherits the owner's preview.
    $contexts=['site'=>['input'=>[],'public'=>true]];$uid=$page->uid??null;$scope=null;$materialIndex=null;
    try {
        // The core view has already selected the object in this snapshot.
        // The module API repeats live ACL for any enabled contextual export,
        // so disabled surfaces cause no additional object permission query.
        if (is_string($uid)&&preg_match('/^[a-f0-9]{32}$/D',$uid)) {
            $scope=$uid;$contexts['page']=['input'=>['page_uid'=>$uid],'public'=>true];
            $subject=$model['typed']['subject']??null;$block=0;
            if ($subject===null) {
                $details=[];
                foreach($model['blocks']??[] as $i=>$b)
                    if ($b['view']==='core-content'&&!empty($b['data']['detail'])&&empty($b['data']['reviewing'])&&
                        empty($b['data']['personal'])&&count($b['data']['items'])===1)
                        $details[]=[$i,$b['id'],$b['data']['items'][0]];
                if (count($details)===1) [$materialIndex,$block,$subject]=$details[0];
            }
            if (is_array($subject)&&($subject['state']??null)==='published'&&is_string($subject['id']??null)&&
                (int)($subject['revision']??0)>0) $contexts['material']=['public'=>true,'input'=>[
                    'page_uid'=>$uid,'block_id'=>(int)$block,'entry_id'=>$subject['id'],'revision'=>(int)$subject['revision']]];
        }
    } catch(Throwable $e) {error_log('CMS: UI object context unavailable');$contexts=['site'=>['input'=>[],'public'=>true]];$scope=null;$materialIndex=null;}
    $zones=cms_ui_surface_optional($db,CmsCoreApiContext::session($db,cms_current_origin()),$contexts,$scope);
    $model['shell_surfaces']=$zones['site']??[];$model['page_surfaces']=$zones['page']??[];
    if ($materialIndex!==null) $model['blocks'][$materialIndex]['data']['ui_surfaces']=$zones['material']??[];
    else $model['material_surfaces']=$zones['material']??[];
    return $model;
}
