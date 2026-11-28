// Shared preview of explicitly selected user media. No automatic covers,
// preset assets, data URLs or same-origin paths outside the file service.
export function coverPhotoUrl(value,origin) {
  const raw=String(value||'').trim();
  if(!raw || /[\x00-\x1f\x7f\\<>"']/.test(raw))return '';
  try {
    const local=raw.startsWith('/files/')||raw.startsWith('files/');
    if(!local&&!/^https?:\/\//i.test(raw))return '';
    const base=new URL(origin),url=new URL(local?'/'+raw.replace(/^\/+/,''):raw,base);
    if(!['https:','http:'].includes(url.protocol)||url.username||url.password)return '';
    const path=decodeURIComponent(url.pathname);
    if(!/\.(?:jpe?g|png|webp|gif)$/i.test(path)||/[\x00-\x1f\x7f\\<>"]/.test(path))return '';
    if(path.startsWith('/files/')&&url.origin===base.origin)
      return '/vid/media-preview.php?path='+encodeURIComponent(url.pathname);
    if(local||url.origin===base.origin)return '';
    return url.href;
  }catch{return '';}
}
export function bindCoverPreview(image,onUnavailable=()=>{}) {
  const display=next=>{image.hidden=!next;if(next)image.src=next;else image.removeAttribute('src');};
  image.addEventListener('error',()=>{if(!image.hidden){display('');onUnavailable();}});
  return value=>display(value);
}
