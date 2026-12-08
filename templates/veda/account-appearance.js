// Only the settings page previews unsaved values. Persistence is the normal
// revision-checked account POST; the server renders saved settings on reload.
const appearance = document.querySelector('[data-appearance-controls]');
if (appearance) {
    const theme = appearance.querySelector('[name=ui_theme]');
    const density = appearance.querySelector('[name=ui_density]');
    const scale = appearance.querySelector('[name=ui_scale]');
    const preview = () => {
        const root = document.documentElement;
        if (['light','dark','system'].includes(theme.value)) {
            root.dataset.uiTheme = theme.value;
            document.querySelector('meta[name=color-scheme]')?.setAttribute('content',theme.value==='system'?'light dark':theme.value);
        }
        if (/^(?:0|5|[1-9][05]|100)$/.test(density.value)) {
            root.dataset.uiDensity = density.value;
            appearance.querySelector('output').value = density.value+'%';
        }
        if (['90','100','110','125','150','175','200'].includes(scale.value)) root.dataset.uiScale = scale.value;
    };
    appearance.addEventListener('input',preview);
    appearance.addEventListener('change',preview);
    window.addEventListener('pageshow',preview);
    preview();
}
