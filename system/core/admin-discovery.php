<?php
require_once __DIR__.'/site-builder-admin.php';
require_once __DIR__.'/content-feeds.php';
// Global controls and scoped overrides share the existing function policy
// and block configuration. No alternate feed, index or permission store.
function cms_admin_discovery_keys(string $view): array {
    return match($view) {
        'search'=>['search_index'],'public_addresses'=>['sitemap'],
        'feed_catalog'=>['rss','json','feed_attachments'],default=>throw new InvalidArgumentException(cms_t('request_rejected'))
    };
}
function cms_admin_discovery_model(PDO $db,string $view): array {
    $read=static function(PDO $db) use($view): array {
        $keys=cms_admin_discovery_keys($view);$policy=cms_function_policy($db,true);$catalog=cms_structure_function_catalog();
        $primary=cms_primary_origin();$structures=cms_site_builder_columns($db,$primary,cms_language_view_settings()['default'],null,$policy);
        $specs=array_intersect_key($catalog,array_fill_keys($keys,true));
        foreach($structures as &$row) $row['matrix']=cms_structure_function_projection($row,$catalog,false,$policy);
        unset($row);
        $origins=array_values(array_unique([$primary,...$db->query('SELECT origin FROM core_site_hosts ORDER BY origin')->fetchAll(PDO::FETCH_COLUMN)]));
        $feeds=[];$feedSourceChoices=[];
        if ($view==='feed_catalog') {
            $feedSourceChoices=cms_content_collection_catalog($db);
            $candidates=cms_query($db,"SELECT b.id,b.page_uid,b.position,b.revision,b.enabled,b.config_json,p.title,s.host_origin,h.locale AS host_locale
                FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
                LEFT JOIN core_site_sections s ON s.page_uid=p.uid LEFT JOIN core_site_hosts h ON h.origin=s.host_origin
                WHERE b.module_id='@content' ORDER BY p.position,b.position,b.id")->fetchAll();
            $public=cms_content_public_placements($db,array_map('intval',array_column($candidates,'id')),false);
            foreach($candidates as $row) {
                try {
                    $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
                    if (!is_array($config)||in_array($config['view']??'',['component','form'],true)) continue;
                    $formats=cms_content_feed_formats($config,$policy);$settings=cms_content_feed_config($config);
                    $id=(int)$row['id'];$locale=$row['host_locale']??cms_language_view_settings()['default'];
                    $origin=$row['host_origin']??$primary;
                    $urls=$addresses=[];
                    if (isset($public[$id])) foreach (['rss','json'] as $format) {
                        $addresses[$format]=$origin.cms_content_feed_path($id,$format,$locale);
                        if (in_array($format,$formats,true)) $urls[$format]=$addresses[$format];
                    }
                    $feeds[]=['id'=>$id,'title'=>($config['title']??'')!==''?$config['title']:html_entity_decode($row['title'],ENT_QUOTES|ENT_HTML5,'UTF-8'),
                        'page_uid'=>$row['page_uid'],'revision'=>(int)$row['revision'],'formats'=>$formats,'urls'=>$urls,'addresses'=>$addresses,
                        'public'=>isset($public[$id]),'controls'=>cms_content_feed_controls($config,$policy),'settings'=>$settings];
                } catch(InvalidArgumentException|JsonException) {continue;}
            }
        }
        return compact('view','policy','specs','structures','origins','feeds','feedSourceChoices')+['catalog_token'=>cms_function_policy_token($catalog,$policy)];
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
function cms_admin_discovery_save(PDO $db,string $view,array $post): void {
    $keys=cms_admin_discovery_keys($view);
    $mode=$post['discovery_action']??null;
    if ($mode==='site') {
        $changes=$post['policy']??null;
        if (!is_array($changes)||!$changes||array_diff(array_keys($changes),$keys)) throw new DomainException(cms_t('request_rejected'));
        cms_structure_save_site_policy($db,$post);return;
    }
    if ($mode==='structure') {
        $changes=$post['features']??null;
        if (!is_array($changes)||!$changes||array_diff(array_keys($changes),$keys)) throw new DomainException(cms_t('request_rejected'));
        $post['section_uid']=$post['discovery_section']??null;
        cms_structure_save_functions($db,$post);return;
    }
    if ($mode!=='placement'||$view!=='feed_catalog') throw new DomainException(cms_t('request_rejected'));
    cms_transaction($db,static function(PDO $db) use($post) {
        $id=cms_input_integer($post['block_id']??null,1);$rev=cms_input_integer($post['revision']??null,1);
        $row=cms_query($db,"SELECT page_uid,revision,position,enabled,config_json FROM core_page_blocks WHERE id=? AND module_id='@content'",[$id])->fetch();
        if (!$row||(int)$row['revision']!==$rev) throw new DomainException(cms_t('mt_stale'));
        $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($config)||in_array($config['view']??'',['component','form'],true)) throw new DomainException(cms_t('request_rejected'));
        $policy=cms_function_policy($db,true);
        $catalog=cms_structure_function_catalog();
        if (!is_string($post['catalog']??null)||!hash_equals(cms_function_policy_token($catalog,$policy),$post['catalog']))
            throw new DomainException(cms_t('mt_stale'));
        $input=$post['feed']??null;$allowed=array_diff_key(cms_content_feed_config([]),['feed_format'=>true]);
        if (!is_array($input)||array_diff_key($input,$allowed)||array_diff_key($allowed,$input)) throw new InvalidArgumentException(cms_t('request_rejected'));
        $config=array_replace($config,$input);
        // A format button submits the same form as the shared metadata. Preserve
        // unsaved field edits and change only the requested independent mode.
        if (array_key_exists('feed_mode',$post)) {
            $command=$post['feed_mode'];
            if (!is_string($command)||!preg_match('/^(rss|json):(auto|0|1)$/D',$command,$match))
                throw new InvalidArgumentException(cms_t('request_rejected'));
            unset($config['feed_format']);$config['feed_modes']=[$match[1]=>$match[2]];
        }
        $save=['page_uid'=>$row['page_uid'],'module_id'=>'@content','block_id'=>$id,'revision'=>$rev,'position'=>(int)$row['position'],'config'=>$config];
        if ((int)$row['enabled']) $save['enabled']=1;
        cms_block_save_inside($db,$save);
    });
}
