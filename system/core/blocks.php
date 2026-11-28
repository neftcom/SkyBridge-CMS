<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/translations.php';
require_once __DIR__.'/locale.php';

// Deployment-owned block contracts. Database records select a registered
// module, never a path, function name or executable template.
function cms_block_contract(string $module): array {
    $def=Module::registry()[$module] ?? null;
    if (!is_array($def) || !is_array($def['block'] ?? null)) throw new InvalidArgumentException('Unknown block type.');
    $contract=$def['block'];
    $expected='modules/'.$module.'/block.php';
    if (($contract['provider'] ?? null)!==$expected || !preg_match('/^[a-z0-9-]+$/D',$contract['view']??''))
        throw new RuntimeException('Invalid deployed block contract.');
    $path=dirname(__DIR__,2).'/'.$expected;
    if (!is_file($path) || realpath($path)!==$path) throw new RuntimeException('Block provider unavailable.');
    $provider=require $path;
    if (!is_array($provider) || !is_callable($provider['validate']??null) || !is_callable($provider['model']??null) || !is_callable($provider['options']??null))
        throw new RuntimeException('Incomplete block contract.');
    return ['view'=>$contract['view']]+$provider;
}
function cms_block_types(): array {
    $out=[];
    foreach (Module::registry() as $id=>$def) if (isset($def['block']) && Module::enabled($id))
        $out[$id]=['label'=>$def['title'],'options'=>(cms_block_contract($id)['options'])()];
    return $out;
}
function cms_block_rows(string $uid,bool $onlyEnabled=false): array {
    if (!preg_match('/^[a-f0-9]{32}$/D',$uid) || !cms_db_exists()) return [];
    $sql='SELECT * FROM page_blocks WHERE page_uid=?'.($onlyEnabled?' AND enabled=1':'').' ORDER BY position,id';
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
    $uid=$post['page_uid']??null;$module=$post['module_id']??null;
    if (!is_string($uid)||cms_page_by_uid($uid)===null||!is_string($module)||!Module::enabled($module))
        throw new InvalidArgumentException('Select a page and an enabled block type.');
    $id=cms_block_int($post['block_id']??0);$revision=cms_block_int($post['revision']??0);
    $position=cms_block_int($post['position']??0);
    $enabled=isset($post['enabled'])?1:0;
    $provider=cms_block_contract($module);
    $config=($provider['validate'])($post['config']??[]);
    $scope=isset($provider['scope'])?($provider['scope'])($config):'';
    if (!is_string($scope)) throw new RuntimeException('Invalid block scope.');
    $json=json_encode($config,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    $db=cms_db();
    if (!$id) {
        if ($revision!==0) throw new InvalidArgumentException('Invalid revision.');
        // Position is user-supplied; do not overwrite another block.
        cms_query($db,'INSERT INTO page_blocks(page_uid,module_id,scope_key,position,config_json,enabled) VALUES(?,?,?,?,?,?)',[$uid,$module,$scope,$position,$json,$enabled]);
        return (int)$db->lastInsertId();
    }
    if (cms_query($db,'UPDATE page_blocks SET scope_key=?,position=?,config_json=?,enabled=?,revision=revision+1 WHERE id=? AND page_uid=? AND module_id=? AND revision=?',
        [$scope,$position,$json,$enabled,$id,$uid,$module,$revision])->rowCount()!==1) throw new DomainException('Block changed.');
    return $id;
}
function cms_block_delete(string $uid,int $id,int $revision): void {
    if (cms_query(cms_db(),'DELETE FROM page_blocks WHERE page_uid=? AND id=? AND revision=?',[$uid,$id,$revision])->rowCount()!==1)
        throw new DomainException('Block changed.');
}
function cms_block_url(string $pagePath,int $id,int $number): string {
    $params=[];
    foreach($_GET as $key=>$v) if (is_string($key)&&preg_match('/^bp_[1-9]\d*$/D',$key)&&is_string($v)&&preg_match('/^[1-9]\d*$/D',$v)) $params[$key]=$v;
    $key='bp_'.$id;
    if ($number>1) $params[$key]=$number;else unset($params[$key]);
    if (isset($_GET['lang'])&&is_string($_GET['lang'])&&isset(cms_languages()[$_GET['lang']])) $params['lang']=$_GET['lang'];
    return $pagePath.($params?'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986):'');
}
function cms_block_models(object $page): array {
    $out=[];
    foreach (cms_block_rows($page->uid,true) as $block) {
        if (!Module::enabled($block['module_id'])) continue;
        $provider=cms_block_contract($block['module_id']);
        $model=($provider['model'])($block,$page);
        if ($model!==null) $out[]=['id'=>$block['id'],'view'=>$provider['view'],'data'=>$model];
    }
    return $out;
}
