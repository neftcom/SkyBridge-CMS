<?php
// SPDX-License-Identifier: MIT
// Deployment-owned module metadata. HTTP input selects only a declared, currently available section.
function cms_account_tab_validate(array $m): void {
    $spec=$m['account_tab'];
    if(!is_array($spec)||array_diff(array_keys($spec),['api','permission','layout','sections'])||
        ($spec['api']??null)!==1||!in_array('users',$m['uses']??[],true)||
        !in_array($spec['permission']??null,$m['permissions'],true)||!in_array($spec['layout']??null,['tabs','sidebar'],true)||
        !is_array($spec['sections']??null)||!$spec['sections']||array_is_list($spec['sections']))
        throw new InvalidArgumentException('Invalid account module tab.');
    foreach($spec['sections'] as $name=>$section) {
        if(!is_string($name)||!preg_match('/^[a-z][a-z0-9_-]*$/D',$name)||!is_array($section)||
            !is_string($section['label']??null)||!preg_match('/^[a-z][a-z0-9_.-]*$/D',$section['label'])||count($section)!==2)
            throw new InvalidArgumentException('Invalid account section.');
        if(($section['panel']??null)===true&&in_array('account.php',$m['package_files']??[],true)) continue;
        $slot=$section['function']??null;
        if(!is_string($slot)||!isset($m['capabilities']['presentation']['functions'][$slot]))
            throw new InvalidArgumentException('Unknown account section provider.');
    }
}
function cms_account_module_tabs(PDO $db,object $user,object $config): array {
    if(!($user->authorized??false)||!is_int($user->id??null)) return [];
    $eligible=[];
    foreach(cms_module_discovery()['packages'] as $id=>$p) {
        $spec=$p['account_tab']??null;
        if($spec&&Module::enabled($id)&&cms_module_installed($db,$id))
            $eligible[$id]='module.'.$id.'.'.$spec['permission'];
    }
    $grants=cms_access_features($db,$user->id,array_values($eligible));
    $tabs=[];
    foreach($eligible as $id=>$permission) {
        if(!$grants[$permission]) continue;
        $spec=cms_module_package($id)['account_tab'];$sections=[];$placements=[];
        foreach($spec['sections'] as $name=>$section) {
            if(isset($section['function'])) {
                $slot=$section['function'];
                if(!array_key_exists($slot,$placements))
                    $placements[$slot]=cms_account_module_placement($db,$user,$config,$id,$slot,$spec['permission']);
                if(!$placements[$slot]) continue;
                $section['placement']=$placements[$slot];
            }
            $sections[$name]=$section;
        }
        if($sections) $tabs[$id]=['module'=>$id,'title'=>cms_mt($id,'title'),'sections'=>$sections,'layout'=>$spec['layout'],
            'href'=>cms_ui_path('/account.php?tab=module&module='.$id)];
    }
    return $tabs;
}
function cms_account_module_section(PDO $db,object $user,object $config,array $entry,string $section): ?array {
    $actor=cms_account_session_actor($db);
    if($actor===null||$actor!==$user->id) return null;
    $module=$entry['module'];
    $selected=$entry['sections'][$section];
    $out=['entry'=>$entry,'section'=>$section];
    if(isset($selected['placement'])) {
        require_once __DIR__.'/blocks.php';
        $place=$selected['placement'];$nav=null;
        $block=cms_block_models($place['page'],$nav,null,$place['id'],$section)[0]??null;
        return $block?$out+['block'=>$block+['account_module'=>$module]]:null;
    }
    $read=require cms_package_directory($module).'/account.php';
    $page=filter_var($_GET['number']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    $panel=$read($db,$user,$config,$section,$page);
    foreach($panel['links']??[] as $link) {
        $url=$link['href']??null;
        if(!is_string($url)||!str_starts_with($url,'/')||str_starts_with($url,'//')||
            !cms_security_request_path(explode('?',explode('#',$url,2)[0],2)[0]))
            throw new UnexpectedValueException('Invalid account panel link.');
    }
    return $out+['panel'=>$panel];
}
