<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/form-config.php';
require_once __DIR__.'/login-policy.php';

function cms_content_form_validate(PDO $db,array $c): array {
    $s=cms_content_selection($c);
    if ($s['type']===''||isset($s['entry'])||$s['pin']!==''||$s['order']!=='newest'||
        ($c['feed_format']??'off')!=='off'||!empty($c['feed_sources'])||!empty($c['accept_entries']))
        throw new InvalidArgumentException('A form is a write-only placement, not a collection or feed.');
    $type=cms_content_type($db,$s['type']);
    if (!$type||!(int)$type['enabled']||!(int)$type['allow_create'])
        throw new DomainException('Enable submissions in the selected type.');
    if ($s['set']!==''&&!isset(cms_content_sets($db)[$s['set']]))
        throw new DomainException('Grouping unavailable.');
    $d=cms_form_definition($c,cms_content_fields($db,$s['type']));
    if ($d['config']['form_audience']==='public'&&cms_query($db,
        'SELECT visibility FROM core_content_access WHERE type_key=?',[$s['type']])->fetchColumn()!=='assigned')
        throw new DomainException('A public intake form needs an assigned/private target type.');
    return ['type'=>$s['type'],'set'=>$s['set'],'view'=>'form',
        'title'=>cms_plain_text($c['title']??'',4096,true)]+$d['config'];
}
function cms_content_form_definition(PDO $db,array $c,string $locale): array {
    $config=cms_content_form_validate($db,$c);
    $type=cms_content_type($db,$config['type']);
    $all=cms_content_fields($db,$config['type']);
    $d=cms_form_definition($config,$all);
    foreach($d['fields'] as $key=>&$f) {
        $source=$d['selected'][$key];
        $f['label']=cms_text_version($source['title'],$source['title_i18n'],$locale,4096);
        if (isset($f['options'])) foreach($source['options'] as $id=>$option)
            $f['options'][$id]=cms_text_version($option['title'],$option['title_i18n'],$locale,4096);
    }
    unset($f);
    return $d+['type'=>$type,'all'=>$all,'set'=>$config['set'],
        'title'=>$config['title']!==''?$config['title']:cms_content_type_title($type,$locale)];
}
function cms_content_form_delivery(array $d): array {
    if ($d['config']['form_action']==='store') return [];
    if (!Module::enabled('contact-inbox')) throw new DomainException('Delivery service unavailable.');
    require_once dirname(__DIR__,2).'/modules/contact-inbox/delivery.php';
    $settings=sps_contact_public_settings();$channels=sps_contact_channels($settings);
    $fixed=$d['config']['form_channel'];
    if ($fixed!=='choose') $channels=array_intersect_key($channels,[$fixed=>true]);
    if (!$channels) throw new DomainException('No configured delivery channel.');
    $links=[];
    foreach(['telegram','max'] as $key) {
        $url=cms_messaging_public_url($key,$settings[$key]['public_url']??'');
        if (isset($channels[$key])&&$url!=='') $links[$key]=$url;
    }
    return ['channels'=>$channels,'settings'=>$settings,'public_links'=>$links];
}
function cms_content_form_model(PDO $db,array $block,?int $actor,string $locale): array {
    $d=cms_content_form_definition($db,$block['config'],$locale);
    $allowed=$d['config']['form_audience']==='public'||($actor!==null&&
        cms_content_access_block($db,$actor,$block,'submit'));
    $model=['mode'=>'form','title'=>$d['title'],'form_input'=>null,
        'login'=>!$allowed&&$actor===null&&cms_login_public_accounts()?cms_local_path('/account.php',$locale):null];
    if (!$allowed||!defined('HTTPS')||!HTTPS) return $model;
    $delivery=cms_content_form_delivery($d);
    $scope=cms_form_submission_scope((int)$block['id'],(int)$block['revision'],(int)$d['type']['revision']);
    $model['form_input']=['fields'=>$d['fields'],'checks'=>cms_content_condition_text($d['conditions']),
        'id'=>(int)$block['id'],'revision'=>(int)$block['revision'],'schema'=>(int)$d['type']['revision'],
        'csrf'=>cms_form_csrf_issue($scope),'lang'=>$locale,'channels'=>$delivery['channels']??[],'public_links'=>$delivery['public_links']??[]];
    return $model;
}
// Recheck the live placement, page/host and current user in the same
// transaction as data storage. A public form grants input only, never read.
function cms_content_form_submit_inside(PDO $db,array $post,object $config): array {
    if (!$db->inTransaction()) throw new LogicException('Form transaction required.');
    $id=cms_input_integer($post['block_id']??null,1);$rev=cms_input_integer($post['block_revision']??null,1);
    $schema=cms_input_integer($post['type_revision']??null,1);
    $row=cms_query($db,"SELECT * FROM core_page_blocks WHERE id=? AND revision=? AND enabled=1 AND module_id='@content'",[$id,$rev])->fetch();
    if (!$row) throw new DomainException('Placement changed.');
    $row['config']=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
    if (($row['config']['view']??null)!=='form'||cms_content_selection_scope($row['config'])!==$row['scope_key'])
        throw new DomainException('Form unavailable.');
    $actor=cms_account_session_actor($db);
    $viewer=(object)['authorized'=>$actor!==null,'id'=>$actor];
    $slug=cms_page_by_uid($row['page_uid']);
    $page=$slug===null?null:Page::find($slug,$config);
    if (!$page||!$page->visibleTo($viewer)||!cms_content_selection_placement(cms_content_placed_selection($row))->readable($db,$actor)) throw new DomainException('Page unavailable.');
    $locale=cms_language($post['ui_language']??null);
    $d=cms_content_form_definition($db,$row['config'],$locale);
    if ((int)$d['type']['revision']!==$schema) throw new DomainException('Form fields changed.');
    if ($d['config']['form_audience']==='registered') {
        if ($actor===null) throw new DomainException('Sign-in required.');
        if (!cms_content_access_block($db,$actor,$row,'submit')) throw new DomainException('Access denied.');
    }
    if (($post['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete form.');
    $values=cms_form_checked_values($d,$post['values']??null);
    $delivery=cms_content_form_delivery($d);$record=null;
    if ($delivery) {
        $channel=$post['delivery_channel']??null;
        if (($post['delivery_consent']??null)!=='1'||!is_string($channel)||!isset($delivery['channels'][$channel]))
            throw new InvalidArgumentException('Confirm the configured delivery channel.');
        $lines=[];
        foreach($values as $key=>$value) if ($value!=='') {
            $field=$d['fields'][$key];
            if (isset($field['options'])) $value=implode(', ',array_map(
                static fn($option)=>$field['options'][$option],cms_content_choice_ids($field['type'],$value)));
            $lines[]=$field['label'].': '.$value;
        }
        $reply=$d['config']['form_reply_field'];
        $record=sps_contact_record($d['title']."\n\n".implode("\n",$lines),$reply===''?'':$values[$reply],
            [$channel=>$delivery['settings'][$channel]],'');
    }
    // Always retain a private/moderated original, even if delivery succeeds.
    $entry=cms_content_create($db,$d['type'],['title'=>$d['title'],'locale'=>$locale,
        'state'=>'pending','publish_at'=>time(),'discussion_closed'=>1,'values'=>$values,
        'sets'=>$d['set']===''?[]:[$d['set']]],$actor);
    $queue=null;
    if ($record!==null) {
        $queue=substr($entry,2);
        cms_contact_enqueue_inside($db,$queue,$record);
    }
    $home=$GLOBALS['cms_host']['home_uid']??'';
    $path=sps_site_page_path($slug,$home!==''?(cms_page_by_uid($home,true)??$config->indexPage):$config->indexPage);
    return ['block'=>$row,'path'=>$path,'queue'=>$queue];
}
function cms_content_form_submit_http(array $post,object $config): never {
    if (!HTTPS||!sps_same_origin()) {http_response_code(403);exit(cms_t('j0397'));}
    try {
        $id=cms_input_integer($post['block_id']??null,1);$rev=cms_input_integer($post['block_revision']??null,1);
        $schema=cms_input_integer($post['type_revision']??null,1);
        if (!cms_form_csrf_valid(cms_form_submission_scope($id,$rev,$schema),$post['csrf']??null))
            throw new DomainException('Invalid form token.');
        // Shared anti-abuse buckets, not a second file-based contact limiter.
        if (!cms_rate_reserve('form-'.$id,hash('sha256',IP),5,60)||
            !cms_rate_reserve('form-'.$id,'all',200,60)) {http_response_code(429);exit(cms_t('j0490'));}
        $ctx=cms_transaction(cms_db(),static fn(PDO $db)=>cms_content_form_submit_inside($db,$post,$config));
        if ($ctx['queue']!==null) {
            // No network I/O while holding the SQLite writer transaction.
            try {sps_contact_process($ctx['queue'],'');} catch(Throwable) {}
        }
        header('Location: '.cms_block_return($ctx,'saved'),true,303);exit;
    } catch(InvalidArgumentException $e) {http_response_code(422);exit(cms_t('j0061'));}
    catch(DomainException $e) {http_response_code(403);exit(cms_t('j0397'));}
    catch(Throwable $e) {error_log('CMS form: '.get_class($e));http_response_code(503);exit(cms_t('j0397'));}
}
