"""Fixtures for account-scoped chat and payment panels on a disposable installed site."""
import secrets
import subprocess
from playwright.sync_api import expect


def check_panels(browser, origin, site, php, env, expected):
    def cli(code, stdin=''):
        subprocess.run([php,'-r',"define('DR',getcwd()); require DR.'/system/install-site.php';"+code],
                       cwd=site, env=dict(env,SPS_SITE_URL=origin), input=stdin, text=True, check=True)
    password = secrets.token_urlsafe(27)
    cli("""        require_once DR.'/modules/payments/model.php';require_once DR.'/modules/ai-chat/model.php';
        $db=cms_db();$hash=cms_account_password(trim(fgets(STDIN)));$origin=getenv('SPS_SITE_URL');
        cms_transaction($db,static function(PDO $db)use($hash,$origin){
            $post=['service_id'=>'','revision'=>'0','title'=>'Illustrated chart','currency'=>'RUB','amount'=>'12.34','access_mode'=>'once','duration_seconds'=>'0','units'=>'1'];
            $tariff=mod_payments__save_tariff($db,$origin,$post,time());mod_payments__tariff_state($db,$origin,$tariff,1,'available',time());
            foreach(['reader','peer'] as $name){
                $id=cms_account_create_inside($db,$name,$name.'@example.test',$hash,true);
                cms_query($db,'INSERT INTO core_account_individual(account_id) VALUES(?)',[$id]);
                foreach(['module.ai-chat.interact','module.payments.interact'] as $permission)
                    cms_query($db,'INSERT INTO core_account_individual_permissions(account_id,permission) VALUES(?,?)',[$id,$permission]);
                if($name==='peer') continue;
                $chat=cms_chat_open($db,$id,'ai','Synthetic private conversation');
                foreach([['user',0],['assistant',0],['user',10],['user',40]] as [$kind,$days])
                    cms_query($db,'INSERT INTO mod_ai_chat__messages(chat_id,sender_id,kind,body,locale,created_at) VALUES(?,?,?,?,?,?)',
                        [$chat,$kind==='user'?$id:null,$kind,'Synthetic private content','en',time()-$days*86400]);
                $auth=static fn(PDO $db,int $actor,string $o)=>$o===$origin&&cms_access_allowed($db,$actor,'module.payments.interact');
                $offer=mod_payments__catalog($db,$origin,1,1,$id,$auth)['items'][0];
                mod_payments__create_order($db,$origin,$id,['service_id'=>$tariff,'revision'=>2,'request_key'=>bin2hex(random_bytes(16)),
                    'quote_sha256'=>$offer['quote_sha256'],'confirm'=>'1'],$auth,time());
            }
        });""",password+'\n')
    for name in ('reader','peer'):
        page = browser.new_page(ignore_https_errors=True, viewport={'width':1280,'height':800})
        page.set_default_timeout(6000)
        page.goto(origin+'/account.php')
        login=page.locator('form:has(input[name=login])')
        login.locator('[name=login]').fill(name)
        login.locator('[name=password]').fill(password)
        login.locator('button').first.click()
        page.goto(origin+'/account.php')
        assert sorted(page.locator('[data-account-module]').evaluate_all('xs=>xs.map(x=>x.dataset.accountModule)')) == sorted(expected)
        page.locator('[data-account-module=ai-chat]').click()
        assert page.locator('.account-module-body a[href*="/messages"]').count() == 1
        page.locator('[data-module-sections] a[href*="section=analytics"]').click()
        stats=page.locator('[data-account-report] tbody tr').evaluate_all('xs=>xs.map(x=>Array.from(x.cells,c=>c.textContent).slice(1))')
        assert stats == ([['1','1'],['2','1'],['3','1']] if name=='reader' else [['0','0']]*3), stats
        assert 'Synthetic private content' not in page.content()
        nav=page.locator('nav[data-module-sections]')
        expect(nav.locator('..')).to_have_css('display','grid')
        page.set_viewport_size({'width':375,'height':750})
        expect(nav.locator('..')).not_to_have_css('display','grid')
        page.locator('[data-account-module=payments]').click()
        assert '12.34 RUB' in page.locator('[data-account-report]').inner_text()
        page.locator('[data-module-sections] a[href*="section=orders"]').click()
        assert page.locator('[data-account-report] tbody tr').count() == int(name=='reader')
        if name=='peer':
            cli("""$db=cms_db();cms_query($db,"DELETE FROM core_account_individual_permissions WHERE permission='module.payments.interact'
                AND account_id=(SELECT id FROM core_accounts WHERE login='peer')");""")
            assert page.reload().status == 404
            page.goto(origin+'/account.php')
            assert not page.locator('[data-account-module=payments]').count()
            assert page.locator('[data-account-module=ai-chat]').count() == 1
        page.context.close()
    print('PERSONAL_PANELS=PASS private orders, AI activity periods, desktop/mobile navigation and live revocation',flush=True)
