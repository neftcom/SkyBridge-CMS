<?php
if(PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/contact-inbox/recipient-policy.php';
$n=0;
function contact_ck(bool $ok,string $label): void {
    global $n;if (!$ok) throw new LogicException($label);++$n;
}
$default=sps_contact_settings_defaults();
foreach(['mail','telegram','max'] as $channel) contact_ck(sps_contact_recipient($default,$channel)===null,'no implicit recipient');
foreach(['mail'=>'owner@example.test','telegram'=>'-100123456789','max'=>'user:123'] as $channel=>$to) {
    $settings=$default;$settings[$channel]=['enabled'=>true,'to'=>$to];
    contact_ck(sps_contact_recipient($settings,$channel)===$to,'explicit destination');
    contact_ck(sps_contact_recipient_allowed($settings,$channel,$to),'live pinned target');
    contact_ck(!sps_contact_recipient_allowed($settings,$channel,$to.'1'),'no silent reroute');
    $settings[$channel]['enabled']=false;
    contact_ck(!sps_contact_recipient_allowed($settings,$channel,$to),'revoked target');
    $settings[$channel]['enabled']='1';
    contact_ck(sps_contact_recipient($settings,$channel)===null,'invalid boolean');
    $settings[$channel]['enabled']=true;$settings[$channel]['to']='';
    contact_ck(sps_contact_recipient($settings,$channel)===null,'empty target');
    $settings[$channel]=['enabled'=>true,'public_url'=>'https://example.test/contact'];
    contact_ck(sps_contact_recipient($settings,$channel)===null,'public link cannot replace target');
}
foreach ([['mail',"owner@example.test\r\nBcc: other@example.test"],['mail',' owner@example.test'],['telegram',123],['telegram','@public'],['max','user:0'],['max','https://max.ru/public'],['other','1']] as [$channel,$to])
    contact_ck(!sps_contact_recipient_valid($channel,$to),'invalid recipient denied');
contact_ck(sps_contact_recipient_valid('max','-123456'),'closed MAX chat');
contact_ck(sps_contact_recipient_valid('telegram','123456'),'private Telegram chat');
foreach (['0','1',(string)PHP_INT_MAX] as $revision)
    contact_ck(sps_contact_settings_revision_input($revision)===(int)$revision,'exact revision');
foreach ([null,1,'-1','01','1e2','1.0',' 1',(string)PHP_INT_MAX.'0'] as $invalid) {
    try {sps_contact_settings_revision_input($invalid);throw new LogicException('Invalid revision accepted');}
    catch(InvalidArgumentException $e) {contact_ck(true,'invalid revision denied');}
}
echo "PASS: $n explicit recipient, revocation and settings revision checks.\n";
