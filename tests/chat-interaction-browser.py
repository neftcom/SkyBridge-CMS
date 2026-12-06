#!/usr/bin/env python3
"""Exercise the real chat theme and receipt client with a mocked transport."""
from pathlib import Path
import subprocess
from browser_runtime import launch_chromium
from playwright.sync_api import sync_playwright
root = Path(__file__).resolve().parents[1]
fragment = subprocess.check_output(['php','-d','display_errors=stderr',str(root/'tests/chat-layout.php'),'--browser-fixture'],text=True)
js = (root/'templates/base-minimal/chat.js').read_text()
css = (root/'templates/base-minimal/style.css').read_text()
n=0
with sync_playwright() as pw:
    browser=launch_chromium(pw)
    for width,height in [(360,800),(800,480),(1280,800)]:
        page=browser.new_page(viewport={'width':width,'height':height})
        page.route('**/*',lambda route:route.abort())
        page.set_content('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>'+css+'</style><body class="base-minimal">'+fragment+'</body>')
        page.evaluate('''() => {
            window.calls=[];window.responses=['busy','network','foreign'];
            window.fetch=async (url,options)=>{
                if(options.method!=='POST'||options.credentials!=='same-origin'||options.redirect!=='error') throw Error('unexpected request');
                window.calls.push(Object.fromEntries(options.body));
                const mode=window.responses.shift();
                if(mode==='network') throw Error('fixture interrupted');
                const receipt=mode==='busy'?{result:'busy',accepted:false,message_id:null,return_url:'/chat'}:{result:'error',accepted:true,message_id:17,return_url:'https://evil.test/'};
                return new Response(JSON.stringify(receipt),{status:200,headers:{'content-type':'application/json'}});
            };
        }''')
        page.add_script_tag(content=js)
        form=page.locator('.cms-chat-compose-form');text=form.locator('textarea[name=question]');status=form.locator('.cms-chat-send-status');button=form.locator('button[type=submit]')
        assert page.locator('.cms-chat-card').count()==1
        assert page.locator('.cms-chat-card a').get_attribute('href')=='https://example.test/service'
        assert page.locator('.cms-chat-card').get_by_text('<script>bad</script>',exact=True).count()==1
        assert page.locator('.cms-chat-card script').count()==0
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1'),width
        form.locator('input[name=consent]').check()
        text.fill('Unsent fixture message');nonce=form.locator('input[name=request_key]').input_value()
        for expected in ['send_unsaved','send_uncertain','send_uncertain']:
            button.click();page.wait_for_function("expected=>document.querySelector('.cms-chat-send-status').textContent===expected",arg=expected)
            assert text.input_value()=='Unsent fixture message' and form.locator('input[name=request_key]').input_value()==nonce
            assert button.is_enabled()
        calls=page.evaluate('window.calls')
        assert len(calls)==3 and all(c['request_key']==nonce and c['question']=='Unsent fixture message' and c['chat_response']=='json' for c in calls)
        # The real browser receipt validator is tested without navigating an
        # external origin. Full authenticated HTTP is a separate release test.
        assert page.evaluate('''()=>{
            const base='https://example.test/chat';
            const accepted={result:'error',accepted:true,message_id:17,return_url:'/chat?br_7=error#block-7'};
            if(cmsChatReceiptTarget(accepted,base).href!=='https://example.test/chat?br_7=error#block-7')return false;
            if(cmsChatReceiptTarget({accepted:false},base)!==null)return false;
            for(const patch of [{return_url:'https://evil.test/'},{return_url:'javascript:alert(1)'},{message_id:0},{return_url:'https://u@example.test/'}]){
                try{cmsChatReceiptTarget({...accepted,...patch},base);return false;}catch(e){}
            }
            return true;
        }''')
        page.close();n+=1
    browser.close()
print(f'PASS: {n} Chromium chat viewports; typed card, escaping, draft retention and confirmed receipt target validation (mock transport).')
