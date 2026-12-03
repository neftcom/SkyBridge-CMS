<?php
// The installer accepts a separate, owner-selected data document. Never
// execute it, extract a ZIP from it or copy it to the deployed web root.
require_once __DIR__.'/core/site-builder-admin.php';
function sps_demo_keys(array $row,array $keys): void {
    if (array_diff(array_keys($row),$keys)||array_diff($keys,array_keys($row))) throw new InvalidArgumentException('Invalid demo fields.');
}
function sps_demo_text($value,bool $optional=false): string {
    return cms_plain_text($value,16384,$optional);
}
function sps_demo_items($items): array {
    if (!is_array($items)||!array_is_list($items)||!$items) throw new InvalidArgumentException('Invalid demo materials.');
    $out=[];
    foreach($items as $item) {
        if (!is_array($item)) throw new InvalidArgumentException('Invalid demo item.');
        sps_demo_keys($item,['title','summary','body','replies']);
        if (!is_array($item['replies'])||!array_is_list($item['replies'])) throw new InvalidArgumentException('Invalid demo replies.');
        $out[]=['title'=>cms_plain_text($item['title'],4096),'summary'=>sps_demo_text($item['summary'],true),
            'body'=>sps_demo_text($item['body']),'replies'=>array_map('sps_demo_text',$item['replies'])];
    }
    return $out;
}
function sps_demo_count(array $items): int {return array_sum(array_map(static fn($r)=>1+count($r['replies']),$items));}
function sps_install_demo_decode(string $raw): array {
    // Limit this optional upload, not the site's material or forum capacity.
    if (strlen($raw)>1048576) throw new InvalidArgumentException('Demo package too large.');
    $d=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($d)) throw new InvalidArgumentException('Invalid demo package.');
    sps_demo_keys($d,['format','locale','forums','news','blog','gallery','images']);
    if ($d['format']!==2||!is_array($d['forums'])||!array_is_list($d['forums'])||count($d['forums'])!==3||
        !is_array($d['images'])||!array_is_list($d['images'])||!$d['images']) throw new InvalidArgumentException('Invalid demo package.');
    $locale=cms_language($d['locale']);
    $images=[];$seen=[];
    foreach($d['images'] as $encoded) {
        $png=is_string($encoded)?base64_decode($encoded,true):false;
        $info=is_string($png)?@getimagesizefromstring($png):false;
        if (!$info||$info['mime']!=='image/png'||strlen($png)>262144||min($info[0],$info[1])<1||max($info[0],$info[1])>1024)
            throw new InvalidArgumentException('Invalid demo PNG.');
        $hash=hash('sha256',$png);
        if (isset($seen[$hash])) throw new InvalidArgumentException('Duplicate demo image.');
        $seen[$hash]=true;$images[]=$png;
    }
    $forums=[];
    foreach($d['forums'] as $forum) {
        if (!is_array($forum)) throw new InvalidArgumentException('Invalid demo forum.');
        sps_demo_keys($forum,['title','boards']);
        if (!is_array($forum['boards'])||!array_is_list($forum['boards'])||count($forum['boards'])<2||count($forum['boards'])>3)
            throw new InvalidArgumentException('Invalid demo subforums.');
        $boards=[];$count=0;
        foreach($forum['boards'] as $board) {
            if (!is_array($board)) throw new InvalidArgumentException('Invalid demo board.');
            sps_demo_keys($board,['title','topics']);$topics=sps_demo_items($board['topics']);$count+=sps_demo_count($topics);
            $boards[]=['title'=>cms_plain_text($board['title'],4096),'topics'=>$topics];
        }
        if ($count>10) throw new InvalidArgumentException('Too many demo records in a forum.');
        $forums[]=['title'=>cms_plain_text($forum['title'],4096),'boards'=>$boards];
    }
    $news=sps_demo_items($d['news']);$blog=sps_demo_items($d['blog']);$gallery=sps_demo_items($d['gallery']);
    if (sps_demo_count($news)>20||sps_demo_count($blog)>20||sps_demo_count($gallery)>20||count($images)>count($gallery))
        throw new InvalidArgumentException('Invalid demo collection size.');
    return compact('locale','images','forums','news','blog','gallery');
}
function sps_install_demo_upload(array $file): array {
    if (($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))
        throw new InvalidArgumentException('Select a separate demo JSON package.');
    $raw=file_get_contents($file['tmp_name'],false,null,0,1048577);
    if (!is_string($raw)) throw new InvalidArgumentException('Cannot read demo package.');
    return sps_install_demo_decode($raw);
}
function sps_install_demo_plan(array $builder,array $demo,string $language): array {
    $plan=sps_install_profile_plan($builder,['profiles_complete'=>'1','profiles'=>['news','forum','blog','gallery']],$language);
    // The test data is independent from the selected UI language.
    $plan['sections']['new-forum']['title']=$demo['forums'][0]['title'];
    $plan['sections']['new-forum']['address']='/forum1';
    $plan['sections']['new-news']=array_replace($plan['sections']['new-news'],[
        'address'=>'/news','title'=>cms_t('ctype_news',$demo['locale']),'view'=>'catalog',
        'size'=>count($demo['news']),'navigation'=>'vertical','scroll_height'=>'compact','grid_columns'=>'1']);
    $plan['sections']['new-blog']['address']='/blog';
    $plan['sections']['new-gallery']['address']='/gallery';
    // Exercise the current presentation settings without duplicating content.
    $plan['sections']['new-blog']=array_replace($plan['sections']['new-blog'],[
        'size'=>3,'comment_size'=>1,'feed_format'=>'both','feed_size'=>6,'feed_text'=>'full',
        'display_neighbors'=>'1','order'=>'newest']);
    $plan['sections']['new-gallery']=array_replace($plan['sections']['new-gallery'],[
        'size'=>4,'grid_columns'=>'2','image_field'=>'image','order'=>'position','display_neighbors'=>'1',
        'comments'=>1,'comment_size'=>1,'display_discussion'=>'1']);
    $plan['site_language']=$language;
    return $plan;
}
function sps_demo_create_items(PDO $db,array $type,string $set,array $items,string $locale,int $owner,array $images=[]): array {
    $ids=[];$fields=cms_content_active_fields($db,$type['type_key']);
    foreach($items as $position=>$item) {
        $values=[];
        if ($images&&($fields['image']['field_type']??null)==='image') $values['image']=$images[$position%count($images)];
        $body='<p>'.nl2br(cms_h($item['body']),false).'</p>';
        $id=cms_content_create($db,$type,['title'=>$item['title'],'summary'=>$item['summary'],'body'=>$body,
            'locale'=>$locale,'state'=>'published','publish_at'=>max(0,time()-($position+1)*3600),
            'position'=>$position,'sets'=>[$set],'values'=>$values],$owner);
        $ids[]=$id;
        if ($item['replies']&&!(int)$type['comments']) throw new DomainException('Demo comments unavailable for this type.');
        foreach($item['replies'] as $reply) {
            $number=(int)$db->query('UPDATE core_content_reply_counter SET last_no=last_no+1 WHERE singleton=1 RETURNING last_no')->fetchColumn();
            $plain=cms_content_plain_input(cms_content_input_fields(CMS_CONTENT_REPLY_PROFILE),['body'=>$reply])['body'];
            $replyId=cms_content_insert_object($db,$type['type_key'],$owner,['body'=>$plain,'locale'=>$locale,'state'=>'published',
                'thread_id'=>$id,'reply_no'=>$number]);
            cms_content_history_append($db,$replyId);
        }
    }
    return $ids;
}
function sps_install_demo_fill(PDO $db,array $demo,array $pages,int $owner,array &$createdImages,string $primaryOrigin): void {
    if (!$db->inTransaction()) throw new LogicException('Installation transaction required.');
    $sections=[];
    foreach($pages as $uid) {
        $row=cms_site_builder_rows($db,$uid)[$uid]??throw new LogicException('Demo section unavailable.');
        $sections[$row['preset']]=$row;
    }
    if (count($sections)!==4||array_diff(['news','forum','blog','gallery'],array_keys($sections))) throw new LogicException('Invalid demo sections.');
    // A second managed page uses the ordinary builder; its extra forum is
    // an independent placement, not another address or a separate engine.
    $draft=cms_site_builder_model($db,$primaryOrigin,'forum')['rows']['new-forum']??throw new LogicException('Forum draft unavailable.');
    $draft=array_replace($draft,['title'=>$demo['forums'][1]['title'],'address'=>'/forum2','active'=>1,'locale'=>$demo['locale']]);
    $uid=cms_site_builder_apply_inside($db,['sections_complete'=>'1','sections'=>['new-forum'=>$draft]],$primaryOrigin,true)[0];
    $first=$sections['forum'];
    $second=cms_site_builder_rows($db,$uid)[$uid];
    $third=cms_content_preset_create($db,$uid,['complete'=>'1','preset'=>'forum','view'=>'forum',
        'title'=>$demo['forums'][2]['title'],'independent_type'=>1,'independent_catalog'=>1,'enabled'=>1]);
    $forums=[
        ['page_uid'=>$first['page_uid'],'block_id'=>(int)$first['block_id'],'type'=>$first['type_key'],'set'=>$first['set_key']],
        ['page_uid'=>$second['page_uid'],'block_id'=>(int)$second['block_id'],'type'=>$second['type_key'],'set'=>$second['set_key']],
        $third+['page_uid'=>$uid]
    ];
    // Only files created by this installation are eligible for rollback.
    require_once __DIR__.'/media-upload.php';$images=[];
    foreach($demo['images'] as $png) {
        $name='demo-'.bin2hex(random_bytes(12)).'.png';$path=sps_data_path('media/'.$name);
        $handle=fopen($path,'xb');if (!$handle) throw new RuntimeException('Cannot create demo image.');
        $createdImages[]=$path;
        try {
            if (fwrite($handle,$png)!==strlen($png)||!fflush($handle)) throw new RuntimeException('Cannot write demo image.');
        } finally {fclose($handle);}
        if (!chmod($path,0644)||!sps_media_type_matches('png',$path)) throw new InvalidArgumentException('Invalid demo image.');
        $images[]='/files/'.$name;
    }
    foreach($forums as $i=>$forum) {
        $type=cms_content_type($db,$forum['type'])??throw new LogicException('Demo forum type unavailable.');
        $pins=[];$positions=[];
        foreach($demo['forums'][$i]['boards'] as $board) {
            $set='sf_'.bin2hex(random_bytes(16));$positions[]=$set;
            cms_query($db,"INSERT INTO core_content_sets(set_key,parent_key,title,kind) VALUES(?,?,?,'catalog')",[$set,$forum['set'],$board['title']]);
            $ids=sps_demo_create_items($db,$type,$set,$board['topics'],$demo['locale'],$owner);
            $pins[]=$ids[0];
        }
        $block=cms_query($db,'SELECT config_json,revision,position,enabled FROM core_page_blocks WHERE id=? AND page_uid=?',[$forum['block_id'],$forum['page_uid']])->fetch();
        $config=json_decode($block['config_json'],true,32,JSON_THROW_ON_ERROR);
        $config['pin']=implode("\n",$pins);$config['forum_positions']=implode("\n",$positions);
        $config['forum_order']=$i===0?'position':'activity';
        $config['order']=$i===0?'position':'activity';
        $config['size']=1;$config['comment_size']=1;
        cms_block_save_inside($db,['page_uid'=>$forum['page_uid'],'module_id'=>'@content','block_id'=>$forum['block_id'],
            'revision'=>(int)$block['revision'],'position'=>(int)$block['position'],'enabled'=>1,'config'=>$config]);
    }
    $news=$sections['news'];
    sps_demo_create_items($db,cms_content_type($db,$news['type_key']),$news['set_key'],$demo['news'],$demo['locale'],$owner);
    $gallerySources=[];
    foreach(['blog','gallery'] as $preset) {
        $row=$sections[$preset];$type=cms_content_type($db,$row['type_key'])??throw new LogicException('Demo type unavailable.');
        sps_demo_create_items($db,$type,$row['set_key'],$demo[$preset],$demo['locale'],$owner,$preset==='gallery'?$images:[]);
        // A second placement reads the very same type and catalog.
        // No additional content, type, catalog or write form is created.
        $view=$preset==='blog'?'list':'cards';
        $extra=$preset==='blog'?['size'=>6,'order'=>'title','show_summary'=>'0']:
            ['size'=>8,'order'=>'position','navigation'=>'horizontal','card_width'=>'compact','image_field'=>'image','show_fields'=>0];
        $config=array_replace(cms_content_typical_output($view),[
            'type'=>$row['type_key'],'set'=>$row['set_key'],
            'title'=>cms_t(cms_content_view_labels()[$view],$demo['locale']),
            'accept_entries'=>0],$extra);
        $extraId=cms_block_save_inside($db,['page_uid'=>$row['page_uid'],'module_id'=>'@content',
            'position'=>(int)$row['position']+1,'enabled'=>1,'config'=>$config]);
        if ($preset==='gallery') $gallerySources=[(int)$row['block_id'],$extraId];
    }
    // Read-only, independent home widgets demonstrate the unified sources.
    // The second gallery placement deliberately shares exactly the same scope.
    $home=cms_page_seed()['uid'];
    $position=(int)cms_query($db,'SELECT coalesce(max(position)+1,0) FROM core_page_blocks WHERE page_uid=?',[$home])->fetchColumn();
    $widgets=[
        ['title'=>$demo['forums'][0]['title'].' · '.cms_t('content_last_activity',$demo['locale']),'source_scope'=>'selected',
            'selection_sources'=>[$forums[0]['block_id']],'record_kind'=>'both','selection_order'=>'newest','size'=>4,'display_variant'=>'cards'],
        ['title'=>cms_t('ctype_news',$demo['locale']).' · '.cms_t('selection_random',$demo['locale']),'source_scope'=>'selected',
            'selection_sources'=>[(int)$news['block_id']],'record_kind'=>'materials','selection_order'=>'random','size'=>1,'display_variant'=>'text'],
        ['title'=>cms_t('ctype_blog',$demo['locale']).' · '.cms_t('material_newest',$demo['locale']),'source_scope'=>'selected',
            'selection_sources'=>[(int)$sections['blog']['block_id']],'record_kind'=>'materials','selection_order'=>'newest','size'=>1,'display_variant'=>'text'],
        ['title'=>cms_t('ctype_gallery',$demo['locale']).' · '.cms_t('selection_random',$demo['locale']),'source_scope'=>'selected',
            'selection_sources'=>$gallerySources,'record_kind'=>'images','selection_order'=>'random','size'=>1,
            'display_variant'=>'images','show_summary'=>'0','show_date'=>'0']
    ];
    foreach($widgets as $config) cms_block_save_inside($db,['page_uid'=>$home,'module_id'=>'@selection',
        'position'=>$position++,'enabled'=>1,'config'=>$config]);
}
