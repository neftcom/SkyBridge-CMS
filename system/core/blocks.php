<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/translations.php';
require_once __DIR__.'/locale.php';

// Deployment-owned block contracts. Database records select a registered
// module, never a path, function name or executable template.
function cms_block_available(string $id): bool {return $id==='@content'||Module::enabled($id);}
function cms_block_permission(string $id): string {
    if ($id==='@content') throw new LogicException('Content permissions require a structure.');
    return 'module.'.$id.'.interact';
}
function cms_block_contract(string $module): array {
    if ($module==='@content') {
        require_once __DIR__.'/content-block.php';
        return cms_content_block_contract();
    }
    static $cache=[];
    if (isset($cache[$module])) return $cache[$module];
    $def=Module::registry()[$module] ?? null;
    if (!is_array($def) || !is_array($def['block'] ?? null)) throw new InvalidArgumentException('Unknown block type.');
    $contract=$def['block'];
    $expected=cms_package_relative($module).'/block.php';
    if (($contract['provider'] ?? null)!==$expected || !preg_match('/^[a-z0-9-]+$/D',$contract['view']??''))
        throw new RuntimeException('Invalid deployed block contract.');
    $path=dirname(__DIR__,2).'/'.$expected;
    if (!is_file($path) || realpath($path)!==$path) throw new RuntimeException('Block provider unavailable.');
    $provider=require $path;
    if (!is_array($provider) || !is_callable($provider['validate']??null) || !is_callable($provider['model']??null) || !is_callable($provider['options']??null))
        throw new RuntimeException('Incomplete block contract.');
    $capabilities=cms_module_capabilities($module);
    if (isset($capabilities['search'])&&!is_callable($provider['search']??null))
        throw new RuntimeException('Declared search capability has no provider.');
    if (isset($capabilities['search'])&&$capabilities['search']['deduplicate']==='scope'&&!is_callable($provider['scope']??null))
        throw new RuntimeException('Declared scope search has no scope resolver.');
    if (isset($capabilities['media'])&&!is_callable($provider['scope']??null))
        throw new RuntimeException('Declared media capability has no scope resolver.');
    return $cache[$module]=['view'=>$contract['view']]+$provider;
}
function cms_block_types(): array {
    $core=cms_block_contract('@content');
    $out=['@content'=>['label'=>cms_t('content_records'),'fields'=>($core['fields'])(($core['options'])())]];
    foreach (Module::registry() as $id=>$def) if (isset($def['block']) && Module::enabled($id)) {
        $p=cms_block_contract($id);$options=($p['options'])();
        $out[$id]=['label'=>$def['title'],'fields'=>isset($p['fields'])?($p['fields'])($options):[]];
    }
    return $out;
}
function cms_block_field_models(array $type,array $config): array {
    $out=[['key'=>'title','label'=>cms_t('title'),'type'=>'text','value'=>$config['title']??'','required'=>false]];
    foreach($type['fields'] as $field) {
        $key=$field['key']??'';
        if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_]*$/D',$key)||$key==='title'||
            !in_array($field['type']??null,['text','textarea','select','number','checkbox','ordered_fields'],true))
            throw new LogicException('Invalid deployed block field.');
        $field['value']=$config[$key]??($field['default']??'');
        $field['required']=(bool)($field['required']??false);$out[]=$field;
    }
    return $out;
}
function cms_block_bounded_int($value,int $min,int $max,int $default): int {
    $n=filter_var($value??$default,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
    if ($n===false) throw new InvalidArgumentException('Invalid numeric setting.');
    return $n;
}
function cms_block_slug($value): string {
    if (!is_string($value)||!preg_match('/^[a-z][a-z0-9_-]{0,62}$/D',$value)) throw new InvalidArgumentException('Invalid scope key.');
    return $value;
}
function cms_block_number(int $id,string $prefix='bp_'): int {
    return filter_var($_GET[$prefix.$id]??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
}
function cms_block_pagination(string $path,int $id,int $number,int $pages,array $params=[]): array {
    return ['number'=>$number,'pages'=>$pages,
        'previous'=>$number>1?cms_block_url($path,$id,$number-1,$params):null,
        'next'=>$number<$pages?cms_block_url($path,$id,$number+1,$params):null];
}
function cms_block_rows(string $uid,bool $onlyEnabled=false): array {
    if (!preg_match('/^[a-f0-9]{32}$/D',$uid) || !cms_db_exists()) return [];
    $sql='SELECT * FROM core_page_blocks WHERE page_uid=?'.($onlyEnabled?' AND enabled=1':'').' ORDER BY position,id';
    $rows=cms_query(cms_db(),$sql,[$uid])->fetchAll();
    foreach($rows as &$row) {
        $row['config']=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($row['config'])) throw new RuntimeException('Invalid block configuration.');
    }
    unset($row);return $rows;
}
function cms_block_int($value,int $min=0): int {
    $number=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min]]);
    if ($number===false) throw new InvalidArgumentException('Invalid numeric field.');
    return $number;
}
function cms_block_save(array $post): int {
    $db=cms_db();
    return $db->inTransaction()?cms_block_save_inside($db,$post):cms_transaction($db,static fn(PDO $db)=>cms_block_save_inside($db,$post));
}
function cms_block_save_inside(PDO $db,array $post): int {
    $uid=$post['page_uid']??null;$module=$post['module_id']??null;
    if (!is_string($uid)||cms_page_by_uid($uid)===null||!is_string($module)||!cms_block_available($module))
        throw new InvalidArgumentException('Select a page and an enabled block type.');
    $id=cms_block_int($post['block_id']??0);$revision=cms_block_int($post['revision']??0);
    $position=cms_block_int($post['position']??0);
    $enabled=isset($post['enabled'])?1:0;
    $provider=cms_block_contract($module);
    $config=($provider['validate'])($post['config']??[]);
    if ($id&&$module==='@content') {
        $managed=cms_query($db,'SELECT type_key,set_key FROM core_site_sections WHERE block_id=?',[$id])->fetch();
        if ($managed&&($config['type']!==$managed['type_key']||$config['set']!==$managed['set_key']||!empty($config['entry'])||in_array($config['view'],['component','form'],true))) throw new DomainException('The site builder owns this section type and catalog.');
    }
    $scope=isset($provider['scope'])?($provider['scope'])($config):'';
    if (!is_string($scope)) throw new RuntimeException('Invalid block scope.');
    $json=json_encode($config,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    if (!$id) {
        if ($revision!==0) throw new InvalidArgumentException('Invalid revision.');
        // Position is user-supplied; do not overwrite another block.
        cms_query($db,'INSERT INTO core_page_blocks(page_uid,module_id,scope_key,position,config_json,enabled) VALUES(?,?,?,?,?,?)',[$uid,$module,$scope,$position,$json,$enabled]);
        return (int)$db->lastInsertId();
    }
    if (cms_query($db,'UPDATE core_page_blocks SET scope_key=?,position=?,config_json=?,enabled=?,revision=revision+1 WHERE id=? AND page_uid=? AND module_id=? AND revision=?',
        [$scope,$position,$json,$enabled,$id,$uid,$module,$revision])->rowCount()!==1) throw new DomainException('Block changed.');
    return $id;
}
function cms_block_delete(string $uid,int $id,int $revision): void {
    if (cms_query(cms_db(),'SELECT 1 FROM core_site_sections WHERE block_id=?',[$id])->fetchColumn()!==false) throw new DomainException('Disable this section in the site builder.');
    if (cms_query(cms_db(),'DELETE FROM core_page_blocks WHERE page_uid=? AND id=? AND revision=?',[$uid,$id,$revision])->rowCount()!==1)
        throw new DomainException('Block changed.');
}
function cms_block_url(string $pagePath,int $id,int $number,array $extra=[]): string {
    $params=[];
    foreach($_GET as $key=>$v) if (is_string($key)&&preg_match('/^(?:bp|ft)_[1-9]\d*$/D',$key)&&is_string($v)&&preg_match('/^[1-9]\d*$/D',$v)) $params[$key]=$v;
    foreach($_GET as $key=>$v) if (is_string($key)&&preg_match('/^pi_[1-9]\d*$/D',$key)&&sps_page_slug_valid($v)) $params[$key]=$v;
    foreach($_GET as $key=>$v) if (is_string($key)&&preg_match('/^ch_[1-9]\\d*$/D',$key)&&is_string($v)&&preg_match('/^[a-f0-9]{32}$/D',$v)) $params[$key]=$v;
    foreach($extra as $key=>$v) if (is_string($key)&&preg_match('/^ch_[1-9]\\d*$/D',$key)) {
        if (is_string($v)&&preg_match('/^[a-f0-9]{32}$/D',$v)) $params[$key]=$v;else unset($params[$key]);
    }
    $params+=cms_material_browse_query($_GET);
    foreach($extra as $key=>$v) if (is_string($key)&&preg_match('/^(mc|mf|mv)_[1-9]\d*$/D',$key)) {
        $filter=cms_material_browse_query([$key=>$v]);
        if (isset($filter[$key])) $params[$key]=$filter[$key];else unset($params[$key]);
    }
    $key='bp_'.$id;
    if ($number>1) $params[$key]=$number;else unset($params[$key]);
    foreach ($extra as $key=>$v) if (is_string($key)&&preg_match('/^(?:bp|ft)_[1-9]\d*$/D',$key)) {
        if (is_int($v)&&$v>0) $params[$key]=$v; else unset($params[$key]);
    }
    foreach($extra as $key=>$v) if (is_string($key)&&preg_match('/^pi_[1-9]\d*$/D',$key)) {
        if (sps_page_slug_valid($v)) $params[$key]=$v; else unset($params[$key]);
    }
    if (isset($_GET['tab'])&&is_string($_GET['tab'])&&preg_match('/^[a-z0-9-]+$/D',$_GET['tab'])) $params['tab']=$_GET['tab'];
    if (isset($_GET['lang'])&&is_string($_GET['lang'])&&isset(cms_languages()[$_GET['lang']])) $params['lang']=$_GET['lang'];
    return $pagePath.($params?'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986):'');
}
function cms_block_models(object $page): array {
    require_once __DIR__.'/site-section-routes.php';
    if (cms_db_exists()&&(!cms_site_section_page_allowed(cms_db(),$page->uid)||!cms_content_page_scope_allowed(cms_db(),$page->uid,cms_content_access_actor($GLOBALS['User']??null)))) return [];
    $out=[];
    foreach (cms_block_rows($page->uid,true) as $block) {
        if (!cms_block_available($block['module_id'])) continue;
        try {
            $provider=cms_block_contract($block['module_id']);
            if (isset($provider['scope'])&&($provider['scope'])($block['config'])!==$block['scope_key'])
                throw new RuntimeException('Invalid placement scope.');
            $model=($provider['model'])($block,$page);
        } catch(Throwable $e) {
            // A disabled, incomplete or damaged module must not take down
            // unrelated page content. Do not expose paths or SQL errors.
            error_log('CMS: block model unavailable: '.$block['module_id'].' '.get_class($e));
            $provider=['view'=>'unavailable'];$model=['title'=>$block['module_id']==='@content'?cms_t('content_records'):(Module::registry()[$block['module_id']]['title']??$block['module_id'])];
        }
        if ($model!==null) {
            $code=$_GET['br_'.$block['id']]??'';
            $model['notice']=is_string($code)&&in_array($code,['saved','pending','error','limit','busy','unavailable'],true)?cms_t('block_'.$code):'';
            $out[]=['id'=>$block['id'],'view'=>$provider['view'],'data'=>$model];
        }
    }
    return $out;
}
