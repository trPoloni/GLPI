(() => {
  function showDirectory() {
    if (location.pathname !== '/front/user.php' || document.getElementById('poloni-sync-link')) return;
    const area = document.querySelector('#page, .page-body, main, .page-wrapper');
    if (!area) return;
    const row = document.createElement('div');
    row.className = 'd-flex justify-content-end p-2';
    const link = document.createElement('a');
    link.id = 'poloni-sync-link';
    link.className = 'btn btn-primary';
    link.href = '/plugins/polonientra/front/import';
    link.textContent = 'Sincronizar Microsoft 365';
    row.append(link);
    area.prepend(row);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', showDirectory);
  else showDirectory();
})();
