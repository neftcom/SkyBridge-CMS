<?php
// Exercise the actual shared adapters and publication/connection orchestration.
// HTTP, credential persistence and domain receipts are fixtures, not a live site.
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);$root=sys_get_temp_dir().'/cms-messaging-'.bin2hex(random_bytes(12));
mkdir($root.'/system/messaging',0700,true);mkdir($root.'/system/core',0700);
register_shutdown_function(static function() use($root) {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e)
        $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($root);
});
foreach(['telegram.php','max.php','service.php','publication.php','connections.php'] as $file)
    if (!copy($source.'/system/messaging/'.$file,$root.'/system/messaging/'.$file)) throw new RuntimeException('Fixture copy failed.');
copy($source.'/system/core/contact-intake.php',$root.'/system/core/contact-intake.php');
copy($source.'/system/core/module-api.php',$root.'/system/core/module-api.php');
copy($source.'/system/core/external-receipts.php',$root.'/system/core/external-receipts.php');
file_put_contents($root.'/system/core/operation-events.php','<?php');
foreach(['bot-credentials.php','core/content-delivery.php','core/module-catalog.php','storage-atomic.php'] as $file) file_put_contents($root.'/system/'.$file,"<?php\n");
class Module {
    public static array $state=[];
    public static function enabled($id): bool {return self::$state[$id]??false;}
}
function cms_module_discovery(): array {return ['packages'=>is_dir($GLOBALS['root'].'/modules/receiver-fixture')?['receiver-fixture'=>['intake_provider'=>1]]:[]];}
function cms_module_package(string $id): array {return cms_module_discovery()['packages'][$id]??throw new InvalidArgumentException('Missing package');}
function cms_package_directory(string $id): string {return $GLOBALS['root'].'/modules/'.$id;}
class MessagingFixtureDb extends PDO {
    public bool $active=false;
    public function __construct() {}
    public function inTransaction(): bool {return $this->active;}
}
function cms_db_exists(): bool {return true;}
function cms_db(): PDO {return $GLOBALS['db'];}
function cms_t($key): string {return $key;}
function cms_language_settings(): array {return ['default'=>'en'];}
function cms_language($locale): string {if ($locale!=='en') throw new InvalidArgumentException('locale');return $locale;}
function sps_data_root(): string {return $GLOBALS['root'].'/data';}
function sps_data_path(string $path): string {return sps_data_root().'/'.$path;}
function cms_record_exists(string $path): bool {++$GLOBALS['recordReads'];return isset($GLOBALS['records'][$path]);}
function cms_record_is_file(string $path): bool {return cms_record_exists($path);}
function cms_record_contents(string $path): string {return json_encode($GLOBALS['records'][$path],JSON_THROW_ON_ERROR);}
function sps_storage_json_read(string $path,array $default=[]): array {++$GLOBALS['recordReads'];return $GLOBALS['records'][$path]??$default;}
function sps_storage_json_write(string $path,array $value): void {$GLOBALS['records'][$path]=$value;}
function sps_bot_valid_token(string $service,string $token): bool {return $service==='max'?$token!=='':preg_match('/^[0-9]+:[a-z]+$/D',$token)===1;}
function sps_bot_token(string $service,?array $state=null): string {return ($state??$GLOBALS['tokens'])[$service]??'';}
function sps_bot_lock(callable $fn) {
    if ($GLOBALS['locked']) throw new LogicException('Nested credential lock.');
    ++$GLOBALS['locks'];$GLOBALS['locked']=true;
    try {return $fn($GLOBALS['tokens']);} finally {$GLOBALS['locked']=false;}
}
function sps_bot_save_token(string $service,$input,callable $verify): void {
    sps_bot_lock(static function() use($service,$input,$verify) {$verify($input);$GLOBALS['tokens'][$service]=$input;});
}
function sps_bot_remove_token(string $service,callable $check): void {
    sps_bot_lock(static function() use($service,$check) {$check();$GLOBALS['tokens'][$service]='';});
}
function sps_bot_http(string $url,string $method,array $headers,?string $body=null,bool $readOnly=false): array {
    if (cms_db()->inTransaction()) throw new LogicException('Network in transaction.');
    $expected=array_shift($GLOBALS['http']);
    if (!$expected) throw new LogicException('Unexpected network request.');
    [$wantUrl,$wantMethod,$wantHeaders,$wantBody,$read,$response]=$expected;
    if ([$url,$method,$headers,$body===null?null:json_decode($body,true,32,JSON_THROW_ON_ERROR),$readOnly]!==[$wantUrl,$wantMethod,$wantHeaders,$wantBody,$read])
        throw new LogicException('Wrong protocol request.');
    ++$GLOBALS['requests'];
    if ($response instanceof Throwable) throw $response;
    return $response;
}
function expect_tg(string $method,array $params,bool $read,$response,string $token='1:fixture'): void {
    $GLOBALS['http'][]=['https://api.telegram.org/bot'.$token.'/'.$method,'POST',['Content-Type: application/json'],$params,$read,$response];
}
function expect_max(string $method,string $path,?array $body,$response,string $token='maxfixture'): void {
    $GLOBALS['http'][]=['https://platform-api2.max.ru'.$path,$method,['Authorization: '.$token,'Content-Type: application/json'],$body,$method==='GET',$response];
}
function cms_delivery_source_id($value): string {if ($value!=='pages') throw new InvalidArgumentException('source');return $value;}
function cms_delivery_source(PDO $db,string $source): ?array {return $GLOBALS['sourceAllowed']?['source'=>$source,'scope'=>'fixture-scope']:null;}
function cms_delivery_baseline(PDO $db): array {return ['after_seq'=>8,'after_time'=>9];}
function cms_delivery_next(PDO $db,array $source,string $locale,string $service,string $channel,array $cfg): ?string {return $GLOBALS['next'];}
function cms_transaction(PDO $db,callable $fn) {
    if ($db->active) throw new LogicException('Nested transaction.');
    $old=$GLOBALS['receipts'];$oldEvents=$GLOBALS['events'];$db->active=true;
    try {return $fn($db);}catch(Throwable $e){$GLOBALS['receipts']=$old;$GLOBALS['events']=$oldEvents;throw $e;}finally{$db->active=false;}
}
function cms_delivery_claim(PDO $db,string $service,string $channel,array $source,string $id,string $locale,?string $proof,bool $automatic): ?array {
    if (!$db->inTransaction()||!$GLOBALS['locked']) throw new LogicException('Expected transactional claim.');
    $key=$service.':'.$channel.':'.$id;$old=$GLOBALS['receipts'][$key]??null;
    if ($old&&($old['status']==='sent'||$automatic)) return null;
    if ($old&&$old['status']==='pending') throw new DomainException('Pending receipt.');
    if ($proof!==null&&$proof!==str_repeat('a',64)) throw new DomainException('Stale proof.');
    $attempt=bin2hex(random_bytes(16));$GLOBALS['receipts'][$key]=['attempt'=>$attempt,'status'=>'pending','message'=>null];
    $GLOBALS['events'][cms_external_receipt_subject('content.delivery',$id,$attempt)]='started';
    return ['attempt'=>$attempt,'message'=>'Public article'];
}
function cms_core_event_detail_id($value,int $max=64): bool {return is_string($value)&&$value!==''&&strlen($value)<=$max;}
class MessagingEventValue extends PDOStatement {
    public function __construct(private mixed $value) {}
    public function fetchColumn(int $column=0): mixed {return $this->value;}
}
function cms_query(PDO $db,string $sql,array $args=[]): PDOStatement {
    if (!str_contains($sql,'core_operation_events')) throw new LogicException('Unexpected fixture query');
    $phase=$GLOBALS['events'][$args[0]]??null;return new MessagingEventValue($phase===null?false:'external.'.$phase);
}
function cms_core_external_claim_inside(PDO $db,string $subject,?int $actor,int $now): bool {
    if (!$db->inTransaction()||($GLOBALS['events'][$subject]??null)!=='started') return false;
    $GLOBALS['events'][$subject]='claimed';return true;
}
function cms_delivery_finish(PDO $db,string $service,string $channel,string $id,string $attempt,string $status,?string $message=null): void {
    $key=$service.':'.$channel.':'.$id;$old=$GLOBALS['receipts'][$key]??null;
    if (!$GLOBALS['locked']||!$old||$old['attempt']!==$attempt||$old['status']!=='pending') throw new DomainException('Receipt changed.');
    $GLOBALS['receipts'][$key]=['attempt'=>$attempt,'status'=>$status,'message'=>$message];
    $GLOBALS['events'][cms_external_receipt_subject('content.delivery',$id,$attempt)]='completed';
}
require $root.'/system/core/module-api.php';
require $root.'/system/core/external-receipts.php';
require $root.'/system/messaging/connections.php';
$n=0;function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){ck(true,'rejected');return;}throw new LogicException('Expected rejection.');}
$db=new MessagingFixtureDb();$tokens=['telegram'=>'1:fixture','max'=>'maxfixture'];$records=[];$receipts=[];$events=[];$http=[];$requests=0;$locks=0;$locked=false;$recordReads=0;$sourceAllowed=true;$next=null;
ck(!is_dir($root.'/modules')&&!cms_messaging_publication_enabled('max'),'no optional packages in fixture');
ck(cms_messaging_connection_model('max')===['label'=>'MAX','configured'=>true,'publication_active'=>false],'core connection model without packages');
reject(fn()=>cms_messaging_provider('arbitrary'));
ck(cms_messaging_public_url('telegram','https://t.me/example')==='https://t.me/example','Telegram link');
ck(cms_messaging_public_url('max','https://max.ru/example')==='https://max.ru/example','MAX link');
foreach(['http://t.me/example','https://t.me.evil.test/example','https://t.me/','https://u@t.me/example','https://t.me:443/example','https://max.ru/example'] as $url)
    ck(cms_messaging_public_url('telegram',$url)==='','invalid external link');
ck(cms_messaging_settings('max')['channel']===''&&!is_dir(sps_data_root()),'read does not create package data');
expect_tg('getMe',[],true,[200,['ok'=>true,'result'=>['is_bot'=>true]]],'2:replacement');
cms_messaging_connection_save('telegram','2:replacement');ck($tokens['telegram']==='2:replacement','configure shared token without publication module');
expect_tg('getMe',[],true,[401,['ok'=>false,'error_code'=>401]],'3:invalid');reject(fn()=>cms_messaging_connection_save('telegram','3:invalid'));
ck($tokens['telegram']==='2:replacement','failed verification preserves credential');
expect_tg('getMe',[],true,[200,['ok'=>true,'result'=>['is_bot'=>true]]],'4:digest');
ck(sps_tg_bot_request('4:digest','getMe')['ok']===true,'separate digest token, independent protocol library');
$tokens['telegram']='1:fixture';
expect_tg('sendMessage',['chat_id'=>'7','text'=>'hello','link_preview_options'=>['is_disabled'=>true]],false,[200,['ok'=>true,'result'=>['message_id'=>42]]]);
ck(cms_messaging_send('telegram','7','hello')===['ok'=>true,'message_id'=>'42'],'Telegram normalization');
expect_max('POST','/messages?user_id=9&disable_link_preview=true',['text'=>'hello'],[200,['message'=>['body'=>['mid'=>'m-9']]]]);
ck(cms_messaging_send('max','user:9','hello')===['ok'=>true,'message_id'=>'m-9'],'MAX normalization');
expect_max('POST','/messages?chat_id=-8',['text'=>'hello'],[403,[]]);
ck(cms_messaging_send('max','-8','hello',true)===['ok'=>false,'message_id'=>null],'explicit rejection');
expect_tg('sendMessage',['chat_id'=>'7','text'=>'hello','link_preview_options'=>['is_disabled'=>true]],false,[200,['ok'=>true,'result'=>[]]]);
reject(fn()=>cms_messaging_send('telegram','7','hello'));
expect_max('POST','/messages?chat_id=-8',['text'=>'hello'],[503,[]]);reject(fn()=>cms_messaging_send('max','-8','hello',true));
$db->active=true;try {cms_messaging_send('max','8','hello');throw new RuntimeException('Expected transaction guard.');}catch(LogicException $e){ck(true,'network forbidden in transaction');}$db->active=false;
expect_tg('getChat',['chat_id'=>'7'],true,[200,['ok'=>true,'result'=>['type'=>'supergroup','username'=>'public']]]);
ck(cms_messaging_send_private('telegram','7','secret','1:fixture')===['ok'=>false,'message_id'=>null],'no confidential send to public group');
expect_tg('getChat',['chat_id'=>'7'],true,[200,['ok'=>true,'result'=>['type'=>'private']]]);
expect_tg('sendMessage',['chat_id'=>'7','text'=>'secret','link_preview_options'=>['is_disabled'=>true]],false,[200,['ok'=>true,'result'=>['message_id'=>43]]]);
ck(cms_messaging_send_private('telegram','7','secret','1:fixture')['message_id']==='43','private recipient rechecked before send');
expect_max('GET','/chats/-8',null,[200,['type'=>'chat','status'=>'active','is_public'=>true]]);
ck(!cms_messaging_send_private('max','-8','secret','maxfixture')['ok'],'public MAX chat rejected before send');
expect_max('GET','/chats/-8',null,new RuntimeException('No response'));
ck(!cms_messaging_send_private('max','-8','secret','maxfixture')['ok'],'failed verification has no message mutation');
$cfg=['channel'=>'-100123','auto'=>true,'public_url'=>'','source'=>'pages','locale'=>'en','scope'=>'fixture-scope','after_seq'=>3,'after_time'=>4];
$records[sps_data_path('modules/telegram/settings.dat')]=$cfg;
$records[sps_data_path('modules/max/settings.dat')]=array_replace($cfg,['channel'=>'-8']);
$read=$recordReads;$lockCount=$locks;
ck(cms_messaging_publish('telegram','entry')==='disabled'&&cms_messaging_auto_next('max')===null&&$read===$recordReads&&$locks===$lockCount,'inactive publication has no reads, writes or transport');
cms_messaging_connection_remove('max');ck($tokens['max']===''&&$records[sps_data_path('modules/max/settings.dat')]['channel']==='-8','revocation with absent publication preserves settings');
$tokens['max']='maxfixture';Module::$state=['telegram'=>true];
$publish=static fn(string $id,?string $proof=null)=>cms_messaging_publish('telegram',$id,'pages','en',$proof??str_repeat('a',64),false,'-100123');
reject(fn()=>cms_messaging_connection_remove('telegram'));
reject(fn()=>cms_messaging_publish('telegram','c-33333333333333333333333333333333','pages','en',str_repeat('a',64),false,'-100999'));
reject(fn()=>$publish('c-33333333333333333333333333333333',str_repeat('b',64)));ck(!$receipts,'stale selection never claims');
expect_tg('sendMessage',['chat_id'=>'-100123','text'=>'Public article'],false,[200,['ok'=>true,'result'=>['message_id'=>50]]]);
ck($publish('c-11111111111111111111111111111111')==='sent'&&$receipts['telegram:-100123:c-11111111111111111111111111111111']['status']==='sent','publication commit before network, durable confirmation path');
ck($publish('c-11111111111111111111111111111111')==='already','sent receipt prevents replay');
expect_tg('sendMessage',['chat_id'=>'-100123','text'=>'Public article'],false,new RuntimeException('Uncertain transport'));
reject(fn()=>$publish('c-22222222222222222222222222222222'));ck($receipts['telegram:-100123:c-22222222222222222222222222222222']['status']==='pending','uncertain transport keeps pending');
reject(fn()=>$publish('c-22222222222222222222222222222222'));
$attempt=$receipts['telegram:-100123:c-22222222222222222222222222222222']['attempt'];
reject(fn()=>cms_messaging_resolve('c-22222222222222222222222222222222',false,'telegram',str_repeat('0',32),'-100123'));
cms_messaging_resolve('c-22222222222222222222222222222222',false,'telegram',$attempt,'-100123');
ck($receipts['telegram:-100123:c-22222222222222222222222222222222']['status']==='rejected','explicit reconciliation');
expect_tg('sendMessage',['chat_id'=>'-100123','text'=>'Public article'],false,[403,['ok'=>false]]);reject(fn()=>$publish('c-22222222222222222222222222222222'));
ck($receipts['telegram:-100123:c-22222222222222222222222222222222']['status']==='rejected'&&$receipts['telegram:-100123:c-22222222222222222222222222222222']['attempt']!==$attempt,'definite rejection and new attempt identity');
Module::$state=['max'=>true];$next='c-11111111111111111111111111111111';
expect_max('POST','/messages?chat_id=-8',['text'=>'Public article'],[200,['message'=>['body'=>['mid'=>'m-public']]]]);
ck(cms_messaging_auto_next('max')==='sent'&&$receipts['max:-8:c-11111111111111111111111111111111']['message']==='m-public','MAX publication independent of Telegram');
ck(cms_messaging_auto_next('telegram')===null&&$records[sps_data_path('modules/telegram/settings.dat')]===$cfg,'disabled Telegram preserves config');
mkdir($root.'/modules/receiver-fixture',0700,true);
file_put_contents($root.'/modules/receiver-fixture/intake.php', <<<'PHP'
<?php return ['channels'=>static fn()=>[], 'enqueue'=>static fn()=>null, 'dispatch'=>static fn()=>false,
'private_target'=>static fn($service)=>$service==='telegram'?'7':null];
PHP);
Module::$state=['receiver-fixture'=>true];
reject(fn()=>cms_messaging_connection_remove('telegram'));
expect_tg('getMe',[],true,[200,['ok'=>true,'result'=>['is_bot'=>true]]],'2:replacement');
expect_tg('getChat',['chat_id'=>'7'],true,[200,['ok'=>true,'result'=>['type'=>'channel']]],'2:replacement');
reject(fn()=>cms_messaging_connection_save('telegram','2:replacement'));
ck($tokens['telegram']==='1:fixture','active private recipient blocks incompatible credential');
$seen=[];
$pub=static function()use(&$seen): ?string {$seen[]='publication';return 'sent';};
$forum=static function()use(&$seen): ?string {$seen[]='forum';return 'sent';};
$empty=static function()use(&$seen): ?string {$seen[]='empty';return null;};
ck(cms_messaging_delivery_choose($pub,$forum,120)==='sent'&&$seen===['forum'],'even minute prioritizes discussion');
$seen=[];ck(cms_messaging_delivery_choose($pub,$forum,180)==='sent'&&$seen===['publication'],'odd minute prioritizes publication');
$seen=[];ck(cms_messaging_delivery_choose($pub,$empty,120)==='sent'&&$seen===['empty','publication'],'empty discussion falls back once');
$seen=[];ck(cms_messaging_delivery_choose($empty,$forum,180)==='sent'&&$seen===['empty','forum'],'empty publication falls back once');
$seen=[];ck(cms_messaging_delivery_choose($empty,$empty,120)===null&&$seen===['empty','empty'],'both queues empty');
expect_max('GET','/me',null,[200,['user_id'=>8,'is_bot'=>true]]);
cms_messaging_verify_token('max','maxfixture');ck(true,'verified MAX bot');
expect_max('GET','/me',null,[200,['user_id'=>8,'is_bot'=>false]]);
reject(fn()=>cms_messaging_verify_token('max','maxfixture'));
expect_max('GET','/me',null,[200,[]]);reject(fn()=>cms_messaging_verify_token('max','maxfixture'));
ck(!$http&&!$locked&&!$db->active,'all requests accounted for, locks released');
echo "PASS: $n shared messaging, activation, credential and publication orchestration checks; HTTP/DB fixtures.\n";
