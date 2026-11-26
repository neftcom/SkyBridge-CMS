(() => {
    const root = document.querySelector('[data-industrial-hero]');
    if (!root) return;
    const controls = root.querySelector('[data-industrial-controls]');
    const image = root.querySelector('picture img');
    const source = root.querySelector('picture source');
    const dots = Array.from(root.querySelectorAll('[data-industrial-slide]'));
    if (!controls || !image || !source || dots.length < 2) return;
    let index = Math.max(0, dots.findIndex(dot => dot.getAttribute('aria-pressed') === 'true'));
    function show(next) {
        index = (next + dots.length) % dots.length;
        const url = dots[index].dataset.industrialSlide;
        source.srcset = url;
        image.src = url;
        dots.forEach((dot, i) => dot.setAttribute('aria-pressed', String(i === index)));
    }
    dots.forEach((dot, i) => dot.addEventListener('click', () => show(i)));
    root.querySelector('[data-industrial-prev]').addEventListener('click', () => show(index - 1));
    root.querySelector('[data-industrial-next]').addEventListener('click', () => show(index + 1));
    controls.hidden = false;
})();
