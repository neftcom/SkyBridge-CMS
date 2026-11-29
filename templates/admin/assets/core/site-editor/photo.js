const editorTextphoto=(()=>{const values=JSON.parse(globalThis.document?.documentElement?.dataset?.editorLocale||'{}');return key=>values[key]??key;})();
// Source rectangle and pixel dimensions for the exported copy.
export function geometry(iw, ih, mode, w, h, focusX = 0.5, focusY = 0.5) {
  if (mode === 'original') return {x:0,y:0,sw:iw,sh:ih,w:iw,h:ih};
  if (![w,h].every(n => Number.isSafeInteger(n) && n > 0)) throw Error(editorTextphoto("photo_dimensions"));
  let sw=iw, sh=ih;
  if (mode === 'fit') {
    const scale=Math.min(w/iw,h/ih);
    w=Math.max(1,Math.round(iw*scale)); h=Math.max(1,Math.round(ih*scale));
  } else if (mode === 'crop') {
    if (iw/ih>w/h) sw=ih*w/h;
    else sh=iw*h/w;
  }
  if (w>8192 || h>8192 || w*h>16777216) throw Error(editorTextphoto("photo_limits"));
  return {x:(iw-sw)*focusX,y:(ih-sh)*focusY,sw,sh,w,h};
}
export function paint(canvas, image, g, type, preview=false) {
  const scale=preview ? Math.min(1,620/g.w,310/g.h) : 1;
  canvas.width=Math.max(1,Math.round(g.w*scale)); canvas.height=Math.max(1,Math.round(g.h*scale));
  const ctx=canvas.getContext('2d');
  if (!ctx) throw Error(editorTextphoto("photo_prepare_failed"));
  if (type==='image/jpeg') { ctx.fillStyle='white'; ctx.fillRect(0,0,canvas.width,canvas.height); }
  ctx.imageSmoothingEnabled=true; ctx.imageSmoothingQuality='high';
  ctx.drawImage(image,g.x,g.y,g.sw,g.sh,0,0,canvas.width,canvas.height);
}
export function encode(canvas,type,quality) {
  return new Promise((resolve,reject) => canvas.toBlob(blob => {
    if (blob?.type===type) resolve(blob);
    else reject(Error(editorTextphoto("photo_format_failed")));
  },type,quality/100));
}
