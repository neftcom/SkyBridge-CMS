// Old bookmarks can use #methods, while ordinary tab links work without JavaScript.
function openTabBookmark() {
  const target = document.getElementById(location.hash.slice(1));
  if (target instanceof HTMLDetailsElement) target.open = true;
  if (!target && location.hash === '#reviews' && document.querySelector('.sps-panel[data-section="company"][data-tab="documents"]')) {
    const about = document.querySelector('[data-page-tab="about"]');
    if (about) { location.replace(about.href + '#reviews'); return; }
  }
  if (location.search || !location.hash) return;
  const tab = [...document.querySelectorAll('[data-page-tab]')].find(link => '#' + link.dataset.pageTab === location.hash);
  if (tab) location.replace(tab.href);
}
openTabBookmark();
window.addEventListener('hashchange', openTabBookmark);
