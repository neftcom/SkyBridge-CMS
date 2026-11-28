<template id="cms-photo-dialog">
      <h2>Фотография</h2>
      <label>С устройства <input type="file" data-local accept="image/jpeg,image/png,image/webp,image/gif"></label>
      <button type="button" data-library>Из файлов сайта</button>
      <button type="button" data-preset hidden>Предустановленные иллюстрации</button>
      <fieldset hidden><legend>Обработка</legend>
      <label>Режим <select data-mode>
        <option value="original">Без обработки</option><option value="crop">Обрезать под размер</option>
        <option value="fit">Вписать с сохранением пропорций</option><option value="stretch">Растянуть до размера</option>
      </select></label>
      <div data-settings><label>Ширина, пикс. <input data-width type="number" min="1" step="1" style="width:6em"></label>
        <label>Высота, пикс. <input data-height type="number" min="1" step="1" style="width:6em"></label>
        <label>Формат <select data-format><option value="image/jpeg">JPEG</option><option value="image/webp">WebP</option><option value="image/png">PNG</option></select></label>
        <label data-quality-label>Качество <input type="range" min="1" max="100" value="85" data-quality><output data-percent>85%</output></label>
      </div>
      <div><label data-x-label>Кадр по горизонтали <input data-x type="range" min="0" max="100" value="50"></label>
        <label data-y-label>Кадр по вертикали <input data-y type="range" min="0" max="100" value="50"></label></div>
      <canvas aria-label="Предпросмотр фотографии" style="display:block;max-width:100%;height:auto;margin:.5em 0"></canvas>
      <output data-info></output></fieldset><p role="status"></p>
      <button type="button" data-apply disabled>Использовать фото</button> <button type="button" data-cancel>Отмена</button>
</template>
