<?php
require_once __DIR__.'/content-query.php';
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
            $types=[];$sets=[];$fieldOptions=[''=>[]];$formFieldOptions=[''=>[]];
            if (cms_db_exists()) {
                $db=cms_db();
                [$fieldOptions,$formFieldOptions]=cms_content_field_options($db->query('SELECT f.type_key,f.field_key,f.field_type,f.public,f.title,f.title_i18n,f.parameter_key,p.title AS parameter_title,p.title_i18n AS parameter_i18n FROM core_content_fields f JOIN core_content_types t USING(type_key) JOIN core_content_parameters p USING(parameter_key) WHERE t.enabled=1 AND f.archived=0 ORDER BY f.type_key,f.position,f.field_key'),cms_locale());
                foreach(cms_content_types($db,true) as $key=>$row) $types[$key]=cms_content_type_title($row);
                foreach(cms_content_sets($db) as $key=>$row) $sets[$key]=cms_t($row['kind']==='catalog'?'catalog':'material_category').' · '.cms_text_version($row['title'],$row['title_i18n'],cms_locale(),4096);
            } else foreach([...cms_content_preset_keys(),...cms_content_page_type_keys()] as $key) $types[$key]=cms_t('ctype_'.$key);
            return compact('types','sets','fieldOptions','formFieldOptions');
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
            ['key'=>'feed_attachments','label'=>cms_t('content_feed_attachments'),'type'=>'checkbox','default'=>0],
            ['key'=>'feed_order','label'=>cms_t('content_feed_order'),'type'=>'select','options'=>array_map('cms_t',cms_content_feed_orders()),'default'=>'placement','required'=>true],
            ['key'=>'feed_sources','label'=>cms_t('content_feed_sources'),'type'=>'textarea','default'=>''],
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
            foreach(cms_content_feed_source_ids($config['feed_sources']) as $sourceId) {
                $source=cms_query($db,"SELECT config_json FROM core_page_blocks WHERE id=? AND module_id='@content'",[$sourceId])->fetchColumn();
                if ($source===false||in_array(json_decode($source,true,32,JSON_THROW_ON_ERROR)['view']??'',['component','form'],true))
                    throw new DomainException('Choose existing collection placements for the feed.');
            }
            if ($accept&&!cms_content_submission_definition($db,$config)) throw new DomainException('Select a type that permits user submissions.');
            return $config;
        },
        'scope'=>static fn(array $c): string=>cms_content_selection_scope($c),
        'model'=>static function(array $block,object $page): ?array {
            $id=(int)$block['id'];$db=cms_db();$c=cms_content_placed_selection($block);
            return cms_transaction($db,static function(PDO $db) use($block,$page,$id,$c): ?array {
                $actor=cms_content_access_actor($GLOBALS['User']??null);
                if (!cms_content_selection_placement($c)->readable($db,$actor)) return null;
                $personal=null;
                if (array_key_exists('own_'.$id,$_GET)) {
                    if ($_GET['own_'.$id]!=='1'||!($personal=cms_content_personal_kind($db,$block,$actor))) return null;
                }
                if (($c['view']??'')==='form') return cms_content_form_model($db,$block,$actor,cms_content_locale());
                if (($c['view']??'')==='component') return cms_component_model($db,$c,cms_content_locale(),$actor);
                if ($c['type']!==''&&!cms_content_access_can_read($db,$c['type'],$actor)) return null;
                if (cms_presentation_has($c['view'],'nested_groups')&&$c['type']!==''&&!(int)(cms_content_type($db,$c['type'])['enabled']??0)) return null;
                // One fresh policy per read-only model transaction. No provisional
                // policy is put into the request cache or reused for an action.
                $policy=cms_function_policy($db,true);
                $layout=cms_content_layout_config($c);$locale=cms_content_locale();$path=sps_site_page_path($page->id);$detail=array_key_exists('pi_'.$id,$_GET);$selected=null;
                if ($detail) try {$selected=cms_content_id($_GET['pi_'.$id]);}catch(InvalidArgumentException $e){}
                $selection=$c;$browse=[];$invalid=false;
                if ($personal!==null) $selection['author_only']=true;
                $reset=cms_block_url($path,$id,1,['pi_'.$id=>null,'ft_'.$id=>null,'mc_'.$id=>null,'mf_'.$id=>null,'mv_'.$id=>null]);
                $input=['category'=>'','field'=>'','value'=>''];
                $filters=cms_content_output_enabled($layout,$c['view'],'filters',$policy);
                $commentSize=cms_block_bounded_int($c['comment_size']??null,1,200,cms_collection_defaults()['comment_size']);
                $forumGroups=cms_presentation_has($c['view'],'nested_groups')?cms_content_placement_groups($db,$id,$locale,true):[];
                $subforum='';
                $subforums=[];
                if ($filters||$forumGroups) try {
                    $input=cms_content_browse_request($_GET,$id);
                    $criteria=$input;
                    if ($input['category']!==''&&$forumGroups) {
                        if (!isset($forumGroups[$input['category']])) throw new InvalidArgumentException('Subforum unavailable.');
                        $criteria['category']='';
                        if ($input['category']!==$c['set']) {
                            $subforum=$input['category'];
                            $selection['browse_category']=$subforum;
                        }
                    }
                    if (!$filters&&($criteria['category']!==''||$criteria['field']!=='')) throw new InvalidArgumentException('Filter unavailable.');
                    $selection=cms_content_browse_selection($db,$selection,$criteria,$locale,$actor);
                } catch(InvalidArgumentException $e) {$invalid=true;$input=['category'=>'','field'=>'','value'=>''];}
                if (!$detail&&!$invalid&&$forumGroups) {
                    $current=$subforum!==''?$subforum:$c['set'];
                    // Only direct topics of the current node are counted and
                    // paginated; the complete child directory is independent.
                    $selection['forum_node']=$current;
                    $href=static fn(string $key)=>cms_block_url($path,$id,1,['pi_'.$id=>null,'ft_'.$id=>null,
                        'mc_'.$id=>$key===$c['set']?null:$key,'mf_'.$id=>null,'mv_'.$id=>null]).'#block-'.$id;
                    $children=[];
                    foreach($forumGroups as $key=>$group) $children[$group['parent']][]=$key;
                    $activity=empty($children[$current])?[]:cms_forum_branch_activity($db,$c,$current,$locale,$actor);
                    if ($subforum!=='') {
                        $parent=$forumGroups[$current]['parent'];
                        $subforums[]=['title'=>$forumGroups[$parent]['title'],'parent'=>true,'href'=>$href($parent)];
                    }
                    foreach(cms_forum_sort_children($children[$current]??[],$forumGroups,$activity,$c) as $key) {
                        $group=$forumGroups[$key];$last=$activity[$key]??null;
                        if ($last) {
                            $reply=(int)$last['reply_no'];
                            $lastPage=$reply?cms_content_comment_number((int)$last['position'],$commentSize):null;
                            $lastHref=cms_block_url($path,$id,1,['pi_'.$id=>$last['entry_id'],'mc_'.$id=>$key,
                                'ft_'.$id=>$lastPage,'mf_'.$id=>null,'mv_'.$id=>null]).'#block-'.$id.($reply?'-comment-'.$reply:'');
                        }
                        $descendants=[];
                        foreach(cms_forum_sort_children($children[$key]??[],$forumGroups,[],$c) as $child) $descendants[]=['title'=>$forumGroups[$child]['title'],'href'=>$href($child)];
                        $subforums[]=['title'=>$group['title'],'kind'=>$group['kind'],'parent'=>false,'href'=>$href($key),
                            'children'=>$descendants,'topics'=>(int)($last['topics']??0),'posts'=>(int)($last['posts']??0),
                            'last'=>$last?['title'=>$last['title'],'author'=>$last['author'],'date'=>gmdate('Y-m-d H:i',(int)$last['stamp']).' UTC',
                                'href'=>$lastHref]:null];
                    }
                }
                if ($detail&&$invalid) $browse=['invalid'=>true];
                if (!$detail&&$filters) {
                    $categories=[];
                    if (!$forumGroups) foreach(cms_content_browse_groups($db,$personal===null?$c:array_replace($c,['author_only'=>true]),$locale,$actor) as $key=>$group)
                        if ($group['kind']==='category') $categories[$key]=$group['title'];
                    $base=$c;
                    if ($personal!==null) $base['author_only']=true;
                    if ($input['category']!=='') $base['browse_category']=$input['category'];
                    $fields=cms_content_browse_fields($db,$base,$locale,$actor);
                    // A valid shared selector in a typed collection may have been supplied by a link.
                    if ($input['field']!==''&&!isset($fields[$input['field']])) $fields[$input['field']]=$input['field'];
                    $choices=[];
                    foreach(cms_content_browse_choices($db,$base,$locale,$actor) as $key=>$options) if (isset($fields[$key])) {
                        foreach($options as $value=>$label) $choices[$key][$value]=['label'=>$label,'href'=>cms_block_url($path,$id,1,[
                            'pi_'.$id=>null,'ft_'.$id=>null,'mc_'.$id=>$input['category'],'mf_'.$id=>$key,'mv_'.$id=>$value]).'#block-'.$id];
                    }
                    parse_str(parse_url($reset,PHP_URL_QUERY)??'',$keep);
                    if ($subforum!=='') {
                        $keep['mc_'.$id]=$subforum;
                        $reset=cms_block_url($path,$id,1,['mc_'.$id=>$subforum,'pi_'.$id=>null,'ft_'.$id=>null,'mf_'.$id=>null,'mv_'.$id=>null]);
                    }
                    if ($categories||$fields||$invalid) $browse=compact('categories','fields','choices','input','invalid','reset','keep','path');
                }
                $tools=cms_inline_access($db,$c['type'],$actor,$block);
                $review=$tools['moderate'];
                $collectionPage=cms_block_number($id);
                $slice=$invalid||($detail&&$selected===null)?['items'=>[],'pages'=>1,'number'=>1]:
                    cms_content_page($db,$selection,$collectionPage,cms_block_bounded_int($c['size']??null,1,200,cms_collection_defaults()['size']),true,$selected,$locale,$actor,null,$review,$policy);
                if (!$detail) $collectionPage=$slice['number'];
                $forumParams=[];
                if ($detail&&$forumGroups&&$slice['items']) {
                    $node=cms_forum_topic_group($db,$selected,$forumGroups,$subforum!==''?$subforum:$c['set']);
                    $subforum=$node===$c['set']?'':$node;
                    $selection['forum_node']=$node;
                    $forumParams=['mc_'.$id=>$subforum!==''?$subforum:null];
                }
                $discussionIds=[];
                $discussionList=!$detail&&(cms_presentation_has($c['view'],'discussion_stats')||cms_presentation_has($c['view'],'discussion_count'))&&cms_content_author_action_available($c,'content_comment',$policy);
                if ($discussionList) {
                    foreach ($slice['items'] as $entry) if ($entry['comments']) $discussionIds[]=$entry['entry_id'];
                }
                $stats=cms_presentation_has($c['view'],'discussion_stats')?cms_content_reply_stats($db,$discussionIds):[];
                $counts=cms_presentation_has($c['view'],'discussion_count')?cms_content_reply_counts($db,$discussionIds):[];
                $thumb=cms_theme_thumbnail_enabled($layout,$c['view']);
                $attributes=$detail||($c['show_fields']??0)||$thumb||cms_presentation_has($c['view'],'event_date')?
                    cms_content_display_fields_many($db,$slice['items'],$locale,$actor,$detail?$layout['detail_fields']:$layout['preview_fields']):[];
                foreach($slice['items'] as &$item) {
                    $item['id']=$item['entry_id'];
                    $item['href']=$personal===null&&!$tools['edit']&&!$review&&$item['page_slug']!==null&&!(int)$item['comments']&&!cms_presentation_has($c['view'],'local_detail')?cms_content_location_href(['slug'=>$item['page_slug'],'block'=>null],$item['id'],$locale):
                        cms_block_url($path,$id,$collectionPage,['pi_'.$id=>$item['id'],'ft_'.$id=>null]).'#block-'.$id;
                    if ($discussionList&&cms_presentation_has($c['view'],'discussion_count')&&$item['comments']) {
                        $item['comment_count']=(int)($counts[$item['id']]??0);
                        $item['comments_href']=$item['href'].'-comments';
                    }
                    $item['type_label']=cms_text_version($item['type_title'],$item['title_i18n'],$locale,4096);
                    $item['attributes']=$attributes[$item['type_key']][$item['id']]??[];
                    $item['event_date']=cms_presentation_has($c['view'],'event_date')?cms_content_layout_date($item['attributes'],$layout['date_field']):'';
                    $item['image']='';$item['image_original']='';
                    if ($thumb) {
                        $image=cms_content_layout_thumbnail($item['attributes'],$layout['image_field']);
                        if ($image!=='') {
                            $item['image_original']=$image;
                            $item['image']=$detail?$image:sps_image_variant_url($image,'card');
                        }
                    }
                    if (!$detail&&!($c['show_fields']??0)) $item['attributes']=[];
                    $item['attribute_sections']=cms_content_layout_sections($item['attributes'],$detail?$layout['detail_groups']:$layout['preview_groups']);
                    $item['field_labels']=$layout['field_labels'];
                    if (!$detail&&cms_presentation_has($c['view'],'discussion_stats')) {
                        $stat=(int)$item['comments']?($stats[$item['id']]??null):null;
                        $item['pinned']=in_array($item['id'],cms_content_pin_ids($c['pin']??''),true);
                        $item['replies']=(int)($stat['total']??0);
                        $item['last_activity']=gmdate('Y-m-d H:i',(int)($stat['created_at']??($item['publish_at']?:$item['created_at']))).' UTC';
                        $item['last_author']=$stat===null?$item['author']:$stat['author'];
                        if ($stat!==null) {
                            $replyPage=cms_content_comment_number((int)$stat['position'],$commentSize);
                            $item['last_reply_href']=cms_block_url($path,$id,$collectionPage,['pi_'.$id=>$item['id'],'ft_'.$id=>$replyPage]).'#block-'.$id.'-comment-'.$stat['reply_no'];
                        }
                    }
                    $item['date']=gmdate('Y-m-d',(int)($item['publish_at']?:$item['created_at']));
                    if ($detail) $item['body']=sps_publication_local_media_html($item['body']);
                    unset($item['author_id']);
                }
                unset($item);
                $inline=null;
                if ($detail&&$slice['items']) {
                    $scope=cms_inline_access($db,$slice['items'][0]['type_key'],$actor,$block,$selected);
                    if ($scope['edit']||$scope['moderate']) $inline=cms_inline_model($db,['block_id'=>$id,'block_revision'=>$block['revision']],$slice['items'][0],$scope,$locale);
                }
                $discussion=$detail&&$slice['items']&&(int)$slice['items'][0]['comments']&&cms_content_author_action_available($c,'content_comment',$policy);
                $comments=$discussion?cms_content_discussion_page($db,$selected,cms_block_number($id,'ft_'),$commentSize,empty($inline['moderate'])):['items'=>[],'pages'=>1,'number'=>1];
                $commentUrl=static fn(int $n)=>cms_block_url($path,$id,$collectionPage,['ft_'.$id=>$n,'pi_'.$id=>$selected]+$forumParams);
                $links=[];
                foreach(['previous'=>$comments['number']-1,'next'=>$comments['number']+1] as $k=>$n)
                    $links[$k]=$n>=1&&$n<=$comments['pages']?$commentUrl($n).'#block-'.$id.'-comments':null;
                $commentPager=['number'=>$comments['number'],'pages'=>$comments['pages'],
                    'page_links'=>cms_block_page_links($comments['number'],$comments['pages'],$commentUrl),
                    'previous'=>$comments['number']>1?$commentUrl($comments['number']-1):null,
                    'next'=>$comments['number']<$comments['pages']?$commentUrl($comments['number']+1):null];
                $submission=!$invalid&&!$detail?cms_content_submission_model($db,$c,$policy):null;
                $canSubmit=$submission!==null;
                $form=$discussion?cms_block_form($block,'comment',$selected):($canSubmit?cms_block_form($block,'submit'):['allowed'=>false]);
                if (!$form['allowed']) $submission=null;
                if ($submission) {
                    $fields=$submission['fields'];
                    foreach($fields as &$f) $f['title']=cms_text_version($f['title'],$f['title_i18n'],$locale,4096);
                    unset($f);
                    $submission=['subforum'=>$subforum,'fields'=>$fields,'system'=>$submission['system'],'revision'=>(int)$submission['type']['revision'],'pending'=>$submission['pending']];
                }
                $closed=$discussion&&(int)$slice['items'][0]['discussion_closed'];$reply=null;
                if ($discussion) {
                    $type=cms_content_type($db,$slice['items'][0]['type_key']);$replyFields=cms_content_reply_fields($db,$type['type_key']);
                    foreach($replyFields as &$f) $f['title']=cms_text_version($f['title'],$f['title_i18n'],$locale,4096);
                    unset($f);
                    if (!$closed&&$form['allowed']) {
                        $reply=['fields'=>$replyFields,'system'=>cms_content_input_fields(CMS_CONTENT_REPLY_PROFILE),'revision'=>(int)$type['revision'],'pending'=>(bool)$type['moderated']];
                        $reply['system']['body']['rows']=4;
                    }
                    $commentFields=cms_content_display_fields_many($db,array_map(static fn($comment)=>['type_key'=>$type['type_key'],'entry_id'=>$comment['object_id']],$comments['items']),$locale,$actor);
                    $replyUrl=static fn(int $page,int $replyId)=>cms_block_url($path,$id,$collectionPage,['pi_'.$id=>$selected,'ft_'.$id=>$page]+$forumParams).'#block-'.$id.'-comment-'.$replyId;
                    foreach($comments['items'] as &$comment) {
                        $comment['permalink']=$replyUrl($comments['number'],(int)$comment['id']);
                        if (isset($comment['parent_position']))
                            $comment['parent_href']=$replyUrl(cms_content_comment_number((int)$comment['parent_position'],$commentSize),(int)$comment['parent_id']);
                        $comment['date']=gmdate('Y-m-d H:i',(int)$comment['created_at']).' UTC';
                        $comment['attributes']=$commentFields[$type['type_key']][$comment['object_id']]??[];
                        unset($comment['object_id']);
                    }
                }
                unset($comment);
                $title=$c['title']??'';
                if ($title==='') {
                    // Only the selected catalogue title is needed, not every catalogue.
                    $set=$c['set']!==''?cms_query($db,'SELECT title,title_i18n FROM core_content_sets WHERE set_key=?',[$c['set']])->fetch():null;
                    if ($set) $title=cms_text_version($set['title'],$set['title_i18n'],$locale,4096);
                    elseif ($c['type']!==''&&$slice['items']&&$slice['items'][0]['type_key']===$c['type']) $title=$slice['items'][0]['type_label'];
                    else {
                        $type=$c['type']!==''?cms_content_type($db,$c['type']):null;
                        $title=$type?cms_content_type_title($type,$locale):cms_t('content_records',$locale);
                    }
                }
                $flags=cms_theme_material_flags($layout,$c['view'],$policy);
                $neighbors=[];$neighborTitles=[];$photoPosition=null;
                if ($detail&&$slice['items']&&cms_content_output_enabled($layout,$c['view'],'neighbors',$policy)) {
                    $sequence=cms_content_neighbors($db,$selection,$selected,$locale,$actor,cms_presentation_has($c['view'],'ordinal'),$policy);
                    if (isset($sequence['ordinal'],$sequence['total'])) $photoPosition=[(int)$sequence['ordinal'],(int)$sequence['total']];
                    foreach(['previous_id'=>'previous','next_id'=>'next'] as $key=>$label)
                        if ($sequence[$key]!==null) {
                            $neighborTitles[$label]=$sequence[$label.'_title'];
                            $neighbors[$label]=cms_block_url($path,$id,$collectionPage,['pi_'.$id=>$sequence[$key],'ft_'.$id=>null]+$forumParams).'#block-'.$id;
                        }
                }
                $columns=!$detail&&cms_presentation_has($c['view'],'table_columns')&&($c['show_fields']??0)?
                    cms_content_layout_columns($db,$c['type'],$layout['preview_fields'],$locale):[];
                if ($subforum!=='') $title=$forumGroups[$subforum]['title'];
                if ($personal!==null) $title=cms_t($personal==='blog'?'account_my_blog':'account_my_gallery',$locale).' · '.$title;
                return ['inline'=>$inline,'reviewing'=>$review,'personal'=>$personal!==null,'subforums'=>$subforums,'title'=>$title,'mode'=>$c['view'],'show_fields'=>(bool)($c['show_fields']??0),'items'=>$slice['items'],'detail'=>$detail,
                    'layout'=>$layout,'flags'=>$flags,'columns'=>$columns,'neighbors'=>$neighbors,'neighbor_titles'=>$neighborTitles,'photo_position'=>$photoPosition,'browse'=>$browse,'feeds'=>$personal===null&&!$detail&&cms_content_output_enabled($layout,$c['view'],'feed_links',$policy)?cms_content_feed_links($db,$id,$locale,$policy):[],'group_attributes'=>($c['show_fields']??0)&&$c['type']===''&&$layout['preview_fields']!=='-',
                    'back'=>($invalid?$reset:cms_block_url($path,$id,$collectionPage,['pi_'.$id=>null,'ft_'.$id=>null]+$forumParams)).'#block-'.$id,
                    'discussion'=>$discussion,'closed'=>$closed,'submission'=>$submission,'reply'=>$reply,'login'=>cms_login_public_accounts()&&!(($GLOBALS['User']->authorized??false))&&($canSubmit||$discussion&&!$closed)?cms_local_path('/account.php',cms_locale()):null,'login_submit'=>$canSubmit&&!$detail,'comments'=>$comments['items'],'comment_links'=>$links,'comment_pager'=>$commentPager,'form'=>$form,'selected'=>$selected]
                    +cms_block_pagination($path,$id,$slice['number'],$slice['pages']);
            });
        },
        'search'=>static function(PDO $db,array $block,string $kind,?int $actor=null): iterable {
            if (!in_array($kind,['all','core-content','core-comment'],true)) return;
            if (($block['config']['view']??'')==='form') return;
            $locale=cms_content_locale();$selection=cms_content_placed_selection($block);
            $component=($selection['view']??'')==='component';
            if ($component&&!cms_component_model($db,$selection,$locale,$actor)) return;
            if ($kind!=='core-comment') foreach(cms_content_read_batches(cms_content_public_entries($db,$selection,$locale,$actor)) as $batch) {
                // The page provider owns canonical typed-page results.
                $batch=array_values(array_filter($batch,static fn($e)=>$e['page_slug']===null));
                $values=cms_content_values_many($db,$batch,true,true,$locale);
                $media=cms_content_values_many($db,$batch,true,false,$locale);
                foreach($batch as $entry) {
                    $type=$entry['type_key'];$key=$entry['entry_id'];$text=sps_search_plain($entry['body']);$files=[];
                    foreach($values[$type][$key]??[] as $value) $text.="\n".$value['title'].': '.$value['value'];
                    foreach(cms_content_media_paths($entry['body'],DR)+cms_content_media_field_refs($media[$type][$key]??[]) as $ref)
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
