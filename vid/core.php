<?php
require dirname(__DIR__).'/system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/core/admin.php';
require_once DR.'/system/core/branding.php';
require_once DR.'/system/core/admin-views.php';
require_once DR.'/system/core/wysiwyg.php';
require_once DR.'/system/core/services.php';
require_once DR.'/system/core/search-policy.php';
require_once DR.'/system/core/public-addresses.php';
require_once DR.'/system/core/content-admin.php';
require_once DR.'/system/core/content-access-admin.php';
require_once DR.'/system/core/content-presets.php';
require_once DR.'/system/core/site-builder-admin.php';
$settingsScope=null;
if (in_array($cmsSectionScope??null,['blocks','type'],true)&&array_key_exists('section_uid',$_GET)) {
    try {
        $settingsScope=cms_structure_settings_scope(cms_db(),$_GET['section_uid'],$_GET,$_POST);
        if (array_key_exists('locale_export',$_GET)||array_key_exists('reference_picker',$_GET))
            throw new DomainException(cms_t('request_rejected'));
        if ($_GET['view']==='blocks') {
            foreach ([$_GET,$_POST] as $input)
                if (array_key_exists('page_uid',$input)&&$input['page_uid']!==$settingsScope['id']) throw new DomainException(cms_t('request_rejected'));
            if (array_key_exists('block_id',$_GET)) {
                $id=$_GET['block_id'];
                if (!is_string($id)||!ctype_digit($id)) throw new DomainException(cms_t('request_rejected'));
                $module=cms_query(cms_db(),'SELECT module_id FROM core_page_blocks WHERE id=? AND page_uid=?',[$id,$settingsScope['id']])->fetchColumn();
                if ($module===false||(!str_starts_with($module,'@')&&!isset($settingsScope['settings_blocks'][(int)$id])))
                    throw new DomainException(cms_t('request_rejected'));
                if (($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($act!=='save_block'||($_POST['block_id']??null)!==$id||($_POST['module_id']??null)!==$module))
                    throw new DomainException(cms_t('request_rejected'));
            }
        } else {
            if (isset($_GET['placement_id'])||isset($_POST['placement_id'])) throw new DomainException(cms_t('request_rejected'));
            $_GET['ctype']=$settingsScope['type_key'];
        }
    } catch (DomainException $failure) {
        http_response_code(($_SERVER['REQUEST_METHOD']??'GET')==='POST'?409:404);exit(cms_t('request_rejected'));
    }
}
if (array_key_exists('locale_export',$_GET)) {
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {header('Allow: GET');http_response_code(405);exit;}
    try {
        $lang=cms_language($_GET['locale_export']);
        $export=cms_transaction(cms_db(),static fn(PDO $db)=>cms_content_locale_export($db,$lang));
        header('Content-Disposition: attachment; filename="content-locale-'.$lang.'.json"');
        echo json_encode($export,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
    } catch(Throwable $e) {http_response_code(422);echo '{}';}
    exit;
}
if (($_GET['reference_picker']??null)==='1') {
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {header('Allow: GET');http_response_code(405);exit;}
    try {echo json_encode(cms_content_reference_choices(cms_db(),$_GET),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
    catch(InvalidArgumentException $e) {http_response_code(400);echo '{}';}
    catch(Throwable $e) {http_response_code(503);echo '{}';error_log('CMS: reference picker unavailable');}
    exit;
}
$views=cms_core_admin_views();
$view=$_GET['view']??'blocks';
if(!is_string($view)||!in_array($view,$views,true)){http_response_code(404);exit;}
if ($view==='diagnostics'&&array_key_exists('diagnostic_export',$_GET)) {
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {header('Allow: GET');http_response_code(405);exit;}
    header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
    if (!sps_admin_transport_allowed(HTTPS,$_SERVER)) {http_response_code(403);exit;}
    require_once DR.'/system/core/diagnostics/monitor.php';
    try {
        $id=$_GET['diagnostic_export'];
        if (!is_string($id)) throw new InvalidArgumentException('Invalid snapshot.');
        $snapshot=cms_diag_snapshot($id);
        if (isset($snapshot['facts']['site_crawl'])) throw new DomainException('Extended report belongs to its module.');
        $json=json_encode(cms_diag_export_model($id,$snapshot),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="diagnostics-'.$id.'.json"');
        echo $json;
    } catch(Throwable $e) {http_response_code(404);}
    exit;
}
// Settings controllers share the same owner-only administration shell.
// Execute them before rendering chrome; successful POST redirects stay clean.
if ($service=cms_core_admin_service($view)) {
    $method=$_SERVER['REQUEST_METHOD']??'';
    if (!in_array($method,$service['methods'],true)) {header('Allow: '.implode(', ',$service['methods']));http_response_code(405);exit;}
    require_once DR.'/templates/admin/chrome.php';
    $storageView=$view==='file_settings'?'overview':'upload';
    ob_start();
    require DR.'/'.$service['file'];
    $serviceHtml=ob_get_clean();
    require DR.'/templates/admin/start.php';
    require DR.'/templates/admin/components/core-navigation.php';
    echo $serviceHtml;
    require DR.'/templates/admin/end.php';
    exit;
}
$notice='';$error=false;$contentReturn=[];$review=null;
$uid=$view==='blocks'&&$settingsScope!==null?$settingsScope['id']:($_GET['page_uid']??$_POST['page_uid']??'');
$uid=is_string($uid)?$uid:'';
$language=$_GET['language']??$_POST['language']??cms_locale();
if(!is_string($language)||!isset(cms_languages()[$language]))$language=cms_locale();
try {
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
        sps_admin_post();
        if ($view==='site_builder'&&array_key_exists('section_uid',$_GET)&&
            (!in_array($act,['save_functions','save_structure','create_subforum','create_forum_block','toggle_structure','delete_structure','rebind_structure_sources'],true)||
             !is_string($_GET['section_uid'])||$_GET['section_uid']!==($_POST['section_uid']??null))) throw new DomainException(cms_t('request_rejected'));
        switch($view.':'.$act) {
            case 'site_builder:create_forum_block':
                cms_structure_add_forum_block(cms_db(),$_POST);
                $contentReturn=['structure'=>'forum','section_uid'=>$_POST['section_uid']];break;
            case 'site_builder:create_subforum':
                if (($_GET['section_uid']??null)!==($_POST['section_uid']??null)) throw new DomainException('Section identity changed.');
                cms_structure_create_subforum(cms_db(),$_POST);
                $contentReturn=['structure'=>'forum','section_uid'=>$_POST['section_uid']];break;
            case 'site_builder:save_policy':
                if (($_GET['structure']??null)!=='@functions'||isset($_GET['section_uid'])||isset($_POST['section_uid']))
                    throw new DomainException(cms_t('request_rejected'));
                cms_structure_save_site_policy(cms_db(),$_POST);$contentReturn=['structure'=>'@functions'];break;
            case 'site_builder:save_functions':
                if (($_GET['structure']??null)!=='@functions') throw new DomainException(cms_t('request_rejected'));
                $scope=$_GET['section_uid']??null;
                if ($scope!==null&&$scope!==($_POST['section_uid']??null)) throw new DomainException(cms_t('request_rejected'));
                cms_structure_save_functions(cms_db(),$_POST);
                $contentReturn=['structure'=>'@functions'];
                if ($scope!==null) $contentReturn['section_uid']=$scope;
                break;
            case 'site_builder:create_structure':
                cms_structure_create(cms_db(),$_POST,cms_primary_origin());$contentReturn=['structure'=>$_POST['preset']];break;
            case 'site_builder:save_structure':
                if (($_GET['section_uid']??null)!==($_POST['section_uid']??null)) throw new DomainException('Section identity changed.');
                if (in_array($_POST['review']??null,['1','layout'],true)) {
                    $review=cms_structure_review(cms_db(),$_POST,cms_primary_origin());
                    break;
                }
                $saved=cms_structure_save(cms_db(),$_POST,cms_primary_origin());
                $contentReturn=['structure'=>cms_site_builder_rows(cms_db(),$saved)[$saved]['preset'],'section_uid'=>$saved];break;
            case 'site_builder:rebind_structure_sources':
                if (($_GET['section_uid']??null)!==($_POST['section_uid']??null)) throw new DomainException('Section identity changed.');
                cms_structure_rebind_sources(cms_db(),$_POST);
                $saved=$_POST['section_uid'];
                $contentReturn=['structure'=>cms_site_builder_rows(cms_db(),$saved)[$saved]['preset'],'section_uid'=>$saved];break;
            case 'site_builder:toggle_structure':
                $contentReturn=['structure'=>cms_structure_toggle(cms_db(),$_POST)];
                if (($_POST['return_to']??null)==='overview') {
                    header('Location: index.php#sections',true,303);exit;
                }
                break;
            case 'site_builder:delete_structure':
                $contentReturn=['structure'=>cms_structure_delete(cms_db(),$_POST)];break;
            case 'site_builder:create_structure_block':
            case 'site_builder:toggle_structure_block':
            case 'site_builder:delete_structure_block':
                $context=$_GET['structure']??'@blocks';
                if (!is_string($context)||($context!=='@blocks'&&!in_array($context,cms_presentation_capability_keys('section_instances',true),true)))
                    throw new DomainException(cms_t('request_rejected'));
                cms_structure_block_action(cms_db(),$act,$_POST,$context==='@blocks'?null:$context);$contentReturn=['structure'=>$context];break;
            case 'blocks:create_preset':
                $created=cms_content_preset_create(cms_db(),$uid,$_POST);
                $contentReturn=['created_block'=>$created['block_id']];
                break;
            case 'branding:save_branding': cms_branding_save(cms_db(),$_POST);break;
            case 'blocks:save_block':
                if (isset($_GET['block_id'])) {
                    $target=cms_input_integer($_GET['block_id'],1);
                    if ($target!==cms_input_integer($_POST['block_id']??null,1)||$uid!==($_POST['page_uid']??null))
                        throw new DomainException('Block identity changed.');
                    $current=cms_query(cms_db(),'SELECT enabled FROM core_page_blocks WHERE id=? AND page_uid=? AND revision=?',
                        [$target,$uid,cms_input_integer($_POST['revision']??null,1)])->fetchColumn();
                    if ($current===false) throw new DomainException('Block changed.');
                    unset($_POST['enabled']);
                    if ((int)$current===1) $_POST['enabled']='1';
                    $contentReturn=['block_id'=>$target];
                }
                cms_block_save($_POST);break;
            case 'components:place_component':
                $contentReturn=['placed'=>cms_component_place(cms_db(),$_POST)];break;
            case 'blocks:delete_block': cms_block_delete($uid,cms_input_integer($_POST['block_id']??null,1),cms_input_integer($_POST['revision']??null,1));break;
            case 'accounts:save_account': $contentReturn=['tab'=>'manage','account_open'=>cms_admin_account_save($_POST)];break;
            case 'accounts:delete_account': cms_admin_account_delete($_POST);$contentReturn=['tab'=>'list'];break;
            case 'accounts:assign_access': cms_access_assign($_POST);$contentReturn=['tab'=>'manage','account_open'=>(int)$_POST['account_id']];break;
            case 'accounts:individual_mode':
            case 'accounts:individual_global':
            case 'accounts:individual_scope':
                $accountId=cms_access_individual_admin($_POST);
                $contentReturn=['tab'=>'manage','account_open'=>$accountId];
                if ($act!=='individual_mode'||isset($_POST['enabled'])) $contentReturn['individual_account']=$accountId;
                break;
            case 'section_access:save_default':
            case 'section_access:save_scope_role':
            case 'section_access:assign_account':
            case 'section_access:assign_group':
                if ($settingsScope!==null&&isset($_POST['placement_id'])) throw new DomainException(cms_t('request_rejected'));
                $contentReturn=cms_content_access_admin_save($_POST);break;
            case 'access:save_role': cms_access_role_save($_POST);break;
            case 'access:save_group': cms_access_group_save($_POST);break;
            case 'access:delete_role': cms_access_delete('role',$_POST);break;
            case 'access:delete_group': cms_access_delete('group',$_POST);break;
            case 'hosts:save_host': cms_host_save((string)($_POST['origin']??''),cms_language($_POST['locale']??null),(string)($_POST['home_uid']??''),cms_input_integer($_POST['revision']??0));break;
            case 'hosts:delete_host': cms_host_delete((string)($_POST['origin']??''),cms_input_integer($_POST['revision']??null,1));break;
            case 'translations:save_translation': cms_translation_save($uid,$language,$_POST['title']??null,$_POST['description']??'',$_POST['body']??'',cms_input_integer($_POST['revision']??0));break;
            case 'translations:delete_translation': cms_translation_delete($uid,$language,cms_input_integer($_POST['revision']??null,1));break;
            case 'translations:restore_translation': cms_translation_restore($uid,$language,cms_input_integer($_POST['version']??null,1),cms_input_integer($_POST['revision']??0),cms_input_integer($_POST['head']??null,1));break;
            case 'widgets:save_surfaces':
                require_once DR.'/system/core/ui-surfaces.php';
                cms_transaction(cms_db(),static fn(PDO $db)=>cms_ui_surface_save_inside($db,$_POST));
                $contentReturn=['surface_scope'=>$_POST['surface_scope']];break;
            case 'widgets:save_widgets':
                $changes=$_POST['policy']??null;$specs=cms_admin_widget_specs(cms_structure_function_catalog());
                if (!is_array($changes)||!$changes||array_diff_key($changes,$specs)) throw new DomainException(cms_t('request_rejected'));
                cms_structure_save_site_policy(cms_db(),$_POST);break;
            case 'search:save_search':
                cms_search_policy_save(['disabled'=>$_POST['disabled']??[],'files_off'=>$_POST['files_off']??[],'omit'=>$_POST['omit']??[]],$_POST['revision']??null);break;
            case 'public_addresses:save_addresses':
                cms_public_address_save(['tabs'=>isset($_POST['tabs']),'types_off'=>$_POST['types_off']??[]],$_POST['revision']??null);break;
            case 'editors:save_editors': cms_wysiwyg_save($_POST['enabled']??[],$_POST['revision']??null);break;
            case 'feed_catalog:save_discovery':
                require_once DR.'/system/core/admin-discovery.php';cms_admin_discovery_save(cms_db(),$view,$_POST);
                if (($_POST['discovery_action']??null)==='placement') $contentReturn=['feed_block'=>(int)$_POST['block_id']];
                break;
            case 'search:save_discovery':case 'public_addresses:save_discovery':
                require_once DR.'/system/core/admin-discovery.php';cms_admin_discovery_save(cms_db(),$view,$_POST);break;
            default:
                if (!cms_content_admin_view($view)) throw new InvalidArgumentException('Unknown action.');
                $contentReturn=cms_content_admin_action(cms_db(),$view,$act,$_POST);
                if ($view==='content_records'&&$act==='save_entry') {
                    require_once DR.'/system/editor-drafts.php';sps_editor_draft_after_publish('material',$_POST);
                }
                break;
        }
        if ($view==='content_records') {
            $contentReturn+=cms_editor_list_context($_GET);
            if (!isset($contentReturn['cset'])&&is_string($_GET['cset']??null)) $contentReturn['cset']=$_GET['cset'];
        }
        if ($settingsScope!==null) {
            $contentReturn['section_uid']=$settingsScope['id'];
            if ($view!=='blocks') $contentReturn['ctype']=$settingsScope['type_key'];
        }
        if ($review===null) {header('Location: core.php?'.http_build_query(['view'=>$view,'page_uid'=>$uid,'language'=>$language,'saved'=>1]+$contentReturn,'','&',PHP_QUERY_RFC3986),true,303);exit;}
    }
} catch(Throwable $e) {
    $error=true;$notice=$e instanceof PDOException?cms_t('db_save_failed'):$e->getMessage();
    http_response_code($e instanceof InvalidArgumentException?422:409);
}
if(isset($_GET['saved'])&&$notice==='')$notice=cms_t('saved');
$vm=['view'=>$view,'views'=>$views,'notice'=>$notice,'error'=>$error,'csrf'=>$_SESSION['csrf'],'ready'=>false,'languages'=>cms_languages()];
try {
    $version=cms_sqlite_version();$vm['sqlite']=$version??'—';$vm['target']=CMS_SQLITE_TARGET;
    if($view!=='runtime'&&!cms_sqlite_supported($version))throw new RuntimeException(sprintf(cms_t('db_version_required'),CMS_SQLITE_TARGET));
    $vm['ready']=true;
    if(in_array($view,['blocks','hosts','translations'],true)) {
        $vm['pages']=$settingsScope===null?cms_admin_pages():[$uid=>['label'=>$settingsScope['title']]];
        if(!isset($vm['pages'][$uid]))$uid=array_key_first($vm['pages'])??'';
        $vm['page_uid']=$uid;
    }
    switch($view) {
        case 'site_builder':
            $vm['structures']=cms_structure_catalog(cms_db(),cms_primary_origin(),$_GET['structure']??null,$_GET['section_uid']??null,$_GET['defaults_for']??null);
            $current=$vm['structures']['selected'];
            if ($review!==null&&$current&&$current['id']===$review['id']) {
                $vm['structure_review']=$review;
                $vm['structures']['editor']['rows'][$review['id']]=$review;
            } elseif ($error&&$current&&($_POST['act']??null)==='save_structure') {
                $posted=$_POST['sections'][$current['id']]??[];
                if (is_array($posted)&&($posted['token']??null)===$current['token']) {
                    $editable=array_diff_key($current,array_flip(['id','preset','token','active','location','type_key','block_id','set_key','page_access','type_enabled','records_url','moderation_url','type_url','access_url']));
                    $fields=array_filter(array_intersect_key($posted,$editable),'is_string');
                    $vm['structures']['editor']['rows'][$current['id']]=array_replace($current,$fields);
                }
            }
            break;
        case 'branding':
            $vm['branding']=cms_branding_model(cms_db());break;
        case 'components':
            $vm['component_library']=cms_component_library(cms_db(),$_GET);
            $vm['pages']=$settingsScope===null?cms_admin_pages():[$uid=>['label'=>$settingsScope['title']]];break;
        case 'content_types':
        case 'content_groups':
            require_once DR.'/system/ai/policy.php';
            $vm['label_ai']=sps_admin_transport_allowed(HTTPS,$_SERVER)&&cms_ai_allowed('site-editor','translate-label');
            // Type definitions and authoring share the content read model.
        case 'content_records':
            $vm['content_model']=cms_content_admin_model(cms_db(),$view,$_GET+$_POST);break;
        case 'runtime':
            require_once DR.'/system/runtime-check.php';$vm['runtime']=sps_runtime_report();break;
        case 'services':
            $vm['services']=cms_core_services();
            $vm['thematic_blocks']=cms_transaction(cms_db(),static fn(PDO $db)=>
                cms_core_service_block_inventory(cms_module_discovery()['packages'],cms_core_site_block_selection($db)));
            require_once DR.'/system/module-health.php';
            $report=sps_module_health_report();
            $vm['core_packages']=array_intersect_key($report['modules'],array_fill_keys(cms_core_packages(),true));
            $vm['core_health_labels']=sps_module_health_labels();
            break;
        case 'widgets':
            $policy=cms_function_policy(cms_db(),true);$catalog=cms_structure_function_catalog();
            $vm['widgets']=['specs'=>cms_admin_widget_specs($catalog),'policy'=>$policy,'token'=>cms_function_policy_token($catalog,$policy)];
            require_once DR.'/system/core/ui-surfaces.php';
            $vm['surfaces']=cms_ui_surface_admin_model(cms_db(),$_GET['surface_scope']??'site');
            break;
        case 'search':
            $vm['search']=cms_search_policy_model();require_once DR.'/system/core/admin-discovery.php';$vm['discovery']=cms_admin_discovery_model(cms_db(),$view);break;
        case 'public_addresses': $vm['public_addresses']=cms_public_address_model();require_once DR.'/system/core/admin-discovery.php';$vm['discovery']=cms_admin_discovery_model(cms_db(),$view);break;
        case 'feed_catalog':
            require_once DR.'/system/core/admin-discovery.php';
            $vm['discovery']=cms_admin_discovery_model(cms_db(),$view);break;
        case 'editors':
            require_once DR.'/system/core/vendor-apps.php';
            $vm['editors']=cms_wysiwyg_model();$vm['vendors']=cms_vendor_apps($vm['editors']);
            require_once DR.'/system/core/package-catalog.php';
            require_once DR.'/system/core/module-catalog.php';
            $vm['package_catalog']=cms_package_catalog_model('vendor',array_column($vm['vendors'],'version','id'),CMS_MODULE_API,
                ($_SERVER['REQUEST_METHOD']??'')==='GET'&&($_GET['catalog']??null)==='1');
            break;
        case 'blocks':
            $types=cms_block_types($uid!==''?cms_section_output_modes(cms_db(),$uid):[]);$blocks=$uid!==''?cms_block_rows($uid):[];
            $blockPolicy=cms_function_policy(cms_db());
            $vm['block_forms']=cms_admin_block_forms($blocks,$types,$blockPolicy);
            $vm['presets']=cms_content_preset_model(cms_db());
            $vm['selected_block']=null;
            if (isset($_GET['block_id'])) {
                $selected=cms_input_integer($_GET['block_id'],1);
                $vm['block_forms']=array_values(array_filter($vm['block_forms'],static fn($b)=>(int)$b['id']===$selected));
                if (!$vm['block_forms']) throw new DomainException('Block not found on this page.');
                $vm['selected_block']=$selected;$vm['presets']=[];
            }
            $created=filter_var($_GET['created_block']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $vm['created']=null;
            foreach($blocks as $b) if ((int)$b['id']===$created&&$b['module_id']==='@content') {
                $c=$b['config'];$vm['created']=['type'=>$c['type'],'set'=>$c['set']];break;
            }
            break;
        case 'accounts':
            $open=filter_var($_GET['account_open']??$_GET['individual_account']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
            $default=$open?'manage':(isset($_GET['p'])?'list':'stats');
            $tab=$_GET['tab']??$default;
            $vm['account_tab']=in_array($tab,['stats','search','manage','list'],true)?$tab:'stats';
            if ($vm['account_tab']==='stats') {
                $days=filter_var($_GET['days']??7,FILTER_VALIDATE_INT)?:7;
                $vm['stats']=cms_directory_statistics(cms_db(),$days,time());
            } elseif ($vm['account_tab']==='manage') {
                $vm['editing']=$open?cms_directory_account(cms_db(),$open):null;
                if ($open&&!$vm['editing']) {http_response_code(404);$vm['missing_account']=true;break;}
                $vm['access']=cms_access_model();
                $vm['individual_model']=$open&&!empty($vm['editing']['individual'])&&(string)($_GET['individual_account']??'')===(string)$open
                    ?cms_access_individual_model(cms_db(),$open):null;
            } else {
                $vm['directory']=cms_directory_list(cms_db(),$_GET,$vm['account_tab']==='search');
            }
            break;
        case 'access': $vm['access']=cms_access_model();break;
        case 'section_access': $vm['scoped_access']=cms_content_access_admin_model(cms_db(),$_GET+$_POST);break;
        case 'hosts':
            $vm['hosts']=cms_admin_hosts();$vm['origin']=sps_site_origin_configured();break;
        case 'translations':
            $vm['language']=$language;
            $db=cms_db();
            [$vm['translation'],$vm['translation_history']]=cms_transaction($db,static fn()=>[$uid!==''?cms_translation($uid,$language):null,$uid!==''?cms_translation_history($uid,$language):[]]);
            break;
    }
    $requestedType=$_GET['ctype']??$_POST['ctype']??$_POST['type_key']??null;
    $resolvedType=match($view){'content_types'=>$vm['content_model']['key']??null,'section_access'=>$vm['scoped_access']['key']??null,default=>null};
    if ($settingsScope!==null) $vm['panel_section']=$settingsScope;
    elseif(is_string($requestedType)&&$requestedType!==''&&$requestedType===$resolvedType&&($_GET['create_page']??null)!=='1')
        $vm['panel_section']=cms_structure_navigation(cms_db(),$requestedType);
} catch(Throwable $e) {
    $vm['ready']=false;$vm['error']=true;
    if ($e instanceof PDOException) {
        error_log('CMS: admin query failed in '.$view.' (SQLSTATE '.$e->getCode().')');
        $vm['notice']=cms_t('admin_data_error');
    } else $vm['notice']=$e instanceof InvalidArgumentException||$e instanceof DomainException||$e instanceof RuntimeException?$e->getMessage():cms_t('admin_data_error');
}
require DR.'/templates/admin/start.php';
require DR.'/templates/admin/core.php';
require DR.'/templates/admin/end.php';
