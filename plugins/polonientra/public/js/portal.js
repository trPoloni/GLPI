(() => {
  const portal = 'https://intranet.trpoloni.com.br';
  const embedded = window.parent !== window;
  window.addEventListener('keydown', event => {
    if (embedded && event.ctrlKey && event.altKey && event.code === 'KeyG' && !event.repeat) {
      event.preventDefault();
      window.parent.postMessage('poloni:local', portal);
    }
  }, true);
  function init() {
    const office = document.getElementById('poloni-office');
    if (office && embedded) {
      office.addEventListener('click', event => {
        if (sessionStorage.getItem('poloniLocal') === '1') {
          event.preventDefault();
          sessionStorage.removeItem('poloniLocal');
          window.parent.postMessage('poloni:office', portal);
        }
      });
      const params = new URLSearchParams(location.search);
      if (params.get('poloni_local') === '1') sessionStorage.setItem('poloniLocal','1');
      if (sessionStorage.getItem('poloniLocal') !== '1') {
        const form = document.querySelector('input[name="login_name"]')?.closest('form');
        if (form) form.hidden = true;
        location.replace(office.href);
      }
    } else if (!office) {
      sessionStorage.removeItem('poloniLocal');
    }
    const next = document.getElementById('poloni-next');
    if (next) next.requestSubmit();
    const all = document.getElementById('poloni-all');
    if (all) all.addEventListener('click', event => {
      if (!confirm(all.dataset.confirm)) event.preventDefault();
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
