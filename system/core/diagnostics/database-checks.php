<?php
// SPDX-License-Identifier: MIT
// Read-only installed package health, inside the existing database snapshot.
// This includes disabled installed packages and never initializes a module.
function cms_diag_db_module_health(PDO $db): array {
    if(!$db->inTransaction()) throw new LogicException('Database health snapshot required.');
    $counts=array_fill_keys(['installed','current','pending','detached','invalid','unavailable'],0);
    $scan=cms_module_scan_packages();$read=new CmsModuleSchemaRead($db);
    $rows=$db->query('SELECT * FROM core_module_schema ORDER BY module_id')->fetchAll();
    foreach($rows as $row) {
        ++$counts['installed'];$id=$row['module_id'];$p=$scan['packages'][$id]??null;
        try {
            if($p===null) {
                // Match the existing offline-update detached stateless rule.
                if(isset($scan['errors'][$id])||file_exists(cms_package_directory($id))||is_link(cms_package_directory($id))||
                    $row['storage']!=='none'||(int)$row['version']!==1||$read->owned($id)) {
                    ++$counts['invalid'];continue;
                }
                $read->verify(['id'=>$id,'schema_version'=>1,'storage'=>'none'],$row);
                ++$counts['detached'];continue;
            }
            $read->verify($p,$row);
            foreach(cms_module_dependency_order($id,$scan['packages']) as $dep)
                if($read->installed($dep)===null) throw new DomainException('Missing installed dependency.');
            ++$counts[(int)$row['version']===$p['schema_version']?'current':'pending'];
        } catch(PDOException $e) {throw $e;}
        catch(RuntimeException|DomainException|InvalidArgumentException $e) {++$counts['invalid'];}
    }
    return $counts;
}
