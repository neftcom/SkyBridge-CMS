<?php
// SPDX-License-Identifier: MIT
if (!defined('DR')||($status??'')!=='admin'||!Module::enabled('payments')) {http_response_code(403);return;}
require_once __DIR__.'/model.php';
require_once DR.'/system/core/owner.php';
require_once DR.'/system/content-backup.php';
header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
$h='cms_h';$t=static fn(string $k): string=>cms_h(cms_mt('payments',$k,$k));
$url=sps_admin_module_url('payments');$view=($act??'')==='orders'?'orders':'catalog';
$error=false;$notice=false;$ready=false;$origin='';$slice=['items'=>[],'pages'=>1,'number'=>1,'total'=>0];
try {
    if (!sps_admin_transport_allowed(HTTPS,$_SERVER)||!cms_module_owner_session(cms_db())) throw new DomainException('Owner required.');
    $origin=cms_paid_origin(cms_current_origin());
    if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
        sps_admin_post();
        $gate=sps_backup_lock(false);
        try {
            $db=cms_module_db('payments');
            cms_transaction($db,static function(PDO $db)use($origin,$act): void {
                cms_store_reserve_inside($db);
                if (!Module::enabled('payments')||!cms_module_owner_session($db)||cms_current_origin()!==$origin) throw new DomainException('Owner required.');
                if ($act==='save_tariff') mod_payments__save_tariff($db,$origin,$_POST,time());
                elseif (in_array($act,['publish_tariff','withdraw_tariff'],true)&&($_POST['confirm']??null)==='1')
                    mod_payments__tariff_state($db,$origin,cms_paid_id($_POST['service_id']??null),mod_payments__integer($_POST['revision']??null,1),$act==='publish_tariff'?'available':'withdrawn',time());
                else throw new DomainException('Invalid tariff action.');
            });
            $notice=true;
        } finally {fclose($gate);}
    }
    $db=cms_db();$number=mod_payments__integer($_GET['p']??1,1);
    $slice=cms_transaction($db,static function(PDO $db)use($origin,$view,$number): array {
        if (!Module::enabled('payments')||!cms_module_owner_session($db)) throw new DomainException('Owner required.');
        if (!cms_module_installed($db,'payments')) return ['items'=>[],'pages'=>1,'number'=>1,'total'=>0];
        if (cms_module_schema_status('payments',$db)['status']!=='ready') throw new DomainException('Schema unavailable.');
        return $view==='orders'?mod_payments__orders($db,$origin,$number,20):mod_payments__catalog($db,$origin,$number,20);
    });
    $ready=true;
} catch(Throwable $e) {http_response_code(409);$error=true;error_log('CMS: payment administration unavailable: '.get_class($e));}
require DR.'/templates/admin/modules/payments/panel.php';
