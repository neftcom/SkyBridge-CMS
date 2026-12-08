<?php
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/content-render-plan.php';
require_once __DIR__.'/content-form.php';
require_once __DIR__.'/login-policy.php';
require_once __DIR__.'/content-layout.php';
require_once __DIR__.'/theme-fields.php';
require_once __DIR__.'/content-components.php';
require_once __DIR__.'/content-feeds.php';
require_once __DIR__.'/content-media.php';
require_once __DIR__.'/content-submit.php';
require_once __DIR__.'/content-inline.php';
require_once __DIR__.'/content-presets.php';
require_once dirname(__DIR__).'/storage/image-variants.php';
require_once __DIR__.'/block-actions.php';
require_once __DIR__.'/block-actor.php';
require_once dirname(__DIR__).'/public-search.php';

// Configuration is a projection of fields, not another definition of them.
function cms_content_field_options(iterable $rows,string $locale): array {
    $fieldOptions=$formFieldOptions=[''=>[]];
    foreach($rows as $f) {
        $public=(int)$f['public']===1;$form=cms_form_input_kind($f['field_type']);
        if (!$public&&!$form) continue;
        $type=$f['type_key'];$key=$f['field_key'];$label=cms_text_version($f['title'],$f['title_i18n'],$locale,4096);
        if ($public) {
            $fieldOptions[$type][$key]=$label;$fieldOptions[''][$key]??=$label;
            if (isset($f['parameter_key'])) {
                $selector='@'.$f['parameter_key'];
                $shared=cms_text_version($f['parameter_title'],$f['parameter_i18n'],$locale,4096);
                $fieldOptions[$type][$selector]=$fieldOptions[''][$selector]=$shared;
            }
        }
        if ($form) $formFieldOptions[$type][$key]=$label;
    }
    return [$fieldOptions,$formFieldOptions];
}
function cms_content_layout_known(PDO $db,string $type): array {
    // Previously chosen fields remain valid configuration if an editor later
    // hides/archives them; the read-side authorized map will exclude them.
    $fields=$type!==''?cms_content_fields($db,$type):
        array_fill_keys($db->query('SELECT DISTINCT field_key FROM core_content_fields')->fetchAll(PDO::FETCH_COLUMN),true);
    return $fields+cms_content_layout_parameters($db,$type);
}
function cms_content_block_views(): array {return cms_content_view_labels()+['component'=>'content_component','form'=>'content_form'];}
function cms_content_block_contract(): array {
    return [
        'view'=>'core-content',
        'options'=>static function(): array {
            $types=[];$sets=[];$fieldOptions=[''=>[]];$formFieldOptions=[''=>[]];$feedSourceChoices=[];
            if (cms_db_exists()) {
                $db=cms_db();
                $feedSourceChoices=cms_content_collection_catalog($db);
                [$fieldOptions,$formFieldOptions]=cms_content_field_options($db->query('SELECT f.type_key,f.field_key,f.field_type,f.public,f.title,f.title_i18n,f.parameter_key,p.title AS parameter_title,p.title_i18n AS parameter_i18n FROM core_content_fields f JOIN core_content_types t USING(type_key) JOIN core_content_parameters p USING(parameter_key) WHERE t.enabled=1 AND f.archived=0 ORDER BY f.type_key,f.position,f.field_key'),cms_locale());
                foreach(cms_content_types($db,true) as $key=>$row) $types[$key]=cms_content_type_title($row);
                foreach(cms_content_sets($db) as $key=>$row) $sets[$key]=cms_t($row['kind']==='catalog'?'catalog':'material_category').' · '.cms_text_version($row['title'],$row['title_i18n'],cms_locale(),4096);
            } else foreach([...cms_content_preset_keys(),...cms_content_page_type_keys()] as $key) $types[$key]=cms_t('ctype_'.$key);
            return compact('types','sets','fieldOptions','formFieldOptions','feedSourceChoices');
        },
        'fields'=>static fn(array $o)=>[
            ['key'=>'type','label'=>cms_t('content_types'),'type'=>'select','options'=>$o['types'],'default'=>''],
            ['key'=>'set','label'=>cms_t('content_groups'),'type'=>'select','options'=>$o['sets'],'default'=>''],
            ['key'=>'entry','label'=>cms_t('component_entry'),'type'=>'text','default'=>''],
            ...array_map(static fn($k)=>['key'=>'component_'.$k,'label'=>cms_t('component_'.$k),'type'=>'select',
                'options'=>array_combine(cms_component_options()[$k],array_map(static fn($v)=>cms_t('component_value_'.$v),cms_component_options()[$k])),'default'=>''],
                ['direction','align','gap','variant','size']),
            ['key'=>'component_color','label'=>cms_t('component_color'),'type'=>'text','default'=>''],
            ['key'=>'filter_text','label'=>cms_t('content_query'),'type'=>'textarea','default'=>''],
            ['key'=>'order','label'=>cms_t('material_order'),'type'=>'select','options'=>array_map('cms_t',cms_content_order_modes()),'default'=>cms_collection_defaults()['order'],'required'=>true],
            ['key'=>'sort_field','label'=>cms_t('content_sort_field'),'type'=>'text','default'=>''],
            ['key'=>'pin','label'=>cms_t('forum_pins'),'type'=>'textarea','default'=>''],
            ['key'=>'forum_order','label'=>cms_t('forum_order'),'type'=>'select','options'=>['title'=>cms_t('title'),'position'=>cms_t('position'),'activity'=>cms_t('content_last_activity')],'default'=>'title','required'=>true],
            ['key'=>'forum_positions','label'=>cms_t('forum_positions'),'type'=>'textarea','default'=>''],
            ['key'=>'view','label'=>cms_t('content_view'),'type'=>'select','options'=>array_map('cms_t',cms_content_block_views()),'default'=>'list','required'=>true],
            ['key'=>'form_fields','label'=>cms_t('form_fields'),'type'=>'ordered_fields','options'=>$o['formFieldOptions']??[],'default'=>'-'],
            ['key'=>'form_phone_fields','label'=>cms_t('form_phone_fields'),'type'=>'text','default'=>'-'],
            ['key'=>'form_audience','label'=>cms_t('form_audience'),'type'=>'select','options'=>['registered'=>cms_t('form_registered'),'public'=>cms_t('form_public')],'default'=>'registered'],
            ['key'=>'form_action','label'=>cms_t('form_action'),'type'=>'select','options'=>['store'=>cms_t('form_store'),'deliver'=>cms_t('form_deliver')],'default'=>'store'],
            ['key'=>'form_channel','label'=>cms_t('form_channel'),'type'=>'select','options'=>['choose'=>cms_t('form_choose_channel'),'mail'=>'Email','telegram'=>'Telegram','max'=>'MAX'],'default'=>'choose'],
            ['key'=>'form_reply_field','label'=>cms_t('form_reply_field'),'type'=>'text','default'=>''],
            ['key'=>'show_fields','label'=>cms_t('material_show_fields'),'type'=>'checkbox','default'=>0],
            ['key'=>'preview_fields','label'=>cms_t('content_preview_fields'),'type'=>'ordered_fields','options'=>$o['fieldOptions'],'default'=>'*'],
            ['key'=>'detail_fields','label'=>cms_t('content_detail_fields'),'type'=>'ordered_fields','options'=>$o['fieldOptions'],'default'=>'*'],
            ...array_map(static fn($key,$spec)=>['key'=>$key,'label'=>cms_t($spec[1]),'type'=>'select',
                'options'=>array_map('cms_t',$spec[2]),'default'=>$spec[0],'required'=>true],
                array_keys(cms_content_layout_enums()),array_values(cms_content_layout_enums())),
            ['key'=>'image_field','label'=>cms_t('content_image_field'),'type'=>'text','default'=>'*'],
            ['key'=>'date_field','label'=>cms_t('content_date_field'),'type'=>'text','default'=>'*'],
            ['key'=>'preview_groups','label'=>cms_t('content_preview_groups'),'type'=>'textarea','default'=>''],
            ['key'=>'detail_groups','label'=>cms_t('content_detail_groups'),'type'=>'textarea','default'=>''],
            ...array_map(static fn($key,$label)=>['key'=>$key,'label'=>cms_t($label),'type'=>'select',
                'options'=>['auto'=>cms_t('content_auto'),'0'=>cms_t('no'),'1'=>cms_t('yes')],'default'=>'auto','required'=>true],
                array_keys(cms_content_field_flags()),array_values(cms_content_field_flags())),
            ['key'=>'feed_format','label'=>cms_t('content_feed_formats'),'type'=>'select','options'=>['off'=>cms_t('content_feed_off'),'rss'=>'RSS','json'=>'JSON Feed','both'=>cms_t('content_feed_both')],'default'=>'off','required'=>true],
            ['key'=>'feed_title','label'=>cms_t('content_feed_title'),'type'=>'text','default'=>''],
            ['key'=>'feed_description','label'=>cms_t('content_feed_description'),'type'=>'textarea','default'=>''],
            ['key'=>'feed_size','label'=>cms_t('content_feed_size'),'type'=>'number','min'=>1,'max'=>200,'default'=>20,'required'=>true],
            ['key'=>'feed_text','label'=>cms_t('content_feed_text'),'type'=>'select','options'=>['summary'=>cms_t('description'),'full'=>cms_t('content_feed_full')],'default'=>'summary','required'=>true],
            ['key'=>'feed_attachments','label'=>cms_t('content_feed_attachments'),'type'=>'select','options'=>['0'=>cms_t('no'),'1'=>cms_t('yes')],'default'=>0,'required'=>true],
            ['key'=>'feed_order','label'=>cms_t('content_feed_order'),'type'=>'select','options'=>array_map('cms_t',cms_content_feed_orders()),'default'=>'placement','required'=>true],
            ['key'=>'feed_sources','label'=>cms_t('content_feed_sources'),'type'=>'textarea','feed_source_choices'=>$o['feedSourceChoices']??[],'default'=>''],
            ['key'=>'accept_entries','label'=>cms_t('content_submit_here'),'type'=>'checkbox','default'=>0],
            ['key'=>'size','label'=>cms_t('records_per_page'),'type'=>'number','min'=>1,'max'=>200,'default'=>cms_collection_defaults()['size'],'required'=>true],
            ['key'=>'comment_size','label'=>cms_t('content_comment_page_size'),'type'=>'number','min'=>1,'max'=>200,'default'=>cms_collection_defaults()['comment_size'],'required'=>true]
        ],
        'validate'=>static function($c): array {
            if (!is_array($c)) throw new InvalidArgumentException('Invalid content placement.');
            $s=cms_content_selection($c);$db=cms_db();
            if (($c['view']??'')==='form') return cms_content_form_validate($db,$c);
            if ($s['type']!=='') {
                $type=cms_content_type($db,$s['type']);
                if (!$type||!(int)$type['enabled']) throw new DomainException('Content type unavailable.');
            }
            if ($s['set']!==''&&!cms_content_group_defined($db,$s['set'])) throw new DomainException('Grouping unavailable.');
            if (str_starts_with($s['order'],'field_')&&!cms_content_sort_field_valid(cms_content_sort_field($db,$s)))
                throw new DomainException('Sort by a public numeric or date field.');
            foreach(cms_content_pin_ids($s['pin']) as $pin) {
                $pinned=cms_content_entry($db,$pin);
                if (!$pinned||($s['type']!==''&&$pinned['type_key']!==$s['type'])) throw new DomainException('Pinned object unavailable.');
            }
            $conditions=[];
            if ($s['conditions']) {
                $fields=cms_content_filter_fields($db,$s['type'],$s['conditions']);
                foreach($s['conditions'] as $condition)
                    $conditions[]=cms_content_condition_normalize($condition,$fields);
            }
            unset($s['conditions']);
            $view=$c['view']??'list';
            if (!is_string($view)||!isset(cms_content_block_views()[$view])) throw new InvalidArgumentException('Invalid view.');
            if ($view==='component'&&$s['pin']!=='') throw new InvalidArgumentException('Component already identifies its object.');
            if (isset($s['entry'])) {
                $entry=cms_content_entry($db,$s['entry']);
                if (!$entry||($s['type']!==''&&$entry['type_key']!==$s['type'])) throw new DomainException('Selected object unavailable.');
                if ($view==='component'&&!cms_component_decode($entry['component_json'])['elements']) throw new DomainException('Configure the component in the object editor.');
            }
            $accept=$c['accept_entries']??0;$showFields=$c['show_fields']??0;
            if (isset($s['entry'])&&in_array($accept,[1,'1'],true)) throw new InvalidArgumentException('Fixed object placements cannot accept new records.');
            if (!in_array($accept,[0,1,'0','1'],true)||!in_array($showFields,[0,1,'0','1'],true)) throw new InvalidArgumentException('Invalid submission setting.');
            $config=$s+['filter_text'=>cms_content_condition_text(cms_content_conditions(cms_content_condition_text($conditions))),'view'=>$view,'accept_entries'=>(int)$accept,'show_fields'=>(int)$showFields,
                'title'=>cms_plain_text($c['title']??'',4096,true),'size'=>cms_block_bounded_int($c['size']??null,1,200,cms_collection_defaults()['size']),'comment_size'=>cms_block_bounded_int($c['comment_size']??null,1,200,cms_collection_defaults()['comment_size'])];
            $config+=cms_content_layout_config($c,cms_content_layout_known($db,$s['type']))+cms_content_feed_config($c)+cms_component_overrides($c);
            if (cms_presentation_has($view,'nested_groups')) $config+=cms_forum_order_config($c);
            if ($view==='component'&&$config['feed_format']!=='off') throw new InvalidArgumentException('Use a collection view for feeds.');
            $sourceIds=cms_content_feed_source_ids($config['feed_sources']);
            if(count(cms_content_collection_catalog($db,$sourceIds))!==count($sourceIds))
                throw new DomainException('Choose existing collection placements for the feed.');
            if ($accept&&!cms_content_submission_definition($db,$config)) throw new DomainException('Select a type that permits user submissions.');
            return $config;
        },
        'scope'=>static fn(array $c): string=>cms_content_selection_scope($c),
        'data_requests'=>['page.render'=>['content.placement.render']],
        'requests'=>static fn(array $block,object $page): array=>['content'=>['operation'=>'content.placement.render','input'=>[
            'block_id'=>(int)$block['id'],'revision'=>(int)$block['revision']]]],
        'model'=>static function(array $block,object $page,array $data): ?array {
            if ($data['content']['failed']) throw new RuntimeException('Content model unavailable.');
            return $data['content']['model'];
        },
        'search'=>static function(PDO $db,array $block,string $kind,?int $actor=null,bool $includeFiles=true): iterable {
            if (!in_array($kind,['all','core-content','core-comment'],true)) return;
            if (($block['config']['view']??'')==='form') return;
            $locale=cms_content_locale();$selection=cms_content_placed_selection($block);
            $component=($selection['view']??'')==='component';
            if ($component&&!cms_component_model($db,$selection,$locale,$actor)) return;
            if ($kind!=='core-comment') foreach(cms_content_read_batches(cms_content_public_entries($db,$selection,$locale,$actor)) as $batch) {
                // The page provider owns canonical typed-page results.
                $batch=array_values(array_filter($batch,static fn($e)=>$e['page_slug']===null));
                $values=cms_content_values_many($db,$batch,true,true,$locale);
                $media=$includeFiles?cms_content_media_values_many($db,$batch,true,$locale):[];
                foreach($batch as $entry) {
                    $type=$entry['type_key'];$key=$entry['entry_id'];$text=sps_search_plain($entry['body']);$files=[];
                    foreach($values[$type][$key]??[] as $value) $text.="\n".$value['title'].': '.$value['value'];
                    if ($includeFiles) foreach(cms_content_media_paths($entry['body'],DR)+cms_content_media_field_refs($media[$type][$key]??[]) as $ref)
                        $files[]=['url'=>$ref['path'],'label'=>$ref['label']??''];
                    yield ['kind'=>'core-content','params'=>['pi'=>$key],'title'=>$entry['title'],'summary'=>$entry['summary'],'text'=>$text,'files'=>$files,'modified'=>(int)$entry['updated_at']];
                }
            }
            if (!$component&&$kind!=='core-content'&&cms_content_author_action_available($block['config'],'content_comment',cms_function_policy($db))) {
                $size=cms_block_bounded_int($block['config']['comment_size']??null,1,200,cms_collection_defaults()['comment_size']);
                foreach(cms_content_read_batches(cms_content_comment_search_rows($db,$selection,$locale,$actor)) as $batch) {
                    $values=cms_content_values_many($db,array_map(static fn($c)=>['type_key'=>$c['type_key'],'entry_id'=>$c['object_id']],$batch),true,true,$locale);
                    foreach($batch as $comment) {
                        $fields=$values[$comment['type_key']][$comment['object_id']]??[];
                        yield ['kind'=>'core-comment','params'=>['pi'=>$comment['entry_id'],'ft'=>cms_content_comment_number((int)$comment['position'],$size)],
                            'comment'=>(int)$comment['id'],'title'=>$comment['title'],'text'=>implode("\n",[$comment['body'],...array_column($fields,'value')]),'modified'=>(int)$comment['created_at']];
                    }
                }
            }
        },
        'action'=>static function(array $block,object $user,string $action,array $post): array {
            if (in_array($block['config']['view']??'',['component','form'],true)) throw new DomainException('Use the declared placement action.');
            if ($action==='content_submit') {
                if (!cms_content_author_action_available($block['config'],'content_submit')) throw new DomainException('Submission unavailable.');
                if (!cms_rate_reserve('content-submit',(string)$user->id,5,60)) return ['result'=>'limit'];
                return cms_transaction(cms_db(),static function(PDO $db) use($block,$user,$post) {
                    if (!cms_block_actor_current($db,$block,$user,'submit')||cms_content_selection_scope($block['config'])!==$block['scope_key'])
                        throw new DomainException('Placement changed.');
                    $config=cms_content_placed_selection($block);
                    if (($post['subforum']??'')!=='') {
                        $target=cms_content_key($post['subforum']);
                        $groups=cms_content_placement_groups($db,(int)$block['id'],cms_content_locale(),true);
                        if (!isset($groups[$target])||$target===$config['set']) throw new DomainException('Subforum unavailable.');
                        $config['set']=$groups[$target]['kind']==='category'?$groups[$target]['parent']:$target;
                    }
                    $sets=isset($target)&&$config['set']!==$target?[$target]:[];
                    $r=cms_content_submit_inside($db,$config,$user->id,$post,$sets);
                    $params=isset($target)?['mc_'.$block['id']=>$target]:[];
                    if (($post['personal']??null)==='1'&&cms_content_personal_kind($db,$block,$user->id)!==null) $params['own_'.$block['id']]='1';
                    if ($r['state']==='published') $params['pi_'.$block['id']]=$r['id'];
                    return ['result'=>$r['state']==='published'?'saved':'pending','params'=>$params];
                });
            }
            if ($action!=='content_comment') throw new InvalidArgumentException('Unknown content action.');
            if (!cms_content_author_action_available($block['config'],'content_comment')) throw new DomainException('Discussion unavailable.');
            $id=cms_content_id($post['entry_id']??null);
            $parent=($post['parent_id']??'')===''?null:cms_content_revision($post['parent_id'],1);
            if (!cms_rate_reserve('content-comment',(string)$user->id,20,60)) return ['result'=>'limit','params'=>['pi_'.$block['id']=>$id]];
            return cms_transaction(cms_db(),static function(PDO $db) use($block,$user,$id,$parent,$post) {
                if (!cms_block_actor_current($db,$block,$user,'comment',$id)||cms_content_selection_scope($block['config'])!==$block['scope_key'])
                    throw new DomainException('Placement changed.');
                $values=$post['values']??[];
                if (($post['complete']??null)!=='1'||!is_array($values)) throw new InvalidArgumentException('Incomplete reply form.');
                $comment=cms_content_comment_inside($db,cms_content_placed_selection($block),$id,$user->id,$parent,$post['body']??null,cms_language($post['ui_language']??cms_locale()),$values,cms_content_revision($post['type_revision']??null,1));
                $state=cms_query($db,'SELECT state FROM core_content_entries WHERE thread_id=? AND reply_no=?',[$id,$comment])->fetchColumn();
                $params=['pi_'.$block['id']=>$id];
                if (($post['personal']??null)==='1'&&cms_content_personal_kind($db,$block,$user->id)!==null&&
                    (int)cms_query($db,'SELECT author_id FROM core_content_entries WHERE entry_id=?',[$id])->fetchColumn()===$user->id) $params['own_'.$block['id']]='1';
                if ($state==='published') $params['ft_'.$block['id']]=cms_content_comment_page($db,$id,$comment,cms_block_bounded_int($block['config']['comment_size']??null,1,200,cms_collection_defaults()['comment_size']));
                return ['result'=>$state==='pending'?'pending':'saved','params'=>$params];
            });
        }
    ];
}

require_once __DIR__.'/content-block-read.php';
