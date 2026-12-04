/* Shared, dependency-free code presentation. Source is always text. */
(() => {
  'use strict';
  const rules={
    php:/\/\*[\s\S]*?\*\/|<!--[\s\S]*?-->|\/\/[^\n]*|"(?:\\[\s\S]|[^"\\])*"|'(?:\\[\s\S]|[^'\\])*'|<\?(?:php|=)?|\?>|<\/?[A-Za-z][A-Za-z0-9:-]*|\$[A-Za-z_][A-Za-z0-9_]*|\b(?:if|else|elseif|endif|foreach|endforeach|function|return|require_once|require|include|echo|match|true|false|null|throw|try|catch|finally|static|new|class|as|isset|empty)\b|\b\d+(?:\.\d+)?\b/g,
    js:/\/\*[\s\S]*?\*\/|\/\/[^\n]*|"(?:\\[\s\S]|[^"\\])*"|'(?:\\[\s\S]|[^'\\])*'|\b(?:const|let|var|function|return|if|else|for|while|class|new|async|await|try|catch|throw|import|export|true|false|null|undefined)\b|\b\d+(?:\.\d+)?\b/g,
    css:/\/\*[\s\S]*?\*\/|"(?:\\[\s\S]|[^"\\])*"|'(?:\\[\s\S]|[^'\\])*'|#[a-fA-F0-9]{3,8}\b|@[\w-]+|[\w-]+(?=\s*:)|\b\d+(?:\.\d+)?(?:px|rem|em|%|vh|vw)?/g,
    json:/"(?:\\[\s\S]|[^"\\])*"|\b(?:true|false|null)\b|-?\b\d+(?:\.\d+)?\b/g,
    html:/<!--[\s\S]*?-->|<\/?[A-Za-z][A-Za-z0-9:-]*|"(?:\\[\s\S]|[^"\\])*"|'(?:\\[\s\S]|[^'\\])*'/g
  };
  const kinds=new Set(['','comment','string','symbol','number','keyword']);
  let provider=null;
  // Only an already authorized, locally loaded adapter may register. No
  // dynamic import, URL or executable content is accepted from a material.
  function registerHighlighter(adapter) {
    if(provider||!adapter||adapter.api!==1||typeof adapter.supports!=='function'||typeof adapter.tokenize!=='function')
      throw new TypeError('Invalid or already registered code highlighter.');
    provider={supports:adapter.supports.bind(adapter),tokenize:adapter.tokenize.bind(adapter)};
  }
  function providerSupports(language) {
    try{return typeof language==='string'&&/^[a-z0-9][a-z0-9_+-]*$/i.test(language)&&provider?.supports(language)===true;}
    catch{return false;}
  }
  const supported=language=>Object.hasOwn(rules,language)||providerSupports(language);
  function segments(value,language,enabled=true) {
    if(enabled&&providerSupports(language))try{
      const result=provider.tokenize(value,language);
      const tokens=Array.isArray(result)?Array.from(result):null;
      if(tokens&&tokens.every(token=>Array.isArray(token)&&token.length===2&&typeof token[0]==='string'&&kinds.has(token[1]))&&
          tokens.map(token=>token[0]).join('')===value)return tokens;
    }catch{/* Fall back to the built-in text-preserving projection. */}
    const out=[];let at=0;
    if(enabled&&Object.hasOwn(rules,language))for(const token of value.matchAll(rules[language])){
      const part=token[0];
      if(token.index>at)out.push([value.slice(at,token.index),'']);
      const kind=/^(?:\/[/*]|<!--)/.test(part)?'comment':/^["']/.test(part)?'string':/^[<$?]/.test(part)?'symbol':/^(?:\d|-?\d|#[0-9a-f])/i.test(part)?'number':'keyword';
      out.push([part,kind]);at=token.index+part.length;
    }
    if(at<value.length)out.push([value.slice(at),'']);
    return out;
  }
  // Exact LCS within affordable unmatched regions, unique ordered anchors
  // for larger ones. The work budget is for alignment, not file size:
  // unresolved regions remain fully visible and are marked conservatively.
  function compare(before,after,budget=1500000) {
    const a=before.split('\n'),b=after.split('\n');
    const left=new Uint8Array(a.length).fill(1),right=new Uint8Array(b.length).fill(1);
    let exact=true,remaining=budget;
    const match=(i,j)=>{left[i]=0;right[j]=0;};
    const regions=[[0,a.length,0,b.length]];
    while(regions.length){
      let [i,e,j,f]=regions.pop();
      while(i<e&&j<f&&a[i]===b[j])match(i++,j++);
      while(i<e&&j<f&&a[e-1]===b[f-1])match(--e,--f);
      const n=e-i,m=f-j;
      if(!n||!m)continue;
      if(n*m<=remaining){
        remaining-=n*m;
        const stride=m+1,dp=new Uint32Array((n+1)*stride);
        for(let x=n-1;x>=0;x--)for(let y=m-1;y>=0;y--){
          const k=x*stride+y;
          dp[k]=a[i+x]===b[j+y]?1+dp[k+stride+1]:Math.max(dp[k+stride],dp[k+1]);
        }
        let x=0,y=0;
        while(x<n&&y<m){
          if(a[i+x]===b[j+y]){match(i+x++,j+y++);}
          else if(dp[(x+1)*stride+y]>=dp[x*stride+y+1])x++;else y++;
        }
        continue;
      }
      if(n+m>remaining){exact=false;continue;}
      remaining-=n+m;
      const one=(lines,start,end)=>{const positions=new Map();for(let x=start;x<end;x++)positions.set(lines[x],positions.has(lines[x])?-1:x);return positions;};
      const first=one(a,i,e),second=one(b,j,f),pairs=[];
      for(let x=i;x<e;x++){const y=second.get(a[x]);if(first.get(a[x])===x&&y!==undefined&&y>=0)pairs.push([x,y]);}
      if(!pairs.length){exact=false;continue;}
      // Anchoring is exact as to matched lines, but may be non-minimal.
      exact=false;
      const tails=[],previous=new Int32Array(pairs.length).fill(-1);
      for(let k=0;k<pairs.length;k++){
        let lo=0,hi=tails.length;
        while(lo<hi){const mid=(lo+hi)>>1;if(pairs[tails[mid]][1]<pairs[k][1])lo=mid+1;else hi=mid;}
        if(lo)previous[k]=tails[lo-1];tails[lo]=k;
      }
      const chain=[];
      for(let k=tails[tails.length-1];k>=0;k=previous[k])chain.push(pairs[k]);
      chain.reverse();
      for(const [x,y] of chain){regions.push([i,x,j,y]);match(x,y);i=x+1;j=y+1;}
      regions.push([i,e,j,f]);
    }
    let removed=0,added=0,first=Infinity;
    for(let i=0;i<left.length;i++)if(left[i]){removed++;first=Math.min(first,i+1);}
    for(let i=0;i<right.length;i++)if(right[i]){added++;first=Math.min(first,i+1);}
    return {left,right,removed,added,first:Number.isFinite(first)?first:0,exact};
  }
  function paint(container,value,language,{enabled=true,changes=null,side='',numbers=false,tail=false}={}) {
    const document=container.ownerDocument,fragment=document.createDocumentFragment();
    let line=0,wrapper=null;
    const begin=()=>{
      if(!numbers)return fragment;
      const span=document.createElement('span');span.className='cms-code-line';span.dataset.line=String(line+1);
      if(changes?.[line]&&['removed','added'].includes(side)){span.classList.add('cms-code-'+side);span.dataset.marker=side==='removed'?' −':' +';}
      else span.dataset.marker='';
      fragment.append(span);return span;
    };
    wrapper=begin();
    for(const [text,kind] of segments(value,language,enabled)){
      const parts=text.split('\n');
      parts.forEach((part,index)=>{
        if(index){fragment.append(document.createTextNode('\n'));line++;wrapper=begin();}
        if(!part)return;
        if(kind){const span=document.createElement('span');span.className='cms-token-'+kind;span.textContent=part;wrapper.append(span);}
        else wrapper.append(document.createTextNode(part));
      });
    }
    if(tail)fragment.append(document.createTextNode('\n'));
    container.replaceChildren(fragment);
  }
  globalThis.SkyBridgeCode=Object.freeze({supported,segments,compare,paint,registerHighlighter});
})();
