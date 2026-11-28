<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/translations.php';
require_once dirname(__DIR__).'/content-index.php';
require_once __DIR__.'/catalog-metadata.php';

function cms_catalog_scope($value): string {
    if (!is_string($value)||!preg_match('/^(?:catalog|c-[a-f0-9]{32})$/D',$value))
        throw new InvalidArgumentException('Invalid catalog identity.');
    return $value;
}
function cms_catalog_supported(string $module): bool {
    return isset(cms_module_discovery()['packages'][$module]['capabilities']['catalogs']);
}
function cms_catalog_prefix(string $module): string {
    if (!cms_catalog_supported($module)) throw new InvalidArgumentException('Unknown catalog module.');
    return cms_module_prefix($module);
}
// Version 2 creates and seeds only the module's own tables. A current
// record gets one default membership, rather than a global implicit grant.
function cms_catalog_initialize_inside(PDO $db,string $module): void {
    if (!$db->inTransaction()) throw new LogicException('Catalog transaction required.');
    $p=cms_catalog_prefix($module);$space='module:'.$module;
    cms_query($db,'INSERT INTO '.$p.'catalogs(scope_key) VALUES(?)',['catalog']);
    cms_query($db,'INSERT INTO '.$p.'catalog_members(scope_key,space,record_key,item_id)
        SELECT ?,space,record_key,item_id FROM '.$p.'record_rows WHERE space=? AND record_key=?',['catalog',$space,'list.dat']);
    // Update the core-owned placement contract once during the schema transition.
    cms_query($db,"UPDATE core_page_blocks SET config_json=json_set(config_json,'$.catalog',scope_key),revision=revision+1
        WHERE module_id=? AND scope_key='catalog' AND json_type(config_json,'$.catalog') IS NULL",[$module]);
}
function cms_catalog_ready(PDO $db,string $module): bool {
    $r=cms_module_installed($db,$module);
    if (!$r) return false;
    if ((int)$r['version']!==cms_module_package($module)['schema_version']||$r['storage']!=='records'||
        $r['table_prefix']!==cms_catalog_prefix($module)) throw new RuntimeException('Catalog schema update required.');
    return true;
}
function cms_catalog_prepare(PDO $db,string $module): string {
    $p=cms_catalog_prefix($module);
    if (!cms_catalog_ready($db,$module)) cms_module_prepare_inside($db,$module);
    return $p;
}
function cms_catalog_title(string $module,array $row,?string $locale=null): string {
    $locale??=cms_locale();
    $title=$row['title']!==''?$row['title']:cms_mt($module,'title',$module,$locale);
    return cms_text_version($title,$row['title_i18n']??'{}',$locale,4096);
}
function cms_catalog_rows(string $module,?PDO $db=null): array {
    $p=cms_catalog_prefix($module);
    $db??=cms_db_exists()?cms_db():null;
    if (!$db||!cms_catalog_ready($db,$module)) return [['scope_key'=>'catalog','title'=>'','title_i18n'=>'{}','public'=>1,'revision'=>1]];
    return $db->query('SELECT * FROM '.$p.'catalogs ORDER BY scope_key<>\'catalog\',title,scope_key')->fetchAll();
}
function cms_catalog_options(string $module): array {
    $out=[];
    foreach(cms_catalog_rows($module) as $row)
        $out[$row['scope_key']]=cms_catalog_title($module,$row).((int)$row['public']?'':' · '.cms_t('catalog_private'));
    return $out;
}
function cms_catalog_get(PDO $db,string $module,string $scope): ?array {
    if (!cms_catalog_ready($db,$module)) return null;
    return cms_query($db,'SELECT * FROM '.cms_catalog_prefix($module).'catalogs WHERE scope_key=?',[cms_catalog_scope($scope)])->fetch()?:null;
}
function cms_catalog_memberships(PDO $db,string $module,string $id): array {
    if (!sps_content_id_valid($id)) throw new InvalidArgumentException('Invalid material identity.');
    if (!cms_catalog_ready($db,$module)) return [];
    return cms_query($db,'SELECT scope_key FROM '.cms_catalog_prefix($module).'catalog_members WHERE item_id=? ORDER BY scope_key',[$id])->fetchAll(PDO::FETCH_COLUMN);
}
function cms_catalog_add_default_inside(PDO $db,string $module,string $id): void {
    cms_query($db,'INSERT INTO '.cms_catalog_prefix($module).'catalog_members(scope_key,space,record_key,item_id) VALUES(?,?,?,?)',
        ['catalog','module:'.$module,'list.dat',$id]);
}
function cms_catalog_scope_list($value): array {
    if (!is_array($value)||!array_is_list($value)) throw new InvalidArgumentException('Invalid catalog selection.');
    $out=[];
    foreach($value as $scope) $out[cms_catalog_scope($scope)]=true;
    $out=array_keys($out);sort($out,SORT_STRING);return $out;
}
function cms_catalog_revision(string $module,?string $id,array $scopes): string {
    return hash('sha256',json_encode([$module,$id,cms_catalog_scope_list($scopes)],JSON_THROW_ON_ERROR));
}
function cms_catalog_replace_inside(PDO $db,string $module,string $id,array $scopes): void {
    if (!$db->inTransaction()) throw new LogicException('Catalog transaction required.');
    $p=cms_catalog_prefix($module);$scopes=cms_catalog_scope_list($scopes);
    if (!sps_content_id_valid($id)||cms_query($db,'SELECT 1 FROM '.$p.'record_rows WHERE space=? AND record_key=? AND item_id=?',['module:'.$module,'list.dat',$id])->fetchColumn()===false)
        throw new InvalidArgumentException('Material not found.');
    $old=cms_catalog_memberships($db,$module,$id);
    foreach($scopes as $scope) if (!cms_catalog_get($db,$module,$scope)) throw new DomainException('Catalog no longer exists.');
    foreach(array_diff($old,$scopes) as $scope)
        cms_query($db,'DELETE FROM '.$p.'catalog_members WHERE scope_key=? AND item_id=?',[$scope,$id]);
    foreach(array_diff($scopes,$old) as $scope)
        cms_query($db,'INSERT INTO '.$p.'catalog_members(scope_key,space,record_key,item_id) VALUES(?,?,?,?)',[$scope,'module:'.$module,'list.dat',$id]);
}
function cms_catalog_form(string $module,?string $id): array {
    $db=cms_db_exists()?cms_db():null;
    $scopes=$id===null?['catalog']:($db?cms_catalog_memberships($db,$module,$id):[]);
    return ['options'=>cms_catalog_options($module),'scopes'=>$scopes,'revision'=>cms_catalog_revision($module,$id,$scopes)];
}
// Domain writers pass the explicit form selection through their normal
// batch transaction. An internal write with no selection preserves the
// existing assignment, including an intentional empty (private) set.
function cms_catalog_change(string $module,?string $old,string $id,?array $post=null): array {
    if (!cms_catalog_supported($module)||!sps_content_id_valid($id)||($old!==null&&!sps_content_id_valid($old)))
        throw new InvalidArgumentException('Invalid catalog record change.');
    $out=['module'=>$module,'old'=>$old,'id'=>$id,'scopes'=>null,'revision'=>null];
    if ($post!==null&&array_key_exists('catalog_revision',$post)) {
        $revision=$post['catalog_revision'];
        if (!is_string($revision)||!preg_match('/^[a-f0-9]{64}$/D',$revision)) throw new InvalidArgumentException('Invalid catalog revision.');
        $out['scopes']=cms_catalog_scope_list($post['catalog_scopes']??[]);
        $out['revision']=$revision;
    }
    return $out;
}
function cms_catalog_change_before(PDO $db,array $change): array {
    $module=$change['module'];$old=$change['old'];
    cms_catalog_prepare($db,$module);
    $current=$old===null?['catalog']:cms_catalog_memberships($db,$module,$old);
    if ($change['revision']!==null&&!hash_equals(cms_catalog_revision($module,$old,$current),$change['revision']))
        throw new DomainException('Catalog assignment changed. Reopen the form.');
    return $change['scopes']??$current;
}
function cms_catalog_save(string $module,array $post): string {
    $scope=$post['scope_key']??'';$title=cms_plain_text($post['title']??'',4096,$scope==='catalog');
    $translations=cms_text_versions_encode($post['translations']??[],4096);
    $revision=filter_var($post['revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if ($revision===false) throw new InvalidArgumentException('Invalid revision.');
    if ($scope!=='') cms_catalog_scope($scope);
    $public=isset($post['public'])?1:0;
    return cms_transaction(cms_db(),static function(PDO $db) use($module,$scope,$title,$revision,$public,$translations) {
        $p=cms_catalog_prepare($db,$module);
        if ($scope==='') {
            if ($revision!==0) throw new InvalidArgumentException('Invalid revision.');
            $scope='c-'.bin2hex(random_bytes(16));
            cms_query($db,'INSERT INTO '.$p.'catalogs(scope_key,title,public,title_i18n) VALUES(?,?,?,?)',[$scope,$title,$public,$translations]);
        } elseif (cms_query($db,'UPDATE '.$p.'catalogs SET title=?,public=?,title_i18n=?,revision=revision+1 WHERE scope_key=? AND revision=?',[$title,$public,$translations,$scope,$revision])->rowCount()!==1)
            throw new DomainException('Catalog changed.');
        return $scope;
    });
}
function cms_catalog_delete(string $module,array $post): void {
    $scope=cms_catalog_scope($post['scope_key']??null);$revision=filter_var($post['revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($scope==='catalog'||$revision===false) throw new InvalidArgumentException('Invalid catalog deletion.');
    cms_transaction(cms_db(),static function(PDO $db) use($module,$scope,$revision) {
        $p=cms_catalog_prepare($db,$module);
        if (cms_query($db,'SELECT 1 FROM '.$p.'catalog_members WHERE scope_key=? LIMIT 1',[$scope])->fetchColumn()!==false||
            cms_query($db,'SELECT 1 FROM core_page_blocks WHERE module_id=? AND scope_key=? LIMIT 1',[$module,$scope])->fetchColumn()!==false)
            throw new DomainException('Remove catalog memberships and placements first.');
        if (cms_query($db,"SELECT 1 FROM ".$p."records r,json_each(r.payload,'$.catalog_scopes') j WHERE r.space=? AND r.record_key LIKE 'trash/%.json' AND r.format='json' AND j.value=? LIMIT 1",['module:'.$module,$scope])->fetchColumn()!==false)
            throw new DomainException('A restorable material still belongs to this catalog.');
        if (cms_query($db,'DELETE FROM '.$p.'catalogs WHERE scope_key=? AND revision=?',[$scope,$revision])->rowCount()!==1)
            throw new DomainException('Catalog changed.');
    });
}
function cms_catalog_public_placement(PDO $db,string $module,string $id): bool {
    require_once __DIR__.'/site-section-routes.php';
    $p=cms_catalog_prefix($module);
    if (!cms_catalog_ready($db,$module)) return false;
    $sql='SELECT 1 FROM '.$p.'catalog_members m JOIN '.$p.'catalogs c ON c.scope_key=m.scope_key
          JOIN core_page_blocks b ON b.module_id=? AND b.scope_key=m.scope_key AND b.enabled=1 AND json_extract(b.config_json,\'$.catalog\')=b.scope_key
          JOIN core_pages p ON p.uid=b.page_uid AND p.access=1 AND p.published=1 AND p.module=\'no/module\'
          WHERE m.item_id=? AND c.public=1 AND '.cms_site_section_active_sql().' LIMIT 1';
    return cms_query($db,$sql,[$module,$id])->fetchColumn()!==false;
}
// All public selection paths use this indexed membership predicate.
function cms_catalog_row_predicate(string $module,string $scope,string $alias='r'): array {
    $p=cms_catalog_prefix($module);$scope=cms_catalog_scope($scope);
    if ($alias!=='r') throw new LogicException('Invalid query alias.');
    return ['EXISTS (SELECT 1 FROM '.$p.'catalog_members m JOIN '.$p.'catalogs c ON c.scope_key=m.scope_key
        WHERE m.item_id=r.item_id AND m.scope_key=? AND c.public=1)',[$scope]];
}
function cms_catalog_public_ids(PDO $db,string $module,string $scope): array {
    if (!cms_catalog_ready($db,$module)) return [];
    $p=cms_catalog_prefix($module);
    return array_fill_keys(cms_query($db,'SELECT m.item_id FROM '.$p.'catalog_members m JOIN '.$p.'catalogs c ON c.scope_key=m.scope_key WHERE m.scope_key=? AND c.public=1',[cms_catalog_scope($scope)])->fetchAll(PDO::FETCH_COLUMN),true);
}

function cms_catalog_public_rows(PDO $db,string $module,string $scope): array {
    if (!cms_catalog_ready($db,$module)) return [];
    $p=cms_catalog_prefix($module);
    $rows=cms_query($db,'SELECT r.item_id,r.fields_json FROM '.$p.'catalog_members m
        JOIN '.$p.'catalogs c ON c.scope_key=m.scope_key AND c.public=1
        JOIN '.$p.'record_rows r ON r.space=m.space AND r.record_key=m.record_key AND r.item_id=m.item_id
        WHERE m.scope_key=? ORDER BY r.position,r.item_id',[cms_catalog_scope($scope)]);
    $out=[];
    foreach($rows as $row) {
        $fields=json_decode($row['fields_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($fields)||!array_is_list($fields)||($fields[0]??null)!==$row['item_id'])
            throw new RuntimeException('Invalid catalog material.');
        $out[$row['item_id']]=$fields;
    }
    return $out;
}
function cms_catalog_record_public(PDO $db,string $module,string $scope,string $id): bool {
    if (!cms_catalog_ready($db,$module)||!sps_content_id_valid($id)) return false;
    $p=cms_catalog_prefix($module);
    return cms_query($db,'SELECT 1 FROM '.$p.'catalog_members m JOIN '.$p.'catalogs c ON c.scope_key=m.scope_key
        WHERE m.scope_key=? AND m.item_id=? AND c.public=1',[cms_catalog_scope($scope),$id])->fetchColumn()!==false;
}
