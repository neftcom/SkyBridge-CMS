// Legacy fragment bookmarks are used only when there is no real anchor or
// explicit tab selection. Keep ordinary links usable without JavaScript.
function openTabBookmark() {
  if (!location.hash) return;
  let anchor;
  try { anchor = decodeURIComponent(location.hash.slice(1)); } catch { return; }
  const target = document.getElementById(anchor) || [...document.getElementsByName(anchor)].find(node => node.tagName === 'A');
  if (target) {
    if (target instanceof HTMLDetailsElement) target.open = true;
    return;
  }
  if (anchor === 'reviews') {
    const panel = document.querySelector('.sps-panel[data-reviews-url]');
    if (panel?.dataset.reviewsUrl === '/reviews') { location.replace('/reviews'); return; }
  }
  const current = new URL(location.href);
  if ([...current.searchParams.keys()].some(key => key === 'tab' || key.startsWith('tab['))) return;
  const tab = [...document.querySelectorAll('[data-page-tab]')].find(link => link.dataset.pageTab === anchor);
  if (!tab) return;
  const next = new URL(tab.href);
  if (next.origin !== current.origin || next.pathname !== current.pathname) return;
  const existing = new Set(next.searchParams.keys());
  for (const [key, value] of current.searchParams) if (!existing.has(key)) next.searchParams.append(key, value);
  location.replace(next.href);
}
openTabBookmark();
window.addEventListener('hashchange', openTabBookmark);
