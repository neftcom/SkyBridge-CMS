<?php
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/content-media.php';
require_once __DIR__.'/content-submit.php';
require_once __DIR__.'/content-presets.php';
require_once dirname(__DIR__).'/storage/image-variants.php';
require_once __DIR__.'/block-actions.php';
require_once __DIR__.'/block-actor.php';
require_once dirname(__DIR__).'/public-search.php';

function cms_content_block_contract(): array {
    return [
        'view'=>'core-content',
        'options'=>static function(): array {
            $types=[];$sets=[];
            if (cms_db_exists()) {
                $db=cms_db();
                foreach(cms_content_types($db,true) as $key=>$row) $types[$key]=cms_content_type_title($row);
                foreach(cms_content_sets($db) as $key=>$row) $sets[$key]=cms_t($row['kind']==='catalog'?'catalog':'material_category').' · '.cms_text_version($row['title'],$row['title_i18n'],cms_locale(),4096);
            } else foreach(cms_content_preset_keys() as $key) $types[$key]=cms_t('ctype_'.$key);
            return compact('types','sets');
        },
        'fields'=>static fn(array $o)=>[
            ['key'=>'type','label'=>cms_t('content_types'),'type'=>'select','options'=>$o['types'],'default'=>''],
            ['key'=>'set','label'=>cms_t('content_groups'),'type'=>'select','options'=>$o['sets'],'default'=>''],
            ['key'=>'filter_text','label'=>cms_t('content_query'),'type'=>'textarea','default'=>''],
            ['key'=>'order','label'=>cms_t('material_order'),'type'=>'select','options'=>['newest'=>cms_t('material_newest'),'oldest'=>cms_t('material_oldest'),'title'=>cms_t('title'),'position'=>cms_t('position')],'default'=>'newest','required'=>true],
            ['key'=>'view','label'=>cms_t('content_view'),'type'=>'select','options'=>array_map('cms_t',cms_content_view_labels()),'default'=>'list','required'=>true],
            ['key'=>'show_fields','label'=>cms_t('material_show_fields'),'type'=>'checkbox','default'=>0],
            ['key'=>'accept_entries','label'=>cms_t('content_submit_here'),'type'=>'checkbox','default'=>0],
            ['key'=>'size','label'=>cms_t('records_per_page'),'type'=>'number','min'=>1,'max'=>200,'default'=>20,'required'=>true],
            ['key'=>'comment_size','label'=>cms_t('content_comment_page_size'),'type'=>'number','min'=>1,'max'=>200,'default'=>30,'required'=>true]
        ],
        'validate'=>static function($c): array {
            if (!is_array($c)) throw new InvalidArgumentException('Invalid content placement.');
            $s=cms_content_selection($c);$db=cms_db();
            if ($s['type']!=='') {
                $type=cms_content_type($db,$s['type']);
                if (!$type||!(int)$type['enabled']) throw new DomainException('Content type unavailable.');
            }
            if ($s['set']!==''&&!isset(cms_content_sets($db)[$s['set']])) throw new DomainException('Grouping unavailable.');
            $conditions=[];
            if ($s['conditions']) {
                $fields=cms_content_fields($db,$s['type']);
                foreach($s['conditions'] as $condition)
                    $conditions[]=cms_content_condition_normalize($condition,$fields);
            }
            unset($s['conditions']);
            $view=$c['view']??'list';
            if (!is_string($view)||!isset(cms_content_view_labels()[$view])) throw new InvalidArgumentException('Invalid view.');
            $accept=$c['accept_entries']??0;$showFields=$c['show_fields']??0;
            if (!in_array($accept,[0,1,'0','1'],true)||!in_array($showFields,[0,1,'0','1'],true)) throw new InvalidArgumentException('Invalid submission setting.');
            $config=$s+['filter_text'=>cms_content_condition_text(cms_content_conditions(cms_content_condition_text($conditions))),'view'=>$view,'accept_entries'=>(int)$accept,'show_fields'=>(int)$showFields,
                'title'=>cms_plain_text($c['title']??'',4096,true),'size'=>cms_block_bounded_int($c['size']??null,1,200,20),'comment_size'=>cms_block_bounded_int($c['comment_size']??null,1,200,30)];
            if ($accept&&!cms_content_submission_model($db,$config)) throw new DomainException('Select a type that permits user submissions.');
            return $config;
        },
        'scope'=>static fn(array $c): string=>cms_content_selection_scope($c),
        'model'=>static function(array $block,object $page): ?array {
            $id=(int)$block['id'];$db=cms_db();$c=$block['config'];
            return cms_transaction($db,static function(PDO $db) use($block,$page,$id,$c): ?array {
                $locale=cms_content_locale();$path=sps_site_page_path($page->id);$detail=array_key_exists('pi_'.$id,$_GET);$selected=null;
                if ($detail) try {$selected=cms_content_id($_GET['pi_'.$id]);}catch(InvalidArgumentException $e){}
                $slice=$detail&&$selected===null?['items'=>[],'pages'=>1,'number'=>1]:
                    cms_content_page($db,$c,cms_block_number($id),cms_block_bounded_int($c['size']??null,1,200,20),true,$selected,$locale);
                $counts=!$detail&&$c['view']==='forum'?cms_content_reply_counts($db,array_column($slice['items'],'entry_id')):[];
                $related=[];
                foreach($slice['items'] as &$item) {
                    $item['id']=$item['entry_id'];$item['href']=cms_block_url($path,$id,1,['pi_'.$id=>$item['id'],'ft_'.$id=>null]).'#block-'.$id;
                    $item['type_label']=cms_text_version($item['type_title'],$item['title_i18n'],$locale,4096);
                    $item['attributes']=$detail||($c['show_fields']??0)?cms_content_values($db,$item['type_key'],$item['id'],true,false,$locale):[];
                    $item['image']='';$item['files']=[];
                    if ($detail||in_array($c['view'],['cards','gallery'],true)) foreach(cms_content_media_fields($db,$item['type_key'],$item['id'],true,$locale) as $ref) {
                        if ($ref['kind']==='image'&&$item['image']==='') $item['image']=sps_image_variant_url($ref['path'],'card');
                        if ($detail) $item['files'][]=$ref;
                    }
                    if (!$detail&&$c['view']==='forum') $item['replies']=(int)$item['comments']?($counts[$item['id']]??0):0;
                    foreach($item['attributes'] as $field=>&$attribute) {
                        if (cms_content_media_type($attribute['field_type'])) {unset($item['attributes'][$field]);continue;}
                        if ($attribute['field_type']!=='reference') continue;
                        $target=$attribute['value'];
                        if (!array_key_exists($target,$related)) $related[$target]=(cms_content_public_location($db,$target,$locale,true)??cms_content_public_location($db,$target,$locale));
                        $location=$related[$target];
                        if (!$location) {unset($item['attributes'][$field]);continue;}
                        $attribute['value']=$location['title'];
                        $foreign=($location['section_uid']??null)!==null&&($location['host_origin']??'')!==cms_site_section_host_key();
                        $targetPath=$foreign?($location['host_origin']!==null?$location['host_origin'].'/':cms_primary_origin().'/'.rawurlencode($location['slug'])):sps_site_page_path($location['slug']);
                        $params=['pi_'.$location['block']=>$target];
                        if ($foreign) $params['lang']=$locale;
                        $attribute['href']=cms_local_path($targetPath.'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986),$locale).'#block-'.$location['block'];
                    }
                    unset($attribute);
                    $item['date']=gmdate('Y-m-d',(int)($item['publish_at']?:$item['created_at']));
                    if ($detail) $item['body']=sps_publication_local_media_html($item['body']);
                    unset($item['author_id']);
                }
                unset($item);
                $discussion=$detail&&$slice['items']&&(int)$slice['items'][0]['comments'];
                $comments=$discussion?cms_content_visible_comments($db,$selected,cms_block_number($id,'ft_'),cms_block_bounded_int($c['comment_size']??null,1,200,30)):['items'=>[],'pages'=>1,'number'=>1];
                $links=[];
                foreach(['previous'=>$comments['number']-1,'next'=>$comments['number']+1] as $k=>$n)
                    $links[$k]=$n>=1&&$n<=$comments['pages']?cms_block_url($path,$id,1,['ft_'.$id=>$n,'pi_'.$id=>$selected]).'#block-'.$id.'-comments':null;
                $submission=!$detail?cms_content_submission_model($db,$c):null;
                $canSubmit=$submission!==null;
                $form=($discussion||$canSubmit)?cms_block_form($block):['allowed'=>false];
                if (!$form['allowed']||!cms_user_can($GLOBALS['User']??null,'content.submit')) $submission=null;
                if ($submission) {
                    $fields=$submission['fields'];
                    foreach($fields as &$f) $f['title']=cms_text_version($f['title'],$f['title_i18n'],$locale,4096);
                    unset($f);
                    $submission=['fields'=>$fields,'revision'=>(int)$submission['type']['revision'],'pending'=>$submission['pending']];
                }
                $closed=$discussion&&(int)$slice['items'][0]['discussion_closed'];
                foreach($comments['items'] as &$comment) $comment['date']=gmdate('Y-m-d H:i',(int)$comment['created_at']).' UTC';
                unset($comment);
                $title=$c['title']??'';
                if ($title==='') {
                    $type=$c['type']!==''?cms_content_type($db,$c['type']):null;
                    $set=$c['set']!==''?(cms_content_sets($db)[$c['set']]??null):null;
                    $title=$set?cms_text_version($set['title'],$set['title_i18n'],$locale,4096):($type?cms_content_type_title($type,$locale):cms_t('content_records',$locale));
                }
                return ['title'=>$title,'mode'=>$c['view'],'show_fields'=>(bool)($c['show_fields']??0),'items'=>$slice['items'],'detail'=>$detail,
                    'back'=>cms_block_url($path,$id,1,['pi_'.$id=>null,'ft_'.$id=>null]).'#block-'.$id,
                    'discussion'=>$discussion,'closed'=>$closed,'submission'=>$submission,'login'=>!(($GLOBALS['User']->authorized??false))&&($canSubmit||$discussion&&!$closed)?cms_local_path('/account.php',cms_locale()):null,'login_submit'=>$canSubmit&&!$detail,'comments'=>$comments['items'],'comment_links'=>$links,'form'=>$form,'selected'=>$selected]
                    +cms_block_pagination($path,$id,$slice['number'],$slice['pages']);
            });
        },
        'search'=>static function(PDO $db,array $block,string $kind): iterable {
            if (!in_array($kind,['all','core-content','core-comment'],true)) return;
            $locale=cms_content_locale();
            if ($kind!=='core-comment') foreach(cms_content_public_entries($db,$block['config'],$locale) as $entry) {
                $text=sps_search_plain($entry['body']);$files=[];
                foreach(cms_content_values($db,$entry['type_key'],$entry['entry_id'],true,true,$locale) as $value) $text.="\n".$value['title'].': '.$value['value'];
                foreach(cms_content_media_paths($entry['body'],DR)+cms_content_media_fields($db,$entry['type_key'],$entry['entry_id'],true,$locale) as $ref) $files[]=['url'=>$ref['path'],'label'=>$ref['label']??''];
                yield ['kind'=>'core-content','params'=>['pi'=>$entry['entry_id']],'title'=>$entry['title'],'summary'=>$entry['summary'],'text'=>$text,'files'=>$files,'modified'=>(int)$entry['updated_at']];
            }
            if ($kind!=='core-content') {
                $size=cms_block_bounded_int($block['config']['comment_size']??null,1,200,30);
                foreach(cms_content_comment_search_rows($db,$block['config'],$locale) as $comment)
                    yield ['kind'=>'core-comment','params'=>['pi'=>$comment['entry_id'],'ft'=>cms_content_comment_number((int)$comment['position'],$size)],
                        'comment'=>(int)$comment['id'],'title'=>$comment['title'],'text'=>$comment['body'],'modified'=>(int)$comment['created_at']];
            }
        },
        'action'=>static function(array $block,object $user,string $action,array $post): array {
            if ($action==='content_submit') {
                if (!cms_rate_reserve('content-submit',(string)$user->id,5,60)) return ['result'=>'limit'];
                return cms_transaction(cms_db(),static function(PDO $db) use($block,$user,$post) {
                    if (!cms_block_actor_current($db,$block,$user)||cms_content_selection_scope($block['config'])!==$block['scope_key'])
                        throw new DomainException('Placement changed.');
                    $r=cms_content_submit_inside($db,$block['config'],$user->id,$post);
                    return $r['state']==='published'?['result'=>'saved','params'=>['pi_'.$block['id']=>$r['id']]]:['result'=>'pending'];
                });
            }
            if ($action!=='content_comment') throw new InvalidArgumentException('Unknown content action.');
            $id=cms_content_id($post['entry_id']??null);
            $parent=($post['parent_id']??'')===''?null:cms_content_revision($post['parent_id'],1);
            if (!cms_rate_reserve('content-comment',(string)$user->id,20,60)) return ['result'=>'limit','params'=>['pi_'.$block['id']=>$id]];
            return cms_transaction(cms_db(),static function(PDO $db) use($block,$user,$id,$parent,$post) {
                if (!cms_block_actor_current($db,$block,$user)||cms_content_selection_scope($block['config'])!==$block['scope_key'])
                    throw new DomainException('Placement changed.');
                $comment=cms_content_comment_inside($db,$block['config'],$id,$user->id,$parent,$post['body']??null,cms_language($post['ui_language']??cms_locale()));
                $state=cms_query($db,'SELECT state FROM core_content_comments WHERE id=?',[$comment])->fetchColumn();
                $params=['pi_'.$block['id']=>$id];
                if ($state==='published') $params['ft_'.$block['id']]=cms_content_comment_page($db,$id,$comment,cms_block_bounded_int($block['config']['comment_size']??null,1,200,30));
                return ['result'=>$state==='pending'?'pending':'saved','params'=>$params];
            });
        }
    ];
}
