<?php
require_once __DIR__.'/pages.php';
require_once dirname(__DIR__).'/site-templates.php';
require_once __DIR__.'/locale.php';

function cms_nav_groups(?string $site=null): array {
    $db=cms_page_db($site);
    if (!$db) return [['group_id'=>'gorizont','kind'=>'links','side'=>'top','title'=>'','position'=>0,'content'=>'','revision'=>1]];
    return $db->query('SELECT * FROM core_navigation_groups ORDER BY side,position,group_id')->fetchAll();
}
function cms_nav_links(string $group,?string $site=null): array {
    return cms_nav_links_many(cms_page_db($site),[$group])[$group];
}
function cms_nav_links_many(?PDO $db,array $groups): array {
    $groups=array_values(array_unique(array_map('cms_nav_id',$groups)));
    $out=array_fill_keys($groups,[]);
    if (!$db) {
        $p=cms_page_seed();
        if (isset($out['gorizont'])) $out['gorizont'][]=['id'=>1,'group_id'=>'gorizont','page_uid'=>$p['uid'],'slug'=>$p['slug'],'url'=>null,'label'=>$p['name'],'position'=>0];
        return $out;
    }
    foreach(array_chunk($groups,400) as $batch) {
        $bind=implode(',',array_fill(0,count($batch),'?'));
        foreach(cms_query($db,'SELECT n.*,p.slug FROM core_navigation_links n LEFT JOIN core_pages p ON p.uid=n.page_uid WHERE n.group_id IN ('.$bind.') ORDER BY n.group_id,n.position,n.id',$batch) as $row)
            $out[$row['group_id']][]=$row;
    }
    return $out;
}
function cms_nav_group(string $id,?string $site=null): ?array {
    $db=cms_page_db($site);
    if ($db) return cms_query($db,'SELECT * FROM core_navigation_groups WHERE group_id=?',[$id])->fetch()?:null;
    foreach(cms_nav_groups($site) as $group) if ($group['group_id']===$id) return $group;
    return null;
}
function cms_nav_id($id): string {
    if (!is_string($id)||!preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)) throw new InvalidArgumentException('Invalid navigation group.');
    return $id;
}
function cms_nav_text($value,bool $allowEmpty=false): string {
    if (!is_string($value)||!preg_match('//u',$value)||preg_match('/[\x00-\x1f\x7f]/',$value)||(!$allowEmpty&&trim($value)===''))
        throw new InvalidArgumentException('Invalid navigation label.');
    return trim($value);
}
function cms_nav_revision(PDO $db,string $id,int $revision): array {
    $g=cms_query($db,'SELECT * FROM core_navigation_groups WHERE group_id=? AND revision=?',[$id,$revision])->fetch();
    if (!$g) throw new DomainException('Navigation changed.');
    return $g;
}
function cms_nav_touch(PDO $db,string $id): void {
    cms_query($db,'UPDATE core_navigation_groups SET revision=revision+1 WHERE group_id=?',[$id]);
}
function cms_nav_save_group(array $post): string {
    $id=cms_nav_id($post['group_id']??null);$rev=cms_input_integer($post['revision']??0);
    $side=$post['side']??null;$kind=$post['kind']??null;
    $title=cms_nav_text($post['title']??'',true);$position=cms_input_integer($post['position']??0);
    if (!in_array($side,['left','right','top'],true)||!in_array($kind,['links','html'],true)
        ||($id==='gorizont'&&($kind!=='links'||$side!=='top'))||($id!=='gorizont'&&$side==='top'))
        throw new InvalidArgumentException('Invalid navigation group.');
    $content='';
    if ($kind==='html') {
        $content=$post['content']??null;
        require_once dirname(__DIR__).'/editor-html.php';sps_editor_html_validate($content);
    }
    $db=cms_db();
    cms_transaction($db,static function(PDO $db) use($id,$rev,$kind,$side,$title,$position,$content) {
        if (!$rev) {
            cms_query($db,'INSERT INTO core_navigation_groups(group_id,kind,side,title,position,content) VALUES(?,?,?,?,?,?)',[$id,$kind,$side,$title,$position,$content]);
            return;
        }
        $old=cms_nav_revision($db,$id,$rev);
        if ($old['kind']!==$kind) throw new DomainException('Group type is immutable; create a new group.');
        cms_query($db,'UPDATE core_navigation_groups SET side=?,title=?,position=?,content=?,revision=revision+1 WHERE group_id=?',[$side,$title,$position,$kind==='links'?$old['content']:$content,$id]);
    });
    return $id;
}
function cms_nav_delete_group(array $post): void {
    $id=cms_nav_id($post['group_id']??null);$rev=cms_input_integer($post['revision']??null,1);
    if ($id==='gorizont') throw new DomainException('The main navigation group cannot be removed.');
    cms_transaction(cms_db(),static function(PDO $db) use($id,$rev) {
        cms_nav_revision($db,$id,$rev);
        if (cms_query($db,"SELECT 1 FROM core_page_blocks WHERE module_id IN ('@navigation','@breadcrumbs')
            AND json_extract(config_json,'$.group')=? LIMIT 1",[$id])->fetchColumn())
            throw new DomainException(cms_t('nav_group_placed'));
        cms_query($db,'DELETE FROM core_navigation_groups WHERE group_id=?',[$id]);
    });
}
function cms_nav_link_action(string $action,array $post): void {
    $group=cms_nav_id($post['group_id']??null);$rev=cms_input_integer($post['revision']??null,1);$id=cms_input_integer($post['link_id']??0);
    cms_transaction(cms_db(),static function(PDO $db) use($action,$post,$group,$rev,$id) {
        $g=cms_nav_revision($db,$group,$rev);
        if ($g['kind']!=='links') throw new DomainException('Not a link group.');
        $old=$id?cms_query($db,'SELECT * FROM core_navigation_links WHERE group_id=? AND id=?',[$group,$id])->fetch():null;
        if ($id&&!$old) throw new DomainException('Navigation link changed.');
        $options=cms_nav_options($g['content']);
        if ($action==='save_view') {
            $view=$post['view']??null;$scope=$post['section_uid']??'';
            if (!is_string($scope)) throw new InvalidArgumentException('Invalid navigation scope.');
            $previous=$scope===''?$options['view']:($options['sections'][$scope]??'');
            if (!is_string($view)||($view!==''&&$view!==$previous&&!isset(sps_navigation_views($GLOBALS['Config']->template)[$view])))
                throw new InvalidArgumentException('Invalid display format.');
            if ($scope==='') {
                if ($view==='') throw new InvalidArgumentException('Choose a display format.');
                $options['view']=$view;
            } else {
                if (!cms_query($db,'SELECT 1 FROM core_site_sections WHERE page_uid=?',[$scope])->fetchColumn()) throw new DomainException(cms_t('structure_not_available'));
                if ($view==='') unset($options['sections'][$scope]);
                else $options['sections'][$scope]=$view;
            }
            if (isset($post['widgets'])||isset($post['directory_policy'])) {
                if ($group!=='gorizont') throw new InvalidArgumentException('Invalid widget group.');
                $root=sps_site_template_root($GLOBALS['Config']->template);
                $available=sps_site_widget_forms($root,$scope!=='');
                $choices=$post['widgets']??[];
                if (!is_array($choices)||array_diff_key($choices,$available)) throw new InvalidArgumentException('Unknown widget.');
                $saved=$scope===''?$options['widgets']:($options['section_widgets'][$scope]??[]);
                foreach ($choices as $key=>$choice) {
                    if ($choice==='') unset($saved[$key]);
                    elseif (is_string($choice)&&(isset($available[$key]['forms'][$choice])||$choice===($saved[$key]??null))) $saved[$key]=$choice;
                    else throw new InvalidArgumentException('Unknown widget layout.');
                }
                if ($scope==='') $options['widgets']=$saved;
                elseif ($saved) $options['section_widgets'][$scope]=$saved;
                else unset($options['section_widgets'][$scope]);
                if (isset($post['directory_policy'])) {
                    if ($scope!==''||!isset($available['section-directory'])||!in_array($post['directory_policy'],['auto','show','hide'],true))
                        throw new InvalidArgumentException('Invalid directory setting.');
                    $options['directory_policy']=$post['directory_policy'];
                }
            }
        } elseif ($action==='save_link') {
            $label=cms_nav_text($post['label']??null);
            $type=$post['target_type']??null;$uid=null;$url=null;
            if ($type==='page') {
                $uid=$post['page_uid']??null;
                if (!is_string($uid)||!preg_match('/^[a-f0-9]{32}$/D',$uid)||!cms_query($db,'SELECT 1 FROM core_pages WHERE uid=?',[$uid])->fetchColumn())
                    throw new InvalidArgumentException('Page not found.');
            } elseif ($type==='http') {
                $url=Page::menuHttpUrl($post['url']??null);
                if ($url==='') throw new InvalidArgumentException('Invalid link address.');
            } else throw new InvalidArgumentException('Invalid link type.');
            if ($id) cms_query($db,'UPDATE core_navigation_links SET page_uid=?,url=?,label=? WHERE id=?',[$uid,$url,$label,$id]);
            else {
                $pos=(int)cms_query($db,'SELECT coalesce(max(position),-1)+1 FROM core_navigation_links WHERE group_id=?',[$group])->fetchColumn();
                $id=cms_insert_id($db,'INSERT INTO core_navigation_links(group_id,page_uid,url,label,position) VALUES(?,?,?,?,?)',[$group,$uid,$url,$label,$pos]);
            }
            if (array_key_exists('parent',$post)) {
                $parent=cms_input_integer($post['parent']);
                if ($parent&&!cms_query($db,'SELECT 1 FROM core_navigation_links WHERE group_id=? AND id=?',[$group,$parent])->fetchColumn())
                    throw new DomainException(cms_t('nav_parent'));
                $seen=[$id=>true];
                for ($at=$parent;$at;$at=$options['parents'][$at]??0) {
                    if (isset($seen[$at])) throw new DomainException(cms_t('nav_parent'));
                    $seen[$at]=true;
                }
                if ($parent) $options['parents'][$id]=$parent;
                else unset($options['parents'][$id]);
            }
        } elseif ($action==='delete_link'&&$old) {
            $parent=$options['parents'][$id]??0;unset($options['parents'][$id]);
            foreach ($options['parents'] as $child=>$value) if ($value===$id) {
                if ($parent) $options['parents'][$child]=$parent;
                else unset($options['parents'][$child]);
            }
            cms_query($db,'DELETE FROM core_navigation_links WHERE id=?',[$id]);
        } elseif (in_array($action,['up_link','down_link'],true)&&$old) {
            $sql=$action==='up_link'?'SELECT id,position FROM core_navigation_links WHERE group_id=? AND position<? ORDER BY position DESC LIMIT 1':'SELECT id,position FROM core_navigation_links WHERE group_id=? AND position>? ORDER BY position ASC LIMIT 1';
            $neighbor=cms_query($db,$sql,[$group,(int)$old['position']])->fetch();
            if ($neighbor) {
                $tmp=(int)cms_query($db,'SELECT max(position)+1 FROM core_navigation_links WHERE group_id=?',[$group])->fetchColumn();
                cms_query($db,'UPDATE core_navigation_links SET position=? WHERE id=?',[$tmp,$id]);
                cms_query($db,'UPDATE core_navigation_links SET position=? WHERE id=?',[(int)$old['position'],(int)$neighbor['id']]);
                cms_query($db,'UPDATE core_navigation_links SET position=? WHERE id=?',[(int)$neighbor['position'],$id]);
            }
        } else throw new InvalidArgumentException('Unknown navigation action.');
        cms_nav_save_options($db,$group,$options);
        cms_nav_touch($db,$group);
    });
}
function cms_nav_options(string $raw): array {
    $options=$raw!==''?json_decode($raw,true):[];
    return ['view'=>is_string($options['view']??null)?$options['view']:'list',
        'parents'=>is_array($options['parents']??null)?$options['parents']:[],
        'sections'=>is_array($options['sections']??null)?$options['sections']:[],
        'widgets'=>is_array($options['widgets']??null)?$options['widgets']:[],
        'section_widgets'=>is_array($options['section_widgets']??null)?$options['section_widgets']:[],
        'directory_policy'=>in_array($options['directory_policy']??null,['show','hide'],true)?$options['directory_policy']:'auto'];
}
function cms_nav_save_options(PDO $db,string $group,array $options): void {
    cms_query($db,'UPDATE core_navigation_groups SET content=? WHERE group_id=?',[json_encode($options,JSON_THROW_ON_ERROR),$group]);
}
// Scalar callers and the API share the same authorization-aware projection.
require_once __DIR__.'/navigation-records.php';
require_once __DIR__.'/navigation-read.php';
