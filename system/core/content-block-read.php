<?php
// Internal companion loaded by content-block.php; shares its existing dependencies.
// All live placements are resolved together in the same API read snapshot.
// The server supplies the current page; callers cannot supply config, ACL,
// locale, arbitrary actor IDs or a forged placement scope.
function cms_content_block_models(PDO $db,object $page,array $inputs,?int $actor): array {
    if (!$db->inTransaction()) throw new LogicException('Content render snapshot required.');
    require_once __DIR__.'/site-section-routes.php';
    if (!cms_content_page_scope_allowed($db,$page->uid,$actor,cms_site_section_host_key()))
        return array_fill(0,count($inputs),['model'=>null,'failed'=>0]);
    $rows=array_column(cms_block_context_rows(cms_block_rows($page->uid,true),$_GET),null,'id');
    $locale=cms_content_locale();$policy=cms_function_policy($db,true);$jobs=[];
    foreach($inputs as $input) {
        $block=$rows[$input['block_id']]??null;
        $jobs[]=$block!==null&&$block['module_id']==='@content'&&(int)$block['revision']===$input['revision']?
            cms_content_block_read($db,$block,$page,$actor,$locale,$policy):null;
    }
    return cms_content_render_schedule($jobs,static function(string $kind,array $inputs,string $order) use($db,$locale,$actor,$policy): array {
        if ($kind==='page') {
            $r=$inputs[0];
            return cms_content_page($db,$r['selection'],$r['number'],$r['size'],true,$r['id'],$locale,$actor,null,$r['review'],$policy);
        }
        if ($kind==='discussion') {
            $r=$inputs[0];
            return cms_content_discussion_page($db,$r['id'],$r['number'],$r['size'],$r['public']);
        }
        if ($kind==='fields') return cms_content_display_fields_many($db,$inputs,$locale,$actor,$order);
        $out=[];
        foreach(array_chunk($inputs,800) as $ids)
            $out+=match($kind) {'stats'=>cms_content_reply_stats($db,$ids),'counts'=>cms_content_reply_counts($db,$ids),
                default=>throw new LogicException('Unknown content render read.')};
        return $out;
    });
}
// Prepare the authorized collection, then suspend for shared dependent reads.
// Formatting, forms, individual filters and per-placement ACL stay local.
function cms_content_block_read(PDO $db,array $block,object $page,?int $actor,string $locale,array $policy): Generator {
    $id=(int)$block['id'];$c=cms_content_placed_selection($block);
    if (!cms_content_selection_placement($c)->readable($db,$actor)) return null;
    $personal=null;
    if (array_key_exists('own_'.$id,$_GET)) {
        if ($_GET['own_'.$id]!=='1'||!($personal=cms_content_personal_kind($db,$block,$actor))) return null;
    }
    if (($c['view']??'')==='form') return cms_content_form_model($db,$block,$actor,$locale);
    if (($c['view']??'')==='component') return cms_component_model($db,$c,$locale,$actor);
    if ($c['type']!==''&&!cms_content_access_can_read($db,$c['type'],$actor)) return null;
    if (cms_presentation_has($c['view'],'nested_groups')&&$c['type']!==''&&!(int)(cms_content_type($db,$c['type'])['enabled']??0)) return null;
    $layout=cms_content_layout_config($c);$path=sps_site_page_path($page->id);$detail=array_key_exists('pi_'.$id,$_GET);$selected=null;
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
    $slice=['items'=>[],'pages'=>1,'number'=>1];
    if (!$invalid&&(!$detail||$selected!==null)) {
        $dependent=yield ['page'=>['selection'=>$selection,'number'=>$collectionPage,
            'size'=>cms_block_bounded_int($c['size']??null,1,200,cms_collection_defaults()['size']),'id'=>$selected,'review'=>$review]];
        $slice=$dependent['page'];
    }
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
    $thumb=cms_theme_thumbnail_enabled($layout,$c['view']);$demands=[];
    if (cms_presentation_has($c['view'],'discussion_stats')) $demands['stats']=['ids'=>$discussionIds];
    if (cms_presentation_has($c['view'],'discussion_count')) $demands['counts']=['ids'=>$discussionIds];
    if ($detail||($c['show_fields']??0)||$thumb||cms_presentation_has($c['view'],'event_date'))
        $demands['fields']=['entries'=>$slice['items'],'order'=>$detail?$layout['detail_fields']:$layout['preview_fields']];
    $dependent=yield $demands;
    $stats=$dependent['stats']??[];$counts=$dependent['counts']??[];$attributes=$dependent['fields']??[];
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
    $comments=['items'=>[],'pages'=>1,'number'=>1];
    if ($discussion) {
        $dependent=yield ['discussion'=>['id'=>$selected,'number'=>cms_block_number($id,'ft_'),'size'=>$commentSize,'public'=>empty($inline['moderate'])]];
        $comments=$dependent['discussion'];
    }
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
    $form=$discussion?cms_block_form($block,$actor,'comment',$selected):($canSubmit?cms_block_form($block,$actor,'submit'):['allowed'=>false]);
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
        $dependent=yield ['fields'=>['entries'=>array_map(static fn($comment)=>['type_key'=>$type['type_key'],'entry_id'=>$comment['object_id']],$comments['items']),'order'=>'*']];
        $commentFields=$dependent['fields'];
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
        'discussion'=>$discussion,'closed'=>$closed,'submission'=>$submission,'reply'=>$reply,'login'=>cms_login_public_accounts()&&$actor===null&&($canSubmit||$discussion&&!$closed)?cms_local_path('/account.php',cms_locale()):null,'login_submit'=>$canSubmit&&!$detail,'comments'=>$comments['items'],'comment_links'=>$links,'comment_pager'=>$commentPager,'form'=>$form,'selected'=>$selected]
        +cms_block_pagination($path,$id,$slice['number'],$slice['pages']);
}
