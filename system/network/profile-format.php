<?php
// Pure configuration contract. No request-derived cURL options, URLs,
// credentials in endpoints, or alternative destination selection.
function cms_network_modes(): array {return ['environment','direct','http','https','socks5','socks5h'];}
function cms_network_hex($v): bool {return is_string($v)&&preg_match('/^[a-f0-9]{32}$/D',$v)===1;}
function cms_network_host($v): string {
    if(!is_string($v)||$v===''||strlen($v)>253||trim($v)!==$v) throw new InvalidArgumentException('Invalid proxy host.');
    if(str_starts_with($v,'[')&&str_ends_with($v,']')) $v=substr($v,1,-1);
    if(filter_var($v,FILTER_VALIDATE_IP)) return inet_ntop(inet_pton($v));
    $v=strtolower($v);
    if(!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$v)||preg_match('/^[0-9.]+$/D',$v))
        throw new InvalidArgumentException('Invalid proxy host.');
    return $v;
}
function cms_network_route(array $raw): array {
    $mode=$raw['mode']??null;
    if(!in_array($mode,cms_network_modes(),true)) throw new InvalidArgumentException('Unknown network mode.');
    if(in_array($mode,['environment','direct'],true)) {
        if(array_diff(array_keys($raw),['mode'])) throw new InvalidArgumentException('Unexpected proxy settings.');
        return ['mode'=>$mode];
    }
    if(count($raw)!==5||array_diff(array_keys($raw),['mode','host','port','user','password'])) throw new InvalidArgumentException('Invalid proxy settings.');
    $host=cms_network_host($raw['host']??null);$port=$raw['port']??null;$user=$raw['user']??null;$password=$raw['password']??null;
    if(!is_int($port)||$port<1||$port>65535||!is_string($user)||!is_string($password)||
        !preg_match('/^[\x21-\x39\x3b-\x7e]{0,255}$/D',$user)||!preg_match('/^[\x20-\x7e]{0,255}$/D',$password)||($user===''&&$password!==''))
        throw new InvalidArgumentException('Invalid proxy port or credentials.');
    return compact('mode','host','port','user','password');
}
function cms_network_default_state(): array {return ['version'=>1,'revision'=>str_repeat('0',32),'profiles'=>[],'bindings'=>[]];}
function cms_network_label($v): string {
    if(!is_string($v)||!preg_match('/^[^\x00-\x1f\x7f<>]{1,100}$/uD',$v)||trim($v)==='') throw new InvalidArgumentException('Invalid network profile label.');
    return trim($v);
}
function cms_network_state_validate(array $s,array $targets): array {
    if(count($s)!==4||array_diff(array_keys($s),['version','revision','profiles','bindings'])||($s['version']??null)!==1||
        !cms_network_hex($s['revision']??null)||!is_array($s['profiles']??null)||!is_array($s['bindings']??null)) throw new InvalidArgumentException('Invalid network configuration.');
    $profiles=[];$bindings=[];
    foreach($s['profiles'] as $id=>$p) {
        if(!cms_network_hex($id)||!is_array($p)||count($p)!==3||array_diff(array_keys($p),['label','generation','route'])||
            !cms_network_hex($p['generation']??null)||!is_array($p['route']??null)) throw new InvalidArgumentException('Invalid network profile.');
        $profiles[$id]=['label'=>cms_network_label($p['label']??null),'generation'=>$p['generation'],'route'=>cms_network_route($p['route'])];
    }
    foreach($s['bindings'] as $target=>$b) {
        if(!isset($targets[$target])||!is_array($b)||count($b)!==2||array_diff(array_keys($b),['profile','generation'])||
            !cms_network_hex($b['generation']??null)||!is_string($b['profile']??null)||
            (!in_array($b['profile'],['environment','direct'],true)&&!isset($profiles[$b['profile']]))) throw new InvalidArgumentException('Invalid network binding.');
        $bindings[$target]=['profile'=>$b['profile'],'generation'=>$b['generation']];
    }
    ksort($profiles,SORT_STRING);ksort($bindings,SORT_STRING);
    return ['version'=>1,'revision'=>$s['revision'],'profiles'=>$profiles,'bindings'=>$bindings];
}
function cms_network_edit(array $s,array $targets,string $action,array $post): array {
    $s=cms_network_state_validate($s,$targets);
    if(!cms_network_hex($post['revision']??null)||!hash_equals($s['revision'],$post['revision'])) throw new DomainException('Network configuration changed.');
    if($action==='profile-save') {
        $id=$post['profile_id']??null;
        if(!is_string($id)||($id!==''&&(!cms_network_hex($id)||!isset($s['profiles'][$id])))) throw new DomainException('Network profile unavailable.');
        $old=$s['profiles'][$id]['route']??null;$mode=$post['mode']??null;$label=cms_network_label($post['label']??null);
        $host=$post['host']??'';$port=$post['port']??'';$user=$post['proxy_user']??'';$password=$post['proxy_password']??'';
        $credential=$post['credential_action']??null;
        if(!is_string($host)||(!is_string($port)&&!is_int($port))||!is_string($user)||!is_string($password)||!in_array($credential,['keep','replace','clear'],true))
            throw new InvalidArgumentException('Invalid network settings.');
        if(in_array($mode,['environment','direct'],true)) {
            if($host!==''||$port!==''||$user!==''||$password!==''||($old&&isset($old['password'])&&$credential!=='clear'))
                throw new InvalidArgumentException('Clear proxy settings for a non-proxy route.');
            $route=cms_network_route(['mode'=>$mode]);
        } else {
            if(!preg_match('/^[1-9][0-9]{0,4}$/D',(string)$port)) throw new InvalidArgumentException('Invalid proxy port.');
            $route=cms_network_route(['mode'=>$mode,'host'=>$host,'port'=>(int)$port,'user'=>$user,'password'=>'']);
            if($credential==='keep') {
                if($password!=='') throw new InvalidArgumentException('Select replacement for a new password.');
                $previous=$old['password']??'';
                if($previous!==''&&array_diff_assoc($route,array_replace($old,['password'=>'']))) throw new DomainException('Explicit credential replacement required after changing the proxy destination.');
                $route['password']=$previous;
            } elseif($credential==='replace') {
                if($password==='') throw new InvalidArgumentException('New proxy password required.');
                $route['password']=$password;
            } elseif($password!=='') throw new InvalidArgumentException('Clear action must not include a password.');
            $route=cms_network_route($route);
        }
        if($id==='') do {$id=bin2hex(random_bytes(16));}while(isset($s['profiles'][$id]));
        $s['profiles'][$id]=['label'=>$label,'generation'=>bin2hex(random_bytes(16)),'route'=>$route];
    } elseif($action==='profile-delete') {
        $id=$post['profile_id']??null;
        if(!cms_network_hex($id)||!isset($s['profiles'][$id])||($post['confirm']??null)!=='1') throw new InvalidArgumentException('Profile deletion not confirmed.');
        foreach($s['bindings'] as $b) if($b['profile']===$id) throw new DomainException('Unassign this profile before deletion.');
        unset($s['profiles'][$id]);
    } elseif($action==='bind') {
        $target=$post['target']??null;$id=$post['binding']??null;
        if(!is_string($target)||!isset($targets[$target])||!is_string($id)||(!in_array($id,['environment','direct'],true)&&!isset($s['profiles'][$id])))
            throw new InvalidArgumentException('Unknown network target or profile.');
        $s['bindings'][$target]=['profile'=>$id,'generation'=>bin2hex(random_bytes(16))];
    } else throw new InvalidArgumentException('Unknown network action.');
    $s['revision']=bin2hex(random_bytes(16));
    return cms_network_state_validate($s,$targets);
}
function cms_network_select(array $s,array $targets,string $target): array {
    if(!isset($targets[$target])) throw new InvalidArgumentException('Unknown network target.');
    $s=cms_network_state_validate($s,$targets);$b=$s['bindings'][$target]??null;
    $id=$b['profile']??'environment';$p=$s['profiles'][$id]??null;
    return ['target'=>$target,'route'=>$p['route']??['mode'=>$id],
        'stamp'=>$b===null?null:hash('sha256',$b['generation'].':'.$id.':'.($p['generation']??''))];
}
// Render only an intentionally redacted view, never raw profile records.
function cms_network_public_model(array $s,array $targets): array {
    $s=cms_network_state_validate($s,$targets);
    foreach($s['profiles'] as &$p) {
        $p['has_password']=($p['route']['password']??'')!=='';unset($p['route']['password'],$p['generation']);
    }unset($p);
    foreach($s['bindings'] as &$b) unset($b['generation']);unset($b);
    return $s;
}
