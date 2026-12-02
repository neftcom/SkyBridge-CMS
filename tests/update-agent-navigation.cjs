const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(process.argv[2], 'utf8');
let count = 0;
function check(condition,label) { assert.ok(condition,label); count++; }
function harness(responses, phase='idle', withForm=true) {
    const calls=[], redirects=[], timers=[], buttons=[{disabled:false}], message={textContent:''};
    const panel={dataset:{phase,wait:'Wait'},querySelector:()=>message};
    let submit;
    const form={action:'/vid/update.php',elements:{password:{value:'fixture'}},addEventListener:(name,fn)=>{if(name==='submit') submit=fn;}};
    const context={document:{querySelector:s=>s==='[data-update-agent]'?panel:(withForm?form:null),querySelectorAll:()=>buttons},
        location:{replace:value=>redirects.push(value),reload:()=>redirects.push('reload')},setTimeout:fn=>timers.push(fn),
        FormData:class {constructor() {this.data={};} set(k,v) {this.data[k]=v;}},
        fetch:async (url,options)=>{calls.push({url,options});const r=responses.shift();if(r instanceof Error) throw r;
            return {status:r.status,ok:r.status>=200&&r.status<300,headers:{get:()=>r.json?'application/json':'text/html'},json:async()=>r.json};}};
    vm.runInNewContext(source,context);
    return {calls,redirects,timers,buttons,message,form,submit:()=>submit({preventDefault(){}})};
}
const tick=()=>new Promise(resolve=>setImmediate(resolve));
(async()=>{
    for (const status of [401,403,404]) {
        const h=harness([{status}],'queued');await tick();
        check(h.redirects.join()==='/'&&h.timers.length===0,'expired poll returns home and stops');
        check(h.calls.length===1&&h.calls[0].options.headers.Accept==='application/json','poll is explicitly JSON');
    }
    const outage=harness([{status:503},new Error('FPM restarts'),{status:200,json:{phase:'accepted',build:203,busy:false,message:'Accepted'}}],'migrating');
    await tick();check(outage.redirects.length===0&&outage.timers.length===1,'maintenance is retried');
    outage.timers.shift()();await tick();check(outage.redirects.length===0&&outage.timers.length===1,'transport failure is retried');
    outage.timers.shift()();await tick();check(outage.redirects.join()==='reload'&&outage.timers.length===0,'accepted reloads');
    const denied=harness([{status:404}]);await denied.submit();await tick();
    check(denied.redirects.join()==='/'&&denied.calls.length===1&&denied.timers.length===0,'unauthorized apply never replayed');
    check(denied.form.elements.password.value===''&&denied.calls[0].options.headers.Accept==='application/json','password cleared and JSON negotiated');
    const error=harness([{status:422,json:{error:'Rejected'}}]);await error.submit();await tick();
    check(error.redirects.length===0&&error.timers.length===0&&!error.buttons[0].disabled&&error.message.textContent==='Rejected','ordinary validation error remains visible');
    const accepted=harness([new Error('FPM stops'),{status:404}]);await accepted.submit();await tick();
    check(accepted.calls.length===2&&accepted.calls.filter(c=>c.options.method==='POST').length===1&&accepted.redirects.join()==='/'&&accepted.timers.length===0,'lost reply then expired session never reapplies');
    console.log('PASS: '+count+' update-agent navigation checks');
})().catch(error=>{console.error(error);process.exitCode=1;});
