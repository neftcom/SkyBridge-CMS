// SPDX-License-Identifier: MIT
(() => {
    'use strict';
    const options = document.currentScript.dataset;
    const source = Array.from('абвгдеёжзийклмнопрстуфхцчшщъыьэюя');
    const target = 'a b v g d e yo zh z i j k l m n o p r s t u f h c ch sh shch _ y _ e yu ya'.split(' ');
    const map = new Map(source.map((letter, i) => [letter, target[i] === '_' ? '' : target[i]]));
    const separator = options.space === '-' ? '-' : '_';
    window.urlRusLat = value => Array.from(options.lower === '1' ? String(value).toLowerCase() : String(value), letter => {
        if (letter === ' ') return separator;
        if (/^[A-Za-z0-9-]$/.test(letter)) return letter;
        const lower = letter.toLowerCase();
        if (!map.has(lower)) return '';
        const transliterated = map.get(lower);
        return lower === letter || transliterated === '' ? transliterated : transliterated.toUpperCase()[0] + transliterated.slice(1);
    }).join('');
})();
