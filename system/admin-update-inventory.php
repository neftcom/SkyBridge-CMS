<?php
// Read-only views of the existing deployment registries. No package is activated.
require_once __DIR__.'/core/package-catalog.php';
require_once __DIR__.'/core/module-catalog.php';
require_once __DIR__.'/site-templates.php';
function sps_admin_update_inventory(string $kind): array {
    $rows=[];$installed=[];$issues=[];
    switch($kind) {
        case 'blocks':
            require_once __DIR__.'/core/service-blocks.php';
            require_once __DIR__.'/core/service-block-modules.php';
            $m=cms_transaction(cms_db(),static fn(PDO $db)=>cms_core_service_block_inventory(cms_module_discovery()['packages'],cms_core_site_block_selection($db)));
            foreach($m['blocks'] as $id=>$row) {
                $present=$row['deployed']&&$row['code']==='ready';
                if($present) $installed[$id]=$row['version'];
                $rows[$id]=['label'=>cms_core_service_block_label($id,cms_ui_locale()),'version'=>$present?$row['version']:'',
                    'state'=>cms_core_service_block_state_label($row['state'],cms_ui_locale())];
            }
            foreach($m['issues'] as $id=>$state) $issues[]=$id.' · '.cms_core_service_block_state_label($state,cms_ui_locale());
            break;
        case 'templates':
            $active=sps_site_template_current($GLOBALS['Config']->template??null);
            foreach(sps_site_template_catalog() as $id=>$theme) {
                $rows[$id]=['label'=>$theme['label'],'version'=>$theme['version'],'state'=>cms_t($id===$active?'up_theme_active':'up_theme_inactive')];
                if($theme['version']!=='')$installed[$id]=$theme['version'];
            }
            $issues=array_values(sps_site_template_discovery()['errors']);
            break;
        case 'vendor':
            require_once __DIR__.'/core/wysiwyg.php';require_once __DIR__.'/core/vendor-apps.php';
            $vendors=cms_vendor_inventory(cms_wysiwyg_model());
            foreach($vendors['rows'] as $row) {
                $id=$row['id'];$consumers=[];
                foreach($row['consumers'] as $consumer) {
                    [$type,$owner]=explode(':',$consumer,2);
                    $consumers[]=cms_t(match($type){'core'=>'core','block'=>'thematic_blocks','module'=>'modules'}).' · '.$owner;
                }
                $rows[$id]=['label'=>$row['name'],'version'=>$row['version'],'state'=>cms_t($row['state']),
                    'consumers'=>$consumers,'expected_version'=>$row['expected_version'],'upstream_version'=>$row['upstream_version'],
                    'receipt_build'=>$row['receipt_build'],'diagnostic'=>$row['diagnostic'],'directory'=>$row['directory']];
                if($row['version']!=='') $installed[$id]=$row['version'];
            }
            foreach($vendors['unregistered'] as $id)$issues[]=cms_t('up_vendor_unregistered').' · '.$id;
            break;
        default: throw new InvalidArgumentException('Unknown update inventory.');
    }
    $catalog=cms_package_catalog_model($kind,$installed,$kind==='vendor'?CMS_VENDOR_API:CMS_MODULE_API,
        ($_SERVER['REQUEST_METHOD']??'')==='GET'&&($_GET['catalog']??null)==='1');
    if($kind==='vendor') {
        require_once __DIR__.'/core/vendor-catalog-intake.php';
        foreach($catalog['rows'] as &$offer)$offer['prepare_state']=cms_vendor_catalog_state($offer);
        unset($offer);
    }
    return ['kind'=>$kind,'rows'=>$rows,'issues'=>$issues,'catalog'=>$catalog];
}
