<?php
if(PHP_SAPI!=='cli') exit(2);
require __DIR__.'/network-curl-fixture.php';
require dirname(__DIR__).'/system/network/transport.php';
$n=0;function ck(bool $b,string $label): void {global $n;if(!$b)throw new RuntimeException($label);++$n;}
function denied(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){ck(true,'rejected');return;}throw new RuntimeException('Expected refusal');}
$targets=['telegram'=>[], 'max'=>[], 'ai.openai'=>[]];
$base=cms_network_default_state();
ck(cms_network_select($base,$targets,'telegram')===['target'=>'telegram','route'=>['mode'=>'environment'],'stamp'=>null],'unchanged default');
$edit=static fn(array $s,string $act,array $post)=>cms_network_edit($s,$targets,$act,['revision'=>$s['revision']]+$post);
$profile=['profile_id'=>'','label'=>'Office','mode'=>'https','host'=>'Proxy.Example.ORG','port'=>'8443','proxy_user'=>'proxy-user','proxy_password'=>'fixture-password','credential_action'=>'replace'];
$s=$edit($base,'profile-save',$profile);$id=array_key_first($s['profiles']);$p=$s['profiles'][$id];$route=$p['route'];
ck(cms_network_hex($id)&&$route===['mode'=>'https','host'=>'proxy.example.org','port'=>8443,'user'=>'proxy-user','password'=>'fixture-password'],'normalized profile');
$redacted=cms_network_public_model($s,$targets);
ck($redacted['profiles'][$id]['has_password']&&!array_key_exists('password',$redacted['profiles'][$id]['route'])&&!str_contains(json_encode($redacted),'fixture-password'),'secret never rendered');
$s=$edit($s,'bind',['target'=>'telegram','binding'=>$id]);$snap=cms_network_select($s,$targets,'telegram');
ck($snap['route']===$route&&strlen($snap['stamp'])===64,'provider binding');
ck(cms_network_select($s,$targets,'max')['route']===['mode'=>'environment'],'unrelated provider remains unchanged');
denied(fn()=>$edit($s,'profile-delete',['profile_id'=>$id,'confirm'=>'1']));
denied(fn()=>$edit($s,'bind',['target'=>'anything','binding'=>$id]));
denied(fn()=>$edit($s,'bind',['target'=>'telegram','binding'=>str_repeat('f',32)]));
denied(fn()=>cms_network_edit($s,$targets,'bind',['revision'=>$base['revision'],'target'=>'telegram','binding'=>'direct']));
$keep=array_replace($profile,['profile_id'=>$id,'host'=>'proxy.example.org','proxy_password'=>'','credential_action'=>'keep']);
denied(fn()=>$edit($s,'profile-save',array_replace($keep,['host'=>'other.example.org'])));
denied(fn()=>$edit($s,'profile-save',array_replace($keep,['proxy_password'=>'new'])));
$rename=$edit($s,'profile-save',array_replace($keep,['label'=>'Office route']));
ck($rename['profiles'][$id]['route']['password']==='fixture-password','blank edit preserves password');
ck(cms_network_select($rename,$targets,'telegram')['stamp']!==$snap['stamp'],'profile revision changes route stamp');
$direct=$edit($s,'bind',['target'=>'telegram','binding'=>'direct']);
ck(cms_network_select($direct,$targets,'telegram')['route']===['mode'=>'direct'],'explicit direct');
$again=$edit($direct,'bind',['target'=>'telegram','binding'=>$id]);
ck(cms_network_select($again,$targets,'telegram')['stamp']!==$snap['stamp'],'ABA binding rejected by stamp');
$deleted=$edit($direct,'profile-delete',['profile_id'=>$id,'confirm'=>'1']);
ck($deleted['profiles']===[],'unassigned profile removed');
$clear=$edit($s,'profile-save',array_replace($keep,['credential_action'=>'clear']));
ck($clear['profiles'][$id]['route']['password']==='','password removed explicitly');
foreach(['https://proxy.example/','user@host','proxy.example:80','x/y','a b','bad..host','a%20b','127.1'] as $bad) denied(fn()=>cms_network_host($bad));
ck(cms_network_host('[2001:db8::1]')==='2001:db8::1','IPv6 normalization');
foreach([0,65536,'80',null] as $port) denied(fn()=>cms_network_route(array_replace($route,['port'=>$port])));
foreach([['user'=>'x:y'],['password'=>"x\nz"],['user'=>''],['mode'=>'ftp'],['proxy'=>'other']] as $bad) denied(fn()=>cms_network_route(array_replace($route,$bad)));
denied(fn()=>cms_network_route(['mode'=>'direct','host'=>'example.org']));
$policy=['connect_ms'=>100,'timeout_ms'=>1000,'limit'=>8];$url='https://api.example.org/';
foreach(['public-dns','operator'] as $trust) denied(fn()=>cms_net_plan($url,'GET',[],null,$policy+['trust'=>$trust,'route'=>$route]));
denied(fn()=>cms_net_plan($url,'GET',['Proxy-Authorization: x'],null,$policy+['route'=>$route]));
foreach(['http'=>CURLPROXY_HTTP,'https'=>CURLPROXY_HTTPS,'socks5'=>CURLPROXY_SOCKS5,'socks5h'=>CURLPROXY_SOCKS5_HOSTNAME] as $mode=>$type) {
    $r=array_replace($route,['mode'=>$mode,'host'=>'2001:db8::1']);$GLOBALS['net_fixture'][]=['parts'=>['ok']];
    $result=cms_net_attempt($url,'GET',[],null,$policy+['route'=>$r]);
    $ch=$GLOBALS['net_calls'][array_key_last($GLOBALS['net_calls'])];$o=$ch->options;
    ck($result['body']==='ok'&&$ch->closed&&$o[CURLOPT_PROXY]==='[2001:db8::1]:8443'&&$o[CURLOPT_PROXYTYPE]===$type&&$o[CURLOPT_NOPROXY]==='','explicit proxy '.$mode);
    ck($o[CURLOPT_PROXYUSERNAME]==='proxy-user'&&$o[CURLOPT_PROXYPASSWORD]==='fixture-password'&&$o[CURLOPT_SSL_VERIFYPEER]===true&&$o[CURLOPT_SSL_VERIFYHOST]===2&&!$o[CURLOPT_FOLLOWLOCATION],'credential separation and destination TLS '.$mode);
    ck(($o[CURLOPT_HTTPPROXYTUNNEL]??false)===in_array($mode,['http','https'],true),'CONNECT only for HTTP proxies');
    ck($mode!=='https'||($o[CURLOPT_PROXY_SSL_VERIFYPEER]===true&&$o[CURLOPT_PROXY_SSL_VERIFYHOST]===2),'HTTPS proxy certificate verification');
}
foreach(['environment','direct'] as $mode) {
    $GLOBALS['net_fixture'][]=['parts'=>['ok']];
    cms_net_attempt($url,'GET',[],null,$policy+['route'=>['mode'=>$mode]]);
    $o=$GLOBALS['net_calls'][array_key_last($GLOBALS['net_calls'])]->options;
    ck($mode==='environment'?!isset($o[CURLOPT_PROXY]):$o[CURLOPT_PROXY]==='','environment or explicit direct');
}
ck($GLOBALS['net_fixture']===[],'all fixture calls consumed');
echo "PASS: $n network profile, CAS, redaction, trust and cURL option checks (no live network).\n";
