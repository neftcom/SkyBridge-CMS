import assert from 'node:assert/strict';
import '../templates/admin/assets/core/code-view.js';
const code=globalThis.SkyBridgeCode;
let n=0;
function ck(ok,label){assert.ok(ok,label);n++;}
const verify=(before,after,budget)=>{
  const d=code.compare(before,after,budget),a=before.split('\n'),b=after.split('\n');
  ck(JSON.stringify(a.filter((_,i)=>!d.left[i]))===JSON.stringify(b.filter((_,i)=>!d.right[i])),'matching subsequence');
  ck(d.removed===d.left.reduce((x,y)=>x+y,0)&&d.added===d.right.reduce((x,y)=>x+y,0),'changed counts');
  return d;
};
let d=verify('a\nb\nc\nd\ne','a\nB\nc\nD\ne');
ck(d.exact&&d.removed===2&&d.added===2&&d.first===2,'separate edits');
ck([...d.left].join('')==='01010'&&[...d.right].join('')==='01010','unchanged interior retained');
d=verify('one\ntwo\nthree','zero\none\ntwo\nthree\nlast');ck(!d.removed&&d.added===2,'insertion around existing lines');
d=verify('a\nb\nc','a\nc');ck(d.removed===1&&!d.added,'deletion');
d=verify('same\nsame','same\nsame');ck(d.first===0&&d.exact,'unchanged');
d=verify('a\nb\nb\na','b\na\nb\na');ck(d.removed===1&&d.added===1,'repeated lines');
d=verify('x\n','x');ck(d.removed===1,'trailing empty line');
d=verify('','');ck(d.first===0,'empty source');
d=verify('a\nb','x\ny',0);ck(!d.exact&&d.removed===2&&d.added===2,'budget never omits content');
const a=Array.from({length:2000},(_,i)=>'line '+i).join('\n');
const b=a.replace('line 1\n','first\n').replace('line 1998\n','last\n');
d=verify(a,b,10000);ck(d.removed===2&&d.added===2&&!d.exact,'large region uses anchors');
for(const language of ['php','js','css','json','html','unknown']){
  const value='<?php echo "<img src=x onerror=alert(1)>"; ?>\n// comment\n';
  const tokens=code.segments(value,language);
  ck(tokens.map(v=>v[0]).join('')===value,'exact source text '+language);
  ck(code.segments(value,language,false).map(v=>v[0]).join('')===value,'plain text '+language);
}
ck(code.supported('php')&&!code.supported('constructor')&&!code.supported('unknown'),'allowlisted syntax');
let seed=7;
const random=()=>{seed=(Math.imul(seed,1664525)+1013904223)>>>0;return seed;};
for(let k=0;k<200;k++){
  const make=()=>Array.from({length:1+random()%15},()=>String(random()%6)).join('\n');
  const before=make(),after=make();
  d=verify(before,after);
  const x=before.split('\n'),y=after.split('\n'),dp=Array.from({length:x.length+1},()=>Array(y.length+1).fill(0));
  for(let i=1;i<=x.length;i++)for(let j=1;j<=y.length;j++)dp[i][j]=x[i-1]===y[j-1]?dp[i-1][j-1]+1:Math.max(dp[i-1][j],dp[i][j-1]);
  ck(d.exact&&d.removed===x.length-dp[x.length][y.length]&&d.added===y.length-dp[x.length][y.length],'minimal exact edits');
}
assert.throws(()=>code.registerHighlighter({api:2}));n++;
let mode='ok',calls=0;
code.registerHighlighter({api:1,supports:language=>language==='rust'||language==='php',tokenize(value){
  calls++;
  if(mode==='throw')throw Error('fixture adapter');
  if(mode==='changed')return [['substitution','keyword']];
  if(mode==='class')return [[value,'unknown-class']];
  if(mode==='sparse')return [[value,'keyword'],,...[]];
  return [[value,'keyword']];
}});
ck(code.supported('rust')&&code.segments('fn main() {}','rust')[0][1]==='keyword','optional provider extends languages');
ck(code.segments('fn main() {}','rust',false)[0][1]===''&&calls===1,'highlight off bypasses provider');
for(mode of ['throw','changed','class','sparse']){
  const tokens=code.segments('<?php echo 1;','php');
  ck(tokens.map(t=>t[0]).join('')==='<?php echo 1;'&&tokens.some(t=>t[1]==='symbol'),'invalid provider falls back safely');
  ck(code.segments('fn main() {}','rust').length===1&&code.segments('fn main() {}','rust')[0][1]==='','unsupported native language stays text');
}
assert.throws(()=>code.registerHighlighter({api:1,supports:()=>true,tokenize:()=>[]}));n++;
console.log('PASS: '+n+' line diff, lossless syntax and optional provider checks.');
