document.getElementById('fm')?.addEventListener('click', event => {
  if (event.ctrlKey || event.metaKey || event.shiftKey || typeof openwindow !== 'function') return;
  event.preventDefault();
  openwindow('window', 900, 'auto', '<div class="a"><button type="button" onclick="closewindow(\'window\')">Закрыть</button><iframe title="Файловый менеджер" src="/modules/file_manager/index.php" style="width:100%;height:500px;border:0"></iframe></div>');
});
