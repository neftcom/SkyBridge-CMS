<?php
require_once dirname(__DIR__,2).'/system/messaging/telegram.php';
require_once __DIR__.'/assistant-state.php';
require_once __DIR__.'/assistant-answer.php';
require_once dirname(__DIR__,2).'/system/ai/client.php';

function sps_assistant_help(string $origin): string {
    return "Здравствуйте! Я помощник сайта.\n"
        ."Задайте вопрос об услугах, компетенциях, публикациях и документах компании.\n"
        ."/search запрос — поиск без ИИ.\n/ai — разрешить передавать текст ваших вопросов подключенному ИИ на 30 дней. Не отправляйте персональные или конфиденциальные данные. Идентификатор чата не передается модели.\n"
        ."/stop — отозвать согласие на ИИ.\n/contact текст — передать обращение сотрудникам компании; добавьте обратный контакт. Текст обращения не направляется ИИ.\n"
        ."ИИ может ошибаться; точные сведения уточняйте у специалистов.\n".$origin;
}
function sps_assistant_contact(array $message,string $origin,string $receipt): string {
    global $Config;
    $text=trim($message['query']);
    if ($text==='' || !preg_match('/^.{1,1800}$/usD',$text))
        return "Напишите /contact и текст обращения (до 1800 символов), укажите обратный контакт. Отправляя команду, вы разрешаете передать обращение сотрудникам компании.";
    if ($message['username']==='' && !sps_assistant_private_text($text))
        return 'Добавьте в текст обращения обратный email или телефон, чтобы специалист мог ответить.';
    if (!class_exists('Module')||!Module::enabled('contact-inbox')) return 'Прием обращений не настроен. Контакты компании: '.$origin.'/contacts';
    require_once dirname(__DIR__).'/contact-inbox/delivery.php';
    $settings=sps_contact_settings();$channel=sps_contact_choose($settings);
    if ($channel==='') return 'Прием обращений не настроен. Контакты компании: '.$origin.'/contacts';
    $email='';
    if (preg_match('/[\w.+-]+@[\w.-]+\.[a-z]{2,}/iu',$text,$m) && filter_var($m[0],FILTER_VALIDATE_EMAIL)) $email=$m[0];
    $body="Обращение через Telegram-помощника\n".($message['username']!==''?'Telegram: @'.$message['username']."\n":'')."\n".$text;
    $id=substr(hash('sha256','telegram-assistant:'.$receipt),0,32);
    $dir=sps_contact_dir();
    $record=sps_contact_record($body,$email,[$channel=>$settings[$channel]],sps_contact_default_email($Config));
    sps_contact_enqueue($dir,$id,$record);
    try {$ok=sps_contact_process($id,sps_contact_default_email($Config));} catch(Throwable $e) {$ok=false;}
    return $ok?'Обращение передано по настроенному каналу связи. Спасибо!':'Обращение сохранено в очереди сайта. Доставка еще не подтверждена.';
}
function sps_assistant_answer(array $message,array $claim,array $cfg,?callable $items=null,?callable $model=null,?callable $contact=null): string {
    $origin=$cfg['origin'];$mode=$claim['mode'];$question=$message['query'];
    if (in_array($mode,['start','help'],true)) return sps_assistant_help($origin);
    if ($mode==='ai') return ($cfg['ai']?'ИИ доступен. ':'Пока ИИ выключен, доступен поиск. ').'Согласие сохранено на 30 дней: текст вопросов может передаваться выбранному внешнему сервису ИИ. Не отправляйте личные данные. /stop — отозвать согласие.';
    if ($mode==='stop') return 'Согласие отозвано. Остается обычный поиск по сайту.';
    if ($mode==='contact-quota') return 'Сегодня уже отправлено несколько обращений. Контакты: '.$origin.'/contacts';
    if ($mode==='contact') return ($contact ?? 'sps_assistant_contact')($message,$origin,$claim['receipt']);
    if ($question==='' || !preg_match('/^.{1,1200}$/usD',$question)) return 'Введите вопрос или поисковую фразу длиной до 1200 символов.';
    if (sps_assistant_private_text($question)) return 'Не отправляйте персональные контакты в поиск и ИИ. Для передачи обращения используйте /contact.';
    $results=$items===null?cms_core_api_call('search.evidence',['question'=>$question],CmsCoreApiContext::anonymous($origin))['sources']
        :cms_search_evidence_rank($items(),$question,$origin);
    if (!$results) return 'В открытых материалах сайта подходящих сведений не найдено. Уточните запрос или обратитесь к специалистам: '.$origin.'/contacts';
    if ($mode==='question') {
        try {
            if ($model===null) {
                require_once dirname(__DIR__,2).'/system/ai/client.php';
                $model=static fn(array $messages)=>cms_ai_model('telegram','assistant',$messages);
            }
            $answer=sps_assistant_ai_answer($question,$results,$model,$message['language'] ?? 'auto');
            if ($answer!==null) return $answer['answer'].sps_assistant_links($results,$answer['sources'])."\n\nСправочный ответ ИИ. Уточняйте важные сведения у специалистов.";
        } catch(Throwable $e) {} // Never expose provider errors or credentials to a visitor.
    }
    $prefix=$mode==='quota'?'Дневной лимит ИИ исчерпан. Доступен поиск.':($mode==='question'?'Не удалось получить подтвержденный ответ ИИ. Найдены материалы:':'Найдены открытые материалы сайта.');
    return $prefix.sps_assistant_links($results);
}
// One claimed attempt owns answer generation and delivery. Optional
// callbacks are trusted fixture adapters, never supplied by HTTP input.
function sps_assistant_run_reserved(array $message,array $claim,array $cfg,?callable $answer=null,?callable $send=null): void {
    $db=cms_db();$id=$claim['receipt'];$attempt=$claim['attempt'];
    $current=static function() use($cfg): array {
        $live=sps_bot_assistant_config();
        if (!$live['accept']||$live['token']===''||!hash_equals($live['secret'],$cfg['secret'])||
            !hash_equals($live['token'],$cfg['token'])||$live['origin']!==$cfg['origin'])
            throw new DomainException('Assistant configuration changed.');
        return $live;
    };
    $guard=static function() use($db,$current,$id,$attempt): void {
        $current();sps_assistant_require_pending($db,$id,$attempt);
    };
    $sending=false;
    cms_external_run_reserved($db,'telegram.assistant',$id,$attempt,null,$guard,static fn()=>null,
        static function() use($message,$claim,$current,$guard,$answer,$send,&$sending) {
            $live=$current();
            if ($claim['mode']==='question'&&(!$live['ai']||!cms_ai_allowed('telegram','assistant')||!sps_assistant_consent_current($message,$live)))
                $claim['mode']='search';
            $aiStamp=null;
            $model=static function(array $messages) use($message,$current,$guard,&$aiStamp) {
                $guard();$fresh=$current();
                if (!$fresh['ai']||!sps_assistant_consent_current($message,$fresh))
                    throw new DomainException('Assistant AI consent revoked.');
                $aiStamp=cms_ai_permission_stamp('telegram','assistant');
                return cms_ai_model('telegram','assistant',$messages,$aiStamp);
            };
            try {$text=$answer===null?sps_assistant_answer($message,$claim,$live,null,$model):$answer($message,$claim,$live,$model);}
            catch(Throwable $e) {$text='Не удалось обработать запрос. Попробуйте позже или воспользуйтесь контактами сайта: '.$live['origin'].'/contacts';}
            $guard();$live=$current();
            if ($claim['mode']==='question'&&(!$live['ai']||!sps_assistant_consent_current($message,$live)))
                $text='ИИ выключен или согласие отозвано. Для поиска воспользуйтесь /search.';
            if ($aiStamp!==null) try {cms_ai_assert_stamp('telegram','assistant',$aiStamp);}
                catch(Throwable $e) {$text='ИИ недоступен. Для поиска воспользуйтесь /search.';}
            if (!function_exists('mb_substr')) throw new RuntimeException('Для ответа требуется PHP mbstring.');
            $text=mb_substr($text,0,4000,'UTF-8');
            $sending=true;
            $send??=static fn(array $params,string $token)=>sps_tg_api('sendMessage',$params,$token);
            return $send(['chat_id'=>$message['chat'],'text'=>$text,'link_preview_options'=>['is_disabled'=>true]],$live['token']);
        },
        static function($response) use($id,$attempt): void {
            // A malformed/ambiguous response retains pending and cannot replay.
            if (!is_array($response)||!is_bool($response['ok']??null)||
                ($response['ok']&&empty($response['result']['message_id'])))
                throw new RuntimeException('Telegram delivery not confirmed.');
            if (!sps_assistant_finish($id,$attempt,$response['ok']?'sent':'failed'))
                throw new DomainException('Assistant attempt changed.');
        },
        static function() use($id,$attempt,&$sending): void {
            if (!$sending) sps_assistant_finish($id,$attempt,'cancelled');
            // A sendMessage that may have reached Telegram remains pending.
        });
}
function sps_assistant_process(array $update,array $cfg): void {
    $message=sps_assistant_message($update);
    if ($message===null) return;
    $claim=sps_assistant_claim($message,$cfg);
    if ($claim['mode']==='ignore') return;
    try {sps_assistant_run_reserved($message,$claim,$cfg);}
    catch(Throwable $e) {error_log('SPS: Telegram assistant delivery not confirmed');}
}
