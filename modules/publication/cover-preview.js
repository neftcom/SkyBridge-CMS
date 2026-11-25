// Shared cover selection and error handling for all four publication editors.
// Only registered SVGs are accepted; local photos use the authenticated route.
export function automaticCover(rules,title,fallback) {
  const text=String(title||'').trim().replace(/\s+/gu,' ');
  return rules.find(item=>item.pattern && new RegExp(item.pattern,'iu').test(text))?.image || fallback;
}
export function coverPhotoUrl(value,choices,origin) {
  const raw=String(value||'').trim();
  if(!raw || /[\x00-\x1f\x7f\\<>"']/.test(raw))return '';
  if(choices.has(raw))return raw;
  try {
    const local=raw.startsWith('/files/')||raw.startsWith('files/');
    if(!local&&!/^https?:\/\//i.test(raw))return '';
    const base=new URL(origin), url=new URL(local?'/'+raw.replace(/^\/+/,''):raw,base);
    if(!['https:','http:'].includes(url.protocol)||url.username||url.password)return '';
    const path=decodeURIComponent(url.pathname);
    if(!/\.(?:jpe?g|png|webp|gif)$/i.test(path)||/[\x00-\x1f\x7f\\<>"]/.test(path))return '';
    const legacy=['sps-expert.com','www.sps-expert.com'].includes(url.hostname)&&!url.port;
    if(path.startsWith('/files/')&&(url.origin===base.origin||legacy))
      return '/vid/media-preview.php?path='+encodeURIComponent(url.pathname);
    if(local||url.origin===base.origin)return '';
    return url.href;
  }catch{return '';}
}
// One retry, with the current automatic choice. Never loop when the fallback
// is missing as well. A new input resets the state.
export function bindCoverPreview(image,fallback,onUnavailable=()=>{}) {
  let attempted=false;
  image.addEventListener('error',()=>{
    const next=fallback();
    if(attempted||!next||image.getAttribute('src')===next)return;
    attempted=true;image.src=next;onUnavailable();
  });
  return value=>{attempted=false;const next=value||fallback();if(next)image.src=next;else image.removeAttribute('src');};
}
